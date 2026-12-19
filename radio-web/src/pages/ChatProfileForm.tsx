import { useEffect, useState, type FormEvent } from 'react'
import { Link } from 'react-router'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { api, ApiError } from '@/services/api'
import type { ChatMe } from '@/types'

/** Apelido + aceite das regras + declaração de idade mínima. O nome real nunca aparece no chat. */
export function ChatProfileForm({ me, onSaved }: { me: ChatMe; onSaved?: () => void }) {
  const qc = useQueryClient()
  const [nickname, setNickname] = useState(me.profile?.nickname ?? '')
  const [color, setColor] = useState(me.profile?.color ?? me.colors[0])
  const [rules, setRules] = useState(!!me.profile?.rules_accepted)
  const [age, setAge] = useState(!!me.profile?.age_confirmed)
  useEffect(() => { if (me.profile) { setNickname(me.profile.nickname); setColor(me.profile.color) } }, [me.profile])
  const save = useMutation({
    mutationFn: () => api('/radio-web/chat/me', { method: 'PUT', body: { nickname, color, accept_rules: rules, confirm_age: age } }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['chat-me'] }); onSaved?.() },
  })

  return (
    <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="space-y-3 rounded-2xl bg-white/5 p-4">
      <h2 className="font-bold">{me.profile ? 'Seu apelido nas salas' : 'Escolha seu apelido para entrar na resenha'}</h2>
      <input className="field text-ink" required minLength={3} maxLength={24} pattern="[\p{L}\p{N}_.]{3,24}" placeholder="ex.: mc_da_ceilandia" value={nickname} onChange={(e) => setNickname(e.target.value)} aria-label="Apelido" />
      <div className="flex flex-wrap gap-2" role="radiogroup" aria-label="Cor do apelido">
        {me.colors.map((c) => (
          <button type="button" key={c} role="radio" aria-checked={color === c} aria-label={`Cor ${c}`} onClick={() => setColor(c)} className={`size-8 rounded-full ${color === c ? 'ring-2 ring-white ring-offset-2 ring-offset-ink' : ''}`} style={{ background: c }} />
        ))}
      </div>
      <label className="flex items-start gap-2 text-sm"><input type="checkbox" className="mt-1" checked={rules} onChange={(e) => setRules(e.target.checked)} /> Li e aceito as <Link to="/regras" className="text-brand underline">regras das salas</Link>.</label>
      <label className="flex items-start gap-2 text-sm"><input type="checkbox" className="mt-1" checked={age} onChange={(e) => setAge(e.target.checked)} /> Tenho {me.min_age} anos ou mais.</label>
      <p className="text-xs text-neutral-400">Nunca passe telefone, endereço, escola ou redes sociais no chat. Desconfie de quem pede foto, dinheiro ou conversa no privado.</p>
      {save.error && <p role="alert" className="text-sm text-alert">{(save.error as ApiError).message}</p>}
      <button className="btn-primary w-full" disabled={save.isPending}>Salvar</button>
    </form>
  )
}
