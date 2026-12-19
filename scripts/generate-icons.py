#!/usr/bin/env python3
"""Gera os ícones PNG do PWA (any, maskable, apple-touch e splash) a partir da mesma geometria do favicon.svg.
Requer Pillow. Uso: python3 scripts/generate-icons.py
"""
from pathlib import Path
from PIL import Image, ImageDraw

YELLOW, BLACK, WHITE = (255, 213, 0), (23, 23, 23), (255, 255, 255)
OUT = Path(__file__).resolve().parent.parent / "frontend" / "public" / "icons"


def bus(draw: ImageDraw.ImageDraw, ox: float, oy: float, s: float) -> None:
    """Desenha a frente do ônibus num quadro de 64x64 unidades, escalado por s."""
    def r(x, y, w, h, rad, fill):
        draw.rounded_rectangle([ox + x * s, oy + y * s, ox + (x + w) * s, oy + (y + h) * s], radius=rad * s, fill=fill)

    def c(cx, cy, rad, fill):
        draw.ellipse([ox + (cx - rad) * s, oy + (cy - rad) * s, ox + (cx + rad) * s, oy + (cy + rad) * s], fill=fill)

    r(15, 12, 34, 38, 8, BLACK)
    r(19, 17, 26, 15, 3, YELLOW)
    c(22.5, 40, 3, WHITE)
    c(41.5, 40, 3, WHITE)
    r(29, 38.5, 6, 3, 1.5, YELLOW)
    r(18, 50, 7, 5, 2, BLACK)
    r(39, 50, 7, 5, 2, BLACK)


def icon(size: int, maskable: bool) -> Image.Image:
    img = Image.new("RGBA", (size, size), (0, 0, 0, 0) if not maskable else YELLOW)
    d = ImageDraw.Draw(img)
    if maskable:
        # zona segura de 80%: o desenho ocupa o centro
        s = size * 0.74 / 64
        off = (size - 64 * s) / 2
        bus(d, off, off, s)
    else:
        s = size / 64
        d.rounded_rectangle([0, 0, size - 1, size - 1], radius=16 * s, fill=YELLOW)
        bus(d, 0, 0, s)
    return img


def splash(w: int, h: int) -> Image.Image:
    img = Image.new("RGB", (w, h), BLACK)
    d = ImageDraw.Draw(img)
    s = min(w, h) * 0.3 / 64
    ox, oy = (w - 64 * s) / 2, (h - 64 * s) / 2
    d.rounded_rectangle([ox, oy, ox + 64 * s, oy + 64 * s], radius=16 * s, fill=YELLOW)
    bus(d, ox, oy, s)
    return img


def main() -> None:
    OUT.mkdir(parents=True, exist_ok=True)
    for size in (192, 512):
        icon(size, False).save(OUT / f"icon-{size}.png")
        icon(size, True).save(OUT / f"maskable-{size}.png")
    icon(180, True).convert("RGB").save(OUT / "apple-touch-icon.png")
    splash(1170, 2532).save(OUT / "splash-1170x2532.png")
    print("Ícones gerados em", OUT)


if __name__ == "__main__":
    main()
