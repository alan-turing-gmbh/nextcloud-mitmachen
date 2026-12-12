// Zugriff auf die JSON-API (gleicher Server, kein CORS): bisher Phoenix,
// in der Nextcloud die App „Mitmachen“.
import { BASIS } from './basis'

export class ApiError extends Error {
  status: number
  body: Record<string, unknown>
  constructor(status: number, body: Record<string, unknown>) {
    super(`API ${status}`)
    this.status = status
    this.body = body
  }
}

export async function api<T>(path: string, options: { method?: string; body?: unknown } = {}): Promise<T> {
  const method = options.method ?? 'GET'
  // Ändernde Anfragen schicken immer JSON (das Backend verlangt es, Schutz vor CSRF).
  // „OCS-APIRequest“ ist der Weg der Nextcloud dafür: Fremde Seiten können diesen Kopf nicht setzen.
  const sendsJson = method !== 'GET'
  const headers: Record<string, string> = { accept: 'application/json', 'OCS-APIRequest': 'true' }
  if (sendsJson) headers['content-type'] = 'application/json'
  const res = await fetch(`${BASIS}/api${path}`, {
    method,
    credentials: 'same-origin',
    headers,
    body: sendsJson ? JSON.stringify(options.body ?? {}) : undefined,
  })
  const text = await res.text()
  let data: Record<string, unknown> = {}
  try {
    data = text ? JSON.parse(text) : {}
  } catch {
    // Keine JSON-Antwort (z. B. Fehlerseite eines Proxys)
    data = {}
  }
  if (!res.ok) throw new ApiError(res.status, data)
  return data as T
}
