import { useState, type FormEvent } from 'react'
import { ShieldCheck } from 'lucide-react'
import { messengerApi } from './api'
import type { MyProfile } from './types'

const Toggle = ({ label, hint, checked, onChange, disabled }: { label: string; hint: string; checked: boolean; onChange: (v: boolean) => void; disabled?: boolean }) => (
  <label className={`flex items-start gap-3 rounded-xl border border-neutral-200 p-3 ${disabled ? 'opacity-60' : 'cursor-pointer hover:bg-neutral-50'}`}>
    <input type="checkbox" className="mt-1 size-4 accent-neutral-900" checked={checked} disabled={disabled} onChange={(e) => onChange(e.target.checked)} />
    <span><span className="block text-sm font-semibold">{label}</span><span className="block text-xs text-neutral-500">{hint}</span></span>
  </label>
)

/** Ativação (primeira vez) e configurações do perfil no Messenger. */
export function Setup({ current, minAge, defaultName, onDone }: { current: MyProfile | null; minAge: number; defaultName: string; onDone: (p: MyProfile) => void }) {
  const [age, setAge] = useState<'adult' | 'teen' | 'under' | ''>(current?.age_band ?? '')
  const [f, setF] = useState({
    display_name: current?.name ?? defaultName, headline: current?.headline ?? '', city: current?.city ?? '', status_text: current?.status_text ?? '',
    show_photo: current?.show_photo ?? true, discoverable: current?.discoverable ?? true,
    show_online: current?.show_online ?? false, show_app: current?.show_app ?? false, show_listening: current?.show_listening ?? false,
  })
  const [terms, setTerms] = useState(!!current)
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const teen = age === 'teen'
  const set = <K extends keyof typeof f>(k: K, v: (typeof f)[K]) => setF((s) => ({ ...s, [k]: v }))

  const submit = async (e: FormEvent) => {
    e.preventDefault()
    setError(null)
    if (age === 'under') return setError(`O Messenger é para quem tem ${minAge} anos ou mais.`)
    setBusy(true)
    try {
      const r = await messengerApi.setup({ ...f, age: age || undefined, accept_terms: terms, discoverable: teen ? false : f.discoverable })
      onDone(r.data)
    } catch (err) {
      setError((err as Error).message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <form onSubmit={submit} className="space-y-4 p-4 text-sm">
      {!current && (
        <div className="rounded-xl bg-neutral-900 p-3 text-white">
          <p className="font-bold">Messenger da Daquebrada</p>
          <p className="mt-1 text-xs text-neutral-300">Converse com suas conexões no app do Ônibus, na Rádio e no portal de Notícias. Só conversa quem aceitou o convite um do outro.</p>
        </div>
      )}
      <fieldset>
        <legend className="mb-1 font-semibold">Sua idade</legend>
        <div className="grid grid-cols-3 gap-2">
          {([['adult', '18 ou mais'], ['teen', `${minAge} ou 17`], ['under', `Menos de ${minAge}`]] as const).map(([v, l]) => (
            <label key={v} className={`cursor-pointer rounded-xl border px-2 py-2 text-center text-xs font-semibold ${age === v ? 'border-neutral-900 bg-neutral-900 text-white' : 'border-neutral-200'}`}>
              <input type="radio" name="age" value={v} className="sr-only" checked={age === v} onChange={() => setAge(v)} />{l}
            </label>
          ))}
        </div>
        {teen && <p className="mt-2 flex gap-2 rounded-lg bg-amber-50 p-2 text-xs text-amber-900"><ShieldCheck size={16} className="shrink-0" /> Para sua segurança: você não aparece na busca, adultos não podem te convidar (você pode convidar quem conhece) e links, telefones e outros contatos ficam bloqueados nas suas conversas.</p>}
      </fieldset>
      <label className="block"><span className="mb-1 block font-semibold">Nome no Messenger</span><input className="w-full rounded-lg border border-neutral-300 px-3 py-2" required minLength={2} maxLength={60} value={f.display_name} onChange={(e) => set('display_name', e.target.value)} /></label>
      <label className="block"><span className="mb-1 block font-semibold">Título <span className="font-normal text-neutral-500">(opcional)</span></span><input className="w-full rounded-lg border border-neutral-300 px-3 py-2" maxLength={120} placeholder="Ex.: Motorista na Viação X · Ouvinte da rádio" value={f.headline} onChange={(e) => set('headline', e.target.value)} /></label>
      <div className="grid grid-cols-2 gap-2">
        <label className="block"><span className="mb-1 block font-semibold">Cidade</span><input className="w-full rounded-lg border border-neutral-300 px-3 py-2" maxLength={60} value={f.city} onChange={(e) => set('city', e.target.value)} /></label>
        <label className="block"><span className="mb-1 block font-semibold">Recado</span><input className="w-full rounded-lg border border-neutral-300 px-3 py-2" maxLength={80} placeholder="Seu status" value={f.status_text} onChange={(e) => set('status_text', e.target.value)} /></label>
      </div>
      <fieldset className="space-y-2">
        <legend className="mb-1 font-semibold">Privacidade <span className="font-normal text-neutral-500">(só suas conexões veem)</span></legend>
        <Toggle label="Mostrar minha foto" hint="A foto da sua conta Google. Desligado: aparecem suas iniciais." checked={f.show_photo} onChange={(v) => set('show_photo', v)} />
        <Toggle label="Aparecer na busca" hint={teen ? 'Indisponível para menores de 18.' : 'Outras pessoas podem te encontrar pelo nome e te convidar.'} checked={!teen && f.discoverable} disabled={teen} onChange={(v) => set('discoverable', v)} />
        <Toggle label="Mostrar quando estou online" hint="A bolinha verde ao lado do seu nome." checked={f.show_online} onChange={(v) => set('show_online', v)} />
        <Toggle label="Mostrar de onde estou conectado" hint="Ex.: “Online no site da Rádio da Quebrada”." checked={f.show_app} onChange={(v) => set('show_app', v)} />
        <Toggle label="Mostrar o que estou ouvindo na rádio" hint="A linha “♫ Ouvindo: artista — música”, como no antigo MSN." checked={f.show_listening} onChange={(v) => set('show_listening', v)} />
      </fieldset>
      {!current && (
        <label className="flex items-start gap-2 text-xs">
          <input type="checkbox" className="mt-0.5 size-4 accent-neutral-900" checked={terms} onChange={(e) => setTerms(e.target.checked)} />
          <span>Li e aceito as regras: respeito, nada de golpe, assédio ou conteúdo sexual; denúncias são analisadas pela moderação, que vê só o trecho denunciado; contas podem ser suspensas.</span>
        </label>
      )}
      {error && <p role="alert" className="rounded-lg bg-red-50 p-2 text-xs text-red-800">{error}</p>}
      <button className="w-full rounded-xl bg-neutral-900 py-2.5 font-bold text-white disabled:opacity-50" disabled={busy || !age || (!current && !terms)}>{current ? 'Salvar' : 'Ativar Messenger'}</button>
    </form>
  )
}
