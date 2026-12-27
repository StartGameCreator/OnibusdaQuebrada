import { Beer, Bike, Building2, Bus, CarFront, CarTaxiFront, Cog, Dumbbell, GraduationCap, Hammer, Landmark, Megaphone, Music, Newspaper, PartyPopper, Radio, Repeat2, Scissors, ShoppingBag, Tv, Wrench, type LucideIcon } from 'lucide-react'
import { ECOSYSTEM } from '@/ecosystem'

/**
 * Mosaico de botões do ecossistema Daquebrada (4 por fila), sempre sobre fundo escuro: menu
 * lateral de todos os sites e rodapé da maioria. Arquivo idêntico em frontend, radio-web, news-web,
 * politica-web, imoveis-web, gambiras-web, carangos-web, cultura-web, profissionais-web,
 * cursos-web, eventos-web, motorista-web, marceneiro-web, botecos-web, barbeiros-web, mecanicos-web, tv-web e delivery-web.
 */
type Key = keyof typeof ECOSYSTEM

const TILES: Record<Key, [LucideIcon, string]> = {
  lojas: [ShoppingBag, 'Lojas'],
  onibus: [Bus, 'Ônibus'],
  radio: [Radio, 'Rádio'],
  noticias: [Newspaper, 'Notícias'],
  imoveis: [Building2, 'Imóveis'],
  gambiras: [Repeat2, 'Gambiras'],
  carangos: [CarFront, 'Carangos'],
  cultura: [Music, 'Cultura'],
  profissionais: [Wrench, 'Profissionais'],
  cursos: [GraduationCap, 'Cursos'],
  eventos: [PartyPopper, 'Eventos'],
  politica: [Landmark, 'Política'],
  motorista: [CarTaxiFront, 'Motorista'],
  marceneiro: [Hammer, 'Marceneiros'],
  barbeiros: [Scissors, 'Barbeiros'],
  botecos: [Beer, 'Botecos'],
  mecanicos: [Cog, 'Mecânicos'],
  academias: [Dumbbell, 'Academias'],
  delivery: [Bike, 'Delivery'],
  tv: [Tv, 'TV'],
  anuncie: [Megaphone, 'Anuncie'],
}

export function EcosystemGrid({ current }: { current?: Key }) {
  const keys = (Object.keys(TILES) as Key[]).filter((k) => k !== current)
  return (
    <ul className="grid grid-cols-4 gap-2">
      {keys.map((k) => {
        const e = ECOSYSTEM[k]
        const [Icon, label] = TILES[k]
        const official = k === 'lojas'
        return (
          <li key={k}>
            <a href={e.url} title={`${e.name} · ${e.tagline}`} aria-label={e.name}
              className={`flex aspect-square flex-col items-center justify-center gap-1 rounded-xl py-1 text-center text-[10px] font-semibold leading-tight transition-colors sm:text-[11px] ${official ? 'bg-brand text-ink hover:bg-brand-strong' : 'bg-white/5 text-neutral-200 hover:bg-white/10 hover:text-brand'}`}>
              <Icon size={22} aria-hidden className={official ? undefined : 'text-brand'} />
              <span className="w-full truncate">{label}</span>
            </a>
          </li>
        )
      })}
    </ul>
  )
}
