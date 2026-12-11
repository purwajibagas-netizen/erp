import { api } from '../../../lib/api/client'

export async function recordApprovalDecision(requestId: number, action: 'approve' | 'reject' | 'request-changes', comment: string) {
  return api(`/api/v1/workflow/approval-requests/${requestId}/${action}`, { method: 'POST', body: JSON.stringify({ comment }) })
}

export async function publishApprovalVersion(versionId: number) {
  return api(`/api/v1/workflow/versions/${versionId}/publish`, { method: 'POST' })
}

export async function saveApprovalDefinition(endpoint: string, payload: Record<string, unknown>, idempotencyKey: string) {
  return api(endpoint, { method: 'POST', body: JSON.stringify(payload), headers: { 'Idempotency-Key': idempotencyKey } })
}
