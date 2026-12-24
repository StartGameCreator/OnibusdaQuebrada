export interface FipeOption { code: string; name: string }

const plain = (s: string) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()

/** Modelos que têm todas as palavras digitadas, em qualquer ordem, sem ligar para acentos. */
export function filterOptions(list: FipeOption[], text: string): FipeOption[] {
  const words = plain(text).split(/\s+/).filter(Boolean)
  return words.length ? list.filter((o) => words.every((w) => plain(o.name).includes(w))) : list
}

/** Anos da FIPE que servem para o anúncio: o ano-modelo do veículo, ou "0 km" (32000) no veículo novo. */
export const yearsFor = (list: FipeOption[], yearModel: string, isNew: boolean) => list.filter((o) => o.code.startsWith(`${isNew ? '32000' : yearModel}-`))

/** Diferença do preço para a FIPE em %, arredondada (negativo = abaixo). */
export const fipeDiff = (priceCents: number, fipeCents: number) => Math.round(((priceCents - fipeCents) / fipeCents) * 100)

export const fipeDiffText = (diff: number) => (diff === 0 ? 'no mesmo valor da FIPE' : `${Math.abs(diff)}% ${diff > 0 ? 'acima' : 'abaixo'} da FIPE`)
