import { useCallback, useEffect } from 'react'
import type { Dispatch, SetStateAction } from 'react'
import type { Row } from '../types/master-data'
import { api } from '../../../lib/api/client'
import { endpoints } from '../api/masterDataEndpoints'

type Pagination={current_page:number;last_page:number;total:number}
type Args={tab:'products'|'categories'|'brands'|'units'|'conversions'|'variants'|'barcodes'|'batch';pageNumber:number;setRows:Dispatch<SetStateAction<Row[]>>;setProductOptions:Dispatch<SetStateAction<Row[]>>;setCategories:Dispatch<SetStateAction<Row[]>>;setBrands:Dispatch<SetStateAction<Row[]>>;setUnits:Dispatch<SetStateAction<Row[]>>;setPagination:Dispatch<SetStateAction<Pagination>>;setLoading:Dispatch<SetStateAction<boolean>>;setError:Dispatch<SetStateAction<string>>}
export function useMasterDataLoader(args:Args){
 const {tab,pageNumber,setRows,setProductOptions,setCategories,setBrands,setUnits,setPagination,setLoading,setError}=args
 const load=useCallback(async()=>{
  setLoading(true);setError('')
  try{const result=await api(endpoints[tab]+'?page='+pageNumber);setRows(Array.isArray(result.data)?result.data as Row[]:[]);setPagination(result.meta?.pagination??{current_page:1,last_page:1,total:0})
   if(tab==='products'||tab==='categories'){const r=await api('/api/v1/master-data/categories');setCategories(Array.isArray(r.data)?r.data as Row[]:[])}
   if(['products','variants','barcodes','batch'].includes(tab)){const [b,u,p]=await Promise.all([api('/api/v1/master-data/brands'),api('/api/v1/master-data/units'),api('/api/v1/master-data/products')]);setBrands(Array.isArray(b.data)?b.data as Row[]:[]);setUnits(Array.isArray(u.data)?u.data as Row[]:[]);setProductOptions(Array.isArray(p.data)?p.data as Row[]:[])}
   if(tab==='conversions'){const r=await api('/api/v1/master-data/units');setUnits(Array.isArray(r.data)?r.data as Row[]:[])}
  }catch(e){setError(e instanceof Error?e.message:'Gagal memuat master data.')}finally{setLoading(false)}
 },[tab,pageNumber,setRows,setProductOptions,setCategories,setBrands,setUnits,setPagination,setLoading,setError])
 useEffect(()=>{void load()},[load])
 return load
}
