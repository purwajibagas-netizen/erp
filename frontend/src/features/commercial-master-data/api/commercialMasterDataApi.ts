import { api } from '../../../lib/api/client'

export async function saveCommercialResource(endpoint: string, method: 'POST' | 'PATCH', payload: Record<string, unknown>) {
  return api(endpoint, { method, body: JSON.stringify(payload) })
}

export async function savePriceListItem(priceListId: string, itemId: number | null, payload: Record<string, unknown>) {
  const endpoint = `/api/v1/master-data/price-lists/${priceListId}/items${itemId !== null ? `/${itemId}` : ''}`
  return api(endpoint, { method: itemId !== null ? 'PATCH' : 'POST', body: JSON.stringify(payload) })
}

export async function loadPriceListEditorData(priceListId: string) {
  return Promise.all([
    api(`/api/v1/master-data/price-lists/${priceListId}/items`),
    api('/api/v1/master-data/products'),
    api('/api/v1/master-data/variants'),
    api('/api/v1/master-data/units'),
  ])
}
