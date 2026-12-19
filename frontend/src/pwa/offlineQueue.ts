import type { PositionSampleInput } from '@/types/api'

/**
 * Fila de posições GPS em IndexedDB para quando a conexão cai durante a operação.
 * Ao reconectar, as amostras são reenviadas com `offline: true` — o backend as grava no histórico
 * e o mapa as rotula como "Sinal recuperado"/"Desatualizada", nunca como tempo real.
 */
const DB_NAME = 'odq'
const STORE = 'pending_positions'
const MAX_QUEUE = 2000

interface QueuedSample extends PositionSampleInput {
  id?: number
  session_id: string
}

function open(): Promise<IDBDatabase> {
  return new Promise((resolve, reject) => {
    const req = indexedDB.open(DB_NAME, 1)
    req.onupgradeneeded = () => {
      const store = req.result.createObjectStore(STORE, { keyPath: 'id', autoIncrement: true })
      store.createIndex('session_id', 'session_id')
    }
    req.onsuccess = () => resolve(req.result)
    req.onerror = () => reject(req.error)
  })
}

function tx<T>(mode: IDBTransactionMode, fn: (s: IDBObjectStore) => IDBRequest<T>): Promise<T> {
  return open().then(
    (db) =>
      new Promise<T>((resolve, reject) => {
        const t = db.transaction(STORE, mode)
        const req = fn(t.objectStore(STORE))
        t.oncomplete = () => {
          resolve(req.result)
          db.close()
        }
        t.onerror = () => reject(t.error)
      }),
  )
}

export async function enqueue(sessionId: string, samples: PositionSampleInput[]): Promise<void> {
  const count = await tx('readonly', (s) => s.count())
  if (count >= MAX_QUEUE) return // evita encher o armazenamento do aparelho
  const db = await open()
  await new Promise<void>((resolve, reject) => {
    const t = db.transaction(STORE, 'readwrite')
    const store = t.objectStore(STORE)
    samples.forEach((s) => store.add({ ...s, offline: true, session_id: sessionId } satisfies QueuedSample))
    t.oncomplete = () => resolve()
    t.onerror = () => reject(t.error)
  })
  db.close()
}

export async function peek(sessionId: string, limit = 100): Promise<QueuedSample[]> {
  const all = await tx<QueuedSample[]>('readonly', (s) => s.index('session_id').getAll(sessionId, limit))
  return all
}

export async function remove(ids: number[]): Promise<void> {
  if (!ids.length) return
  const db = await open()
  await new Promise<void>((resolve, reject) => {
    const t = db.transaction(STORE, 'readwrite')
    ids.forEach((id) => t.objectStore(STORE).delete(id))
    t.oncomplete = () => resolve()
    t.onerror = () => reject(t.error)
  })
  db.close()
}

export async function pendingCount(sessionId: string): Promise<number> {
  return tx('readonly', (s) => s.index('session_id').count(sessionId))
}

export async function clearSession(sessionId: string): Promise<void> {
  const items = await peek(sessionId, MAX_QUEUE)
  await remove(items.map((i) => i.id!).filter(Boolean))
}
