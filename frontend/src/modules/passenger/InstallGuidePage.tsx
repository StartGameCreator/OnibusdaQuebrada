import { CheckCircle2, Download, Share, SquarePlus } from 'lucide-react'
import { PageHeader } from '@/components/States'
import { useInstallPrompt } from '@/pwa/useInstallPrompt'

export function InstallGuidePage() {
  const { canPrompt, install, installed, platform } = useInstallPrompt()

  return (
    <>
      <PageHeader title="Instalar o app" subtitle="Funciona como aplicativo, direto do navegador" />
      <div className="space-y-4 px-4">
        {installed ? (
          <p className="surface flex items-center gap-2 p-4 font-medium"><CheckCircle2 className="text-live" /> O app já está instalado neste aparelho.</p>
        ) : canPrompt ? (
          <button onClick={install} className="btn-primary w-full"><Download size={18} /> Instalar agora</button>
        ) : null}

        <section className={`surface p-4 ${platform === 'ios' ? 'ring-2 ring-brand' : ''}`}>
          <h2 className="font-bold">iPhone e iPad (Safari)</h2>
          <ol className="mt-2 list-decimal space-y-1 pl-5 text-sm">
            <li>Abra este site no <strong>Safari</strong>.</li>
            <li>Toque em <Share size={14} className="inline" /> <strong>Compartilhar</strong>.</li>
            <li>Escolha <SquarePlus size={14} className="inline" /> <strong>Adicionar à Tela de Início</strong>.</li>
          </ol>
        </section>

        <section className={`surface p-4 ${platform === 'android' ? 'ring-2 ring-brand' : ''}`}>
          <h2 className="font-bold">Android (Chrome)</h2>
          <ol className="mt-2 list-decimal space-y-1 pl-5 text-sm">
            <li>Toque no menu <strong>⋮</strong> do Chrome.</li>
            <li>Escolha <strong>Instalar app</strong> ou <strong>Adicionar à tela inicial</strong>.</li>
          </ol>
        </section>

        <section className={`surface p-4 ${platform === 'desktop' ? 'ring-2 ring-brand' : ''}`}>
          <h2 className="font-bold">Computador (Chrome ou Edge)</h2>
          <p className="mt-2 text-sm">Clique no ícone de instalação na barra de endereço.</p>
        </section>

        <p className="text-xs text-neutral-500">
          Para motoristas e cobradores: no app instalado, mantenha a tela de operação aberta durante a viagem. Navegadores podem interromper o GPS com a tela bloqueada.
        </p>
      </div>
    </>
  )
}
