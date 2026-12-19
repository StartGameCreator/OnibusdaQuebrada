import { useEffect, useRef, useState, type ReactNode } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { BadgePercent, Banknote, Car, FileCheck2, HandCoins, KeyRound, LogIn, MapPinned, MessageSquare, Phone, Share2, ShieldCheck, Star, Wallet } from 'lucide-react'
import { api, googleLoginUrl } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { Box, Page } from '@/components/Bits'

export function LoginPage() {
  const [params] = useSearchParams()
  const token = useAuthStore((s) => s.token)
  const navigate = useNavigate()
  const back = params.get('volta') ?? '/'
  useEffect(() => { if (token) navigate(back, { replace: true }) }, [token, back, navigate])
  return (
    <div className="mx-auto max-w-md px-4 py-16 text-center">
      <h1 className="text-3xl font-black">Entrar</h1>
      <p className="mt-2 text-neutral-600">Use a mesma conta Google dos outros sites da Daquebrada para pedir corridas ou dirigir.</p>
      {params.get('erro') && <p role="alert" className="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-800">Não foi possível entrar com o Google. Tente de novo.</p>}
      <a href={googleLoginUrl()} onClick={() => { try { if (!sessionStorage.getItem('mdq-volta')) sessionStorage.setItem('mdq-volta', back) } catch { /* */ } }} className="btn-dark mt-6 w-full"><LogIn size={18} /> Entrar com Google</a>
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
    api<{ token: string }>('/auth/exchange', { method: 'POST', body: { code, device_name: `Motorista da Quebrada · ${new Date().toLocaleDateString('pt-BR')}` } })
      .then(({ token }) => { setToken(token); let back = '/'; try { back = sessionStorage.getItem('mdq-volta') || back; sessionStorage.removeItem('mdq-volta') } catch { /* */ } navigate(back.startsWith('/') ? back : '/', { replace: true }) })
      .catch((e: Error) => setError(e.message))
  }, [params, navigate, setToken])
  if (error) return <div className="py-16 text-center"><p className="text-alert">{error}</p><Link to="/entrar" className="btn-primary mt-4">Tentar novamente</Link></div>
  return <p className="py-16 text-center text-neutral-500">Entrando…</p>
}

const Step = ({ icon: I, title, children }: { icon: typeof Car; title: string; children: ReactNode }) => (
  <li className="flex gap-4"><span className="grid size-12 shrink-0 place-items-center rounded-2xl bg-brand"><I size={22} /></span><span><b className="text-lg">{title}</b><span className="mt-1 block text-neutral-700">{children}</span></span></li>
)

export function HowItWorksPage() {
  return (
    <Page title="Como funciona" lead="Parecido com os apps de corrida que você conhece, só que mais simples e com motoristas da sua quebrada.">
      <Box><h2 className="mb-4 text-xl font-black">Para quem vai pedir</h2><ol className="space-y-5">
        <Step icon={MapPinned} title="Marque embarque e destino">Escolha carro, moto, entrega, carro grande (6 lugares) ou frete e mudança. O mapa mostra quantos motoristas estão disponíveis perto.</Step>
        <Step icon={Car} title="Escolha o motorista">Cada motorista tem a própria tabela de preço. Você vê o valor de cada um, a distância até você, a nota e as formas de pagamento antes de escolher.</Step>
        <Step icon={KeyRound} title="Confira a placa e diga o código">O motorista só começa a viagem com o código de 4 números que aparece no seu app.</Step>
        <Step icon={Banknote} title="Pague direto ao motorista">Dinheiro, Pix (a chave aparece no app quando a viagem começa) ou cartão na maquininha dele. A Daquebrada não cobra taxa pelo app.</Step>
        <Step icon={BadgePercent} title="Ganhe cupons das lojas">Lojistas parceiros liberam benefícios quando sua corrida termina.</Step>
      </ol></Box>
      <Box><h2 className="mb-4 text-xl font-black">Para quem dirige</h2><ol className="space-y-5">
        <Step icon={FileCheck2} title="Cadastro com a conta Google">Envie CNH com EAR, CRLV, antecedentes e uma selfie com a CNH. A equipe confere.</Step>
        <Step icon={Wallet} title="Monte sua tabela">Bandeirada, preço por km, por minuto e corrida mínima — por categoria. Você decide.</Step>
        <Step icon={HandCoins} title="Fique disponível e receba direto">Com o app aberto, você aparece no radar dos passageiros. O dinheiro vai direto para você.</Step>
      </ol><Link to="/seja-motorista" className="btn-dark mt-5">Quero ser motorista</Link></Box>
    </Page>
  )
}

export function BecomeDriverPage() {
  const token = useAuthStore((s) => s.token)
  return (
    <Page title="Seja motorista da quebrada" lead="Trabalhe na sua região, com seu preço e sem repassar parte da corrida para o app.">
      <Box><ul className="space-y-3">
        <li className="flex gap-3"><Wallet className="shrink-0" /> <span><b>Seu preço:</b> cada motorista monta a própria tabela por categoria.</span></li>
        <li className="flex gap-3"><HandCoins className="shrink-0" /> <span><b>Receba direto:</b> dinheiro, Pix ou sua maquininha. Sem taxa do app nesta fase.</span></li>
        <li className="flex gap-3"><Car className="shrink-0" /> <span><b>Várias categorias:</b> carro, moto (mototáxi), entregas, carro grande e fretes e mudanças.</span></li>
        <li className="flex gap-3"><BadgePercent className="shrink-0" /> <span><b>Promoções com lojistas:</b> seus passageiros ganham cupons das lojas da quebrada; você escolhe se quer aderir a descontos.</span></li>
      </ul></Box>
      <Box><h2 className="text-lg font-black">Você vai precisar de</h2><ul className="mt-2 list-disc space-y-1 pl-5 text-sm"><li>Conta Google</li><li>CNH com a observação EAR (Exerce Atividade Remunerada)</li><li>CRLV de cada veículo</li><li>Certidão de antecedentes criminais (últimos 90 dias)</li><li>Selfie segurando a CNH</li></ul></Box>
      {token ? <Link to="/painel/cadastro" className="btn-primary w-full text-lg">Começar meu cadastro</Link> : <a href={googleLoginUrl()} onClick={() => { try { sessionStorage.setItem('mdq-volta', '/painel/cadastro') } catch { /* */ } }} className="btn-primary w-full text-lg"><LogIn size={18} /> Entrar com Google e começar</a>}
    </Page>
  )
}

export function SafetyPage() {
  return (
    <Page title="Segurança" lead="Cuidados para passageiros e motoristas.">
      <Box><ul className="space-y-3">
        <li className="flex gap-3"><ShieldCheck className="shrink-0" /> Todo motorista passa pela conferência de CNH com EAR, CRLV, antecedentes e selfie.</li>
        <li className="flex gap-3"><Car className="shrink-0" /> Confira placa, modelo e cor antes de embarcar. Na dúvida, não entre.</li>
        <li className="flex gap-3"><KeyRound className="shrink-0" /> A viagem só começa com o código de 4 números do passageiro.</li>
        <li className="flex gap-3"><Share2 className="shrink-0" /> Compartilhe a viagem com alguém de confiança pelo botão "Compartilhar viagem".</li>
        <li className="flex gap-3"><MessageSquare className="shrink-0" /> Use o chat da corrida; não é preciso passar telefone.</li>
        <li className="flex gap-3"><Star className="shrink-0" /> Avalie depois da corrida: notas baixas são analisadas pela equipe.</li>
        <li className="flex gap-3"><Phone className="shrink-0 text-alert" /> Em emergência, ligue 190.</li>
      </ul></Box>
    </Page>
  )
}

export function PrivacyPage() {
  return (
    <Page title="Privacidade">
      <Box><div className="space-y-3 text-sm">
        <p><b>Localização do motorista:</b> enviada só com o app aberto e o motorista disponível. É apagada quando ele fica indisponível. O radar público mostra a posição aproximada e sem identificação.</p>
        <p><b>Localização do passageiro:</b> usada para sugerir o embarque e calcular a rota. Não fica gravada fora das corridas.</p>
        <p><b>Documentos do motorista:</b> guardados em arquivo privado, vistos só pela equipe (cada visualização fica registrada). Antecedentes e selfie são apagados depois da aprovação.</p>
        <p><b>Contato:</b> passageiro e motorista conversam pelo chat da corrida; telefones não são mostrados. O Pix do motorista aparece só quando a viagem começa.</p>
        <p><b>Acompanhamento compartilhado:</b> o link para de funcionar 1 hora depois do fim da viagem.</p>
      </div></Box>
    </Page>
  )
}

export function NotFound() {
  return <div className="py-20 text-center"><h1 className="text-3xl font-black">Página não encontrada</h1><Link to="/" className="btn-primary mt-4">Pedir corrida</Link></div>
}
