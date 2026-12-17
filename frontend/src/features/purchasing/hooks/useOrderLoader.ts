import { useCallback, useEffect, type Dispatch, type SetStateAction } from 'react'
import type { Row } from '../types/order'
import { api } from '../../../lib/api/client'
import { collectionRows } from '../utils/response'

type LoaderArgs = {
  endpoint: string
  canView: boolean
  setRows: Dispatch<SetStateAction<Row[]>>
  setBranches: Dispatch<SetStateAction<Row[]>>
  setPartners: Dispatch<SetStateAction<Row[]>>
  setProducts: Dispatch<SetStateAction<Row[]>>
  setVariants: Dispatch<SetStateAction<Row[]>>
  setUnits: Dispatch<SetStateAction<Row[]>>
  setCurrencies: Dispatch<SetStateAction<Row[]>>
  setWarehouses: Dispatch<SetStateAction<Row[]>>
  setLoading: Dispatch<SetStateAction<boolean>>
  setError: Dispatch<SetStateAction<string>>
  setVariantsUnavailable: Dispatch<SetStateAction<boolean>>
}

export function useOrderLoader(args: LoaderArgs) {
  const { endpoint, canView, setRows, setBranches, setPartners, setProducts, setVariants, setUnits, setCurrencies, setWarehouses, setLoading, setError, setVariantsUnavailable } = args

  const sales = false
  const load = useCallback(async () => {
    if (!canView) return
    setLoading(true)
    setError('')
    try {
      setVariantsUnavailable(false)
      const variantRequest = !sales
        ? api('/api/v1/master-data/variants').catch(() => {
            setVariantsUnavailable(true)
            return { data: [] as Row[] }
          })
        : Promise.resolve({ data: [] as Row[] })
      const [orders, branches, partners, products, variants, units, currencies, warehouses] = await Promise.all([
        api(endpoint),
        api('/api/v1/organization/branches'),
        api(sales ? '/api/v1/master-data/customers' : '/api/v1/master-data/suppliers'),
        api('/api/v1/master-data/products'),
        variantRequest,
        api('/api/v1/master-data/units'),
        api('/api/v1/organization/currencies'),
        api('/api/v1/organization/warehouses'),
      ])
      setRows(collectionRows<Row>(orders.data))
      setBranches(collectionRows<Row>(branches.data).filter(row => row.is_active))
      setPartners(collectionRows<Row>(partners.data).filter(row => row.is_active))
      setProducts(collectionRows<Row>(products.data).filter(row => row.is_active && (sales ? row.is_sellable : row.is_purchasable)))
      setVariants(Array.isArray(variants.data) ? variants.data as Row[] : [])
      setUnits(collectionRows<Row>(units.data).filter(row => row.is_active))
      setCurrencies(collectionRows<Row>(currencies.data).filter(row => row.is_active))
      setWarehouses(collectionRows<Row>(warehouses.data).filter(row => row.is_active))
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Gagal memuat transaksi dan referensi.')
    } finally {
      setLoading(false)
    }
  }, [endpoint, sales, canView, setRows, setBranches, setPartners, setProducts, setVariants, setUnits, setCurrencies, setWarehouses, setLoading, setError, setVariantsUnavailable])

  useEffect(() => { void load() }, [load])
  return load
}
