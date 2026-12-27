#!/usr/bin/env python3
"""
Junta toda a documentação do projeto num único arquivo: docs/DOCUMENTACAO_COMPLETA.md
(e, com --pdf CAMINHO_DO_CHROME, também docs/DOCUMENTACAO_COMPLETA.pdf com índice clicável).

    python3 scripts/build-docs.py
    python3 scripts/build-docs.py --pdf /usr/bin/google-chrome

Os arquivos de origem continuam sendo a fonte da verdade; este arquivo é gerado (não edite à mão).
"""
import datetime as dt
import pathlib
import re
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
OUT_MD = ROOT / 'docs' / 'DOCUMENTACAO_COMPLETA.md'

PARTS = [
    ('Parte 1 — Visão geral e situação', ['README.md', 'PROJECT_STATUS.md']),
    ('Parte 2 — Regras do projeto', ['CLAUDE.md']),
    ('Parte 3 — Arquitetura e decisões (ADRs)', ['docs/ARQUITETURA.md']),
    ('Parte 4 — Banco de dados', ['docs/BANCO_DE_DADOS.md', 'docs/AUDITORIA_BANCO.md']),
    ('Parte 5 — Implantação e operação da VPS', ['docs/PRODUCAO_VPS.md', 'docs/CHECKLIST_VPS.md', 'infrastructure/backup/README.md', 'infrastructure/clamav/README.md',
                                                  'infrastructure/coturn/README.md', 'infrastructure/azuracast/README.md', 'docs/SAUDE_DO_SISTEMA.md']),
    ('Parte 6 — Ônibus da Quebrada (manuais)', ['docs/MANUAL_PASSAGEIRO.md', 'docs/MANUAL_MOTORISTA_COBRADOR.md', 'docs/MANUAL_EMPRESA.md',
                                                 'docs/MANUAL_ADMINISTRATIVO.md', 'docs/MANUAL_ANUNCIANTE.md', 'docs/MARKETPLACE_API.md']),
    ('Parte 7 — Sites do ecossistema', ['docs/SITE_CENTRAL.md', 'docs/RADIO_DA_QUEBRADA.md', 'docs/NOTICIAS_DA_QUEBRADA.md', 'docs/IMOVEIS_DA_QUEBRADA.md', 'docs/GAMBIRAS_DA_QUEBRADA.md',
                                        'docs/CARANGOS_DA_QUEBRADA.md', 'docs/CULTURA_DA_QUEBRADA.md', 'docs/PROFISSIONAIS_DA_QUEBRADA.md', 'docs/CURSOS_DA_QUEBRADA.md',
                                        'docs/EVENTOS_DA_QUEBRADA.md', 'docs/POLITICA_DA_QUEBRADA.md', 'docs/MOTORISTA_DA_QUEBRADA.md', 'docs/BARBEIROS_DA_QUEBRADA.md', 'docs/BOTECOS_DA_QUEBRADA.md', 'docs/MECANICOS_DA_QUEBRADA.md', 'docs/TV_DA_QUEBRADA.md', 'docs/TV_ROKU.md']),
    ('Parte 8 — Marceneiros da Quebrada', ['docs/MARCENEIROS_DA_QUEBRADA.md', 'docs/ERP_PDV_ARQUITETURA.md', 'docs/MANUAL_ERP_MARCENEIROS.md', 'docs/HOMOLOGACAO_ERP.md', 'docs/AUDITORIA_ERP.md', 'docs/AUDITORIA_MARCENEIROS.md']),
    ('Parte 9 — Recursos compartilhados', ['docs/MESSENGER.md', 'docs/COMPARTILHAMENTO.md', 'docs/ASSISTENTE_GEMINI.md', 'docs/REUNIOES.md', 'docs/WHATSAPP_CRM.md']),
    ('Parte 10 — Auditoria geral e pendências', ['docs/AUDITORIA.md', 'docs/PENDENCIAS.md']),
]

SITES = [
    ('daquebrada.app.br', 'hub-web/', 'Site central: todos os serviços e o login central'),
    ('api.daquebrada.app.br', 'backend/', 'API única (Laravel) de todos os sites e apps'),
    ('onibus.daquebrada.app.br', 'frontend/', 'Ônibus da Quebrada (PWA) e todos os painéis administrativos'),
    ('radio.daquebrada.app.br', 'radio-web/', 'Rádio da Quebrada (AzuraCast, bate-papo)'),
    ('noticias.daquebrada.app.br', 'news-web/', 'Notícias da Quebrada (portal e redação)'),
    ('imoveis.daquebrada.app.br', 'imoveis-web/', 'Imóveis da Quebrada'),
    ('gambiras.daquebrada.app.br', 'gambiras-web/', 'Gambiras da Quebrada (classificados)'),
    ('carangos.daquebrada.app.br', 'carangos-web/', 'Carangos da Quebrada (veículos)'),
    ('cultura.daquebrada.app.br', 'cultura-web/', 'Cultura da Quebrada'),
    ('profissionais.daquebrada.app.br', 'profissionais-web/', 'Profissionais da Quebrada'),
    ('cursos.daquebrada.app.br', 'cursos-web/', 'Cursos da Quebrada'),
    ('eventos.daquebrada.app.br', 'eventos-web/', 'Eventos da Quebrada'),
    ('politica.daquebrada.app.br', 'politica-web/', 'Política da Quebrada'),
    ('motorista.daquebrada.app.br', 'motorista-web/', 'Motorista da Quebrada (corridas) — também `motorista-app/` (React Native/Expo)'),
    ('marceneiro.daquebrada.app.br', 'marceneiro-web/', 'Marceneiros da Quebrada (marketplace e ERP de marcenaria)'),
    ('barbeiros.daquebrada.app.br', 'barbeiros-web/', 'Barbeiros da Quebrada (barbearias, agenda, fila, feed e loja Nuvemshop)'),
    ('botecos.daquebrada.app.br', 'botecos-web/', 'Botecos da Quebrada (guia gastronômico e concurso Comida de Boteco)'),
    ('mecanicos.daquebrada.app.br', 'mecanicos-web/', 'Mecânicos da Quebrada (oficinas no mapa, avaliações e agendamento)'),
    ('deliveryfood.daquebrada.app.br', 'delivery-web/', 'Delivery Food da Quebrada (cardápios, pedidos, entregas e painel da loja)'),
    ('tv.daquebrada.app.br', 'tv-web/', 'TV da Quebrada (programas, grade e transmissões ao vivo)'),
    ('—', 'tv-roku/', 'App da TV da Quebrada para televisores Roku'),
    ('—', 'mobile/', 'App nativo do Ônibus (Capacitor)'),
]


def slug(text: str) -> str:
    s = re.sub(r'<[^>]+>', '', text).strip().lower()
    s = re.sub(r'[`*_~\[\]()]', '', s)
    s = re.sub(r'[^\w\s-]', '', s, flags=re.UNICODE)
    return re.sub(r'[\s]+', '-', s).strip('-')


def demote(md: str, by: int) -> str:
    """Desce os títulos `by` níveis (fora de blocos de código)."""
    out, fence = [], False
    for line in md.splitlines():
        if line.lstrip().startswith('```'):
            fence = not fence
        if not fence:
            m = re.match(r'^(#{1,6})(\s+.*)$', line)
            if m:
                line = '#' * min(6, len(m.group(1)) + by) + m.group(2)
        out.append(line)
    return '\n'.join(out)


def api_appendix() -> str:
    import yaml
    spec = yaml.safe_load((ROOT / 'docs' / 'openapi.yaml').read_text(encoding='utf-8'))
    groups: dict[str, list] = {}
    for path, ops in (spec.get('paths') or {}).items():
        for method, op in (ops or {}).items():
            if method not in ('get', 'post', 'put', 'patch', 'delete') or not isinstance(op, dict):
                continue
            tag = (op.get('tags') or ['Outros'])[0]
            if isinstance(tag, dict):  # YAML leu 'Nome: algo' como mapa
                tag = ': '.join(f'{k}: {v}' if v else str(k) for k, v in tag.items())
            tag = str(tag)
            auth = 'sim' if op.get('security') else 'não'
            groups.setdefault(tag, []).append((path, method.upper(), (op.get('summary') or '').replace('|', '/'), auth))
    lines = ['# Apêndice A — Rotas da API (de docs/openapi.yaml)', '',
             f'Base: `https://api.daquebrada.app.br/api/v1`. {sum(len(v) for v in groups.values())} operações documentadas em {len(groups)} grupos. '
             '“Login” = exige token (Sanctum). A fonte é `docs/openapi.yaml`; rotas internas que não estão lá aparecem em `backend/routes/api.php`.', '']
    for tag in sorted(groups):
        lines += [f'## {tag}', '', '| Método | Caminho | Para que serve | Login |', '|---|---|---|---|']
        for path, m, summary, auth in sorted(groups[tag]):
            lines.append(f'| {m} | `{path}` | {summary} | {auth} |')
        lines.append('')
    return '\n'.join(lines)


def build() -> str:
    today = dt.date.today().strftime('%d/%m/%Y')
    migrations = len(list((ROOT / 'backend' / 'database' / 'migrations').glob('*.php')))
    adrs = len(re.findall(r'^- \*\*ADR-\d+', (ROOT / 'docs' / 'ARQUITETURA.md').read_text(encoding='utf-8'), flags=re.M))
    body: list[str] = []
    toc: list[str] = []
    for part, files in PARTS:
        body += [f'# {part}', '']
        toc.append(f'- [{part}](#{slug(part)})')
        for f in files:
            p = ROOT / f
            if not p.exists():
                continue
            text = p.read_text(encoding='utf-8').strip()
            first = re.search(r'^#\s+(.+)$', text, flags=re.M)
            title = first.group(1).strip() if first else f
            if not first:
                text = f'# {f}\n\n' + text
            body += [f'<!-- fonte: {f} -->', demote(text, 1), '']
            toc.append(f'  - [{title}](#{slug(title)}) <small>`{f}`</small>')
    appendix = api_appendix()
    toc.append(f"- [Apêndice A — Rotas da API](#{slug('Apêndice A — Rotas da API (de docs/openapi.yaml)')})")

    head = f"""# Documentação completa — Ecossistema Daquebrada

**Gerado em {today}** a partir dos arquivos do repositório (`scripts/build-docs.py`). Não edite este arquivo: edite a fonte indicada em cada seção e gere de novo.

## Resumo

O ecossistema **Daquebrada** é um conjunto de sites e apps para a periferia do Distrito Federal e Entorno, todos servidos por **uma única API** (Laravel 13, PostgreSQL, Redis, Reverb para tempo real, Horizon para filas) e por sites em React + TypeScript + Vite + Tailwind. Login único com Google; cada site tem o próprio domínio.

| Domínio | Pasta | O que é |
|---|---|---|
""" + '\n'.join(f'| {d} | `{p}` | {w} |' for d, p, w in SITES) + f"""

**Números**: {migrations} migrações de banco, {adrs} decisões de arquitetura registradas (ADRs), {sum(1 for _ in re.finditer(r'^\| [A-Z]+ \|', appendix, flags=re.M))} operações de API documentadas.

**Situação**: todo o código está escrito; **nada foi implantado na VPS ainda**. Dependências (Composer/npm do backend) não foram instaladas no ambiente de desenvolvimento usado, então a bateria de testes do Laravel roda pela primeira vez no servidor. Já conferido fora do servidor: sintaxe de todo o PHP, motores do Marceneiros (`php scripts/marcenaria-selftest.php`), auditoria do banco (`scripts/audit-db.py`), imports (`scripts/audit-imports.mjs`) e build/tipos dos sites.

**Próximo passo**: seguir a **Parte 5 → Checklist da VPS** (servidor, segredos, contas externas, implantação, testes, pagamentos, painel e opcionais). No Marceneiros, **Admin → Marceneiros → Prontidão** confere ao vivo o que falta.

**Princípios que valem para tudo** (detalhes na Parte 2): nada de credencial fictícia nem segredo no repositório; nenhum dado oficial inventado; nenhuma integração externa declarada pronta sem teste real; valores comerciais só no banco, editados pelo superadmin; localização só quando a pessoa toca e sem rastrear em segundo plano; LGPD (dados pessoais criptografados, mínimo necessário, exclusão de conta).

## Como ler

- **Dono / gestão**: Resumo, Parte 1 (situação), Parte 5 (checklist da VPS), Parte 10 (pendências) e os manuais dos sites (Partes 6 a 8).
- **Desenvolvimento**: Partes 2, 3 e 4 e o Apêndice A.
- **Operação**: Parte 5 (implantação, backup, antivírus, TURN, rádio, saúde do sistema).

## Índice

""" + '\n'.join(toc) + '\n'
    return head + '\n' + '\n'.join(body) + '\n\n' + appendix + '\n'


def pdf(md_path: pathlib.Path, chrome: str) -> pathlib.Path:
    import markdown
    html_body = markdown.markdown(md_path.read_text(encoding='utf-8'), extensions=['tables', 'fenced_code', 'toc', 'sane_lists'],
                                  extension_configs={'toc': {'slugify': lambda v, sep: slug(v)}})
    # tabelas do apêndice da API: colunas fixas para o caminho não ficar espremido
    html_body = re.sub(r'<table>\s*<thead>\s*<tr>\s*<th>Método</th>', '<table class="api"><thead><tr><th>Método</th>', html_body)
    css = """
    @page { size: A4; margin: 16mm 14mm 18mm; @bottom-center { content: counter(page); } }
    body { font-family: 'Inter','Segoe UI',Arial,sans-serif; font-size: 10.5pt; line-height: 1.45; color: #1b1b1b; }
    h1 { font-size: 20pt; border-bottom: 3px solid #f5c400; padding-bottom: 4px; page-break-before: always; margin-top: 0; }
    h1:first-of-type { page-break-before: avoid; font-size: 26pt; }
    h2 { font-size: 15pt; margin-top: 18pt; color: #3b2a12; } h3 { font-size: 12.5pt; } h4, h5, h6 { font-size: 11pt; }
    table { border-collapse: collapse; width: 100%; margin: 8pt 0; font-size: 9pt; page-break-inside: auto; }
    th, td { border: 1px solid #d6d0c4; padding: 3pt 5pt; vertical-align: top; text-align: left; } th { background: #f4efe4; }
    tr { page-break-inside: avoid; }
    code { font-family: 'DejaVu Sans Mono',Consolas,monospace; font-size: 8.8pt; background: #f4f1ea; padding: 0 2px; border-radius: 3px; word-break: break-word; }
    pre { background: #f4f1ea; padding: 6pt 8pt; border-radius: 4px; white-space: pre-wrap; word-break: break-word; font-size: 8.5pt; }
    pre code { background: none; padding: 0; }
    a { color: #6b4b0f; text-decoration: none; } small { color: #7a7368; }
    table.api { table-layout: fixed; } table.api th:nth-child(1) { width: 9%; } table.api th:nth-child(2) { width: 43%; }
    table.api th:nth-child(3) { width: 40%; } table.api th:nth-child(4) { width: 8%; } table.api code { word-break: break-all; }
    blockquote { border-left: 3px solid #f5c400; margin: 6pt 0; padding: 2pt 10pt; color: #444; }
    """
    html = f'<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>Documentação completa — Daquebrada</title><style>{css}</style></head><body>{html_body}</body></html>'
    html_path = md_path.with_suffix('.html')
    html_path.write_text(html, encoding='utf-8')
    out = md_path.with_suffix('.pdf')
    subprocess.run([chrome, '--headless=new', '--no-sandbox', '--disable-gpu', '--no-pdf-header-footer', f'--print-to-pdf={out}', html_path.as_uri()],
                   check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    html_path.unlink()
    return out


if __name__ == '__main__':
    OUT_MD.write_text(build(), encoding='utf-8')
    print(f'{OUT_MD.relative_to(ROOT)}: {OUT_MD.stat().st_size // 1024} KB')
    if '--pdf' in sys.argv:
        chrome = sys.argv[sys.argv.index('--pdf') + 1]
        out = pdf(OUT_MD, chrome)
        print(f'{out.relative_to(ROOT)}: {out.stat().st_size // 1024} KB')
