import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Image as ImageIcon } from 'lucide-react'
import { api, apiUpload } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'

interface Brand { logo_url: string | null; show_name: boolean }
const HUB = 'https://daquebrada.app.br'
const DEFAULT_LOGO = `${HUB}/logo-lojas-da-quebrada.webp`

/** Logo do site central e da tela "Entrar com Daquebrada" — só superadmin. */
export function BrandSettingsPage() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['admin-brand'], queryFn: () => api<{ data: Brand }>('/admin/brand') })
  const [file, setFile] = useState<File | null>(null)
  const [preview, setPreview] = useState<string | null>(null)
  useEffect(() => {
    if (!file) { setPreview(null); return }
    const url = URL.createObjectURL(file)
    setPreview(url)
    return () => URL.revokeObjectURL(url)
  }, [file])
  const done = (r: { data: Brand }) => { qc.setQueryData(['admin-brand'], r); setFile(null) }
  const save = useMutation({
    mutationFn: (v: { logo?: File; show_name?: boolean }) => {
      const fd = new FormData()
      if (v.logo) fd.append('logo', v.logo)
      if (v.show_name !== undefined) fd.append('show_name', v.show_name ? '1' : '0')
      return apiUpload<{ data: Brand }>('/admin/brand', fd)
    },
    onSuccess: done,
  })
  const restore = useMutation({ mutationFn: () => api<{ data: Brand }>('/admin/brand/logo', { method: 'DELETE' }), onSuccess: done })
  if (q.isLoading) return <Loading />
  if (q.error) return <ErrorState error={q.error} />
  const d = q.data!.data
  const busy = save.isPending || restore.isPending
  const error = (save.error ?? restore.error) as Error | null

  return (
    <div className="space-y-4">
      <PageHeader title="Logo do site" subtitle="Aparece no site central (daquebrada.app.br) e na tela Entrar com Daquebrada." />
      <section className="surface max-w-xl space-y-5 p-5">
        <div className="flex items-center gap-4 rounded-xl bg-mist p-4">
          <img src={preview ?? d.logo_url ?? DEFAULT_LOGO} alt="Logo" className="h-24 w-24 object-contain" />
          <div>
            <p className="font-bold">{preview ? 'Prévia da nova logo' : 'Logo atual'}</p>
            <p className="text-sm text-neutral-500">{preview ? 'Toque em Salvar para publicar.' : d.logo_url ? 'Enviada por aqui.' : 'Logo padrão: Lojas da Quebrada.'}</p>
          </div>
        </div>
        <div>
          <label htmlFor="logo" className="text-sm font-bold">Escolher nova logo</label>
          <input key={d.logo_url ?? 'padrao'} id="logo" type="file" accept="image/png,image/jpeg,image/webp" className="field mt-1 py-2.5" onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
          <p className="mt-1 text-xs text-neutral-500">PNG, JPG ou WebP, até 5 MB. Fica melhor quadrada e com fundo transparente.</p>
        </div>
        <label className="flex items-center gap-2 text-sm">
          <input type="checkbox" checked={d.show_name} disabled={busy} onChange={(e) => save.mutate({ show_name: e.target.checked })} />
          Mostrar o nome Daquebrada ao lado da logo
        </label>
        {error && <p role="alert" className="text-sm font-bold text-alert">{error.message}</p>}
        <div className="flex flex-wrap gap-2">
          <button type="button" className="btn-primary" disabled={!file || busy} onClick={() => save.mutate({ logo: file! })}><ImageIcon className="h-4 w-4" aria-hidden />{save.isPending ? 'Salvando…' : 'Salvar logo'}</button>
          {d.logo_url && <button type="button" className="btn-ghost" disabled={busy} onClick={() => { if (window.confirm('Voltar para a logo padrão da Lojas da Quebrada?')) restore.mutate() }}>Voltar à padrão</button>}
        </div>
      </section>
    </div>
  )
}
