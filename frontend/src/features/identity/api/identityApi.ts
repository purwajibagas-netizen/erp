import { api } from '../../../lib/api/client'

export async function saveIdentityResource(endpoint: string, method: 'POST' | 'PATCH', payload: Record<string, unknown>) {
  return api(endpoint, { method, body: JSON.stringify(payload) })
}
