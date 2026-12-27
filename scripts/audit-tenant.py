#!/usr/bin/env python3
"""
Auditoria estática de isolamento entre marcenarias (ADR-084, regra 21 do CLAUDE.md).

Para cada controller em backend/app/Http/Controllers/Api/V1/Marceneiro, todo método público que recebe
`int $workshop` precisa passar por `$this->access->member(...)` — direto ou por um método privado do próprio
controller que chame isso. Também confere se cada rota `painel/{workshop}` aponta para um método que existe.
Saída: lista de achados; código 1 se houver algum.
"""
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
CTRL = ROOT / 'backend/app/Http/Controllers/Api/V1/Marceneiro'

# métodos públicos que recebem $workshop mas, por desenho, não exigem vínculo (revisados à mão)
REVIEWED = {
    # o entregador confirma o que recebeu: só mexe nas entregas da própria pessoa (DispatchService::confirmPay)
    ('DeliveryCourierController.php', 'confirmPay'),
}

def methods(src: str):
    """(nome, visibilidade, parâmetros, corpo) de cada método, com chaves balanceadas."""
    out = []
    for m in re.finditer(r'(public|private|protected)\s+function\s+(\w+)\s*\(([^)]*)\)[^{;]*\{', src):
        i = m.end()
        depth = 1
        while depth and i < len(src):
            c = src[i]
            if c == '{':
                depth += 1
            elif c == '}':
                depth -= 1
            i += 1
        out.append((m.group(2), m.group(1), m.group(3), src[m.end():i]))
    return out

findings = []
checked = 0
# (pasta, parâmetro): marcenarias (ADR-084), barbearias (ADR-088) oficinas mecânicas (ADR-102) e lojas do Delivery (ADR-107)
TARGETS = [(CTRL, 'workshop'), (ROOT / 'backend/app/Http/Controllers/Api/V1/Barbeiros', 'shop'),
           (ROOT / 'backend/app/Http/Controllers/Api/V1/Mecanicos', 'workshop'),
           (ROOT / 'backend/app/Http/Controllers/Api/V1/Delivery', 'store')]
for ctrl, param in TARGETS:
  for f in sorted(ctrl.glob('*.php')):
      src = f.read_text()
      ms = methods(src)
      guards = {name for name, vis, params, body in ms if vis != 'public' and re.search(r'\$this->access->(?:member|workshop|store)\(', body)}
      # helpers que chamam outros helpers guardados
      changed = True
      while changed:
          changed = False
          for name, vis, params, body in ms:
              if vis != 'public' and name not in guards and any(re.search(r'\$this->' + g + r'\(', body) for g in guards):
                  guards.add(name)
                  changed = True
      for name, vis, params, body in ms:
          if vis != 'public' or name == '__construct' or not re.search(r'int \$' + param + r'\b', params):
              continue
          checked += 1
          ok = re.search(r'\$this->access->(?:member|workshop|store)\(', body) or any(re.search(r'\$this->' + g + r'\(', body) for g in guards)
          if not ok and (f.name, name) not in REVIEWED:
              findings.append(f'{f.name}::{name} recebe ${param} sem passar pelo controle de acesso')

# rotas painel/{workshop} → método existe no controller
api = (ROOT / 'backend/routes/api.php').read_text()
ctrl_methods = {}
for f in CTRL.glob('*.php'):
    ctrl_methods[f.stem] = {m[0] for m in methods(f.read_text()) if m[1] == 'public'}
stack = []  # (indentação, controller) dos grupos abertos
for line in api.splitlines():
    ind = len(line) - len(line.lstrip(' '))
    while stack and line.strip().startswith('});') and ind <= stack[-1][0]:
        stack.pop()
        break
    g = re.search(r"controller\((\w+)::class\)->group\(", line)
    if g:
        stack.append((ind, g.group(1)))
        continue
    r = re.search(r"Route::\w+\('[^']*',\s*'(\w+)'\)", line)
    if r and stack and stack[-1][1] in ctrl_methods and r.group(1) not in ctrl_methods[stack[-1][1]]:
        findings.append(f'rota aponta para {stack[-1][1]}::{r.group(1)}, que não existe')

print(f'Métodos com $workshop, $shop ou $store conferidos: {checked} · Achados: {len(findings)}')
for x in findings:
    print('  [isolamento] ' + x)
sys.exit(1 if findings else 0)
