import { useEffect, useRef, useState, type ReactNode } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { useMutation, useQuery } from '@tanstack/react-query'
import { CheckCircle2, Download, Loader2, LogIn, ShieldCheck, UserCheck } from 'lucide-react'
import { API_URL, api, googleLoginUrl } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { day, useCatalog } from '@/lib'
import { Empty, Img, SectionTitle } from '@/components/Cards'
import type { Photo } from '@/types'

const field = 'min-h-11 w-full rounded-xl border border-white/15 bg-neutral-900 px-3 text-white placeholder:text-neutral-500'

function Page({ title, children }: { title: string; children: ReactNode }) {
  useEffect(() => { document.title = `${title} | Eventos da Quebrada` }, [title])
  return <div className="mx-auto max-w-3xl px-4 py-10"><h1 className="text-4xl font-black tracking-tight text-white">{title}</h1><div className="mt-8 space-y-6">{children}</div></div>
}
const Box = ({ children }: { children: ReactNode }) => <section className="rounded-3xl bg-neutral-900 p-6 text-neutral-300 ring-1 ring-white/10">{children}</section>

/** /minhas-fotos — fotos em que a pessoa se marcou com "Me achei!". Só ela vê. */
export function MyPhotosPage() {
  const token = useAuthStore((s) => s.token)
  const q = useQuery({ queryKey: ['ev-my-photos'], queryFn: () => api<{ data: Photo[] }>('/eventos/minhas-fotos'), enabled: !!token })
  useEffect(() => { document.title = 'Minhas fotos | Eventos da Quebrada' }, [])
  if (!token) return <Page title="Minhas fotos"><Box><p>Entre para ver as fotos em que você se marcou com <b className="text-brand">Me achei!</b>.</p><Link to="/entrar?volta=/minhas-fotos" className="btn-primary mt-4">Entrar</Link></Box></Page>
  const list = q.data?.data ?? []
  return (
    <div className="mx-auto max-w-7xl px-4 py-8">
      <SectionTitle title="Minhas fotos" />
      <p className="-mt-2 mb-6 text-sm text-neutral-400"><UserCheck size={14} className="mr-1 inline text-brand" />Fotos em que você tocou em “Me achei!”. Só você vê esta lista.</p>
      {q.isLoading ? <Loader2 className="animate-spin text-brand" /> : !list.length ? <Empty>Nenhuma ainda. Abra uma cobertura, amplie a foto em que você aparece e toque em <b className="text-brand">Me achei!</b>.</Empty> : (
        <div className="columns-2 gap-2 sm:columns-3 lg:columns-4">{list.map((p) => (
          <figure key={p.id} className="mb-2 break-inside-avoid overflow-hidden rounded-lg bg-neutral-900">
            <Link to={`/cobertura/${p.coverage?.slug}?foto=${p.id}`}><Img p={p} sizes="(min-width:1024px) 25vw, 50vw" className="w-full" /></Link>
            <figcaption className="flex items-center gap-2 px-2 py-1.5 text-xs text-neutral-400"><span className="min-w-0 flex-1 truncate">{p.coverage?.title} · {day(p.coverage?.happened_on ?? null)}</span><a href={`${API_URL}/eventos/fotos/${p.id}/baixar`} aria-label="Baixar" className="text-brand"><Download size={15} /></a></figcaption>
          </figure>
        ))}</div>
      )}
    </div>
  )
}

/** /remocao?foto=ID — pedido de remoção (LGPD). A foto sai do ar na hora. */
export function RemovalPage() {
  const cat = useCatalog()
  const [sp] = useSearchParams()
  const photo = Number(sp.get('foto') ?? 0)
  const [f, setF] = useState({ name: '', contact: '', reason: 'me_appears', message: '', consent: false })
  const send = useMutation({ mutationFn: () => api<{ data: { message: string } }>('/eventos/remocao', { method: 'POST', body: { ...f, photo_id: photo } }) })
  return (
    <Page title="Pedir remoção de foto">
      {send.isSuccess ? (
        <Box><p className="flex items-start gap-2 text-lg text-white"><CheckCircle2 className="mt-1 shrink-0 text-brand" /> {send.data.data.message}</p><Link to="/" className="btn-primary mt-5">Voltar ao início</Link></Box>
      ) : !photo ? (
        <Box><p>Abra a cobertura, toque na foto em que você aparece e depois em <b className="text-brand">Remover foto</b>. Assim a gente sabe exatamente qual foto tirar do ar.</p><Link to="/coberturas" className="btn-primary mt-4">Ver coberturas</Link></Box>
      ) : (
        <form onSubmit={(e) => { e.preventDefault(); send.mutate() }} className="space-y-4 rounded-3xl bg-neutral-900 p-6 ring-1 ring-white/10">
          <p className="flex items-start gap-2 rounded-xl bg-brand/15 p-3 text-sm text-neutral-200"><ShieldCheck size={18} className="mt-0.5 shrink-0 text-brand" /> A foto <b>sai do ar assim que você enviar</b>. A equipe confere e apaga de vez (ou fala com você se houver alguma dúvida).</p>
          <label className="block text-sm font-semibold text-neutral-300">Seu nome<input required minLength={2} maxLength={120} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className={`${field} mt-1`} /></label>
          <label className="block text-sm font-semibold text-neutral-300">E-mail ou WhatsApp para contato<input required minLength={6} maxLength={160} value={f.contact} onChange={(e) => setF({ ...f, contact: e.target.value })} className={`${field} mt-1`} /></label>
          <label className="block text-sm font-semibold text-neutral-300">Motivo<select value={f.reason} onChange={(e) => setF({ ...f, reason: e.target.value })} className={`${field} mt-1`}>{cat && Object.entries(cat.removal_reasons).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
          <label className="block text-sm font-semibold text-neutral-300">Quer explicar? (opcional)<textarea rows={3} maxLength={600} value={f.message} onChange={(e) => setF({ ...f, message: e.target.value })} className={`${field} mt-1 py-2`} /></label>
          <label className="flex items-start gap-2 text-sm text-neutral-300"><input type="checkbox" required checked={f.consent} onChange={(e) => setF({ ...f, consent: e.target.checked })} className="mt-1 size-4 accent-[#FFD500]" /> Autorizo o uso do contato só para tratar este pedido.</label>
          {send.error && <p role="alert" className="text-sm text-red-400">{(send.error as Error).message}</p>}
          <button disabled={send.isPending} className="btn-primary w-full">{send.isPending && <Loader2 size={16} className="animate-spin" />} Tirar a foto do ar</button>
        </form>
      )}
    </Page>
  )
}

export function LoginPage() {
  const [params] = useSearchParams()
  const token = useAuthStore((s) => s.token)
  const navigate = useNavigate()
  const back = params.get('volta') ?? '/'
  useEffect(() => { if (token) navigate(back, { replace: true }) }, [token, back, navigate])
  return (
    <div className="mx-auto max-w-md px-4 py-16 text-center">
      <h1 className="text-3xl font-black text-white">Entrar</h1>
      <p className="mt-2 text-neutral-400">Use a mesma conta Google dos outros sites da Daquebrada para curtir, comentar, se marcar nas fotos e publicar coberturas.</p>
      {params.get('erro') && <p role="alert" className="mt-4 rounded-lg bg-red-950 p-3 text-sm text-red-200">Não foi possível entrar com o Google. Tente de novo.</p>}
      <a href={googleLoginUrl()} onClick={() => { try { sessionStorage.setItem('edq-volta', back) } catch { /* */ } }} className="btn-primary mt-6 w-full"><LogIn size={18} /> Entrar com Google</a>
    </div>
  )
}

export function AuthCallbackPage() {
  const [params] = useSearchParams()
  const navigate = useNavigate()
  const setToken = useAuthStore((s) => s.setToken)
  const [error, setError] = useState<string | null>(null)
  const done = useRef(false)
  useEffect(() => {
    const code = params.get('code')
    if (!code || done.current) return
    done.current = true
    window.history.replaceState(null, '', '/auth/retorno')
    api<{ token: string }>('/auth/exchange', { method: 'POST', body: { code, device_name: `Eventos da Quebrada · ${new Date().toLocaleDateString('pt-BR')}` } })
      .then(({ token }) => { setToken(token); let back = '/'; try { back = sessionStorage.getItem('edq-volta') || back; sessionStorage.removeItem('edq-volta') } catch { /* */ } navigate(back.startsWith('/') ? back : '/', { replace: true }) })
      .catch((e: Error) => setError(e.message))
  }, [params, navigate, setToken])
  if (error) return <div className="py-16 text-center"><p className="text-red-400">{error}</p><Link to="/entrar" className="btn-primary mt-4">Tentar novamente</Link></div>
  return <p className="py-16 text-center text-neutral-400">Entrando…</p>
}

export function PrivacyPage() {
  return (
    <Page title="Privacidade e remoção de fotos">
      <Box><ul className="list-disc space-y-2 pl-5">
        <li><b className="text-white">Apareceu numa foto e não quer?</b> Abra a foto e toque em <b className="text-brand">Remover foto</b>. Ela sai do ar na hora; a equipe confere e apaga de vez.</li>
        <li>Fotos com menores de idade, cenas íntimas ou constrangedoras são removidas assim que alguém avisa.</li>
        <li><b className="text-white">Me achei!</b>: quando você se marca numa foto, só você vê a lista das suas fotos. Ninguém mais sabe quem se marcou.</li>
        <li>As fotos são guardadas em WebP <b className="text-white">sem dados de localização</b> (metadados EXIF/GPS são apagados na conversão).</li>
        <li>Ao baixar, a foto vem em alta com a marca d'água da Daquebrada e o crédito continua sendo de quem fotografou.</li>
        <li>Comentários: sem links e com respeito. Denuncie o que for ofensivo.</li>
      </ul></Box>
      <Box><h2 className="mb-2 text-xl font-black text-white">Fotógrafos e produtores</h2><p>As coberturas e eventos dos parceiros passam pela equipe antes de ir ao ar. Publique só fotos que você fez (ou tem autorização) e evite expor pessoas em situações constrangedoras.</p></Box>
    </Page>
  )
}

export function NotFound() {
  return <div className="px-4 py-20 text-center"><h1 className="text-3xl font-black text-white">Página não encontrada</h1><Link to="/" className="btn-primary mt-4">Ir para o início</Link></div>
}
