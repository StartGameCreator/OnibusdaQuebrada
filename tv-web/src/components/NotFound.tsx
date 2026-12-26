import { Link } from 'react-router'
import { Bars } from './Logo'
import { useSeo } from './useSeo'

export function NotFound({ title = 'Sem sinal nesta página', children }: { title?: string; children?: string }) {
  useSeo({ title: `${title} | TV da Quebrada`, noindex: true })
  return <section className="wrap max-w-xl py-24 text-center"><Bars className="mx-auto mb-8 h-24 w-40 rounded-lg" /><h1 className="display text-4xl">{title}</h1><p className="mt-3 text-muted">{children ?? 'O endereço mudou ou foi digitado errado.'}</p><Link to="/" data-first className="btn-primary mt-6">Voltar ao início</Link></section>
}
