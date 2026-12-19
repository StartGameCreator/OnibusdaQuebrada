import { useState, type FormEvent } from 'react'
import { Link } from 'react-router'
import { useMutation } from '@tanstack/react-query'
import { api, ApiError, googleLoginUrl } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { useStates, useTowns } from '@/hooks/useMunicipalities'

/** "Envie sua pauta": só a redação vê. Exige login para evitar spam. */
export function TipPage() {
  const token = useAuthStore((s) => s.token)
  const [uf, setUf] = useState('')
  const states = useStates().data?.data ?? []
  const towns = useTowns(uf || null)
  const [f, setF] = useState({ title: '', body: '', location: '', municipality_id: '', contact_allowed: false })
  const send = useMutation({
    mutationFn: () => api<{ message: string }>('/news/tips', { method: 'POST', body: { ...f, portal: 'politica', location: f.location || null, municipality_id: f.municipality_id ? Number(f.municipality_id) : null } }),
    onSuccess: () => setF({ title: '', body: '', location: '', municipality_id: '', contact_allowed: false }),
  })

  return (
    <div className="mx-auto max-w-2xl space-y-4">
      <h1 className="text-3xl font-extrabold">Envie sua pauta</h1>
      <p className="text-neutral-600 dark:text-neutral-300">Votação estranha na câmara, obra parada, promessa não cumprida, gasto público esquisito? Conte para a redação. Toda pauta é apurada com documentos e as pessoas citadas são ouvidas antes de qualquer publicação; seu nome não aparece sem autorização.</p>
      {!token ? (
        <div className="rounded-2xl bg-mist p-4 dark:bg-neutral-900">
          <p>Para enviar, entre com sua conta Google (a mesma dos outros sites da Daquebrada).</p>
          <a href={googleLoginUrl()} className="btn-primary mt-3">Entrar com Google</a>
        </div>
      ) : send.isSuccess ? (
        <div role="status" className="rounded-2xl bg-live/15 p-4">
          <p className="font-bold">{send.data.message}</p>
          <button className="btn-ghost mt-2" onClick={() => send.reset()}>Enviar outra pauta</button>
        </div>
      ) : (
        <form onSubmit={(e: FormEvent) => { e.preventDefault(); send.mutate() }} className="space-y-3">
          <label className="label">O que aconteceu?<input className="field" required minLength={8} maxLength={160} placeholder="Ex.: Obra da escola parada há um ano na minha cidade" value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} /></label>
          <label className="label">Conte com detalhes<textarea className="field min-h-40 py-2" required minLength={30} maxLength={5000} placeholder="Quando, onde, quem foi afetado e como você ficou sabendo." value={f.body} onChange={(e) => setF({ ...f, body: e.target.value })} /></label>
          <div className="grid gap-3 sm:grid-cols-2">
            <label className="label">Estado<select className="field" value={uf} onChange={(e) => { setUf(e.target.value); setF({ ...f, municipality_id: '' }) }}>
              <option value="">Selecione</option>{states.map((s) => <option key={s.uf} value={s.uf}>{s.name}</option>)}
            </select></label>
            <label className="label">Cidade<select className="field" value={f.municipality_id} disabled={!uf} onChange={(e) => setF({ ...f, municipality_id: e.target.value })}>
              <option value="">{uf ? 'Selecione' : 'Escolha o estado'}</option>{towns.data?.data.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
            </select></label>
            <label className="label sm:col-span-2">Órgão ou local (câmara, secretaria, obra…)<input className="field" maxLength={160} value={f.location} onChange={(e) => setF({ ...f, location: e.target.value })} /></label>
          </div>
          <label className="flex items-start gap-2 text-sm"><input type="checkbox" className="mt-1" checked={f.contact_allowed} onChange={(e) => setF({ ...f, contact_allowed: e.target.checked })} /> A redação pode me procurar pelo e-mail da minha conta para apurar a história.</label>
          <p className="text-xs text-neutral-500">Não envie dados pessoais de outras pessoas (documentos, telefones, endereços). Se tiver documentos públicos (diário oficial, portal da transparência), cite onde encontrar.</p>
          {send.error && <p role="alert" className="text-sm text-alert">{(send.error as ApiError).message}</p>}
          <button className="btn-primary w-full" disabled={send.isPending}>Enviar para a redação</button>
        </form>
      )}
      <p className="text-sm"><Link to="/expediente" className="underline">Como a redação trabalha</Link></p>
    </div>
  )
}
