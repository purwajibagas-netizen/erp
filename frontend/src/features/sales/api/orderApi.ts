import { api } from '../../../lib/api/client'

export async function createOrder(endpoint: string, body: string, idempotencyKey: string) {
  return api(endpoint, { method: 'POST', body, headers: { 'Idempotency-Key': idempotencyKey } })
}

export async function updateOrder(endpoint: string, id: string, body: string, idempotencyKey: string) {\n  return api(`${endpoint}/${id}`, { method: 'PUT', body, headers: { 'Idempotency-Key': idempotencyKey } })\n}\n\nexport async function submitApproval(body: string, idempotencyKey: string) {
  return api('/api/v1/workflow/approval-requests', { method: 'POST', body, headers: { 'Idempotency-Key': idempotencyKey } })
}
