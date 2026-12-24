/** Contas do botão deslizante do valor do km (centavos). */
export const KM_STEP = 10
export const KM_LIMIT = 5000 // mesmo teto do servidor (RideCatalog::TARIFF_LIMITS)

/** Fim da régua: o dobro do valor atual, com no mínimo R$ 10,00 e no máximo o teto do servidor. Não é sugestão de preço. */
export const kmMax = (current: number) => Math.min(KM_LIMIT, Math.max(1000, Math.ceil((current * 2) / 100) * 100))

/** Um toque em − ou +: vai para o próximo múltiplo de 10 centavos, dentro da régua. */
export const kmNudge = (value: number, dir: 1 | -1, max: number) => {
  const next = dir === 1 ? Math.floor(value / KM_STEP) * KM_STEP + KM_STEP : Math.ceil(value / KM_STEP) * KM_STEP - KM_STEP
  return Math.min(max, Math.max(KM_STEP, next))
}

/** Limite do passageiro ("aceito pagar até"): null = sem limite. */
export const withinKmLimit = (perKm: number | undefined, limit: number | null) => limit == null || (perKm != null && perKm <= limit)

/** Régua do limite: do menor ao maior km da lista (sempre incluindo o limite escolhido). null = todos cobram igual, não há o que filtrar. */
export function kmLimitRange(prices: number[], limit: number | null): { min: number; max: number } | null {
  if (!prices.length) return null
  const all = limit == null ? prices : [...prices, limit]
  const min = Math.ceil(Math.min(...all) / KM_STEP) * KM_STEP
  const top = Math.ceil(Math.max(...all) / KM_STEP) * KM_STEP
  if (min === top && limit == null) return null
  return { min, max: limit != null && top === limit ? top + KM_STEP : top }
}
