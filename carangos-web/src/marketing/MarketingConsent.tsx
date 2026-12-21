import { useEffect, useRef, useState, type CSSProperties } from 'react'
import {
  COMMON_EXCLUDE, fetchMarketingConfig, hasAnalytics, hasMarketing, isExcluded, onConsentChange, onOpenPreferences, onRouteChange,
  readConsent, setRecording, startTags, trackPageView, writeConsent, type Consent, type MarketingConfig,
} from './marketing'

/**
 * Aviso de cookies + carregamento das tags de marketing (ADR-089). Arquivo idêntico em todos os sites.
 * Só aparece quando o painel ligou alguma tag para este site; sem isso, não mostra nada e não carrega nada.
 * Estilo inline de propósito: não depende do tema de cada site.
 */
export function MarketingConsent({ site, exclude = [], privacyUrl = '/privacidade' }: { site: string; exclude?: string[]; privacyUrl?: string }) {
  const [cfg, setCfg] = useState<MarketingConfig | null>(null)
  const [consent, setConsent] = useState<Consent | null>(() => readConsent())
  const [path, setPath] = useState(() => location.pathname)
  const [open, setOpen] = useState(false)
  const [custom, setCustom] = useState(false)
  const [choice, setChoice] = useState<Consent>({ analytics: true, marketing: true })
  const lastTracked = useRef<string | null>(null)
  const excludeAll = [...COMMON_EXCLUDE, ...exclude]
  const excluded = isExcluded(path, excludeAll)

  useEffect(() => { void fetchMarketingConfig(site).then(setCfg) }, [site])
  useEffect(() => onRouteChange(setPath), [])
  useEffect(() => onConsentChange(setConsent), [])
  useEffect(() => onOpenPreferences(() => { setChoice(readConsent() ?? { analytics: true, marketing: true }); setCustom(true); setOpen(true) }), [])

  // Carrega (fora das rotas excluídas) e conta a página a cada troca
  useEffect(() => {
    if (!cfg?.active || !consent) return
    setRecording(!excluded)
    if (excluded) return
    startTags(cfg, consent)
    if (lastTracked.current !== path) { lastTracked.current = path; trackPageView(path) }
  }, [cfg, consent, path, excluded])

  if (!cfg?.active || excluded) return null
  const a = hasAnalytics(cfg)
  const m = hasMarketing(cfg)
  const showBanner = open || consent === null

  if (!showBanner) {
    return (
      <button type="button" onClick={() => { setChoice(consent ?? { analytics: true, marketing: true }); setCustom(true); setOpen(true) }}
        aria-label="Preferências de cookies" title="Preferências de cookies" style={S.fab}>🍪</button>
    )
  }

  const decide = (c: Consent) => { writeConsent(c); setConsent(c); setOpen(false); setCustom(false) }
  return (
    <div role="dialog" aria-label="Cookies e privacidade" style={S.box}>
      <p style={{ margin: 0 }}>
        Usamos cookies de parceiros {a && m ? 'para medir a audiência e para anúncios' : a ? 'para medir a audiência' : 'para anúncios'} (como Google, Microsoft, Meta e TikTok).
        Você pode recusar sem perder nenhuma função. <a href={privacyUrl} style={{ color: 'inherit', textDecoration: 'underline' }}>Saiba mais</a>
      </p>
      {custom && (
        <div style={{ marginTop: 10, display: 'grid', gap: 6 }}>
          {a && (
            <label style={S.row}><input type="checkbox" checked={choice.analytics} onChange={(e) => setChoice({ ...choice, analytics: e.target.checked })} />
              <span><b>Medição</b> — quantas pessoas visitam e quais páginas funcionam melhor.</span></label>
          )}
          {m && (
            <label style={S.row}><input type="checkbox" checked={choice.marketing} onChange={(e) => setChoice({ ...choice, marketing: e.target.checked })} />
              <span><b>Publicidade</b> — anúncios e medição de campanhas nas redes.</span></label>
          )}
        </div>
      )}
      <div style={{ marginTop: 12, display: 'flex', flexWrap: 'wrap', gap: 8 }}>
        <button type="button" style={S.ghost} onClick={() => decide({ analytics: false, marketing: false })}>Recusar</button>
        {custom
          ? <button type="button" style={S.ghost} onClick={() => decide({ analytics: a && choice.analytics, marketing: m && choice.marketing })}>Salvar escolha</button>
          : <button type="button" style={S.ghost} onClick={() => setCustom(true)}>Personalizar</button>}
        <button type="button" style={S.primary} onClick={() => decide({ analytics: a, marketing: m })}>Aceitar</button>
      </div>
    </div>
  )
}

const S: Record<string, CSSProperties> = {
  box: {
    position: 'fixed', left: 12, right: 12, bottom: 88, zIndex: 60, margin: '0 auto', maxWidth: 520, padding: 16, borderRadius: 16,
    background: '#111827', color: '#f9fafb', fontSize: 14, lineHeight: 1.45, boxShadow: '0 10px 30px rgba(0,0,0,.35)', fontFamily: 'inherit',
  },
  row: { display: 'flex', gap: 8, alignItems: 'flex-start', fontSize: 13 },
  ghost: { flex: '1 1 auto', minHeight: 40, padding: '0 14px', borderRadius: 12, border: 0, background: 'rgba(255,255,255,.15)', color: 'inherit', fontWeight: 700, cursor: 'pointer' },
  primary: { flex: '1 1 auto', minHeight: 40, padding: '0 14px', borderRadius: 12, border: 0, background: '#facc15', color: '#111827', fontWeight: 800, cursor: 'pointer' },
  fab: {
    position: 'fixed', left: 10, bottom: 96, zIndex: 40, width: 32, height: 32, borderRadius: 999, border: 0, opacity: 0.75,
    background: 'rgba(17,24,39,.85)', color: '#fff', fontSize: 16, lineHeight: '32px', cursor: 'pointer', boxShadow: '0 2px 8px rgba(0,0,0,.25)',
  },
}
