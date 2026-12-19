import { useEffect, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Trash2 } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { Loading } from '@/components/States'

interface Featured { title: string; subtitle: string | null; image_url: string | null; link_url: string; kind: 'product' | 'store' | 'offer' | 'coupon'; coupon_code: string | null }
interface Config { site_url: string; api_base_url: string | null; api_enabled: boolean; has_api_key: boolean; featured: Featured[] | null }

/** Configuração da integração com o Marketplace Lojas da Quebrada (destaques manuais + API opcional). */
export function MarketplaceAdminPage() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['admin', 'marketplace'], queryFn: () => api<{ data: Config }>('/admin/marketplace') })
  const [f, setF] = useState({ site_url: '', api_base_url: '', api_key: '', api_enabled: false })
  const [featured, setFeatured] = useState<Featured[]>([])
  const [item, setItem] = useState<Featured>({ title: '', subtitle: '', image_url: '', link_url: '', kind: 'store', coupon_code: '' })
  useEffect(() => {
    const c = q.data?.data
    if (c) { setF({ site_url: c.site_url, api_base_url: c.api_base_url ?? '', api_key: '', api_enabled: c.api_enabled }); setFeatured(c.featured ?? []) }
  }, [q.data])

  const save = useMutation({
    mutationFn: () => api('/admin/marketplace', { method: 'PUT', body: {
      ...f, api_base_url: f.api_base_url || null, api_key: f.api_key || null,
      featured: featured.map((x) => ({ ...x, subtitle: x.subtitle || null, image_url: x.image_url || null, coupon_code: x.coupon_code || null })),
    } }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['admin', 'marketplace'] }),
  })
  if (q.isLoading) return <Loading />

  return (
    <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="space-y-4">
      <h1 className="text-2xl font-extrabold">Lojas da Quebrada</h1>
      <section className="surface space-y-3 p-4">
        <h2 className="font-bold">Integração</h2>
        <label className="label">Endereço do Marketplace<input className="field" required type="url" value={f.site_url} onChange={(e) => setF({ ...f, site_url: e.target.value })} /></label>
        <label className="label">URL base da API (opcional)<input className="field" type="url" placeholder="https://api.lojasdaquebrada.com.br" value={f.api_base_url} onChange={(e) => setF({ ...f, api_base_url: e.target.value })} /></label>
        <label className="label">Chave da API<input className="field" type="password" autoComplete="off" placeholder={q.data?.data.has_api_key ? 'Chave salva — deixe em branco para manter' : 'Não configurada'} value={f.api_key} onChange={(e) => setF({ ...f, api_key: e.target.value })} /></label>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.api_enabled} onChange={(e) => setF({ ...f, api_enabled: e.target.checked })} /> Buscar destaques e lojas próximas pela API</label>
        <p className="text-xs text-neutral-500">O contrato proposto está em docs/MARKETPLACE_API.md. Enquanto a API do Marketplace não existir, use os destaques manuais abaixo. A chave fica criptografada no banco e nunca volta para o navegador.</p>
      </section>

      <section className="surface space-y-3 p-4">
        <h2 className="font-bold">Destaques manuais</h2>
        <ul className="space-y-2">
          {featured.map((x, i) => (
            <li key={i} className="flex items-center justify-between gap-2 text-sm">
              <span><b>{x.title}</b> <span className="text-xs text-neutral-500">({x.kind}) {x.link_url}</span></span>
              <button type="button" aria-label="Remover destaque" onClick={() => setFeatured(featured.filter((_, k) => k !== i))}><Trash2 size={16} /></button>
            </li>
          ))}
        </ul>
        <div className="grid gap-2 md:grid-cols-2">
          <input className="field" placeholder="Título" value={item.title} onChange={(e) => setItem({ ...item, title: e.target.value })} />
          <input className="field" placeholder="Subtítulo" value={item.subtitle ?? ''} onChange={(e) => setItem({ ...item, subtitle: e.target.value })} />
          <input className="field" type="url" placeholder="Link (https://…)" value={item.link_url} onChange={(e) => setItem({ ...item, link_url: e.target.value })} />
          <input className="field" type="url" placeholder="Imagem (https://…)" value={item.image_url ?? ''} onChange={(e) => setItem({ ...item, image_url: e.target.value })} />
          <select className="field" value={item.kind} onChange={(e) => setItem({ ...item, kind: e.target.value as Featured['kind'] })}>
            <option value="store">Loja</option><option value="product">Produto</option><option value="offer">Oferta</option><option value="coupon">Cupom</option>
          </select>
          <input className="field" placeholder="Código do cupom" value={item.coupon_code ?? ''} onChange={(e) => setItem({ ...item, coupon_code: e.target.value })} />
        </div>
        <button type="button" className="btn bg-mist dark:bg-neutral-700" disabled={!item.title || !item.link_url.startsWith('https://') || featured.length >= 20}
          onClick={() => { setFeatured([...featured, item]); setItem({ title: '', subtitle: '', image_url: '', link_url: '', kind: 'store', coupon_code: '' }) }}>Adicionar destaque</button>
      </section>
      {save.error && <p role="alert" className="text-sm text-red-600">{(save.error as ApiError).message}</p>}
      {save.isSuccess && <p className="text-sm text-live">Configuração salva.</p>}
      <button className="btn-primary" disabled={save.isPending}>Salvar configuração</button>
    </form>
  )
}
