import { useCallback, useEffect } from 'react'
import type { Dispatch, SetStateAction } from 'react'
import type { Row, IdentityRole, IdentityPermission, IdentityUser } from '../types/identity'
import { api } from '../../../lib/api/client'
import { endpoints } from '../api/identityEndpoints'

type Args={canViewUsers:boolean;canViewRoles:boolean;canManageUsers:boolean;setUsers:Dispatch<SetStateAction<IdentityUser[]>>;setRoles:Dispatch<SetStateAction<IdentityRole[]>>;setPermissions:Dispatch<SetStateAction<IdentityPermission[]>>;setBranches:Dispatch<SetStateAction<Row[]>>;setWarehouses:Dispatch<SetStateAction<Row[]>>;setLoading:Dispatch<SetStateAction<boolean>>;setError:Dispatch<SetStateAction<string>>}
export function useIdentityLoader(args:Args){
 const {canViewUsers,canViewRoles,canManageUsers,setUsers,setRoles,setPermissions,setBranches,setWarehouses,setLoading,setError}=args
 const load=useCallback(async()=>{
    setLoading(true);setError('')
    try{
      const tasks:Promise<void>[]=[]
      if(canViewUsers)tasks.push(api(endpoints.users).then(r=>setUsers((r.data as IdentityUser[])??[])))
      if(canViewRoles)tasks.push(Promise.all([api(endpoints.roles),api(endpoints.permissions)]).then(([a,b])=>{setRoles(((a.data as {roles:IdentityRole[]}).roles)??[]);setPermissions(((b.data as {permissions:IdentityPermission[]}).permissions)??[])}))
      if(canManageUsers)tasks.push(api(endpoints.scopes).then(r=>{const d=r.data as {branches:Row[];warehouses:Row[]};setBranches(d.branches??[]);setWarehouses(d.warehouses??[])}))
      await Promise.all(tasks)
    }catch(e){setError(e instanceof Error?e.message:'Gagal memuat administrasi akses.')}
    finally{setLoading(false)}
  },[canViewUsers,canViewRoles,canManageUsers,setUsers,setRoles,setPermissions,setBranches,setWarehouses,setLoading,setError])
  useEffect(()=>{void load()},[load])
 return load
}
