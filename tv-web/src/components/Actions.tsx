import { useState } from 'react'
import { Check, Flag, Plus, Share2 } from 'lucide-react'
import { useMyTv, useMyTvActions } from '@/services/myTv'
import { ReportDialog } from './ReportDialog'
import { Modal } from './Ui'

export function SaveButton({ slug }: { slug: string }) {
  const on = useMyTv().list.some((p) => p.slug === slug)
  const { save } = useMyTvActions()
  return <button type="button" aria-pressed={on} disabled={save.isPending} onClick={() => save.mutate({ slug, on: !on })} className="btn-soft">{on ? <Check size={20} /> : <Plus size={20} />} {on ? 'Na minha lista' : 'Minha lista'}</button>
}

export function ShareButton({ title, path }: { title: string; path: string }) {
  const [open, setOpen] = useState(false)
  const [copied, setCopied] = useState(false)
  const url = `${window.location.origin}${path}`
  const share = () => {
    // No celular, a folha de compartilhar do aparelho; no resto, as opções na tela
    if (navigator.share && matchMedia('(pointer: coarse)').matches) void navigator.share({ title, url }).catch((e: Error) => { if (e.name !== 'AbortError') setOpen(true) })
    else setOpen(true)
  }
  const copy = () => void navigator.clipboard.writeText(url).then(() => setCopied(true), () => {})
  const text = encodeURIComponent(`${title} ${url}`), u = encodeURIComponent(url)
  return (
    <>
      <button type="button" onClick={share} className="btn-soft"><Share2 size={20} /> Compartilhar</button>
      {open && (
        <Modal title="Compartilhar" onClose={() => { setOpen(false); setCopied(false) }}>
          <input readOnly value={url} aria-label="Endereço do programa" onFocus={(e) => e.target.select()} className="field" />
          <button type="button" onClick={copy} className="btn-primary mt-3 w-full" aria-live="polite">{copied ? 'Link copiado' : 'Copiar link'}</button>
          <div className="mt-3 grid grid-cols-2 gap-3">
            <a className="btn-soft" target="_blank" rel="noopener noreferrer" href={`https://wa.me/?text=${text}`}>WhatsApp</a>
            <a className="btn-soft" target="_blank" rel="noopener noreferrer" href={`https://www.facebook.com/sharer/sharer.php?u=${u}`}>Facebook</a>
          </div>
        </Modal>
      )}
    </>
  )
}

export function ReportButton(p: { target: { program: string; episode?: number } | { stream: number }; title: string }) {
  const [open, setOpen] = useState(false)
  return <><button type="button" onClick={() => setOpen(true)} className="btn btn-sm -ml-4 text-muted hover:text-paper"><Flag size={16} /> Denunciar ou pedir remoção</button>{open && <ReportDialog {...p} onClose={() => setOpen(false)} />}</>
}
