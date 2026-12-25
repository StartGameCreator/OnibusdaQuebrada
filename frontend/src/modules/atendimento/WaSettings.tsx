import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, QrCode } from 'lucide-react'
import { ErrorState, Loading } from '@/components/States'
import { wa, waBlobUrl } from '@/services/wacrm'
import { SalesSettings } from './SalesSettings'
import { CONN_LABEL, box, btnDark, btnLine, inp, inpBase, type WaAgent, type WaMe } from './common'

type Section = 'conexao' | 'atendentes' | 'robo' | 'vendas' | 'faq' | 'rapidas' | 'simulador' | 'auditoria'

export function WaSettings({ me }: { me: WaMe }) {
  const [s, setS] = useState<Section>('conexao')
  const items: [Section, string][] = [['conexao', 'Conexão'], ['atendentes', 'Atendentes'], ['robo', 'Robô e distribuição'], ['vendas', 'Vendas'], ['faq', 'Dúvidas frequentes'],
    ['rapidas', 'Respostas rápidas'], ...(me.connector === 'simulator' ? [['simulador', 'Simulador'] as [Section, string]] : []), ['auditoria', 'Auditoria']]
  return (
    <div className="mx-auto max-w-5xl space-y-3">
      <div className="flex flex-wrap gap-1">{items.map(([k, l]) => <button key={k} type="button" onClick={() => setS(k)} aria-pressed={s === k}
        className={`rounded-full px-3 py-1 text-xs font-semibold ${s === k ? 'bg-emerald-600 text-white' : 'bg-white ring-1 ring-black/10 dark:bg-neutral-900'}`}>{l}</button>)}</div>
      {s === 'conexao' && <Connection />}
      {s === 'atendentes' && <Agents me={me} />}
      {s === 'robo' && <BotSettings />}
      {s === 'vendas' && <SalesSettings />}
      {s === 'faq' && <FaqEditor me={me} />}
      {s === 'rapidas' && <QuickEditor />}
      {s === 'simulador' && <Simulator />}
      {s === 'auditoria' && <Audit />}
    </div>
  )
}

function Connection() {
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['wa-conn'], queryFn: () => wa<{ data: { status: string; detail: string; qr: string | null; me: string | null; connector: string; sender_budget: number } }>('/connection'), refetchInterval: 5000 })
  const [img, setImg] = useState<string | null>(null)
  const qr = r.data?.data.qr
  useEffect(() => {
    let url: string | null = null
    if (qr) void waBlobUrl('/connection/qr.svg').then((u) => { url = u; setImg(u) }).catch(() => setImg(null))
    else setImg(null)
    return () => { if (url) URL.revokeObjectURL(url) }
  }, [qr])
  const act = useMutation({ mutationFn: (a: string) => wa(`/connection/${a}`, { method: 'POST' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['wa-conn'] }) })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const c = r.data!.data
  return (
    <div className="space-y-3">
      <div className={`${box} border-l-4 border-amber-500`}>
        <p className="flex items-center gap-1 font-bold"><AlertTriangle className="h-4 w-4 text-amber-600" /> Conexão não oficial</p>
        <p className="mt-1 text-sm">O WhatsApp Web por QR code não é a API oficial: os termos do WhatsApp não permitem automação e <b>o número pode ser bloqueado</b>.
          Para reduzir o risco, o CRM só responde a quem escreveu primeiro, não tem disparo em massa e limita o ritmo de envio
          (agora: {c.sender_budget} mensagens disponíveis neste minuto). Use um número dedicado ao atendimento.</p>
      </div>
      <div className={box}>
        <p className="text-lg font-black">{CONN_LABEL[c.status] ?? c.status}{c.connector === 'simulator' ? ' (simulador)' : ''}</p>
        {c.me && <p className="text-sm text-neutral-500">Número: {c.me}</p>}
        {c.detail && <p className="mt-1 text-sm">{c.detail}</p>}
        {img && <div className="mt-3 inline-block rounded-lg bg-white p-2"><img src={img} alt="QR code para conectar o WhatsApp" className="h-64 w-64" /></div>}
        {c.status === 'qr' && !img && <p className="mt-2 flex items-center gap-1 text-sm"><QrCode className="h-4 w-4" /> Gerando QR code…</p>}
        {c.status === 'qr' && <ol className="mt-2 list-decimal pl-5 text-sm">
          <li>No celular do atendimento, abra o WhatsApp Business.</li><li>Toque em ⋮ › Aparelhos conectados › Conectar um aparelho.</li><li>Aponte a câmera para o QR code acima.</li></ol>}
        <div className="mt-3 flex flex-wrap gap-2">
          {c.status !== 'connected' && <button type="button" className={btnDark} disabled={act.isPending} onClick={() => act.mutate('start')}>Conectar</button>}
          <button type="button" className={btnLine} disabled={act.isPending} onClick={() => act.mutate('restart')}>Reiniciar conexão</button>
          {c.status === 'connected' && <button type="button" className={`${btnLine} text-red-700`} disabled={act.isPending}
            onClick={() => { if (confirm('Desconectar este aparelho do WhatsApp? Será preciso ler um QR code de novo.')) act.mutate('logout') }}>Desconectar aparelho</button>}
        </div>
        {act.error && <ErrorState error={act.error} />}
      </div>
    </div>
  )
}

function Agents({ me }: { me: WaMe }) {
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['wa-agents'], queryFn: () => wa<{ data: WaAgent[]; meta: { max: number } }>('/agents') })
  const [f, setF] = useState({ email: '', name: '', max_open: 8 })
  const add = useMutation({ mutationFn: () => wa('/agents', { method: 'POST', body: f }), onSuccess: () => { setF({ email: '', name: '', max_open: 8 }); void qc.invalidateQueries({ queryKey: ['wa-agents'] }) } })
  const upd = useMutation({ mutationFn: ([id, b]: [number, object]) => wa(`/agents/${id}`, { method: 'PATCH', body: b }), onSuccess: () => qc.invalidateQueries({ queryKey: ['wa-agents'] }) })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const list = r.data!.data
  const active = list.filter((a) => a.active).length
  return (
    <div className="space-y-3">
      <div className={box}>
        <p className="text-sm">Até <b>{me.max_agents}</b> atendentes ativos no mesmo número ({active} em uso). Cada um entra com a própria conta Google do ecossistema;
          o vínculo acontece no primeiro acesso, pelo e-mail.</p>
        <form className="mt-3 grid gap-2 sm:grid-cols-[1fr_1fr_6rem_auto]" onSubmit={(e) => { e.preventDefault(); add.mutate() }}>
          <input value={f.email} onChange={(e) => setF({ ...f, email: e.target.value })} type="email" required placeholder="E-mail da conta Google" className={inp} aria-label="E-mail" />
          <input value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} required minLength={2} placeholder="Nome que o cliente vê" className={inp} aria-label="Nome" />
          <input value={f.max_open} onChange={(e) => setF({ ...f, max_open: Number(e.target.value) || 1 })} type="number" min={1} max={50} className={inp} aria-label="Conversas simultâneas" title="Conversas simultâneas" />
          <button type="submit" className={btnDark} disabled={active >= me.max_agents || add.isPending}>Adicionar</button>
        </form>
        {add.error && <ErrorState error={add.error} />}
      </div>
      <ul className="grid gap-2 sm:grid-cols-2">
        {list.map((a) => (
          <li key={a.id} className={`${box} ${a.active ? '' : 'opacity-60'}`}>
            <p className="font-bold">{a.name} {a.online && <span className="ml-1 rounded-full bg-emerald-100 px-2 text-xs text-emerald-800">online</span>}</p>
            <p className="text-xs text-neutral-500">{a.email} · {a.linked ? 'conta vinculada' : 'aguardando o primeiro acesso'}</p>
            <p className="mt-1 text-sm">{a.open} conversa(s) em andamento · até {a.max_open} ao mesmo tempo</p>
            <div className="mt-2 flex gap-2">
              <button type="button" className={btnLine} onClick={() => upd.mutate([a.id, { active: !a.active }])}>{a.active ? 'Desativar' : 'Reativar'}</button>
              <select value={a.max_open} onChange={(e) => upd.mutate([a.id, { max_open: Number(e.target.value) }])} className={`${inpBase} w-auto py-1 text-xs`} aria-label="Conversas simultâneas">
                {[2, 4, 6, 8, 10, 15, 20].map((n) => <option key={n} value={n}>{n} simultâneas</option>)}</select>
            </div>
          </li>
        ))}
      </ul>
      {upd.error && <ErrorState error={upd.error} />}
    </div>
  )
}

const DAYS: [string, string][] = [['mon', 'Segunda'], ['tue', 'Terça'], ['wed', 'Quarta'], ['thu', 'Quinta'], ['fri', 'Sexta'], ['sat', 'Sábado'], ['sun', 'Domingo']]
type Hours = Record<string, [string, string] | null>
interface BotCfg { enabled: boolean; ai_enabled: boolean; company_name: string; welcome: string; handoff_message: string; offhours_message: string; hours: Hours; max_misses: number; marceneiros_url: string }
interface DistCfg { auto_assign: boolean; sign_messages: boolean; bot_idle_close_minutes: number; closing_message: string; survey_enabled: boolean }

function BotSettings() {
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['wa-settings'], queryFn: () => wa<{ data: { bot: BotCfg; distribution: DistCfg; ai_available: boolean } }>('/settings') })
  const [bot, setBot] = useState<BotCfg | null>(null)
  const [dist, setDist] = useState<DistCfg | null>(null)
  useEffect(() => { if (r.data) { setBot(r.data.data.bot); setDist(r.data.data.distribution) } }, [r.data])
  const save = useMutation({ mutationFn: () => wa('/settings', { method: 'PUT', body: { bot, distribution: dist } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['wa-settings'] }) })
  if (r.isLoading || !bot || !dist) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const set = (k: keyof BotCfg, v: unknown) => setBot({ ...bot, [k]: v })
  return (
    <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); save.mutate() }}>
      <div className={`${box} grid gap-3 sm:grid-cols-2`}>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={bot.enabled} onChange={(e) => set('enabled', e.target.checked)} /> Robô responde primeiro</label>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={bot.ai_enabled && r.data!.data.ai_available} disabled={!r.data!.data.ai_available} onChange={(e) => set('ai_enabled', e.target.checked)} />
          IA para entender frases livres {r.data!.data.ai_available ? '' : '(sem GEMINI_API_KEY no servidor)'}</label>
        <p className="text-xs text-neutral-500 sm:col-span-2">A IA só classifica o pedido do cliente. As respostas saem dos dados do Ônibus, do Marceneiros, do Jornal e das dúvidas frequentes; quando não há dado, o robô passa para uma pessoa.</p>
        <label className="text-xs font-semibold">Nome que aparece na saudação<input value={bot.company_name} onChange={(e) => set('company_name', e.target.value)} className={inp} maxLength={60} /></label>
        <label className="text-xs font-semibold">Site do Marceneiros (orçamento)<input value={bot.marceneiros_url} onChange={(e) => set('marceneiros_url', e.target.value)} className={inp} /></label>
        <label className="text-xs font-semibold sm:col-span-2">Saudação (use {'{nome}'} e {'{empresa}'}; o menu é acrescentado)<textarea value={bot.welcome} onChange={(e) => set('welcome', e.target.value)} rows={2} className={inp} /></label>
        <label className="text-xs font-semibold">Ao passar para atendente<textarea value={bot.handoff_message} onChange={(e) => set('handoff_message', e.target.value)} rows={2} className={inp} /></label>
        <label className="text-xs font-semibold">Fora do horário (use {'{horario}'})<textarea value={bot.offhours_message} onChange={(e) => set('offhours_message', e.target.value)} rows={2} className={inp} /></label>
        <label className="text-xs font-semibold">Tentativas sem entender antes de chamar pessoa
          <select value={bot.max_misses} onChange={(e) => set('max_misses', Number(e.target.value))} className={inp}>{[1, 2, 3, 4].map((n) => <option key={n}>{n}</option>)}</select></label>
      </div>
      <div className={box}>
        <h2 className="font-bold">Horário do atendimento humano</h2>
        <div className="mt-2 grid gap-2 sm:grid-cols-2">
          {DAYS.map(([k, l]) => {
            const h = bot.hours[k]
            return (
              <div key={k} className="flex items-center gap-2 text-sm">
                <label className="flex w-28 items-center gap-1"><input type="checkbox" checked={!!h} onChange={(e) => set('hours', { ...bot.hours, [k]: e.target.checked ? ['08:00', '18:00'] : null })} />{l}</label>
                {h ? <><input type="time" value={h[0]} onChange={(e) => set('hours', { ...bot.hours, [k]: [e.target.value, h[1]] })} className={`${inpBase} w-28`} aria-label={`${l} abre`} />
                  <input type="time" value={h[1]} onChange={(e) => set('hours', { ...bot.hours, [k]: [h[0], e.target.value] })} className={`${inpBase} w-28`} aria-label={`${l} fecha`} /></> : <span className="text-neutral-500">fechado</span>}
              </div>
            )
          })}
        </div>
      </div>
      <div className={`${box} grid gap-3 sm:grid-cols-2`}>
        <h2 className="font-bold sm:col-span-2">Distribuição</h2>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={dist.auto_assign} onChange={(e) => setDist({ ...dist, auto_assign: e.target.checked })} /> Distribuir a fila entre atendentes online (quem tem menos conversas primeiro)</label>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={dist.sign_messages} onChange={(e) => setDist({ ...dist, sign_messages: e.target.checked })} /> Assinar mensagens com o nome do atendente</label>
        <label className="text-xs font-semibold">Encerrar conversa parada com o robô após (minutos)
          <input type="number" min={10} max={10080} value={dist.bot_idle_close_minutes} onChange={(e) => setDist({ ...dist, bot_idle_close_minutes: Number(e.target.value) })} className={inp} /></label>
        <label className="text-xs font-semibold">Mensagem ao encerrar (vazio = não envia)<textarea value={dist.closing_message} onChange={(e) => setDist({ ...dist, closing_message: e.target.value })} rows={2} className={inp} /></label>
        <label className="flex items-start gap-2 text-sm sm:col-span-2"><input type="checkbox" className="mt-1" checked={dist.survey_enabled} onChange={(e) => setDist({ ...dist, survey_enabled: e.target.checked })} />
          <span>Pedir uma nota de 1 a 5 ao encerrar<span className="block text-xs text-neutral-500">Vai só para quem foi atendido por uma pessoa, no máximo uma vez por semana. Nota 1 ou 2 vira tarefa para quem atendeu.</span></span></label>
      </div>
      {save.error && <ErrorState error={save.error} />}
      <button type="submit" className={btnDark} disabled={save.isPending}>{save.isSuccess ? 'Salvo ✓' : 'Salvar configurações'}</button>
    </form>
  )
}

interface FaqRow { id: number; question: string; answer: string; keywords: string; topic: string; active: boolean; position: number }
const EMPTY = { question: '', answer: '', keywords: '', topic: 'geral', active: true, position: 0 }

function FaqEditor({ me }: { me: WaMe }) {
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['wa-faq'], queryFn: () => wa<{ data: FaqRow[] }>('/faq') })
  const [edit, setEdit] = useState<(typeof EMPTY & { id?: number }) | null>(null)
  const save = useMutation({ mutationFn: () => edit!.id ? wa(`/faq/${edit!.id}`, { method: 'PUT', body: edit }) : wa('/faq', { method: 'POST', body: edit }),
    onSuccess: () => { setEdit(null); void qc.invalidateQueries({ queryKey: ['wa-faq'] }) } })
  const del = useMutation({ mutationFn: (id: number) => wa(`/faq/${id}`, { method: 'DELETE' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['wa-faq'] }) })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  return (
    <div className="space-y-3">
      <div className={box}>
        <p className="text-sm">O robô responde com o texto cadastrado aqui quando a mensagem do cliente tem as palavras-chave (ou quando a IA reconhece a pergunta). Ele nunca inventa respostas.</p>
        <button type="button" className={`${btnDark} mt-2`} onClick={() => setEdit({ ...EMPTY })}>Nova pergunta</button>
      </div>
      {edit && (
        <form className={`${box} grid gap-2`} onSubmit={(e) => { e.preventDefault(); save.mutate() }}>
          <input value={edit.question} onChange={(e) => setEdit({ ...edit, question: e.target.value })} required minLength={3} maxLength={200} placeholder="Pergunta (ex.: Onde fica a loja?)" className={inp} aria-label="Pergunta" />
          <textarea value={edit.answer} onChange={(e) => setEdit({ ...edit, answer: e.target.value })} required rows={3} maxLength={3000} placeholder="Resposta enviada ao cliente" className={inp} aria-label="Resposta" />
          <input value={edit.keywords} onChange={(e) => setEdit({ ...edit, keywords: e.target.value })} maxLength={400} placeholder="Palavras-chave separadas por vírgula (ex.: endereço, onde fica, localização)" className={inp} aria-label="Palavras-chave" />
          <div className="flex flex-wrap gap-2">
            <select value={edit.topic} onChange={(e) => setEdit({ ...edit, topic: e.target.value })} className={`${inpBase} w-auto`} aria-label="Assunto">{Object.entries(me.topics).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>
            <label className="flex items-center gap-1 text-sm"><input type="checkbox" checked={edit.active} onChange={(e) => setEdit({ ...edit, active: e.target.checked })} /> Ativa</label>
            <button type="submit" className={btnDark} disabled={save.isPending}>Salvar</button>
            <button type="button" className={btnLine} onClick={() => setEdit(null)}>Cancelar</button>
          </div>
          {save.error && <ErrorState error={save.error} />}
        </form>
      )}
      <ul className="space-y-2">
        {r.data!.data.map((f) => (
          <li key={f.id} className={`${box} ${f.active ? '' : 'opacity-60'}`}>
            <p className="font-semibold">{f.question} <span className="text-xs font-normal text-neutral-500">· {me.topics[f.topic] ?? f.topic}</span></p>
            <p className="whitespace-pre-wrap text-sm">{f.answer}</p>
            <p className="text-xs text-neutral-500">Palavras-chave: {f.keywords || '—'}</p>
            <div className="mt-1 flex gap-2"><button type="button" className={btnLine} onClick={() => setEdit({ ...f })}>Editar</button>
              <button type="button" className={`${btnLine} text-red-700`} onClick={() => { if (confirm('Excluir esta pergunta?')) del.mutate(f.id) }}>Excluir</button></div>
          </li>
        ))}
        {!r.data!.data.length && <li className="text-sm text-neutral-500">Nenhuma pergunta cadastrada.</li>}
      </ul>
    </div>
  )
}

function QuickEditor() {
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['wa-quick'], queryFn: () => wa<{ data: { id: number; shortcut: string; body: string }[] }>('/quick-replies') })
  const [f, setF] = useState({ shortcut: '', body: '' })
  const add = useMutation({ mutationFn: () => wa('/quick-replies', { method: 'POST', body: f }), onSuccess: () => { setF({ shortcut: '', body: '' }); void qc.invalidateQueries({ queryKey: ['wa-quick'] }) } })
  const del = useMutation({ mutationFn: (id: number) => wa(`/quick-replies/${id}`, { method: 'DELETE' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['wa-quick'] }) })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  return (
    <div className="space-y-3">
      <form className={`${box} grid gap-2 sm:grid-cols-[10rem_1fr_auto]`} onSubmit={(e) => { e.preventDefault(); add.mutate() }}>
        <input value={f.shortcut} onChange={(e) => setF({ ...f, shortcut: e.target.value.toLowerCase().replace(/[^a-z0-9_-]/g, '') })} required placeholder="atalho (ex.: pix)" className={inp} aria-label="Atalho" />
        <input value={f.body} onChange={(e) => setF({ ...f, body: e.target.value })} required maxLength={2000} placeholder="Texto da resposta" className={inp} aria-label="Texto" />
        <button type="submit" className={btnDark} disabled={add.isPending}>Adicionar</button>
        {add.error && <div className="sm:col-span-3"><ErrorState error={add.error} /></div>}
      </form>
      <p className="text-xs text-neutral-500">Na conversa, digite / e o atalho para usar.</p>
      <ul className="space-y-1">{r.data!.data.map((q) => <li key={q.id} className={`${box} flex items-start gap-2 p-2 text-sm`}><b>/{q.shortcut}</b><span className="flex-1 whitespace-pre-wrap">{q.body}</span>
        <button type="button" className="text-xs text-red-700 underline" onClick={() => del.mutate(q.id)}>Excluir</button></li>)}</ul>
    </div>
  )
}

function Simulator() {
  const [f, setF] = useState({ phone: '5561998887777', text: 'oi', name: 'Cliente teste' })
  const run = useMutation({ mutationFn: () => wa<{ data: { sent: { to: string; text: string }[] } }>('/simulator/incoming', { method: 'POST', body: f }) })
  return (
    <div className="space-y-3">
      <div className={`${box} border-l-4 border-sky-500 text-sm`}>Simulador: nada vai para o WhatsApp. Serve para testar o robô, a fila e a distribuição antes de ligar o número real (WACRM_CONNECTOR=whatsapp_web).</div>
      <form className={`${box} grid gap-2 sm:grid-cols-[10rem_10rem_1fr_auto]`} onSubmit={(e) => { e.preventDefault(); run.mutate() }}>
        <input value={f.phone} onChange={(e) => setF({ ...f, phone: e.target.value.replace(/\D/g, '') })} className={inp} aria-label="Telefone com DDI" />
        <input value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className={inp} aria-label="Nome" />
        <input value={f.text} onChange={(e) => setF({ ...f, text: e.target.value })} required className={inp} aria-label="Mensagem do cliente" />
        <button type="submit" className={btnDark} disabled={run.isPending}>Simular mensagem</button>
      </form>
      {run.error && <ErrorState error={run.error} />}
      {run.data && <ul className="space-y-1">{run.data.data.sent.map((s, i) => <li key={i} className={`${box} whitespace-pre-wrap p-2 text-sm`}><span className="text-xs text-neutral-500">para {s.to}</span><br />{s.text}</li>)}</ul>}
    </div>
  )
}

function Audit() {
  const r = useQuery({ queryKey: ['wa-audit'], queryFn: () => wa<{ data: { id: number; user_id: number | null; action: string; target: string; at: string }[] }>('/audit') })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  return (
    <div className={`${box} overflow-x-auto`}>
      <table className="w-full text-sm [&_td]:px-2 [&_td]:py-1"><thead><tr className="text-left text-xs text-neutral-500"><th className="px-2">Quando</th><th>Ação</th><th>Alvo</th><th>Usuário</th></tr></thead>
        <tbody>{r.data!.data.map((a) => <tr key={a.id} className="border-t border-black/5"><td className="whitespace-nowrap">{new Date(a.at).toLocaleString('pt-BR')}</td><td className="font-mono text-xs">{a.action}</td><td>{a.target}</td><td>{a.user_id ?? 'sistema'}</td></tr>)}</tbody></table>
    </div>
  )
}
