import { useEffect, useState } from 'react'

/** Relógio que re-renderiza a cada `ms` — usado para atualizar "há X s" e o frescor das posições. */
export function useNow(ms = 5000) {
  const [now, setNow] = useState(() => new Date())
  useEffect(() => {
    const id = setInterval(() => setNow(new Date()), ms)
    return () => clearInterval(id)
  }, [ms])
  return now
}
