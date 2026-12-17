import type { ApiResult } from '../../../lib/api/client'

/**
 * Extract rows from the ERP API envelope. Paginator metadata is exposed
 * separately in meta.pagination; the backend flattens paginator items into data.
 */
export function collectionRows<T>(value: unknown): T[] {
  if (Array.isArray(value)) return value as T[]
  if (value && typeof value === 'object') {
    const nested = (value as { data?: unknown }).data
    if (Array.isArray(nested)) return nested as T[]
  }
  return []
}

/**
 * Read every page from endpoints using the standard ERP API pagination envelope.
 * The caller supplies the endpoint loader so query parameters and authorization
 * remain owned by the feature using the helper.
 */
export async function allCollectionRows<T>(
  loadPage: (page: number) => Promise<ApiResult>,
): Promise<T[]> {
  const first = await loadPage(1)
  const rows = collectionRows<T>(first.data)
  const lastPage = Math.max(1, Number(first.meta?.pagination?.last_page ?? 1))
  if (lastPage === 1) return rows

  const remaining = await Promise.all(
    Array.from({ length: lastPage - 1 }, (_, index) => loadPage(index + 2)),
  )
  return rows.concat(...remaining.map(result => collectionRows<T>(result.data)))
}
