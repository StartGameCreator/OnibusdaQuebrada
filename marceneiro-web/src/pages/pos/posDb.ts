/**
 * Armazenamento local do PDV (IndexedDB, seção 34): catálogo sincronizado, rascunho do carrinho e fila de vendas feitas sem internet.
 * Cada venda tem um client_uuid: reenviar é seguro (o servidor devolve a mesma venda). Nada aqui guarda dado de cartão.
 */
const DB_NAME = 'mc-pdv'
const VERSION = 1

function open(): Promise<IDBDatabase> {
  return new Promise((resolve, reject) => {
    const req = indexedDB.open(DB_NAME, VERSION)
    req.onupgradeneeded = () => {
      const db = req.result
      if (!db.objectStoreNames.contains('kv')) db.createObjectStore('kv')
      if (!db.objectStoreNames.contains('queue')) db.createObjectStore('queue', { keyPath: 'client_uuid' })
    }
    req.onsuccess = () => resolve(req.result)
    req.onerror = () => reject(req.error)
  })
}

async function tx<T>(store: string, mode: IDBTransactionMode, fn: (s: IDBObjectStore) => IDBRequest<T>): Promise<T> {
  const db = await open()
  return new Promise<T>((resolve, reject) => {
    const t = db.transaction(store, mode)
    const r = fn(t.objectStore(store))
    t.oncomplete = () => { resolve(r.result); db.close() }
    t.onerror = () => { reject(t.error); db.close() }
  })
}

export const kvGet = <T>(key: string) => tx<T | undefined>('kv', 'readonly', (s) => s.get(key) as IDBRequest<T | undefined>).catch(() => undefined)
export const kvSet = (key: string, value: unknown) => tx('kv', 'readwrite', (s) => s.put(value, key)).catch(() => undefined)

export interface QueuedSale { client_uuid: string; workshop_id: number; body: Record<string, unknown>; queued_at: string; code_hint: string; total_cents: number; error?: string | null }
export const queueAdd = (q: QueuedSale) => tx('queue', 'readwrite', (s) => s.put(q))
export const queueAll = () => tx<QueuedSale[]>('queue', 'readonly', (s) => s.getAll() as IDBRequest<QueuedSale[]>).catch(() => [] as QueuedSale[])
export const queueDel = (uuid: string) => tx('queue', 'readwrite', (s) => s.delete(uuid))

export const uuid = () => (crypto.randomUUID ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
  const r = (crypto.getRandomValues(new Uint8Array(1))[0] & 15)
  return (c === 'x' ? r : (r & 3) | 8).toString(16)
}))
