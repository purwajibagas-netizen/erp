import { api } from '../../../lib/api/client'

export async function createSalesPurchasingOrder(endpoint: string, body: string, idempotencyKey: string) {
  return api(endpoint, { method: 'POST', body, headers: { 'Idempotency-Key': idempotencyKey } })
}

export async function submitSalesPurchasingApproval(body: string, idempotencyKey: string) {
  return api('/api/v1/workflow/approval-requests', { method: 'POST', body, headers: { 'Idempotency-Key': idempotencyKey } })
}
