import { useCallback, useEffect, type Dispatch, type SetStateAction } from 'react'
import type { Row } from '../types/order'
import { api } from '../../../lib/api/client'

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
      setRows(Array.isArray(orders.data) ? orders.data as Row[] : [])
      setBranches((Array.isArray(branches.data) ? branches.data as Row[] : []).filter(row => row.is_active))
      setPartners((Array.isArray(partners.data) ? partners.data as Row[] : []).filter(row => row.is_active))
      setProducts((Array.isArray(products.data) ? products.data as Row[] : []).filter(row => row.is_active && (sales ? row.is_sellable : row.is_purchasable)))
      setVariants(Array.isArray(variants.data) ? variants.data as Row[] : [])
      setUnits((Array.isArray(units.data) ? units.data as Row[] : []).filter(row => row.is_active))
      setCurrencies((Array.isArray(currencies.data) ? currencies.data as Row[] : []).filter(row => row.is_active))
      setWarehouses((Array.isArray(warehouses.data) ? warehouses.data as Row[] : []).filter(row => row.is_active))
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Gagal memuat transaksi dan referensi.')
    } finally {
      setLoading(false)
    }
  }, [endpoint, sales, canView, setRows, setBranches, setPartners, setProducts, setVariants, setUnits, setCurrencies, setWarehouses, setLoading, setError, setVariantsUnavailable])

  useEffect(() => { void load() }, [load])
  return load
}
