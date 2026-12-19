#!/usr/bin/env python3
"""Gera os ícones PNG do site da Rádio da Quebrada a partir da geometria do favicon.svg.
Requer Pillow. Uso: python3 scripts/generate-radio-icons.py
"""
from pathlib import Path
from PIL import Image, ImageDraw

YELLOW, BLACK, PINK = (255, 213, 0), (23, 23, 23), (255, 46, 136)
OUT = Path(__file__).resolve().parent.parent / "radio-web" / "public" / "icons"


def mark(d: ImageDraw.ImageDraw, ox: float, oy: float, s: float) -> None:
    def ring(cx, cy, r, w):
        d.ellipse([ox + (cx - r) * s, oy + (cy - r) * s, ox + (cx + r) * s, oy + (cy + r) * s], outline=YELLOW, width=max(1, round(w * s)))
    ring(32, 34, 16, 4)
    d.ellipse([ox + 25 * s, oy + 27 * s, ox + 39 * s, oy + 41 * s], fill=YELLOW)
    d.line([ox + 20 * s, oy + 14 * s, ox + 44 * s, oy + 8 * s], fill=PINK, width=max(1, round(4 * s)))


def icon(size: int, maskable: bool) -> Image.Image:
    img = Image.new("RGBA", (size, size), BLACK if maskable else (0, 0, 0, 0))
    d = ImageDraw.Draw(img)
    if maskable:
        s = size * 0.74 / 64
        off = (size - 64 * s) / 2
        mark(d, off, off, s)
    else:
        s = size / 64
        d.rounded_rectangle([0, 0, size - 1, size - 1], radius=16 * s, fill=BLACK)
        mark(d, 0, 0, s)
    return img


def main() -> None:
    OUT.mkdir(parents=True, exist_ok=True)
    icon(192, False).save(OUT / "icon-192.png")
    icon(512, False).save(OUT / "icon-512.png")
    icon(512, True).save(OUT / "maskable-512.png")
    apple = Image.new("RGB", (180, 180), BLACK)
    apple.paste(icon(180, True).convert("RGB"))
    apple.save(OUT / "apple-touch-icon.png")
    print("Ícones gerados em", OUT)


if __name__ == "__main__":
    main()
