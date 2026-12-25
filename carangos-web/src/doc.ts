/** Validação de CPF e CNPJ no navegador (a mesma regra roda no servidor, que é quem decide). */

/** CPF com dígitos verificadores corretos (sequências repetidas são recusadas). */
export function validCpf(v: string): boolean {
  const c = v.replace(/\D/g, '')
  if (c.length !== 11 || /^(\d)\1{10}$/.test(c)) return false
  for (const n of [9, 10]) {
    let s = 0
    for (let i = 0; i < n; i++) s += Number(c[i]) * (n + 1 - i)
    if (Number(c[n]) !== ((s * 10) % 11) % 10) return false
  }
  return true
}

/** CNPJ com dígitos verificadores corretos. */
export function validCnpj(v: string): boolean {
  const c = v.replace(/\D/g, '')
  if (c.length !== 14 || /^(\d)\1{13}$/.test(c)) return false
  for (const n of [12, 13]) {
    const w = n === 12 ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2] : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]
    let s = 0
    for (let i = 0; i < n; i++) s += Number(c[i]) * w[i]
    if (Number(c[n]) !== (s % 11 < 2 ? 0 : 11 - (s % 11))) return false
  }
  return true
}

/** Máscara enquanto digita: 000.000.000-00 ou 00.000.000/0000-00. */
export function maskDoc(v: string, kind: 'cpf' | 'cnpj'): string {
  const d = v.replace(/\D/g, '').slice(0, kind === 'cpf' ? 11 : 14)
  const cut = (a: number, b?: number) => d.slice(a, b)
  if (kind === 'cpf') return [cut(0, 3), cut(3, 6), cut(6, 9)].filter(Boolean).join('.') + (d.length > 9 ? `-${cut(9)}` : '')
  return [cut(0, 2), cut(2, 5), cut(5, 8)].filter(Boolean).join('.') + (d.length > 8 ? `/${cut(8, 12)}` : '') + (d.length > 12 ? `-${cut(12)}` : '')
}
