"""Arquivos das conversas: confere o tipo, prepara para envio e guarda criptografado fora da pasta pública.

Foto enviada pela equipe vira JPEG novo, sem EXIF (a posição do GPS não vai junto). Gravação de voz vira OGG/Opus, o formato do WhatsApp.
"""

from __future__ import annotations

import asyncio
import io
import re
import secrets
import tempfile
from dataclasses import dataclass
from pathlib import Path

from wacrm.crypto import Crypto
from wacrm.errors import CrmError

MAX_BYTES = 16 * 1024 * 1024
LABELS = {"image": "imagem", "audio": "áudio", "video": "vídeo", "document": "documento", "sticker": "figurinha", "location": "localização",
          "contact": "contato"}
# O navegador só mostra na tela o que está aqui; o resto é sempre baixado
INLINE = {"image/jpeg", "image/png", "image/webp", "image/gif", "audio/ogg", "audio/mpeg", "audio/mp4", "audio/aac", "audio/amr", "video/mp4"}
OFFICE = "application/vnd.openxmlformats-officedocument."
DOCS = {"pdf": "application/pdf", "doc": "application/msword", "docx": OFFICE + "wordprocessingml.document", "xls": "application/vnd.ms-excel",
        "xlsx": OFFICE + "spreadsheetml.sheet", "ppt": "application/vnd.ms-powerpoint", "pptx": OFFICE + "presentationml.presentation",
        "odt": "application/vnd.oasis.opendocument.text", "ods": "application/vnd.oasis.opendocument.spreadsheet", "txt": "text/plain",
        "csv": "text/csv"}


@dataclass
class Media:
    kind: str  # image | audio | video | document
    data: bytes
    mime: str
    name: str = ""
    voice: bool = False


def label(kind: str) -> str:
    return f"[{LABELS.get(kind, 'mensagem não suportada')}]"


def clean_mime(raw: str) -> str:
    m = (raw or "").split(";")[0].strip().lower()
    return m if re.fullmatch(r"[a-z0-9.+-]+/[a-z0-9.+-]+", m) else "application/octet-stream"


def clean_name(raw: str) -> str:
    return re.sub(r"[\x00-\x1f\x7f/\\:*?\"<>|]+", "_", raw or "").strip(" .")[-120:]


def _jpeg(data: bytes) -> bytes | None:
    """JPEG novo, na posição certa e sem metadados; None se não for uma foto que dá para abrir."""
    from PIL import Image, ImageOps, UnidentifiedImageError

    try:
        img = Image.open(io.BytesIO(data), formats=("JPEG", "PNG", "WEBP"))
        if img.width * img.height > 60_000_000:
            raise CrmError("too_big", "Foto com resolução alta demais. Reduza e tente de novo.", 413)
        img = ImageOps.exif_transpose(img)
        img.thumbnail((2560, 2560))
        if img.mode != "RGB":
            rgba = img.convert("RGBA")
            img = Image.new("RGB", rgba.size, "white")
            img.paste(rgba, mask=rgba.getchannel("A"))
        out = io.BytesIO()
        img.save(out, "JPEG", quality=88)
        return out.getvalue()
    except (UnidentifiedImageError, OSError, ValueError, SyntaxError):
        return None


async def _opus(data: bytes) -> bytes:
    with tempfile.TemporaryDirectory(prefix="wacrm-") as d:
        src, dst = Path(d) / "in", Path(d) / "out.ogg"
        src.write_bytes(data)
        try:
            p = await asyncio.create_subprocess_exec("ffmpeg", "-v", "error", "-nostdin", "-i", str(src), "-vn", "-map_metadata", "-1", "-ac", "1",
                                                     "-ar", "48000", "-c:a", "libopus", "-b:a", "32k", str(dst),
                                                     stdout=asyncio.subprocess.DEVNULL, stderr=asyncio.subprocess.DEVNULL)
        except FileNotFoundError:
            raise CrmError("no_ffmpeg", "O servidor está sem o ffmpeg, necessário para enviar áudio.", 503) from None
        try:
            await asyncio.wait_for(p.wait(), 60)
        except asyncio.TimeoutError:
            p.kill()
            await p.wait()
        if p.returncode != 0 or not dst.exists():
            raise CrmError("bad_audio", "Não foi possível ler esse áudio.")
        return dst.read_bytes()


async def prepare(data: bytes, mime: str, name: str, voice: bool) -> Media:
    """Decide pelo conteúdo e pela extensão; o tipo que o navegador informa é só uma pista."""
    if not data:
        raise CrmError("empty", "Arquivo vazio.")
    if len(data) > MAX_BYTES:
        raise CrmError("too_big", "Arquivo acima de 16 MB.", 413)
    mime, name = clean_mime(mime), clean_name(name)
    if voice or mime.startswith("audio/"):
        return Media("audio", await _opus(data), "audio/ogg", "audio.ogg", voice)
    if mime.startswith("image/"):
        jpeg = await asyncio.to_thread(_jpeg, data)
        if jpeg is None:
            raise CrmError("bad_image", "Não foi possível abrir essa foto. Envie em JPG, PNG ou WebP.")
        return Media("image", jpeg, "image/jpeg", (name.rsplit(".", 1)[0] or "foto") + ".jpg")
    if mime == "video/mp4" and data[4:8] == b"ftyp":
        return Media("video", data, mime, name or "video.mp4")
    ext = name.rsplit(".", 1)[-1].lower() if "." in name else ""
    if ext not in DOCS:
        raise CrmError("bad_type", "Tipo de arquivo não aceito. Envie foto, áudio, vídeo MP4, PDF, Word, Excel, PowerPoint ou texto.")
    return Media("document", data, DOCS[ext], name)


class MediaStore:
    """Um arquivo criptografado por mensagem, com nome sorteado."""

    def __init__(self, folder: str, crypto: Crypto):
        self.dir, self.crypto = Path(folder), crypto

    def _path(self, key: str) -> Path:
        if not re.fullmatch(r"[0-9a-f]{32}", key):
            raise ValueError("chave de arquivo inválida")
        return self.dir / key[:2] / key

    def save(self, data: bytes) -> str:
        key = secrets.token_hex(16)
        p = self._path(key)
        p.parent.mkdir(parents=True, exist_ok=True, mode=0o700)
        p.write_bytes(self.crypto.enc_bytes(data))
        p.chmod(0o600)
        return key

    def load(self, key: str) -> bytes | None:
        try:
            return self.crypto.dec_bytes(self._path(key).read_bytes())
        except FileNotFoundError:
            return None

    def delete(self, key: str) -> None:
        self._path(key).unlink(missing_ok=True)
