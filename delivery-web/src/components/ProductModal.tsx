import { useMemo, useState } from 'react'
import { useNavigate } from 'react-router'
import { unitPrice, useCart, type CartItem } from '@/services/cart'
import { brl } from '@/services/format'
import type { Group, Product } from '@/services/types'
import { FavButton, Price } from './StoreCard'
import { Modal, Stepper } from './Ui'

const rule = (g: Group) => (g.min === g.max ? `Escolha ${g.min}` : g.min ? `De ${g.min} a ${g.max}` : `Até ${g.max}`) + (g.pricing === 'max' && g.max > 1 ? ' · cobra o mais caro' : g.pricing === 'average' && g.max > 1 ? ' · cobra a média' : '')

/** Monta o item: variações, sabores, adicionais, observação e quantidade, com o preço mudando junto. */
export function ProductModal({ p, store, canOrder, onClose }: { p: Product; store: { slug: string; name: string }; canOrder: boolean; onClose: () => void }) {
  const [picked, setPicked] = useState<Record<number, number>>({})
  const [qty, setQty] = useState(1)
  const [note, setNote] = useState('')
  const [tried, setTried] = useState(false)
  const [conflict, setConflict] = useState(false)
  const add = useCart((s) => s.add)
  const other = useCart((s) => (s.active ? s.carts[s.active] : null))
  const nav = useNavigate()
  const count = (g: Group) => g.options.reduce((n, o) => n + (picked[o.id] ?? 0), 0)
  const missing = p.groups.filter((g) => count(g) < g.min)
  const unit = useMemo(() => unitPrice(p, picked), [p, picked])
  const max = p.max_qty ?? 99
  const put = (g: Group, id: number, n: number) => setPicked((v) => (g.max === 1 ? { ...Object.fromEntries(Object.entries(v).filter(([k]) => !g.options.some((o) => o.id === Number(k)))), ...(n ? { [id]: 1 } : {}) } : { ...v, [id]: n }))
  const item = (): Omit<CartItem, 'key'> => ({ product_id: p.id, name: p.name, photo: p.photo, qty, note: note.trim(), unit_cents: unit, options: Object.fromEntries(Object.entries(picked).filter(([, n]) => n > 0)), labels: p.groups.flatMap((g) => g.options.filter((o) => picked[o.id]).map((o) => `${picked[o.id]! > 1 ? `${picked[o.id]}× ` : ''}${o.name}`)) })
  const go = (force = false) => {
    if (missing.length) { setTried(true); document.getElementById(`g-${missing[0]!.id}`)?.scrollIntoView({ block: 'center' }); return }
    if (add(store, item(), force)) onClose(); else setConflict(true)
  }
  return (
    <Modal open onClose={onClose} title={conflict ? 'Já existe uma sacola' : p.name} wide>
      {conflict ? (
        <div className="space-y-4"><p>Sua sacola tem itens de <b>{other?.store.name}</b>. Cada pedido é de uma loja só, porque cada uma recebe e entrega o próprio pedido.</p>
          <button type="button" onClick={() => void nav('/sacola')} className="btn-dark w-full">Terminar o pedido de {other?.store.name}</button><button type="button" onClick={() => go(true)} className="btn-line w-full">Esvaziar e pedir em {store.name}</button><button type="button" onClick={() => setConflict(false)} className="min-h-11 w-full font-semibold underline">Voltar</button></div>
      ) : (
        <div>
          {p.photo && <img src={p.photo} alt={p.name} className="mb-4 max-h-80 w-full rounded-2xl object-cover" />}
          <div className="flex items-start justify-between gap-3"><div><Price p={p} className="text-xl" />{p.adults_only && <p className="mt-1 inline-block rounded bg-ink px-2 py-0.5 text-xs font-bold text-paper">Só para maiores de 18 anos</p>}</div><FavButton store={store.slug} product={p.id} name={p.name} /></div>
          {p.description && <p className="mt-2 whitespace-pre-line text-muted">{p.description}</p>}
          {p.groups.map((g) => { const n = count(g); const bad = tried && n < g.min; return (
            <fieldset key={g.id} id={`g-${g.id}`} className="mt-5"><legend className={`flex w-full items-center justify-between gap-3 rounded-xl px-4 py-3 ${bad ? 'bg-alert/10' : 'bg-mist'}`}><span><b className="block">{g.name}</b><span className={`text-sm ${bad ? 'font-semibold text-alert' : 'text-muted'}`}>{rule(g)}</span></span><span className={`rounded-full px-2.5 py-1 text-xs font-bold ${n >= g.min && n > 0 ? 'bg-ok text-white' : g.min ? 'bg-ink text-paper' : 'text-muted'}`}>{g.max > 1 ? `${n}/${g.max}` : g.min ? (n ? 'Pronto' : 'Obrigatório') : 'Opcional'}</span></legend>
              <ul className="divide-y divide-line">{g.options.map((o) => { const v = picked[o.id] ?? 0; const full = n >= g.max && g.max > 1; const price = o.price_cents > 0 && <span className="shrink-0 text-sm text-muted">+ {brl(o.price_cents)}</span>; return (
                <li key={o.id}>{g.max > 1 && o.max_qty > 1 ? <div className="flex min-h-14 items-center justify-between gap-3 px-1"><span className="min-w-0">{o.name} {price}</span><Stepper small min={0} max={Math.min(o.max_qty, v + g.max - n)} value={v} onChange={(x) => put(g, o.id, x)} label={o.name} /></div>
                  : <label className={`flex min-h-14 cursor-pointer items-center gap-3 px-1 ${full && !v ? 'opacity-50' : ''}`}><input type={g.max === 1 && g.min === 1 ? 'radio' : 'checkbox'} name={`g-${g.id}`} checked={v > 0} disabled={full && !v} onChange={(e) => put(g, o.id, e.target.checked ? 1 : 0)} className="size-5 shrink-0 accent-ink" /><span className="min-w-0 flex-1">{o.name}</span>{price}</label>}</li>) })}</ul></fieldset>) })}
          {p.allow_note && <label className="mt-5 block text-sm"><span className="mb-1.5 block font-bold">Observação</span><textarea value={note} onChange={(e) => setNote(e.target.value)} maxLength={200} rows={2} placeholder="Ex.: sem cebola" className="field" /></label>}
          <div className="sticky bottom-0 -mx-5 -mb-5 mt-5 border-t border-line bg-paper p-4">
            {!p.available ? <p className="text-center font-bold">Este item acabou.</p> : !canOrder ? <p className="text-center font-semibold">A loja não está recebendo pedidos agora.</p>
              : <div className="flex gap-3"><Stepper value={qty} min={1} max={max} onChange={setQty} label="quantidade" /><button type="button" onClick={() => go()} className="btn-primary min-w-0 flex-1">Adicionar · {brl(unit * qty)}</button></div>}
          </div>
        </div>
      )}
    </Modal>
  )
}
