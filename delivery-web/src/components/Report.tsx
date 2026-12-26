import { useState } from 'react'
import { useMutation } from '@tanstack/react-query'
import { api, googleLoginUrl } from '@/services/api'
import { useCatalog } from '@/services/catalog'
import { useMe } from '@/services/session'
import { ErrorNote, Field, Modal } from './Ui'

/** Denunciar loja, produto ou avaliação. */
export function ReportButton({ slug, target, id, label = 'Denunciar' }: { slug: string; target: 'store' | 'product' | 'review'; id: number; label?: string }) {
  const { logged } = useMe()
  const cat = useCatalog()
  const [open, setOpen] = useState(false)
  const [reason, setReason] = useState('')
  const [note, setNote] = useState('')
  const send = useMutation({ mutationFn: () => api(`/delivery/lojas/${slug}/denuncias`, { method: 'POST', body: { target, target_id: id, reason, note: note || null } }) })
  return <>
    <button type="button" onClick={() => setOpen(true)} className="min-h-10 text-sm text-muted underline">{label}</button>
    <Modal open={open} onClose={() => setOpen(false)} title="Denunciar">
      {!logged ? <div className="space-y-4"><p>Entre com a sua conta Google para denunciar. A loja não sabe quem foi.</p><a href={googleLoginUrl()} className="btn-dark">Entrar com Google</a></div>
        : send.isSuccess ? <p role="status">Recebemos. A equipe vai conferir.</p>
          : <form onSubmit={(e) => { e.preventDefault(); send.mutate() }} className="space-y-4"><Field label="O que aconteceu?"><select required value={reason} onChange={(e) => setReason(e.target.value)} className="field"><option value="">Escolha</option>{Object.entries(cat?.report_reasons ?? {}).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field><Field label="Detalhes (opcional)"><textarea value={note} onChange={(e) => setNote(e.target.value)} maxLength={400} rows={3} className="field" /></Field>{send.error && <ErrorNote error={send.error} />}<button disabled={send.isPending} className="btn-dark w-full">Enviar denúncia</button></form>}
    </Modal>
  </>
}
