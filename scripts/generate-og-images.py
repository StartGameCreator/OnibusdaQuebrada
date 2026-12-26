#!/usr/bin/env python3
"""Gera as imagens de compartilhamento (Open Graph, 1200×630) de todos os sites com o MESMO modelo:
fundo escuro, marca à esquerda, nome em duas linhas, frase e faixa amarela com o endereço.
Requer Pillow e a fonte Inter (OFL). Uso: python3 scripts/generate-og-images.py
"""
from pathlib import Path
from PIL import Image, ImageDraw, ImageFont

ROOT = Path(__file__).resolve().parent.parent
YELLOW, BLACK, WHITE, PINK, GREY = (255, 213, 0), (23, 23, 23), (255, 255, 255), (255, 46, 136), (170, 170, 170)
W, H = 1200, 630
FONT_DIR = Path("/usr/share/fonts/opentype/inter")


def font(weight: str, size: int) -> ImageFont.FreeTypeFont:
    return ImageFont.truetype(str(FONT_DIR / f"Inter-{weight}.otf"), size)


# ── Marcas (mesma geometria dos favicons, quadro de 64×64) ─────────────────
def rr(d, ox, oy, s, x, y, w, h, rad, fill):
    d.rounded_rectangle([ox + x * s, oy + y * s, ox + (x + w) * s, oy + (y + h) * s], radius=rad * s, fill=fill)


def mark_onibus(d, ox, oy, s):
    rr(d, ox, oy, s, 0, 0, 64, 64, 16, YELLOW)
    rr(d, ox, oy, s, 15, 12, 34, 38, 8, BLACK)
    rr(d, ox, oy, s, 19, 17, 26, 15, 3, YELLOW)
    for cx in (22.5, 41.5):
        d.ellipse([ox + (cx - 3) * s, oy + 37 * s, ox + (cx + 3) * s, oy + 43 * s], fill=WHITE)
    rr(d, ox, oy, s, 29, 38.5, 6, 3, 1.5, YELLOW)
    rr(d, ox, oy, s, 18, 50, 7, 5, 2, BLACK)
    rr(d, ox, oy, s, 39, 50, 7, 5, 2, BLACK)


def mark_radio(d, ox, oy, s):
    rr(d, ox, oy, s, 0, 0, 64, 64, 16, (40, 40, 40))
    d.ellipse([ox + 16 * s, oy + 18 * s, ox + 48 * s, oy + 50 * s], outline=YELLOW, width=round(4 * s))
    d.ellipse([ox + 25 * s, oy + 27 * s, ox + 39 * s, oy + 41 * s], fill=YELLOW)
    d.line([ox + 20 * s, oy + 14 * s, ox + 44 * s, oy + 8 * s], fill=PINK, width=round(4 * s))


def mark_noticias(d, ox, oy, s):
    rr(d, ox, oy, s, 0, 0, 64, 64, 16, YELLOW)
    rr(d, ox, oy, s, 14, 14, 36, 36, 5, BLACK)
    rr(d, ox, oy, s, 19, 20, 26, 5, 1.5, YELLOW)
    rr(d, ox, oy, s, 19, 30, 12, 14, 1.5, WHITE)
    rr(d, ox, oy, s, 34, 30, 11, 3, 1.5, WHITE)
    rr(d, ox, oy, s, 34, 36, 11, 3, 1.5, WHITE)
    rr(d, ox, oy, s, 34, 42, 8, 2.5, 1.25, WHITE)


def mark_imoveis(d, ox, oy, s):
    rr(d, ox, oy, s, 0, 0, 64, 64, 16, YELLOW)
    d.polygon([(ox + 14 * s, oy + 31 * s), (ox + 32 * s, oy + 15 * s), (ox + 50 * s, oy + 31 * s)], fill=BLACK)
    rr(d, ox, oy, s, 17, 29, 30, 21, 2, BLACK)
    rr(d, ox, oy, s, 28, 37, 8, 13, 1.5, YELLOW)


def mark_gambiras(d, ox, oy, s):
    rr(d, ox, oy, s, 0, 0, 64, 64, 16, YELLOW)
    w = round(6 * s)
    for (x1, y1, x2, y2) in ((16, 25, 43, 25), (37, 19, 43, 25), (48, 39, 21, 39), (27, 45, 21, 39)):
        d.line([ox + x1 * s, oy + y1 * s, ox + x2 * s, oy + y2 * s], fill=BLACK, width=w)
        for (x, y) in ((x1, y1), (x2, y2)):
            d.ellipse([ox + x * s - w / 2, oy + y * s - w / 2, ox + x * s + w / 2, oy + y * s + w / 2], fill=BLACK)


def mark_carangos(d, ox, oy, s):
    rr(d, ox, oy, s, 0, 0, 64, 64, 16, YELLOW)
    d.polygon([(ox + 18 * s, oy + 31 * s), (ox + 24.5 * s, oy + 21 * s), (ox + 40.5 * s, oy + 21 * s), (ox + 48 * s, oy + 31 * s)], fill=BLACK)
    rr(d, ox, oy, s, 9, 29, 46, 13, 3.5, BLACK)
    d.polygon([(ox + 23 * s, oy + 29.5 * s), (ox + 26.5 * s, oy + 24 * s), (ox + 31 * s, oy + 24 * s), (ox + 31 * s, oy + 29.5 * s)], fill=YELLOW)
    d.polygon([(ox + 34 * s, oy + 29.5 * s), (ox + 34 * s, oy + 24 * s), (ox + 39 * s, oy + 24 * s), (ox + 43.5 * s, oy + 29.5 * s)], fill=YELLOW)
    for cx in (20, 44):
        d.ellipse([ox + (cx - 6.5) * s, oy + 35.5 * s, ox + (cx + 6.5) * s, oy + 48.5 * s], fill=YELLOW)
        d.ellipse([ox + (cx - 5) * s, oy + 37 * s, ox + (cx + 5) * s, oy + 47 * s], fill=BLACK)


def mark_cultura(d, ox, oy, s):
    rr(d, ox, oy, s, 0, 0, 64, 64, 16, YELLOW)
    w = round(5.2 * s)
    d.line([ox + 26 * s, oy + 47 * s, ox + 26 * s, oy + 18.4 * s], fill=BLACK, width=w)
    d.line([ox + 26 * s, oy + 18.4 * s, ox + 46 * s, oy + 14 * s], fill=BLACK, width=w)
    d.line([ox + 46 * s, oy + 14 * s, ox + 46 * s, oy + 41 * s], fill=BLACK, width=w)
    for (cx, cy) in ((20.6, 46.8), (40.6, 40.8)):
        d.ellipse([ox + (cx - 6.8) * s, oy + (cy - 6.8) * s, ox + (cx + 6.8) * s, oy + (cy + 6.8) * s], fill=BLACK)
    d.ellipse([ox + (51 - 4.4) * s, oy + (52 - 4.4) * s, ox + (51 + 4.4) * s, oy + (52 + 4.4) * s], fill=PINK)


def mark_profissionais(d, ox, oy, s):
    """Caixa de ferramentas (mesma geometria do favicon do Profissionais, em 64 unidades)."""
    rr(d, ox, oy, s, 0, 0, 64, 64, 16, YELLOW)
    rr(d, ox, oy, s, 21.8, 15.4, 20.4, 12, 4.2, BLACK)          # alça (anel)
    rr(d, ox, oy, s, 26.2, 19.8, 11.6, 6, 1.4, YELLOW)
    rr(d, ox, oy, s, 10, 23, 44, 28, 5.2, BLACK)
    rr(d, ox, oy, s, 10, 33.2, 44, 3.6, 0, YELLOW)
    rr(d, ox, oy, s, 26.4, 28.4, 11.2, 13.2, 2.4, BLACK)
    rr(d, ox, oy, s, 27.6, 29.6, 8.8, 10.8, 1.8, YELLOW)


def mark_cursos(d, ox, oy, s):
    """Tela com play e capelo (mesma geometria do favicon dos Cursos, em 64 unidades)."""
    rr(d, ox, oy, s, 0, 0, 64, 64, 16, YELLOW)
    rr(d, ox, oy, s, 10, 24.4, 44, 28, 5.2, BLACK)
    d.polygon([(ox + 27.2 * s, oy + 31.2 * s), (ox + 27.2 * s, oy + 45.2 * s), (ox + 39.2 * s, oy + 38.2 * s)], fill=YELLOW)
    d.polygon([(ox + 32 * s, oy + 8.8 * s), (ox + 50.8 * s, oy + 17 * s), (ox + 32 * s, oy + 25.2 * s), (ox + 13.2 * s, oy + 17 * s)], fill=BLACK)
    d.line([(ox + 49.2 * s, oy + 17.8 * s), (ox + 49.2 * s, oy + 25 * s)], fill=BLACK, width=max(1, round(2.8 * s)))


def mark_eventos(d, ox, oy, s):
    """Câmera com brilho (mesma geometria do favicon do Eventos, em 64 unidades)."""
    rr(d, ox, oy, s, 0, 0, 64, 64, 16, YELLOW)
    rr(d, ox, oy, s, 22.4, 17.2, 15.2, 8, 2.8, BLACK)
    rr(d, ox, oy, s, 9.2, 22.4, 45.6, 30.4, 6, BLACK)
    d.ellipse([ox + 22.2 * s, oy + 27.8 * s, ox + 41.8 * s, oy + 47.4 * s], fill=YELLOW)
    d.ellipse([ox + 27.2 * s, oy + 32.8 * s, ox + 36.8 * s, oy + 42.4 * s], fill=BLACK)
    cx, cy, r1, r2 = 50.4, 13.6, 6.4, 1.8
    d.polygon([(ox + cx * s, oy + (cy - r1) * s), (ox + (cx + r2) * s, oy + (cy - r2) * s), (ox + (cx + r1) * s, oy + cy * s), (ox + (cx + r2) * s, oy + (cy + r2) * s),
               (ox + cx * s, oy + (cy + r1) * s), (ox + (cx - r2) * s, oy + (cy + r2) * s), (ox + (cx - r1) * s, oy + cy * s), (ox + (cx - r2) * s, oy + (cy - r2) * s)], fill=BLACK)


def mark_politica(d, ox, oy, s):
    """Prédio com colunas (mesma geometria do favicon do Política, em 64 unidades)."""
    rr(d, ox, oy, s, 0, 0, 64, 64, 16, YELLOW)
    d.polygon([(ox + 32 * s, oy + 9 * s), (ox + 52 * s, oy + 20 * s), (ox + 12 * s, oy + 20 * s)], fill=BLACK)
    rr(d, ox, oy, s, 12, 22, 40, 4, 1, BLACK)
    for x in (16, 25.5, 33.5, 43):
        rr(d, ox, oy, s, x, 28, 5, 17, 1, BLACK)
    rr(d, ox, oy, s, 10, 47, 44, 5, 1.5, BLACK)


def mark_motorista(d, ox, oy, s):
    """Carro de frente com o pino de localização (mesma geometria do favicon do Motorista, em 64 unidades)."""
    rr(d, ox, oy, s, 0, 0, 64, 64, 16, YELLOW)
    P = lambda pts: [(ox + x * s, oy + y * s) for x, y in pts]
    d.polygon(P([(20.6, 26.6), (43.4, 26.6), (48, 37), (16, 37)]), fill=BLACK)
    rr(d, ox, oy, s, 16, 36, 32, 10, 2, BLACK)
    rr(d, ox, oy, s, 16, 43, 7.2, 5, 2, BLACK)
    rr(d, ox, oy, s, 40.8, 43, 7.2, 5, 2, BLACK)
    d.polygon(P([(24.4, 29.4), (39.6, 29.4), (42.2, 34.8), (21.8, 34.8)]), fill=YELLOW)
    for cx in (22.8, 41.2):
        d.ellipse([ox + (cx - 2.6) * s, oy + 37.4 * s, ox + (cx + 2.6) * s, oy + 42.6 * s], fill=YELLOW)
    d.ellipse([ox + 27.2 * s, oy + 9.6 * s, ox + 36.8 * s, oy + 19.2 * s], fill=BLACK)


WOOD = (139, 90, 43)


def mark_marceneiro(d, ox, oy, s):
    """Esquadro com lápis/formão em tom de madeira (mesma geometria do favicon do Marceneiros, ×2)."""
    rr(d, ox, oy, s, 0, 0, 64, 64, 16, YELLOW)
    P = lambda pts: [(ox + x * s, oy + y * s) for x, y in pts]
    d.polygon(P([(14, 14), (24, 14), (24, 40), (50, 40), (50, 50), (14, 50)]), fill=BLACK)
    d.polygon(P([(18, 18), (20.4, 18), (20.4, 45.6), (48, 45.6), (48, 48), (18, 48)]), fill=WOOD)
    d.polygon(P([(30, 30), (46, 14), (50, 18), (34, 34), (28, 36)]), fill=WOOD)
    d.polygon(P([(46, 14), (50, 18), (52.4, 15.6), (48.4, 11.6)]), fill=BLACK)


def mark_botecos(d, ox, oy, s):
    """Caneca de chopp com colarinho (mesma geometria do favicon do Botecos)."""
    rr(d, ox, oy, s, 0, 0, 64, 64, 16, YELLOW)
    for cx, cy, r in ((19, 22, 6), (27, 18, 7.5), (36, 20, 6.5)):
        d.ellipse([ox + (cx - r) * s, oy + (cy - r) * s, ox + (cx + r) * s, oy + (cy + r) * s], fill=BLACK)
    rr(d, ox, oy, s, 13, 20, 31, 8, 4, BLACK)
    rr(d, ox, oy, s, 34, 33, 17, 16, 6, BLACK)      # alça (anel)
    rr(d, ox, oy, s, 39, 38, 7, 6, 2, YELLOW)
    rr(d, ox, oy, s, 15, 31, 26, 22, 4, BLACK)
    for x in (20.5, 26.5, 32.5):
        rr(d, ox, oy, s, x, 36, 3, 12, 1.5, YELLOW)


def mark_mecanicos(d, ox, oy, s):
    """Carro no elevador (mesma geometria do favicon do Mecânicos, em 64 unidades)."""
    rr(d, ox, oy, s, 0, 0, 64, 64, 16, YELLOW)
    P = lambda pts: [(ox + x * s, oy + y * s) for x, y in pts]
    d.polygon(P([(20, 26), (26.5, 17), (39, 16.3), (43.5, 18.5), (48.5, 26)]), fill=BLACK)
    rr(d, ox, oy, s, 12, 24.8, 41.8, 12.8, 3, BLACK)
    d.polygon(P([(26.2, 24.9), (29.6, 20.3), (31, 20.3), (31, 24.9)]), fill=YELLOW)
    d.polygon(P([(34.5, 20.3), (39, 20.3), (42.2, 24.9), (34.5, 24.9)]), fill=YELLOW)
    rr(d, ox, oy, s, 9, 42, 46, 5, 2.5, BLACK)
    rr(d, ox, oy, s, 28, 46, 8, 9, 1.5, BLACK)
    for cx in (21.5, 43.5):
        for r, c in ((6.25, YELLOW), (4, BLACK)):
            d.ellipse([ox + (cx - r) * s, oy + (36 - r) * s, ox + (cx + r) * s, oy + (36 + r) * s], fill=c)


def mark_tv(d, ox, oy, s):
    """Televisor com as seis barras de cor (mesma geometria do favicon da TV, em 64 unidades)."""
    rr(d, ox, oy, s, 0, 0, 64, 64, 16, YELLOW)
    d.line([(ox + x * s, oy + y * s) for x, y in ((23, 9.5), (32, 18), (41, 9.5))], fill=BLACK, width=round(4 * s), joint="curve")
    rr(d, ox, oy, s, 9, 17, 46, 34, 7, BLACK)
    for i, c in enumerate((YELLOW, (53, 198, 217), (70, 194, 99), (222, 85, 182), (233, 58, 63), (74, 123, 234))):
        d.rectangle([ox + (14 + 6 * i) * s, oy + 22 * s, ox + (20 + 6 * i) * s - 1, oy + 46 * s], fill=c)
    rr(d, ox, oy, s, 18, 53, 28, 4, 2, BLACK)


def mark_delivery(d, ox, oy, s):
    """Sacola em movimento (mesma geometria do favicon do Delivery Food, em 64 unidades)."""
    rr(d, ox, oy, s, 0, 0, 64, 64, 16, YELLOW)
    w = round(4.5 * s)
    d.arc([ox + 25.75 * s, oy + 10.25 * s, ox + 45.25 * s, oy + 29.75 * s], 180, 360, fill=BLACK, width=w)
    for x in (25.75, 40.75):
        d.rectangle([ox + x * s, oy + 20 * s, ox + (x + 4.5) * s, oy + 28 * s], fill=BLACK)
    rr(d, ox, oy, s, 19, 24, 33, 30, 6, BLACK)
    for x, y, larg in ((6, 29, 9), (10, 37, 5), (6, 45, 9)):
        rr(d, ox, oy, s, x, y, larg, 4.5, 2.25, BLACK)
    d.arc([ox + 25.5 * s, oy + 24 * s, ox + 45.5 * s, oy + 44 * s], 0, 180, fill=YELLOW, width=round(4 * s))
    for x in (27.5, 43.5):
        d.ellipse([ox + (x - 2) * s, oy + 32 * s, ox + (x + 2) * s, oy + 36 * s], fill=YELLOW)


SITES = [
    ("frontend", mark_onibus, "Ônibus", "Ônibus em tempo real no DF e Entorno", "onibus.daquebrada.app.br"),
    ("radio-web", mark_radio, "Rádio", "Música, salves e resenha ao vivo", "radio.daquebrada.app.br"),
    ("news-web", mark_noticias, "Notícias", "O DF e Entorno contado a partir das quebradas", "noticias.daquebrada.app.br"),
    ("imoveis-web", mark_imoveis, "Imóveis", "Comprar e alugar no DF e Entorno", "imoveis.daquebrada.app.br"),
    ("gambiras-web", mark_gambiras, "Gambiras", "Compra, vende, troca e desapega", "gambiras.daquebrada.app.br"),
    ("carangos-web", mark_carangos, "Carangos", "Carros, motos e utilitários da quebrada", "carangos.daquebrada.app.br"),
    ("cultura-web", mark_cultura, "Cultura", "A cena independente do DF e Entorno", "cultura.daquebrada.app.br"),
    ("profissionais-web", mark_profissionais, "Profissionais", "Quem resolve mora perto: orçamento grátis", "profissionais.daquebrada.app.br"),
    ("cursos-web", mark_cursos, "Cursos", "Aprenda uma profissão de graça, em vídeo", "cursos.daquebrada.app.br"),
    ("eventos-web", mark_eventos, "Eventos", "A noite da quebrada em fotos e vídeos", "eventos.daquebrada.app.br"),
    ("politica-web", mark_politica, "Política", "Da câmara da sua cidade ao Congresso", "politica.daquebrada.app.br"),
    ("motorista-web", mark_motorista, "Motorista", "Corridas, entregas e fretes com quem é daqui", "motorista.daquebrada.app.br"),
    ("marceneiro-web", mark_marceneiro, "Marceneiros", "Do desenho ao móvel montado, perto de você", "marceneiro.daquebrada.app.br"),
    ("botecos-web", mark_botecos, "Botecos", "Bares, restaurantes e lanches perto de você", "botecos.daquebrada.app.br"),
    ("mecanicos-web", mark_mecanicos, "Mecânicos", "Oficinas no mapa, avaliações e hora marcada", "mecanicos.daquebrada.app.br"),
    ("delivery-web", mark_delivery, "Delivery Food", "Comida e mercado do bairro na sua porta", "deliveryfood.daquebrada.app.br"),
    ("tv-web", mark_tv, "TV", "A televisão da nossa comunidade", "tv.daquebrada.app.br"),
]


def render(mark, word: str, tagline: str, host: str) -> Image.Image:
    img = Image.new("RGB", (W, H), BLACK)
    d = ImageDraw.Draw(img)
    # Marca: 260 px, centrada na área acima da faixa
    band = 110
    size = 260
    mx, my = 90, (H - band - size) // 2
    mark(d, mx, my, size / 64)
    # Texto alinhado ao topo e à base da marca
    tx = mx + size + 70
    ws = 112  # nomes longos (Marceneiros) diminuem só o necessário para caber
    while d.textlength(word, font=font("ExtraBold", ws)) > W - 90 - tx and ws > 80:
        ws -= 2
    d.text((tx, my - 8 + (112 - ws) // 2), word, font=font("ExtraBold", ws), fill=WHITE)
    d.text((tx, my + 112), "da Quebrada", font=font("Bold", 72), fill=YELLOW)
    # Frase: mesmo tamanho nos três sempre que couber; reduz só se passar da margem direita
    fs = 34
    while d.textlength(tagline, font=font("Medium", fs)) > W - 90 - tx and fs > 24:
        fs -= 1
    d.text((tx, my + size - 44), tagline, font=font("Medium", fs), fill=GREY)
    # Faixa inferior igual nos três
    d.rectangle([0, H - band, W, H], fill=YELLOW)
    # Lista do ecossistema: diminui até sobrar folga de 40 px depois do endereço; se ainda não
    # couber, o endereço diminui um pouco; se nem assim, a faixa mostra só o endereço (nunca sobrepõe)
    eco = "Ônibus · Rádio · Notícias · Imóveis · Gambiras · Carangos · Cultura · Profissionais"
    hs, rs = 40, 30
    while True:
        free = W - 90 - (90 + d.textlength(host, font=font("Bold", hs))) - 40
        while d.textlength(eco, font=font("Medium", rs)) > free and rs > 15:
            rs -= 1
        if d.textlength(eco, font=font("Medium", rs)) <= free or hs <= 32:
            break
        hs, rs = hs - 2, 30
    d.text((90, H - band / 2), host, font=font("Bold", hs), fill=BLACK, anchor="lm")
    if d.textlength(eco, font=font("Medium", rs)) <= free:
        d.text((W - 90, H - band / 2), eco, font=font("Medium", rs), fill=BLACK, anchor="rm")
    return img


def main() -> None:
    import sys
    only = set(sys.argv[1:])  # ex.: python3 scripts/generate-og-images.py marceneiro-web
    for folder, mark, word, tagline, host in SITES:
        if only and folder not in only:
            continue
        out = ROOT / folder / "public" / "og-image.png"
        render(mark, word, tagline, host).save(out, optimize=True)
        print("gerada", out.relative_to(ROOT))


if __name__ == "__main__":
    main()
