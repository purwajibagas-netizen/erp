import { useCallback, useEffect } from 'react'
import type { Dispatch, SetStateAction } from 'react'
import type { Row } from '../types/master-data'
import { api } from '../../../lib/api/client'
import { endpoints } from '../api/masterDataEndpoints'

type Pagination={current_page:number;last_page:number;total:number}
type Args={productCreatePage?:boolean;tab:'products'|'categories'|'brands'|'units'|'conversions'|'variants'|'barcodes'|'batch';pageNumber:number;setRows:Dispatch<SetStateAction<Row[]>>;setProductOptions:Dispatch<SetStateAction<Row[]>>;setCategories:Dispatch<SetStateAction<Row[]>>;setBrands:Dispatch<SetStateAction<Row[]>>;setUnits:Dispatch<SetStateAction<Row[]>>;setPagination:Dispatch<SetStateAction<Pagination>>;setLoading:Dispatch<SetStateAction<boolean>>;setError:Dispatch<SetStateAction<string>>}
export function useMasterDataLoader(args:Args){
 const {productCreatePage=false,tab,pageNumber,setRows,setProductOptions,setCategories,setBrands,setUnits,setPagination,setLoading,setError}=args
 const load=useCallback(async()=>{
  setLoading(true);setError('')
  try{
   if(productCreatePage){
    const [categoryResponse,brandResponse,unitResponse]=await Promise.all([
     api(endpoints.categories),
     api(endpoints.brands),
     api(endpoints.units),
    ])
    setRows([])
    setProductOptions([])
    setCategories(Array.isArray(categoryResponse.data)?categoryResponse.data as Row[]:[])
    setBrands(Array.isArray(brandResponse.data)?brandResponse.data as Row[]:[])
    setUnits(Array.isArray(unitResponse.data)?unitResponse.data as Row[]:[])
    setPagination({current_page:1,last_page:1,total:0})
    return
   }
   const result=await api(endpoints[tab]+'?page='+pageNumber)
   const resultRows=Array.isArray(result.data)?result.data as Row[]:[]
   setRows(resultRows)
   setPagination(result.meta?.pagination??{current_page:1,last_page:1,total:0})
   if(tab==='products'||tab==='categories'){
    const categoryResponse=await api(endpoints.categories)
    setCategories(Array.isArray(categoryResponse.data)?categoryResponse.data as Row[]:[])
   }
   if(tab==='products'){
    const [brandResponse,unitResponse]=await Promise.all([api(endpoints.brands),api(endpoints.units)])
    setBrands(Array.isArray(brandResponse.data)?brandResponse.data as Row[]:[])
    setUnits(Array.isArray(unitResponse.data)?unitResponse.data as Row[]:[])
    setProductOptions(resultRows)
   }else if(['variants','barcodes','batch'].includes(tab)){
    const [brandResponse,unitResponse,productResponse]=await Promise.all([api(endpoints.brands),api(endpoints.units),api(endpoints.products)])
    setBrands(Array.isArray(brandResponse.data)?brandResponse.data as Row[]:[])
    setUnits(Array.isArray(unitResponse.data)?unitResponse.data as Row[]:[])
    setProductOptions(Array.isArray(productResponse.data)?productResponse.data as Row[]:[])
   }else if(tab==='conversions'){
    const unitResponse=await api(endpoints.units)
    setUnits(Array.isArray(unitResponse.data)?unitResponse.data as Row[]:[])
   }
  }catch(e){setError(e instanceof Error?e.message:'Gagal memuat master data.')}finally{setLoading(false)}
 },[productCreatePage,tab,pageNumber,setRows,setProductOptions,setCategories,setBrands,setUnits,setPagination,setLoading,setError])
 useEffect(()=>{void load()},[load])
 return load
}
