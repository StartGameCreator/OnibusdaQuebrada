import { Navigate } from 'react-router'
import { usePanel } from '@/pages/PanelPages'

/** Item "PDV" do menu: abre a tela cheia do PDV. */
export function PosLauncher() {
  const { id } = usePanel()
  return <Navigate to={`/pdv/${id}`} replace />
}
