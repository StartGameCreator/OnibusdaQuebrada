import { useEffect } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ExternalLink } from 'lucide-react'
import { api } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'
import { ECOSYSTEM } from '@/ecosystem'
import { useTab } from '@/modules/admin/useTab'
import { plain, Tabs } from '@/modules/admin/botecos'
import { Grid, Streams } from './tv/Grid'
import { Audience, Audit, Reports, Summary } from './tv/Numbers'
import { Programs } from './tv/Programs'
import { Banners, Blocks, Channels, People, Settings, Team } from './tv/Setup'
import { Uploads } from './tv/Uploads'
import { A, type Overview } from './tv/shared'

type Aba = 'resumo' | 'programas' | 'envios' | 'grade' | 'transmissoes' | 'canais' | 'banners' | 'inicio' | 'pessoas' | 'audiencia' | 'denuncias' | 'equipe' | 'configuracoes' | 'auditoria'
/** Aba, nome e a permissão que a abre (vazio: todos da equipe). */
const TABS: [Aba, string, string[]][] = [['resumo', 'Resumo', []], ['programas', 'Programas', ['content', 'schedule']], ['envios', 'Vídeos enviados', ['content']], ['grade', 'Programação', ['schedule']], ['transmissoes', 'Transmissões', ['streams']], ['canais', 'Canais e categorias', ['layout']], ['banners', 'Banners', ['layout']], ['inicio', 'Página inicial', ['layout']], ['pessoas', 'Pessoas', ['content']], ['audiencia', 'Audiência', ['stats']], ['denuncias', 'Denúncias e remoções', ['reports']], ['equipe', 'Equipe', ['team']], ['configuracoes', 'Configurações', ['settings']], ['auditoria', 'Auditoria', ['audit']]]

/** TV da Quebrada (ADR-103). O servidor diz o que cada papel pode; aqui só se esconde o que não abre. */
export function TvAdminPage() {
  const [tab, setTab] = useTab<Aba>('resumo', TABS.map((t) => t[0]))
  const o = useQuery({ queryKey: ['tv-admin'], queryFn: () => api<{ data: Overview }>(A) })
  // São muitas abas: quem chega por um link vê a aba aberta, mesmo que ela esteja no fim da fila.
  useEffect(() => { document.querySelector('[role=tab][aria-selected=true]')?.scrollIntoView({ block: 'nearest', inline: 'center' }) }, [tab, o.isLoading])
  if (o.isLoading) return <Loading />
  if (o.error) return <ErrorState error={o.error} />
  const d = o.data!.data
  const tabs = TABS.filter(([, , need]) => !need.length || need.some((p) => d.perms.includes(p)))
  const current = tabs.some((t) => t[0] === tab) ? tab : 'resumo'
  return (
    <div className="space-y-4">
      <PageHeader title="TV da Quebrada" subtitle="Programas, grade, transmissões ao vivo e números da TV." action={<a href={ECOSYSTEM.tv.url} target="_blank" rel="noopener" className={plain}><ExternalLink size={14} /> Abrir site</a>} />
      <Tabs tabs={tabs.map(([k, l]) => [k, l])} tab={current} onTab={setTab} />
      {current === 'resumo' && <Summary d={d} />}
      {current === 'programas' && <Programs d={d} />}
      {current === 'envios' && <Uploads d={d} />}
      {current === 'grade' && <Grid d={d} />}
      {current === 'transmissoes' && <Streams d={d} />}
      {current === 'canais' && <Channels d={d} />}
      {current === 'banners' && <Banners />}
      {current === 'inicio' && <Blocks d={d} />}
      {current === 'pessoas' && <People d={d} />}
      {current === 'audiencia' && <Audience />}
      {current === 'denuncias' && <Reports site={ECOSYSTEM.tv.url} />}
      {current === 'equipe' && <Team />}
      {current === 'configuracoes' && <Settings />}
      {current === 'auditoria' && <Audit />}
    </div>
  )
}
