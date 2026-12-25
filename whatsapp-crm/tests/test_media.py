import io
import subprocess
import time
from urllib.parse import quote

import pytest
from PIL import Image

from tests.conftest import H
from tests.test_flow import sim
from tests.test_sales import agent
from wacrm.media import clean_mime, clean_name

A, ANA = H("admin-token"), H("ana-token")


def photo(fmt="JPEG", gps=True) -> bytes:
    img, buf = Image.new("RGB", (60, 30), "red"), io.BytesIO()
    exif = Image.Exif()
    exif[0x0112] = 6  # deitada: girar 90°
    if gps:
        exif.get_ifd(0x8825)[2] = (15.0, 47.0, 0.0)
    img.save(buf, fmt, exif=exif)
    return buf.getvalue()


def receive(client, app, data, *, kind="image", text="", wa_id="IN-1", size=None, **extra):
    async def fetch():
        if isinstance(data, Exception):
            raise data
        return data

    client.portal.call(lambda: app.state.connector.inject("5561998887777", text, "Maria", wa_id, kind=kind, fetch=fetch,
                                                          size=len(data) if size is None else size, **extra))
    for _ in range(100):
        m = next(m for m in client.get("/api/conversations/1", headers=A).json()["data"]["messages"] if m["media"])
        if m["media"]["state"] != "pending":
            return m
        time.sleep(0.02)
    raise AssertionError("não baixou")


def upload(client, data, mime, name, headers=ANA, **extra):
    return client.post("/api/conversations/1/media", content=data, headers={**headers, "Content-Type": mime, "X-File-Name": quote(name), **extra})


def test_names_and_types_are_sanitized():
    assert clean_name("../../etc/pass\nwd") == "_.._etc_pass_wd" and clean_name("Orçamento 1.pdf") == "Orçamento 1.pdf"
    assert clean_mime("audio/ogg; codecs=opus") == "audio/ogg" and clean_mime("x\r\nSet-Cookie: a") == "application/octet-stream"


def test_received_photo_is_encrypted_and_only_for_the_team(env):
    client, _s, app = env
    raw = photo()
    m = receive(client, app, raw, mime="image/jpeg", text="olha a parede")
    assert m["body"] == "olha a parede" and m["media"]["state"] == "ready" and m["media"]["size"] == len(raw)
    r = client.get(f"/api/messages/{m['id']}/media", headers=A)
    assert r.content == raw and r.headers["content-type"] == "image/jpeg" and r.headers["x-content-type-options"] == "nosniff"
    assert client.get(f"/api/messages/{m['id']}/media").status_code == 401
    assert client.get(f"/api/messages/{m['id']}/media", headers=H("out-token")).status_code == 403
    files = [p for p in app.state.crm.media.dir.rglob("*") if p.is_file()]
    assert len(files) == 1 and raw[:20] not in files[0].read_bytes() and files[0].stat().st_mode & 0o077 == 0
    # apagar o cliente apaga o arquivo do disco
    assert client.delete("/api/contacts/1", headers=A).status_code == 204
    assert not files[0].exists()


def test_received_html_never_opens_in_the_browser(env):
    client, _s, app = env
    m = receive(client, app, b"<script>alert(1)</script>", kind="document", mime="text/html", file_name="nota.html")
    assert m["body"] == "" and m["media"]["name"] == "nota.html"  # sem legenda: a tela mostra o arquivo, não "[documento]"
    r = client.get(f"/api/messages/{m['id']}/media", headers=A)
    assert r.headers["content-type"] == "application/octet-stream" and r.headers["content-disposition"] == "attachment"


@pytest.mark.parametrize("data,extra,state", [(RuntimeError("caiu"), {"size": 10}, "failed"), (b"x", {"size": 50_000_000}, "too_big"),
                                              (b"x", {"view_once": True}, "once"), (b"", {}, "failed")])
def test_file_that_is_not_stored_says_why(env, data, extra, state):
    client, _s, app = env
    m = receive(client, app, data, mime="image/jpeg", **extra)
    assert m["media"]["state"] == state and client.get(f"/api/messages/{m['id']}/media", headers=A).status_code == 404


def test_send_photo_strips_location_and_can_retry(env):
    client, s, _app = env
    agent(client)
    sim(client, "quero falar com um atendente")
    s.fail_next = True
    r = upload(client, photo(), "image/jpeg", "parede.png", **{"X-Caption": quote("Ficou assim, né?")})
    assert r.status_code == 502
    m = client.get("/api/conversations/1", headers=ANA).json()["data"]["messages"][-1]
    assert m["status"] == "failed" and m["body"] == "*Ana:*\nFicou assim, né?" and m["media"]["name"] == "parede.jpg"
    assert client.post(f"/api/messages/{m['id']}/retry", headers=ANA).status_code == 200
    sent = s.media[0]
    img = Image.open(io.BytesIO(sent.data))
    assert sent.mime == "image/jpeg" and img.size == (30, 60) and not img.getexif()  # girada e sem GPS
    assert s.sent[-1][1] == "*Ana:*\nFicou assim, né?"


def test_send_document_voice_and_refusals(env, tmp_path):
    client, s, _app = env
    agent(client)
    sim(client, "quero falar com um atendente")
    assert upload(client, b"%PDF-1.4", "application/pdf", "Orçamento.pdf").status_code == 201
    assert (s.media[-1].kind, s.media[-1].name, s.media[-1].mime) == ("document", "Orçamento.pdf", "application/pdf")
    wav = tmp_path / "a.webm"
    subprocess.run(["ffmpeg", "-v", "error", "-f", "lavfi", "-i", "sine=d=1", "-c:a", "libopus", str(wav)], check=True)
    assert upload(client, wav.read_bytes(), "audio/webm;codecs=opus", "voz", **{"X-Voice": "1"}).status_code == 201
    assert s.media[-1].voice and s.media[-1].data[:4] == b"OggS"
    n = len(s.media)
    assert upload(client, b"MZ", "application/x-msdownload", "virus.exe").json()["error"] == "bad_type"
    assert upload(client, b"<svg/>", "image/svg+xml", "a.svg").json()["error"] == "bad_image"
    assert upload(client, b"nada", "audio/webm", "a.webm").json()["error"] == "bad_audio"
    assert upload(client, b"", "application/pdf", "a.pdf").json()["error"] == "empty"
    assert upload(client, b"0" * (16 * 1024 * 1024 + 1), "application/pdf", "a.pdf").status_code == 413
    assert upload(client, b"%PDF", "application/pdf", "a.pdf", headers=A).status_code == 403  # administrador sem atendimento só vê
    assert len(s.media) == n


def test_whatsapp_wrapped_messages_are_opened():
    from neonize.proto.waE2E.WAWebProtobufsE2E_pb2 import Message

    from wacrm.connectors.whatsapp_web import unwrap

    m = Message()
    m.documentWithCaptionMessage.message.documentMessage.fileName = "a.pdf"
    inner, once = unwrap(m)
    assert inner.documentMessage.fileName == "a.pdf" and not once
    m = Message()
    m.ephemeralMessage.message.viewOnceMessageV2.message.imageMessage.caption = "x"
    inner, once = unwrap(m)
    assert inner.imageMessage.caption == "x" and once
