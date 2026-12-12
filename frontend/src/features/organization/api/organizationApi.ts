import { api } from '../../../lib/api/client'
import type { Profile } from '../types/organization'

export async function updateOrganizationProfile(payload: Record<string, unknown>) {
  return api('/api/v1/organization/profile', { method: 'PUT', body: JSON.stringify(payload) })
}

export async function saveOrganizationResource(endpoint: string, method: 'POST' | 'PATCH', payload: Record<string, unknown>) {
  return api(endpoint, { method, body: JSON.stringify(payload) })
}

export async function createFinancialPeriod(yearId: number, payload: Record<string, string>) {
  return api(`/api/v1/organization/financial-years/${yearId}/periods`, { method: 'POST', body: JSON.stringify(payload) })
}

export function organizationProfileFromResponse(data: unknown): Profile {
  return ((data as { profile: Profile }).profile)
}
