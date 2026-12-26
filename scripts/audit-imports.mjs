#!/usr/bin/env node
/**
 * Auditoria estática de imports, sem depender de vendor/ nem node_modules/.
 *  - PHP: todo `use App\...` / `use Database\...` aponta para um arquivo existente (PSR-4) que declara a classe.
 *  - PHP: classes de controller usadas em routes/api.php existem e têm os métodos referenciados.
 *  - TS/TSX: imports relativos e '@/…' resolvem para arquivos; nomes importados são exportados pelo módulo.
 * Uso: node scripts/audit-imports.mjs   (código de saída 1 se houver problema)
 */
import { readFileSync, existsSync, readdirSync, statSync } from 'node:fs'
import { join, dirname, resolve, relative } from 'node:path'

const ROOT = resolve(dirname(new URL(import.meta.url).pathname), '..')
const problems = []
const walk = (dir, exts) =>
  readdirSync(dir).flatMap((f) => {
    const p = join(dir, f)
    if (['vendor', 'node_modules', 'dist', '.git'].includes(f)) return []
    return statSync(p).isDirectory() ? walk(p, exts) : exts.some((e) => p.endsWith(e)) ? [p] : []
  })

// ── PHP ────────────────────────────────────────────────────────────────
const BACK = join(ROOT, 'backend')
const psr4 = { 'App\\': 'app/', 'Database\\Factories\\': 'database/factories/', 'Database\\Seeders\\': 'database/seeders/', 'Tests\\': 'tests/' }
const classFile = (fqcn) => {
  for (const [ns, dir] of Object.entries(psr4)) if (fqcn.startsWith(ns)) return join(BACK, dir, fqcn.slice(ns.length).replaceAll('\\', '/') + '.php')
  return null
}
const phpFiles = walk(BACK, ['.php'])
for (const file of phpFiles) {
  const src = readFileSync(file, 'utf8')
  const ns = src.match(/^namespace\s+([^;]+);/m)?.[1]
  const cls = src.match(/^(?:final\s+|abstract\s+|readonly\s+)*(?:class|interface|enum|trait)\s+(\w+)/m)?.[1]
  if (ns && cls) {
    const expected = classFile(`${ns}\\${cls}`)
    if (expected && resolve(expected) !== resolve(file)) problems.push(`PSR-4: ${relative(ROOT, file)} declara ${ns}\\${cls}`)
  }
  for (const [, fq] of src.matchAll(/^use\s+((?:App|Database|Tests)\\[^;\s]+)(?:\s+as\s+\w+)?;/gm)) {
    const f = classFile(fq)
    if (!f || !existsSync(f)) problems.push(`PHP import quebrado: ${fq} em ${relative(ROOT, file)}`)
  }
  // Referências totalmente qualificadas no corpo (\App\...)
  for (const [, fq] of src.matchAll(/\\(App\\[A-Za-z\\]+)::/g)) {
    const f = classFile(fq)
    if (!f || !existsSync(f)) problems.push(`PHP referência quebrada: ${fq} em ${relative(ROOT, file)}`)
  }
}
// Rotas → métodos
const routes = readFileSync(join(BACK, 'routes/api.php'), 'utf8')
const aliases = Object.fromEntries([...routes.matchAll(/^use\s+(App\\[^;]+\\(\w+));/gm)].map(([, fq, short]) => [short, fq]))
for (const [, ctrl, method] of routes.matchAll(/\[(\w+)::class,\s*'(\w+)'\]/g)) {
  const src = readFileSync(classFile(aliases[ctrl]), 'utf8')
  if (!new RegExp(`function\\s+${method}\\s*\\(`).test(src)) problems.push(`Rota sem implementação: ${ctrl}::${method}`)
}
for (const [, ctrl] of routes.matchAll(/,\s*(\w+)::class\)/g)) {
  const src = readFileSync(classFile(aliases[ctrl]), 'utf8')
  if (!/function\s+__invoke\s*\(/.test(src)) problems.push(`Rota invocável sem __invoke: ${ctrl}`)
}

// ── TypeScript (Ônibus, Rádio e Notícias da Quebrada) ──
const exportsOf = (file) => {
  const src = readFileSync(file, 'utf8')
  const names = new Set()
  for (const [, n] of src.matchAll(/export\s+(?:declare\s+)?(?:async\s+)?(?:function|const|let|class|interface|type|enum)\s+(\w+)/g)) names.add(n)
  for (const [, list] of src.matchAll(/export\s*\{([^}]+)\}/g)) list.split(',').forEach((x) => names.add(x.trim().split(/\s+as\s+/).pop()))
  return names
}
let importCount = 0
let tsCount = 0
for (const app of ['frontend', 'radio-web', 'news-web', 'imoveis-web', 'gambiras-web', 'carangos-web', 'cultura-web', 'profissionais-web', 'cursos-web', 'eventos-web', 'politica-web', 'motorista-web', 'marceneiro-web', 'botecos-web', 'mecanicos-web', 'tv-web', 'delivery-web']) {
  const FRONT = join(ROOT, app)
  if (!existsSync(FRONT)) continue
  const SRC = join(FRONT, 'src')
  const tsFiles = [...walk(SRC, ['.ts', '.tsx']), ...(existsSync(join(FRONT, 'tests')) ? walk(join(FRONT, 'tests'), ['.ts']) : [])]
  tsCount += tsFiles.length
  const resolveTs = (from, spec) => {
    const base = spec.startsWith('@/') ? join(SRC, spec.slice(2)) : resolve(dirname(from), spec)
    for (const c of [base, `${base}.ts`, `${base}.tsx`, join(base, 'index.ts'), join(base, 'index.tsx')]) if (existsSync(c) && statSync(c).isFile()) return c
    return null
  }
  for (const file of tsFiles) {
    const src = readFileSync(file, 'utf8')
    for (const [, clause, spec] of src.matchAll(/import\s+(?:type\s+)?([^'"]*?)\s*from\s*['"]([^'"]+)['"]/g)) {
      if (!spec.startsWith('.') && !spec.startsWith('@/')) continue
      importCount++
      const target = resolveTs(file, spec)
      if (!target) { problems.push(`TS import quebrado: '${spec}' em ${relative(ROOT, file)}`); continue }
      const named = clause.match(/\{([^}]*)\}/)?.[1]
      if (!named) continue
      const ex = exportsOf(target)
      for (const raw of named.split(',')) {
        const name = raw.trim().replace(/^type\s+/, '').split(/\s+as\s+/)[0]
        if (name && !ex.has(name)) problems.push(`TS: '${name}' não é exportado por ${relative(ROOT, target)} (importado em ${relative(ROOT, file)})`)
      }
    }
  }
}

console.log(`PHP: ${phpFiles.length} arquivos · TS: ${tsCount} arquivos, ${importCount} imports internos verificados`)
if (problems.length) {
  console.log(`\n${problems.length} problema(s):`)
  problems.forEach((p) => console.log(' ✗ ' + p))
  process.exit(1)
}
console.log('✓ Nenhum import, namespace ou rota quebrada encontrada.')
