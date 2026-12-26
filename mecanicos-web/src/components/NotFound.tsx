import { Link } from 'react-router'
import { useSeo } from './useSeo'

export function NotFound() {
  useSeo({ title: 'Página não encontrada | Mecânicos da Quebrada', noindex: true })
  return <section className="wrap max-w-md py-24 text-center"><h1 className="display text-4xl">Essa página não está na oficina</h1><p className="mt-3 text-muted">O endereço mudou ou foi digitado errado.</p><Link to="/oficinas" className="btn-dark mt-6">Ver oficinas</Link></section>
}
