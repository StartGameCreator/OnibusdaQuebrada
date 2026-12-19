import { Link } from 'react-router'
import { Logo } from './Logo'
import { ECOSYSTEM } from '@/ecosystem'

export function Footer() {
  return (
    <footer className="border-t border-white/10 bg-black/30">
      <div className="mx-auto grid max-w-6xl gap-8 px-4 py-10 text-sm sm:grid-cols-2 lg:grid-cols-4">
        <div className="space-y-2">
          <Logo />
          <p className="text-neutral-400">A rádio web da quebrada: música, salves, pedidos e resenha ao vivo.</p>
        </div>
        <nav aria-label="Rádio" className="space-y-1">
          <p className="font-bold">Rádio</p>
          <Link to="/salas" className="block text-neutral-300 hover:text-brand">Salas de bate-papo</Link>
          <Link to="/pedidos" className="block text-neutral-300 hover:text-brand">Peça sua música</Link>
          <Link to="/programacao" className="block text-neutral-300 hover:text-brand">Programação</Link>
          <Link to="/regras" className="block text-neutral-300 hover:text-brand">Regras das salas</Link>
        </nav>
        <nav aria-label="Ecossistema Daquebrada" className="space-y-1">
          <p className="font-bold">Daquebrada</p>
          {[ECOSYSTEM.lojas, ECOSYSTEM.onibus, ECOSYSTEM.noticias, ECOSYSTEM.imoveis, ECOSYSTEM.gambiras, ECOSYSTEM.carangos, ECOSYSTEM.cultura, ECOSYSTEM.profissionais, ECOSYSTEM.cursos, ECOSYSTEM.eventos, ECOSYSTEM.politica, ECOSYSTEM.motorista, ECOSYSTEM.marceneiro, ECOSYSTEM.anuncie].map((e) => <a key={e.url} href={e.url} className="block text-neutral-300 hover:text-brand">{e.name}{e === ECOSYSTEM.lojas && <span className="ml-1 rounded bg-brand px-1 text-[10px] font-bold uppercase text-ink">Oficial</span>}</a>)}
        </nav>
        <div className="space-y-2">
          <p className="font-bold">Tem um negócio na quebrada?</p>
          <p className="text-neutral-400">Anuncie na rádio, no app de ônibus e no portal de notícias.</p>
          <a href={ECOSYSTEM.anuncie.url} className="btn-primary min-h-10 px-4">Anuncie aqui</a>
        </div>
      </div>
      <p className="border-t border-white/5 py-4 text-center text-xs text-neutral-500"><Link to="/privacidade" className="underline">Privacidade</Link> · Daquebrada</p>
    </footer>
  )
}
