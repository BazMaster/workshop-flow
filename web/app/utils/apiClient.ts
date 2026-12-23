import type { Conflict } from '~/types/api'

/**
 * Every request ends in one of these results, so a screen decides what to do with a problem and
 * TypeScript does not let it forget one.
 */
export type ApiFailure =
  | { ok: false, kind: 'conflict', message: string, conflict: Conflict }
  | { ok: false, kind: 'invalid', message: string, errors: Record<string, string[]> }
  | { ok: false, kind: 'signed_out' | 'forbidden' | 'not_found' | 'too_many' | 'network' | 'server', message: string }

export type ApiResult<T> = { ok: true, data: T } | ApiFailure

export type ApiMethod = 'GET' | 'POST' | 'PUT' | 'DELETE'

export interface SendOptions {
  method: ApiMethod
  headers: Record<string, string>
  body?: Record<string, unknown> | FormData
  credentials: 'same-origin'
}

export interface ApiClientParts {
  /** Sends the request, rejects with `status` and `data` when the answer is an error. */
  send: (path: string, options: SendOptions) => Promise<unknown>
  /** The value of `document.cookie`. */
  cookies: () => string
  onSignedOut: () => void
}

export interface ApiClient {
  get: <T>(path: string) => Promise<ApiResult<T>>
  post: <T>(path: string, body?: SendOptions['body']) => Promise<ApiResult<T>>
  put: <T>(path: string, body: SendOptions['body']) => Promise<ApiResult<T>>
  delete: <T>(path: string) => Promise<ApiResult<T>>
}

const NETWORK_MESSAGE = 'The server cannot be reached. Nothing was saved. Check the connection and try again.'

export function readXsrfToken(cookies: string): string | null {
  const pair = cookies.split('; ').find(cookie => cookie.startsWith('XSRF-TOKEN='))
  return pair ? decodeURIComponent(pair.slice('XSRF-TOKEN='.length)) : null
}

function toFailure(error: unknown): ApiFailure {
  const { status, data } = error as { status?: number, data?: Partial<Conflict> & { errors?: Record<string, string[]> } }
  const message = data?.message || 'Something went wrong on the server. Try again.'

  if (!status) return { ok: false, kind: 'network', message: NETWORK_MESSAGE }
  if (status === 409 && data?.order) return { ok: false, kind: 'conflict', message, conflict: data as Conflict }
  if (status === 422) return { ok: false, kind: 'invalid', message, errors: data?.errors ?? {} }
  if (status === 401) return { ok: false, kind: 'signed_out', message: 'Your session has ended. Sign in again.' }
  if (status === 403) return { ok: false, kind: 'forbidden', message }
  if (status === 404) return { ok: false, kind: 'not_found', message }
  if (status === 429) return { ok: false, kind: 'too_many', message }
  return { ok: false, kind: 'server', message }
}

export function createApiClient(parts: ApiClientParts): ApiClient {
  function sendOnce(path: string, method: ApiMethod, body?: SendOptions['body']): Promise<unknown> {
    const headers: Record<string, string> = { Accept: 'application/json' }
    if (method !== 'GET') {
      const token = readXsrfToken(parts.cookies())
      if (token) headers['X-XSRF-TOKEN'] = token
    }
    return parts.send(path, { method, headers, body, credentials: 'same-origin' })
  }

  async function request<T>(method: ApiMethod, path: string, body?: SendOptions['body']): Promise<ApiResult<T>> {
    try {
      try {
        return { ok: true, data: await sendOnce(path, method, body) as T }
      }
      catch (error) {
        // 419 means that the token is old. Reading the session sets a new cookie. One retry only.
        if ((error as { status?: number }).status !== 419) throw error
        await sendOnce('/api/session', 'GET')
        return { ok: true, data: await sendOnce(path, method, body) as T }
      }
    }
    catch (error) {
      const failure = toFailure(error)
      if (failure.kind === 'signed_out') parts.onSignedOut()
      return failure
    }
  }

  return {
    get: path => request('GET', path),
    post: (path, body) => request('POST', path, body),
    put: (path, body) => request('PUT', path, body),
    delete: path => request('DELETE', path),
  }
}
