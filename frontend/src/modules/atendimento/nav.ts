import { useSearchParams } from 'react-router'

export const TABS = ['hoje', 'conversas', 'negocios', 'contatos', 'indicadores', 'config'] as const
export type Tab = (typeof TABS)[number]
type Go = { aba?: Tab; conversa?: number | null; contato?: number | null }

/** A tela fica no endereço: o botão Voltar do celular fecha a conversa ou a ficha em vez de sair do atendimento. */
export function useWaNav() {
  const [params, setParams] = useSearchParams()
  const num = (k: string) => { const n = Number(params.get(k)); return Number.isInteger(n) && n > 0 ? n : null }
  const raw = params.get('aba') as Tab | null
  const go = ({ aba, conversa, contato }: Go) => {
    const n = new URLSearchParams(params)
    if (aba) { n.set('aba', aba); n.delete('conversa'); n.delete('contato') }
    for (const [k, v] of [['conversa', conversa], ['contato', contato]] as const) {
      if (v) n.set(k, String(v))
      else if (v === null) n.delete(k)
    }
    setParams(n)
  }
  return { tab: raw && TABS.includes(raw) ? raw : 'hoje' as Tab, conversa: num('conversa'), contato: num('contato'), go }
}
