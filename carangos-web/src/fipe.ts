export interface FipeOption { code: string; name: string }

const plain = (s: string) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()

/** Modelos que têm todas as palavras digitadas, em qualquer ordem, sem ligar para acentos. */
export function filterOptions(list: FipeOption[], text: string): FipeOption[] {
  const words = plain(text).split(/\s+/).filter(Boolean)
  return words.length ? list.filter((o) => words.every((w) => plain(o.name).includes(w))) : list
}

/** Anos da FIPE que servem para o anúncio: o ano-modelo do veículo, ou "0 km" (32000) no veículo novo. */
export const yearsFor = (list: FipeOption[], yearModel: string, isNew: boolean) => list.filter((o) => o.code.startsWith(`${isNew ? '32000' : yearModel}-`))

/** Diferença do preço para a FIPE em %, sem arredondar (negativo = abaixo). */
export const fipeDiff = (priceCents: number, fipeCents: number) => ((priceCents - fipeCents) / fipeCents) * 100

/** Só diz "no valor da FIPE" quando o preço é igual; diferença pequena não some no arredondamento. */
export function fipeDiffText(diff: number): string {
  if (diff === 0) return 'no valor da FIPE'
  const pct = Math.round(Math.abs(diff))
  return `${pct < 1 ? 'menos de 1' : pct}% ${diff > 0 ? 'acima' : 'abaixo'} da FIPE`
}

/** Ano 32000 é como a FIPE chama o veículo 0 km. */
export const zeroKm = (code: string) => code.startsWith('32000-')

const FUELS: [string, RegExp][] = [['flex', /flex/], ['hybrid', /hibrid/], ['electric', /eletric/], ['diesel', /diesel/], ['ethanol', /alcool|etanol/], ['gnv', /gnv|gas natural/], ['gasoline', /gasolina/]]

/** Combustível do portal a partir do nome do ano na FIPE ("2020 Flex"). */
export const fuelFromFipe = (name: string): string | null => FUELS.find(([, re]) => re.test(plain(name)))?.[0] ?? null
