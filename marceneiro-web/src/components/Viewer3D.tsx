import { useEffect, useRef, useState } from 'react'
import * as THREE from 'three'
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js'
import type { EngineResult } from '@/types'

/** Cores por uso da peça (madeira clara na caixa, frente no tom da marca, fundo mais escuro). */
const COLORS: Record<string, number> = { carcass: 0xd8b48a, front: 0xefe2cf, back: 0x8b5a2b, drawer: 0xc9a47a, drawer_bottom: 0x8b5a2b }

/**
 * Visualização 3D do resultado do motor (Three.js). Cada posição de peça vira uma caixa em mm (1 unidade = 1 mm).
 * Sem animação automática (respeita "reduzir movimento"); arrastar gira, rolar aproxima.
 */
export default function Viewer3D({ result, height = 420 }: { result: EngineResult; height?: number }) {
  const host = useRef<HTMLDivElement>(null)
  const [fronts, setFronts] = useState(true)
  const [hover, setHover] = useState<string | null>(null)
  const frontsRef = useRef<THREE.Group | null>(null)

  useEffect(() => {
    const el = host.current
    if (!el) return
    let renderer: THREE.WebGLRenderer
    try { renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true }) } catch { el.textContent = 'Seu navegador não suporta visualização 3D (WebGL).'; return }
    renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2))
    const w = el.clientWidth
    renderer.setSize(w, height)
    el.appendChild(renderer.domElement)
    const scene = new THREE.Scene()
    const { width: W, height: H, depth: D } = result.overall
    const size = Math.max(W, H, D, 500)
    const camera = new THREE.PerspectiveCamera(40, w / height, 10, size * 20)
    camera.position.set(W / 2 + size * 0.6, H / 2 + size * 0.35, D + size * 1.4)
    const controls = new OrbitControls(camera, renderer.domElement)
    controls.target.set(W / 2, H / 2, D / 2)
    controls.enableDamping = false
    controls.update()
    scene.add(new THREE.HemisphereLight(0xffffff, 0x8b5a2b, 1.6))
    const sun = new THREE.DirectionalLight(0xffffff, 1.4)
    sun.position.set(W + size, H + size, D + size * 2)
    scene.add(sun)
    const floor = new THREE.Mesh(new THREE.PlaneGeometry(W + size * 2, D + size * 2), new THREE.MeshStandardMaterial({ color: 0xf4f1ec, roughness: 1 }))
    floor.rotation.x = -Math.PI / 2
    floor.position.set(W / 2, -1, D / 2)
    scene.add(floor)

    const carcass = new THREE.Group()
    const frontGroup = new THREE.Group()
    frontsRef.current = frontGroup
    const pickables: THREE.Mesh[] = []
    const edge = new THREE.LineBasicMaterial({ color: 0x171717, transparent: true, opacity: 0.35 })
    for (const c of result.components) {
      const mat = new THREE.MeshStandardMaterial({ color: COLORS[c.usage] ?? 0xcccccc, roughness: 0.7 })
      for (const p of c.placements) {
        const g = new THREE.BoxGeometry(p.sx, p.sy, p.sz)
        const mesh = new THREE.Mesh(g, mat)
        mesh.position.set(p.x + p.sx / 2, p.y + p.sy / 2, p.z + p.sz / 2)
        mesh.userData = { label: `${c.code} ${c.name} — ${c.length_mm} × ${c.width_mm} × ${c.thickness_mm} mm` }
        mesh.add(new THREE.LineSegments(new THREE.EdgesGeometry(g), edge))
        ;(c.usage === 'front' ? frontGroup : carcass).add(mesh)
        pickables.push(mesh)
      }
    }
    scene.add(carcass, frontGroup)

    const ray = new THREE.Raycaster()
    const ptr = new THREE.Vector2()
    const onMove = (e: PointerEvent) => {
      const r = renderer.domElement.getBoundingClientRect()
      ptr.set(((e.clientX - r.left) / r.width) * 2 - 1, -((e.clientY - r.top) / r.height) * 2 + 1)
      ray.setFromCamera(ptr, camera)
      const hit = ray.intersectObjects(pickables.filter((m) => m.parent?.visible), false)[0]
      setHover(hit ? (hit.object.userData.label as string) : null)
      draw()
    }
    const draw = () => renderer.render(scene, camera)
    controls.addEventListener('change', draw)
    renderer.domElement.addEventListener('pointermove', onMove)
    const onResize = () => { const nw = el.clientWidth; renderer.setSize(nw, height); camera.aspect = nw / height; camera.updateProjectionMatrix(); draw() }
    const ro = new ResizeObserver(onResize)
    ro.observe(el)
    ;(el as HTMLDivElement & { __draw?: () => void }).__draw = draw
    draw()
    return () => {
      ro.disconnect()
      controls.dispose()
      renderer.domElement.removeEventListener('pointermove', onMove)
      scene.traverse((o) => { if (o instanceof THREE.Mesh || o instanceof THREE.LineSegments) { o.geometry.dispose(); const m = o.material; (Array.isArray(m) ? m : [m]).forEach((x) => x.dispose()) } })
      renderer.dispose()
      el.innerHTML = ''
    }
  }, [result, height])

  useEffect(() => {
    if (frontsRef.current) frontsRef.current.visible = fronts
    ;(host.current as (HTMLDivElement & { __draw?: () => void }) | null)?.__draw?.()
  }, [fronts, result])

  return (
    <div>
      <div ref={host} className="w-full overflow-hidden rounded-2xl bg-gradient-to-b from-white to-[#efe2cf] dark:from-neutral-800 dark:to-neutral-900" style={{ height }} role="img" aria-label={`Visualização 3D: ${result.overall.width} × ${result.overall.height} × ${result.overall.depth} mm`} />
      <div className="mt-2 flex flex-wrap items-center gap-3 text-sm">
        <label className="flex items-center gap-2 font-semibold"><input type="checkbox" checked={fronts} onChange={(e) => setFronts(e.target.checked)} className="size-4" /> Mostrar portas e frentes</label>
        <span className="muted">Arraste para girar · role para aproximar</span>
        <span className="ml-auto truncate font-mono text-xs" aria-live="polite">{hover ?? `${result.overall.width} × ${result.overall.height} × ${result.overall.depth} mm`}</span>
      </div>
    </div>
  )
}
