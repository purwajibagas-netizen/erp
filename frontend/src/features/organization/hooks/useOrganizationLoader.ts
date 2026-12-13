import { useCallback, useEffect, type Dispatch, type SetStateAction } from 'react'
import type { ModuleConfig, Profile, Row } from '../types/organization'
import { api } from '../../../lib/api/client'

type Pagination = { current_page: number; last_page: number; total: number }
type LoaderArgs = {
  tab: string
  pageNumber: number
  config: ModuleConfig | undefined
  setProfile: Dispatch<SetStateAction<Profile>>
  setRows: Dispatch<SetStateAction<Row[]>>
  setPagination: Dispatch<SetStateAction<Pagination>>
  setLoading: Dispatch<SetStateAction<boolean>>
  setError: Dispatch<SetStateAction<string>>
  setNotice: Dispatch<SetStateAction<string>>
  setBranches: Dispatch<SetStateAction<Row[]>>
  setCurrencies: Dispatch<SetStateAction<Row[]>>
  financialYears: Row[]
  setFinancialYears: Dispatch<SetStateAction<Row[]>>
  selectedYear: number | null
  setPeriods: Dispatch<SetStateAction<Row[]>>
}

export function useOrganizationLoader(args: LoaderArgs) {
  const { tab, pageNumber, config, setProfile, setRows, setPagination, setLoading, setError, setNotice, setBranches, setCurrencies, setFinancialYears, selectedYear, setPeriods } = args

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    setNotice('')
    try {
      if (tab === 'profile') {
        const result = await api('/api/v1/organization/profile')
        setProfile(((result.data as { profile: Profile }).profile) ?? {})
      } else if (tab === 'periods' || tab === 'years') {
        const result = await api(`/api/v1/organization/financial-years?page=${pageNumber}`)
        setRows(Array.isArray(result.data) ? result.data as Row[] : [])
        setPagination(result.meta?.pagination ?? { current_page: 1, last_page: 1, total: 0 })
      } else if (config) {
        const result = await api(`${config.endpoint}?page=${pageNumber}`)
        setRows(Array.isArray(result.data) ? result.data as Row[] : [])
        setPagination(result.meta?.pagination ?? { current_page: 1, last_page: 1, total: 0 })
      }
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Gagal memuat data.')
    } finally {
      setLoading(false)
    }
  }, [tab, config, pageNumber, setProfile, setRows, setPagination, setLoading, setError, setNotice])

  useEffect(() => { void load() }, [load])

  useEffect(() => {
    let active = true
    const tasks: Promise<void>[] = []
    if (tab === 'warehouses' || tab === 'profile' || tab === 'sequences') {
      tasks.push(api('/api/v1/organization/branches').then(result => {
        if (active) setBranches(Array.isArray(result.data) ? result.data as Row[] : [])
      }))
    }
    if (tab === 'rates' || tab === 'profile') {
      tasks.push(api('/api/v1/organization/currencies').then(result => {
        if (active) setCurrencies(Array.isArray(result.data) ? result.data as Row[] : [])
      }))
    }
    if (tab === 'sequences') {
      tasks.push(api('/api/v1/organization/financial-years').then(result => {
        if (active) setFinancialYears(Array.isArray(result.data) ? result.data as Row[] : [])
      }))
    }
    Promise.all(tasks).catch(cause => {
      if (active) setError(cause instanceof Error ? cause.message : 'Gagal memuat referensi.')
    })
    return () => { active = false }
  }, [tab, setBranches, setCurrencies, setFinancialYears, setError])

  useEffect(() => {
    if (tab !== 'periods' || !selectedYear) return
    let active = true
    api(`/api/v1/organization/financial-years/${selectedYear}/periods`)
      .then(result => {
        if (active) setPeriods((result.data as { periods: Row[] }).periods ?? [])
      })
      .catch(cause => {
        if (active) setError(cause instanceof Error ? cause.message : 'Gagal memuat periode.')
      })
    return () => { active = false }
  }, [tab, selectedYear, setPeriods, setError])

  return load
}
