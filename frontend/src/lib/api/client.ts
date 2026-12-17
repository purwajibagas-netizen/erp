export type ApiResult = {
  data?: unknown
  message?: string
  errors?: Record<string, string[]>
  meta?: {
    pagination?: { current_page: number; last_page: number; total: number }
    unread_count?: number
    timestamp?: string
  }
}

export const API_BASE_URL = import.meta.env.VITE_API_BASE_URL ?? ''

function xsrfToken(): string {
  const value = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))
  return value ? decodeURIComponent(value.slice(11)) : ''
}

export async function api(path: string, init: RequestInit = {}): Promise<ApiResult> {
  const method = (init.method ?? 'GET').toUpperCase()
  const response = await fetch(API_BASE_URL + path, {
    ...init,
    credentials: 'include',
    headers: {
      Accept: 'application/json',
      ...(method !== 'GET'
        ? { ...(init.body instanceof FormData ? {} : { 'Content-Type': 'application/json' }), 'X-XSRF-TOKEN': xsrfToken() }
        : {}),
      ...init.headers,
    },
  })
  const body = await response.json().catch(() => ({})) as ApiResult
  if (!response.ok) {
    if (response.status === 401) throw new Error('HTTP 401')
    const validation = body.errors ? Object.values(body.errors).flat()[0] : undefined
    throw new Error(validation ?? body.message ?? `Permintaan gagal (HTTP ${response.status}).`)
  }
  return body
}
