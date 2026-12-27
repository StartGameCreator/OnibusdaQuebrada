import type { LucideIcon } from 'lucide-react'
import { Beer, Bike, Briefcase, Building2, Bus, Car, CarTaxiFront, Cog, Dumbbell, GraduationCap, Hammer, Landmark, Megaphone, Music, Newspaper, PartyPopper, Radio, Repeat2, Scissors, ShoppingBag, Tv, Wrench } from 'lucide-react'

/**
 * Catálogo do site central. Endereços iguais aos de `ecosystem.ts` dos outros sites.
 * `app` = destino do login central (lista fechada no backend, ADR-087); sem `app`, o link abre sem conectar.
 */
export interface Service {
  id: string
  app?: string
  name: string
  url: string
  tagline: string
  features: string[]
  icon: LucideIcon
  category: CategoryId
  badge?: string
  cta?: string
}

export type CategoryId = 'mobilidade' | 'informacao' | 'compra' | 'trabalho' | 'cultura' | 'negocios'

export interface Category { id: CategoryId; name: string; hint: string; title: string; text: string; icon: LucideIcon }

export const CATEGORIES: Category[] = [
  { id: 'mobilidade', name: 'Mobilidade', hint: 'Para se deslocar pela região', icon: Bus,
    title: 'Chegar aonde precisa, sem adivinhação', text: 'Ônibus acompanhados em tempo real, horários das linhas e motoristas da própria região para corridas, entregas e fretes.' },
  { id: 'informacao', name: 'Informação', hint: 'Notícias, política e rádio', icon: Newspaper,
    title: 'A quebrada contada por quem vive nela', text: 'Jornalismo local do DF e Entorno, política explicada sem complicação e uma rádio que toca o que a gente ouve.' },
  { id: 'compra', name: 'Compra e venda', hint: 'Lojas, delivery, desapegos, carros e imóveis', icon: ShoppingBag,
    title: 'O dinheiro girando perto de casa', text: 'Lojas da região, comida e mercado entregues em casa, classificados para vender, trocar e doar, carros e imóveis para quem quer comprar ou alugar.' },
  { id: 'trabalho', name: 'Trabalho e serviços', hint: 'Contratar, aprender e trabalhar', icon: Wrench,
    title: 'Quem faz encontra quem precisa', text: 'Profissionais da região com orçamento grátis, marceneiros para móveis planejados, barbearias e oficinas com horário marcado, academias do bairro e cursos gratuitos para aprender uma profissão.' },
  { id: 'cultura', name: 'Cultura e lazer', hint: 'Artistas, festas, bares e agenda', icon: Music,
    title: 'A cultura que nasce aqui, com palco', text: 'Espaço para artistas, grupos e projetos culturais, TV com programas da região, cobertura das festas, a agenda do que vai rolar e os botecos da região.' },
  { id: 'negocios', name: 'Para o seu negócio', hint: 'Divulgue e venda mais', icon: Megaphone,
    title: 'Seu negócio visto pela vizinhança', text: 'Anúncios no app, na rádio e nos portais, e caminhos para profissionais e empresas da região crescerem com a gente.' },
]

export const SERVICES: Service[] = [
  { id: 'lojas', name: 'Lojas da Quebrada', url: 'https://lojasdaquebrada.com.br', tagline: 'Marketplace oficial da Daquebrada', badge: 'Oficial · piloto', icon: ShoppingBag, category: 'compra',
    features: ['Lojas e produtos da região', 'Compra direto de quem vende perto de você', 'Projeto piloto do ecossistema'] },
  { id: 'onibus', app: 'onibus', name: 'Ônibus da Quebrada', url: 'https://onibus.daquebrada.app.br', tagline: 'Ônibus em tempo real, horários e alertas', icon: Bus, category: 'mobilidade',
    features: ['Mapa com os ônibus ao vivo', 'Linhas, paradas e próximos horários', 'Alertas e ocorrências no trânsito'] },
  { id: 'motorista', app: 'motorista', name: 'Motorista da Quebrada', url: 'https://motorista.daquebrada.app.br', tagline: 'Corridas, entregas e fretes com motoristas da região', icon: CarTaxiFront, category: 'mobilidade',
    features: ['Carro, moto e carro grande', 'Entregas, fretes e mudanças', 'Motoristas da própria região'] },
  { id: 'noticias', app: 'noticias', name: 'Notícias da Quebrada', url: 'https://noticias.daquebrada.app.br', tagline: 'Jornalismo do DF e Entorno', icon: Newspaper, category: 'informacao',
    features: ['Notícias por estado e cidade', 'Mobilidade, cidade, trabalho, cultura e esporte', 'Vídeos e transmissões'] },
  { id: 'politica', app: 'politica', name: 'Política da Quebrada', url: 'https://politica.daquebrada.app.br', tagline: 'Da câmara da sua cidade ao Congresso', icon: Landmark, category: 'informacao',
    features: ['Câmaras, prefeituras, estados e Congresso', 'Filtro por estado e cidade', 'Política explicada sem complicação'] },
  { id: 'radio', app: 'radio', name: 'Rádio da Quebrada', url: 'https://radio.daquebrada.app.br', tagline: 'Ao vivo, pedidos e bate-papo', icon: Radio, category: 'informacao',
    features: ['Rádio ao vivo, 24 horas', 'Peça sua música', 'Bate-papo com quem está ouvindo'] },
  { id: 'delivery', app: 'delivery', name: 'Delivery Food da Quebrada', url: 'https://deliveryfood.daquebrada.app.br', tagline: 'Comida, mercado e farmácia do seu bairro na sua porta', icon: Bike, category: 'compra',
    features: ['Cardápio, taxa e tempo antes de pedir', 'Acompanhe o pedido até a sua porta', 'Tem loja ou faz entregas? Cadastre-se'] },
  { id: 'gambiras', app: 'gambiras', name: 'Gambiras da Quebrada', url: 'https://gambiras.daquebrada.app.br', tagline: 'Compra, vende, troca e desapega', icon: Repeat2, category: 'compra',
    features: ['Venda o que não usa mais', 'Faça gambira: troque com o vizinho', 'Doe e ache serviços da quebrada'] },
  { id: 'carangos', app: 'carangos', name: 'Carangos da Quebrada', url: 'https://carangos.daquebrada.app.br', tagline: 'Carros, motos e utilitários', icon: Car, category: 'compra',
    features: ['Carros, motos, caminhões e utilitários', 'Anuncie seu veículo', 'Encontros e eventos de carros'] },
  { id: 'imoveis', app: 'imoveis', name: 'Imóveis da Quebrada', url: 'https://imoveis.daquebrada.app.br', tagline: 'Casas, apês e lotes para comprar e alugar', icon: Building2, category: 'compra',
    features: ['Comprar ou alugar', 'Busca por cidade e região, com mapa', 'Fale direto com quem anuncia'] },
  { id: 'profissionais', app: 'profissionais', name: 'Profissionais da Quebrada', url: 'https://profissionais.daquebrada.app.br', tagline: 'Orçamento grátis com profissionais perto de você', icon: Wrench, category: 'trabalho',
    features: ['Pedreiro, eletricista, diarista e muito mais', 'Receba propostas sem pagar nada', 'Profissional? Cadastre-se e receba pedidos'] },
  { id: 'marceneiro', app: 'marceneiro', name: 'Marceneiros da Quebrada', url: 'https://marceneiro.daquebrada.app.br', tagline: 'Móveis planejados com marceneiros da sua região', icon: Hammer, category: 'trabalho',
    features: ['Monte seu projeto e peça orçamento', 'Acompanhe pedido, produção e entrega', 'Marcenaria? Gestão completa com balcão e ERP'] },
  { id: 'barbeiros', app: 'barbeiros', name: 'Barbeiros da Quebrada', url: 'https://barbeiros.daquebrada.app.br', tagline: 'Barbearias perto de você, horário marcado e fila no celular', icon: Scissors, category: 'trabalho',
    features: ['Ache barbearias e marque com seu barbeiro', 'Fila pelo celular e feed de cortes', 'Barbearia? Agenda, caixa, comissão e clientes'] },
  { id: 'mecanicos', app: 'mecanicos', name: 'Mecânicos da Quebrada', url: 'https://mecanicos.daquebrada.app.br', tagline: 'Oficinas no mapa, avaliações e horário marcado', icon: Cog, category: 'trabalho',
    features: ['Ache a oficina certa no mapa', 'Agende o serviço e acompanhe pelo celular', 'Oficina? Página, agenda e avaliações'] },
  { id: 'academias', name: 'Academias da Quebrada', url: 'https://academias.daquebrada.app.br', tagline: 'Academias perto de você, com horários e modalidades', icon: Dumbbell, category: 'trabalho',
    features: ['Busca por bairro, modalidade e horário', 'Endereço, rota e contato direto', 'Tem academia? Cadastre e monte a sua equipe'] },
  { id: 'cursos', app: 'cursos', name: 'Cursos da Quebrada', url: 'https://cursos.daquebrada.app.br', tagline: 'Cursos gratuitos em vídeo para aprender uma profissão', icon: GraduationCap, category: 'trabalho',
    features: ['Cursos gratuitos, aula por aula', 'Organizados por área e nível', 'Aprenda no seu tempo, pelo celular'] },
  { id: 'tv', app: 'tv', name: 'TV da Quebrada', url: 'https://tv.daquebrada.app.br', tagline: 'Programas, shows e transmissões ao vivo da comunidade', icon: Tv, category: 'cultura',
    features: ['Canais de cultura, lazer, turismo e mais', 'Programação do dia e transmissões ao vivo', 'Feita para celular, computador e televisão'] },
  { id: 'cultura', app: 'cultura', name: 'Cultura da Quebrada', url: 'https://cultura.daquebrada.app.br', tagline: 'Artistas, shows, grupos e projetos culturais', icon: Music, category: 'cultura',
    features: ['Bandas, MCs, DJs, grafite, dança e teatro', 'Agenda de shows e projetos', 'Mostre seu trabalho artístico'] },
  { id: 'eventos', app: 'eventos', name: 'Eventos da Quebrada', url: 'https://eventos.daquebrada.app.br', tagline: 'Fotos das festas e a agenda da noite', icon: PartyPopper, category: 'cultura',
    features: ['Cobertura das festas com fotos e vídeos', 'Agenda dos próximos eventos', 'Ache o rolê do fim de semana'] },
  { id: 'botecos', app: 'botecos', name: 'Botecos da Quebrada', url: 'https://botecos.daquebrada.app.br', tagline: 'Bares, restaurantes e o concurso de comida de boteco', icon: Beer, category: 'cultura',
    features: ['Cardápio, horário, mapa e WhatsApp', 'Concurso com jurados e classificação', 'Dono de boteco? Cadastre-se de graça'] },
  { id: 'anuncie', name: 'Anuncie na Daquebrada', url: 'https://onibus.daquebrada.app.br/anuncie', tagline: 'Seu negócio no app, na rádio e no portal', icon: Megaphone, category: 'negocios', cta: 'Quero anunciar',
    features: ['Anúncios no app, na rádio e nos portais', 'Público da sua região', 'Você acompanha os resultados'] },
  { id: 'pro', app: 'profissionais', name: 'Seja um profissional', url: 'https://profissionais.daquebrada.app.br', tagline: 'Receba pedidos de clientes perto de você', icon: Briefcase, category: 'negocios', cta: 'Quero me cadastrar',
    features: ['Perfil profissional com avaliações', 'Pedidos de orçamento da sua área', 'Atenda até a distância que escolher'] },
]

export const byCategory = (c: CategoryId) => SERVICES.filter((s) => s.category === c)

const norm = (t: string) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
export function searchServices(q: string): Service[] {
  const t = norm(q.trim())
  if (!t) return []
  return SERVICES.filter((s) => norm([s.name, s.tagline, ...s.features].join(' ')).includes(t))
}

/** Sites de serviço (sem contar os atalhos para negócios). */
export const SITES = SERVICES.filter((s) => s.category !== 'negocios')
export const SITE_COUNT = SITES.length

export const categoryById = (id: string | undefined) => CATEGORIES.find((c) => c.id === id)
