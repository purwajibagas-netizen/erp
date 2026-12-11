import { useCallback, useEffect } from 'react'
import type { Dispatch, SetStateAction } from 'react'
import type { Row } from '../types/commercial-master-data'
import { api } from '../../../lib/api/client'
import { endpoints } from '../api/commercialMasterDataEndpoints'

type Pagination={current_page:number;last_page:number;total:number}
type Args={tab:'customerGroups'|'customers'|'supplierGroups'|'suppliers'|'supplierProducts'|'priceLists';pageNumber:number;setRows:Dispatch<SetStateAction<Row[]>>;setGroups:Dispatch<SetStateAction<Row[]>>;setSuppliers:Dispatch<SetStateAction<Row[]>>;setProducts:Dispatch<SetStateAction<Row[]>>;setCurrencies:Dispatch<SetStateAction<Row[]>>;setPagination:Dispatch<SetStateAction<Pagination>>;setLoading:Dispatch<SetStateAction<boolean>>;setError:Dispatch<SetStateAction<string>>}
export function useCommercialMasterDataLoader(args:Args){
 const {tab,pageNumber,setRows,setGroups,setSuppliers,setProducts,setCurrencies,setPagination,setLoading,setError}=args
 const load=useCallback(async()=>{setLoading(true);setError('');try{
  const r=await api(endpoints[tab]+'?page='+pageNumber);setRows(Array.isArray(r.data)?r.data as Row[]:[]);setPagination(r.meta?.pagination??{current_page:1,last_page:1,total:0})
  if(tab==='customers'||tab==='customerGroups'){const g=await api(endpoints.customerGroups);setGroups(Array.isArray(g.data)?g.data as Row[]:[])}
  if(tab==='suppliers'||tab==='supplierGroups'){const g=await api(endpoints.supplierGroups);setGroups(Array.isArray(g.data)?g.data as Row[]:[])}
  if(tab==='supplierProducts'){const [s,p]=await Promise.all([api(endpoints.suppliers),api('/api/v1/master-data/products')]);setSuppliers(Array.isArray(s.data)?s.data as Row[]:[]);setProducts(Array.isArray(p.data)?p.data as Row[]:[])}
  if(tab==='priceLists'){const q=await api('/api/v1/organization/currencies');setCurrencies(Array.isArray(q.data)?q.data as Row[]:[])}
 }catch(e){setError(e instanceof Error?e.message:'Gagal memuat master data komersial.')}finally{setLoading(false)}},[tab,pageNumber,setRows,setGroups,setSuppliers,setProducts,setCurrencies,setPagination,setLoading,setError])
 useEffect(()=>{void load()},[load])
 return load
}
