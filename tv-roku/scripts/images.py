#!/usr/bin/env python3
"""Gera as imagens do app da TV para Roku (ícones, abertura, logotipo, 9-patch e sombras). Uso: python3 tv-roku/scripts/images.py
Requer Pillow e a fonte Inter, como scripts/generate-og-images.py."""
import sys
from pathlib import Path

from PIL import Image, ImageDraw, ImageFilter

ROOT = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT.parent / "scripts"))
from importlib import import_module  # noqa: E402

og = import_module("generate-og-images")
OUT = ROOT / "images"
NIGHT = (12, 12, 15)
K = 4  # desenha 4 vezes maior e reduz: bordas lisas


def brand(w: int, h: int, mark: int, stacked: bool, bg=NIGHT) -> Image.Image:
    """Marca com o nome, centrados. stacked: nome embaixo da marca."""
    im = Image.new("RGB", (w * K, h * K), bg)
    d = ImageDraw.Draw(im)
    big, small = og.font("ExtraBold", int(mark * .42 * K)), og.font("Bold", int(mark * .27 * K))
    if stacked:
        name = og.font("ExtraBold", int(mark * .26 * K))
        x, y = (w - mark) / 2, (h - mark * 1.42) / 2
        og.mark_tv(d, x * K, y * K, mark * K / 64)
        d.text((w * K / 2, (y + mark * 1.27) * K), "TV da Quebrada", font=name, fill=og.WHITE, anchor="mm")
    else:
        tw = d.textlength("da Quebrada", font=small) / K
        x, y = (w - mark - mark * .22 - tw) / 2, (h - mark) / 2
        og.mark_tv(d, x * K, y * K, mark * K / 64)
        tx = (x + mark * 1.22) * K
        d.text((tx, (y + mark * .3) * K), "TV", font=big, fill=og.WHITE, anchor="lm")
        d.text((tx, (y + mark * .74) * K), "da Quebrada", font=small, fill=og.YELLOW, anchor="lm")
    return im.resize((w, h), Image.LANCZOS)


def nine(size: int, draw) -> Image.Image:
    """9-patch: borda de 1 px com as marcas pretas da parte que estica (o meio)."""
    im = Image.new("RGBA", (size * K, size * K), (0, 0, 0, 0))
    draw(ImageDraw.Draw(im))
    im = im.resize((size, size), Image.LANCZOS)
    out = Image.new("RGBA", (size + 2, size + 2), (0, 0, 0, 0))
    out.paste(im, (1, 1))
    mid = size // 2
    for a in (mid, mid + 1):
        for p in ((a, 0), (0, a), (a, size + 1), (size + 1, a)):
            out.putpixel(p, (0, 0, 0, 255))
    return out


def main() -> None:
    OUT.mkdir(exist_ok=True)
    brand(540, 405, 190, True).save(OUT / "icon_fhd.png", optimize=True)
    brand(290, 218, 104, True).save(OUT / "icon_hd.png", optimize=True)
    for tag, w, h in (("fhd", 1920, 1080), ("hd", 1280, 720), ("sd", 720, 480)):
        brand(w, h, h // 4, False).save(OUT / f"splash_{tag}.png", optimize=True)

    # Logotipo do menu, com fundo transparente
    im = Image.new("RGBA", (288 * K, 64 * K), (0, 0, 0, 0))
    d = ImageDraw.Draw(im)
    og.mark_tv(d, 0, 0, K)
    x = 76 * K
    for text, weight, fill in (("TV ", "ExtraBold", og.WHITE), ("da ", "ExtraBold", (171, 171, 182)), ("Quebrada", "ExtraBold", og.WHITE)):
        f = og.font(weight, 25 * K)
        d.text((x, 33 * K), text, font=f, fill=fill, anchor="lm")
        x += d.textlength(text, font=f)
    im.resize((288, 64), Image.LANCZOS).save(OUT / "logo.png", optimize=True)

    nine(30, lambda d: d.rounded_rectangle([0, 0, 30 * K - 1, 30 * K - 1], 12 * K, fill="white")).save(OUT / "pill.9.png")
    nine(30, lambda d: d.rounded_rectangle([0, 0, 30 * K - 1, 30 * K - 1], 8 * K, outline=og.YELLOW, width=6 * K)).save(OUT / "ring.9.png")

    s = Image.new("RGBA", (96 * K, 96 * K), (0, 0, 0, 0))
    d = ImageDraw.Draw(s)
    d.arc([8 * K, 8 * K, 88 * K, 88 * K], 0, 360, fill=(255, 255, 255, 50), width=9 * K)
    d.arc([8 * K, 8 * K, 88 * K, 88 * K], 270, 360, fill=og.YELLOW, width=9 * K)
    s.resize((96, 96), Image.LANCZOS).save(OUT / "spinner.png", optimize=True)

    # Sombra que deixa o texto legível sobre a foto: escura à esquerda e embaixo
    a = Image.new("L", (480, 270))
    for y in range(270):
        for x in range(480):
            side = max(0.0, min(1.0, (300 - x) / 135))
            low = max(0.0, min(1.0, (y - 60) / 110))
            a.putpixel((x, y), int(255 * (1 - (1 - side) * (1 - low) * .78)))
    shade = Image.new("RGBA", (480, 270), NIGHT + (0,))
    shade.putalpha(a.filter(ImageFilter.GaussianBlur(3)))
    shade.save(OUT / "shade.png", optimize=True)
    t = Image.new("RGBA", (8, 150))
    for y in range(150):
        for x in range(8):
            t.putpixel((x, y), NIGHT + (int(235 * (1 - y / 150)),))
    t.save(OUT / "topshade.png", optimize=True)


if __name__ == "__main__":
    main()
