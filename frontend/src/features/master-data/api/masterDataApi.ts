import { api } from '../../../lib/api/client'

export async function saveMasterDataResource(endpoint: string, method: string, payload: Record<string, unknown>) {
  return api(endpoint, { method, body: JSON.stringify(payload) })
}
