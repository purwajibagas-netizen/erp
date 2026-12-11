import { useCallback, useEffect, type Dispatch, type SetStateAction } from 'react'
import { api, type ApiResult } from '../../../lib/api/client'

type Row = Record<string, unknown> & { id?: number }
type LoaderArgs = {
  canInbox: boolean
  canViewDefinitions: boolean
  canManageDefinitions: boolean
  canSeeRoles: boolean
  setTasks: Dispatch<SetStateAction<Row[]>>
  setDefinitions: Dispatch<SetStateAction<Row[]>>
  setRoles: Dispatch<SetStateAction<Row[]>>
  setLoading: Dispatch<SetStateAction<boolean>>
  setError: Dispatch<SetStateAction<string>>
}

export function useApprovalLoader(args: LoaderArgs) {
  const { canInbox, canViewDefinitions, canManageDefinitions, canSeeRoles, setTasks, setDefinitions, setRoles, setLoading, setError } = args

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const requests: Promise<ApiResult>[] = []
      if (canInbox) requests.push(api('/api/v1/workflow/approval-inbox'))
      if (canViewDefinitions) requests.push(api('/api/v1/workflow/definitions'))
      if (canManageDefinitions && canSeeRoles) requests.push(api('/api/v1/identity/roles'))
      const results = await Promise.all(requests)
      let index = 0
      if (canInbox) {
        const result = results[index++]
        const page = result.data as { data?: Row[] } | undefined
        setTasks(Array.isArray(page?.data) ? page.data : [])
      } else setTasks([])
      if (canViewDefinitions) {
        const result = results[index++]
        const page = result.data as { data?: Row[] } | undefined
        setDefinitions(Array.isArray(page?.data) ? page.data : [])
      } else setDefinitions([])
      if (canManageDefinitions && canSeeRoles) {
        const result = results[index++]
        const data = result.data as { roles?: Row[] } | undefined
        setRoles(Array.isArray(data?.roles) ? data.roles : [])
      } else setRoles([])
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Gagal memuat data approval.')
    } finally {
      setLoading(false)
    }
  }, [canInbox, canViewDefinitions, canManageDefinitions, canSeeRoles, setTasks, setDefinitions, setRoles, setLoading, setError])

  useEffect(() => { void load() }, [load])
  return load
}
