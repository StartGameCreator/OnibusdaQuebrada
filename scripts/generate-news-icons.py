#!/usr/bin/env python3
"""Gera os ícones PNG do site da Notícias da Quebrada a partir da geometria do favicon.svg.
Requer Pillow. Uso: python3 scripts/generate-news-icons.py
"""
from pathlib import Path
from PIL import Image, ImageDraw

YELLOW, BLACK, WHITE = (255, 213, 0), (23, 23, 23), (255, 255, 255)
OUT = Path(__file__).resolve().parent.parent / "news-web" / "public" / "icons"


def mark(d: ImageDraw.ImageDraw, ox: float, oy: float, s: float) -> None:
    def r(x, y, w, h, rad, fill):
        d.rounded_rectangle([ox + x * s, oy + y * s, ox + (x + w) * s, oy + (y + h) * s], radius=rad * s, fill=fill)
    r(14, 14, 36, 36, 5, BLACK)
    r(19, 20, 26, 5, 1.5, YELLOW)
    r(19, 30, 12, 14, 1.5, WHITE)
    r(34, 30, 11, 3, 1.5, WHITE)
    r(34, 36, 11, 3, 1.5, WHITE)
    r(34, 42, 8, 2.5, 1.25, WHITE)


def icon(size: int, maskable: bool) -> Image.Image:
    img = Image.new("RGBA", (size, size), YELLOW if maskable else (0, 0, 0, 0))
    d = ImageDraw.Draw(img)
    if maskable:
        s = size * 0.74 / 64
        off = (size - 64 * s) / 2
        mark(d, off, off, s)
    else:
        s = size / 64
        d.rounded_rectangle([0, 0, size - 1, size - 1], radius=16 * s, fill=YELLOW)
        mark(d, 0, 0, s)
    return img


def main() -> None:
    OUT.mkdir(parents=True, exist_ok=True)
    icon(192, False).save(OUT / "icon-192.png")
    icon(512, False).save(OUT / "icon-512.png")
    icon(512, True).save(OUT / "maskable-512.png")
    apple = Image.new("RGB", (180, 180), YELLOW)
    apple.paste(icon(180, True).convert("RGB"))
    apple.save(OUT / "apple-touch-icon.png")
    print("Ícones gerados em", OUT)


if __name__ == "__main__":
    main()
