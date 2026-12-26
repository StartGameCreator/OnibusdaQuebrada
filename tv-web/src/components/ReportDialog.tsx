import { useState, type FormEvent } from 'react'
import { useMutation } from '@tanstack/react-query'
import { api } from '@/services/api'
import { useCatalog } from '@/services/queries'
import { Modal } from './Ui'

type Target = { program: string; episode?: number } | { stream: number }

/** Denúncia de conteúdo ou pedido de remoção de quem tem direito sobre ele. */
export function ReportDialog({ target, title, onClose }: { target: Target; title: string; onClose: () => void }) {
  const reasons = useCatalog()?.report_reasons ?? {}
  const [kind, setKind] = useState<'report' | 'removal'>('report')
  const [reason, setReason] = useState('')
  const [note, setNote] = useState('')
  const [contact, setContact] = useState('')
  const send = useMutation({ mutationFn: () => api('/tv/denuncias', { method: 'POST', body: { ...target, kind, reason, note: note || null, contact: contact || null }, auth: false }) })
  const submit = (e: FormEvent) => { e.preventDefault(); send.mutate() }
  if (send.isSuccess) return <Modal onClose={onClose} title="Recebemos o seu aviso"><p className="text-muted">{kind === 'removal' ? 'A equipe vai analisar o pedido e responder pelo contato informado.' : 'A equipe vai analisar este conteúdo. Obrigado por avisar.'}</p><button type="button" onClick={onClose} className="btn-primary mt-5 w-full">Fechar</button></Modal>
  return (
    <Modal onClose={onClose} title="Denunciar ou pedir remoção">
      <form onSubmit={submit} className="space-y-4">
        <p className="text-sm text-muted">Sobre: <b className="text-paper">{title}</b></p>
        <fieldset className="grid grid-cols-2 gap-2"><legend className="sr-only">O que você quer fazer</legend>{([['report', 'Denunciar'], ['removal', 'Pedir remoção']] as const).map(([k, l]) => <label key={k} className={`flex min-h-12 cursor-pointer items-center justify-center rounded-lg px-3 text-center font-semibold has-focus-visible:outline-3 has-focus-visible:outline-brand ${kind === k ? 'bg-paper text-ink' : 'bg-panel-2'}`}><input type="radio" name="kind" className="sr-only" checked={kind === k} onChange={() => setKind(k)} />{l}</label>)}</fieldset>
        {kind === 'removal' && <p className="text-sm text-muted">Use se o vídeo é seu, se tem a sua imagem ou voz, ou se você representa quem tem o direito.</p>}
        <label className="block"><span className="mb-1.5 block font-semibold">Motivo</span><select required value={reason} onChange={(e) => setReason(e.target.value)} className="field"><option value="">Escolha</option>{Object.entries(reasons).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></label>
        <label className="block"><span className="mb-1.5 block font-semibold">{kind === 'removal' ? 'Qual é o seu direito sobre o conteúdo' : 'Conte mais (opcional)'}</span><textarea required={kind === 'removal'} value={note} onChange={(e) => setNote(e.target.value)} maxLength={1500} rows={4} className="field" /></label>
        <label className="block"><span className="mb-1.5 block font-semibold">E-mail ou telefone para resposta{kind === 'report' ? ' (opcional)' : ''}</span><input required={kind === 'removal'} value={contact} onChange={(e) => setContact(e.target.value)} maxLength={190} className="field" /><span className="mt-1 block text-sm text-muted">Fica criptografado e só a equipe que analisa vê.</span></label>
        {send.error && <p role="alert" className="font-semibold text-alert">{send.error.message}</p>}
        <button disabled={send.isPending} className="btn-primary w-full">{send.isPending ? 'Enviando…' : kind === 'removal' ? 'Enviar pedido' : 'Enviar denúncia'}</button>
      </form>
    </Modal>
  )
}
