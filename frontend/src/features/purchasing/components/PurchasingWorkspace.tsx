import { useEffect, useRef, useState } from 'react'
import type { FormEvent } from 'react'
import type { ApiUser, Row, OrderLine } from '../types/order'
import { useOrderLoader } from '../hooks/useOrderLoader'
import { createOrder, updateOrder, submitApproval as submitApprovalRequest } from '../api/orderApi'
import '../styles/order.css'
import { orderEndpoint } from '../api/orderEndpoint'
import { GoodsReceiptWorkspace } from './GoodsReceiptWorkspace'



export function PurchasingWorkspace({user}:{user:ApiUser}){
 const sales=false
 const permission=sales?'sales.orders':'purchasing.orders'
 const canView=user.is_super_admin||user.permissions.includes(permission+'.view')
 const canManage=user.is_super_admin||user.permissions.includes(permission+'.manage')
 const canSubmitApproval=user.is_super_admin||user.permissions.includes('workflow.requests.submit')
 const canViewReceipts=user.is_super_admin||user.permissions.includes('purchasing.receipts.view')
 const canManageReceipts=user.is_super_admin||user.permissions.includes('purchasing.receipts.manage')
 const endpoint=orderEndpoint
 const [rows,setRows]=useState<Row[]>([]),[branches,setBranches]=useState<Row[]>([]),[partners,setPartners]=useState<Row[]>([]),[products,setProducts]=useState<Row[]>([]),[variants,setVariants]=useState<Row[]>([]),[units,setUnits]=useState<Row[]>([]),[currencies,setCurrencies]=useState<Row[]>([]),[warehouses,setWarehouses]=useState<Row[]>([])
 const [form,setForm]=useState(()=>{const today=new Date().toISOString().slice(0,10);return {branch_id:user.default_branch_id?String(user.default_branch_id):'',warehouse_id:'',partner_id:'',order_date:today,expected_date:today,currency_id:'',exchange_rate:'1'}})
 const emptyLine=():OrderLine=>({product_id:'',variant_id:'',qty_ordered:'1',unit_id:'',unit_price:'0',discount_rate:'0'})
 const [items,setItems]=useState<OrderLine[]>([emptyLine()])
 const [editingId,setEditingId]=useState<string|null>(null)
 const pendingIdempotency=useRef<{signature:string;key:string}|null>(null)
 const pendingApprovalKeys=useRef<Record<string,{signature:string;key:string}>>({})
 const [loading,setLoading]=useState(false),[busy,setBusy]=useState(false),[error,setError]=useState(''),[notice,setNotice]=useState(''),[variantsUnavailable,setVariantsUnavailable]=useState(false)
 const load=useOrderLoader({endpoint,canView,setRows,setBranches,setPartners,setProducts,setVariants,setUnits,setCurrencies,setWarehouses,setLoading,setError,setVariantsUnavailable})
 useEffect(()=>{const available=warehouses.filter(row=>String(row.branch_id)===form.branch_id);setForm(current=>({...current,warehouse_id:available.some(row=>String(row.id)===current.warehouse_id)?current.warehouse_id:(available.length===1?String(available[0].id):'')}))},[warehouses,form.branch_id])
 const updateLine=(index:number,key:keyof OrderLine,value:string)=>setItems(v=>v.map((line,i)=>i===index?{...line,[key]:value}:line))
 const estimate=items.reduce((sum,line)=>sum+(Number(line.qty_ordered||0)*Number(line.unit_price||0)*(1-Number(line.discount_rate||0)/100)),0)
 async function save(e:FormEvent){
  e.preventDefault();setBusy(true);setError('');setNotice('')
  try{
   const payload:Record<string,unknown>={branch_id:Number(form.branch_id),[sales?'customer_id':'supplier_id']:Number(form.partner_id),order_date:form.order_date,currency_id:Number(form.currency_id),exchange_rate:form.exchange_rate,items:items.map(line=>({product_id:Number(line.product_id),...(line.variant_id?{variant_id:Number(line.variant_id)}:{}),qty_ordered:line.qty_ordered,unit_id:Number(line.unit_id),unit_price:line.unit_price,discount_rate:line.discount_rate}))}
   if(!sales){payload.expected_date=form.expected_date;payload.warehouse_id=Number(form.warehouse_id)}
   const body=JSON.stringify(payload)
   const signature=`${editingId??'new'}:${body}`
   if(!pendingIdempotency.current||pendingIdempotency.current.signature!==signature){
    pendingIdempotency.current={signature,key:crypto.randomUUID()}
   }
   if(editingId)await updateOrder(endpoint,editingId,body,pendingIdempotency.current.key)
   else await createOrder(endpoint,body,pendingIdempotency.current.key)
   pendingIdempotency.current=null
   setEditingId(null);setItems([emptyLine()])
   setForm(v=>({...v,partner_id:'',branch_id:user.default_branch_id?String(user.default_branch_id):'',warehouse_id:'',currency_id:''}))
   setNotice(editingId?'Draft berhasil diperbarui. Total akhir dikonfirmasi oleh server.':'Draft berhasil disimpan. Total akhir dikonfirmasi oleh server.');await load()
  }catch(e){setError(e instanceof Error?e.message:'Gagal menyimpan draft.')}
  finally{setBusy(false)}
 }
 function editDraft(row:Row){
  const id=String(row.id??'');if(!id)return
  const orderItems=Array.isArray(row.items)?row.items as Row[]:[]
  setEditingId(id)
  setForm({branch_id:String(row.branch_id??''),partner_id:String(row.supplier_id??''),warehouse_id:String(row.warehouse_id??''),order_date:String(row.order_date??''),expected_date:String(row.expected_date??''),currency_id:String(row.currency_id??''),exchange_rate:String(row.exchange_rate??'1')})
  setItems(orderItems.map(item=>({product_id:String(item.product_id??''),variant_id:String(item.variant_id??''),qty_ordered:String(item.qty_ordered??'1'),unit_id:String(item.unit_id??''),unit_price:String(item.unit_price??'0'),discount_rate:String(item.discount_rate??'0')})))
  setNotice(`Draft ${String(row.document_no??id)} dimuat untuk diedit. Perubahan disimpan setelah menekan tombol perbarui.`)
 }
 function cancelEdit(){
  setEditingId(null);setItems([emptyLine()])
  setForm(v=>({...v,partner_id:'',branch_id:user.default_branch_id?String(user.default_branch_id):'',warehouse_id:'',currency_id:''}))
  pendingIdempotency.current=null;setNotice('Mode edit dibatalkan.')
 }
 async function submitApproval(row:Row){
  const id=String(row.id??'');if(!id)return
  const payload={document_type:sales?'sales_order':'purchase_order',document_id:id,branch_id:Number(row.branch_id),amount:String(row.grand_total??'0'),currency_id:Number(row.currency_id)}
  const body=JSON.stringify(payload);const previous=pendingApprovalKeys.current[id]
  if(!previous||previous.signature!==body)pendingApprovalKeys.current[id]={signature:body,key:crypto.randomUUID()}
  setBusy(true);setError('');setNotice('')
  try{await submitApprovalRequest(body,pendingApprovalKeys.current[id].key);delete pendingApprovalKeys.current[id];setNotice(`Dokumen ${String(row.document_no??id)} berhasil diajukan untuk approval.`);await load()}
  catch(cause){setError(cause instanceof Error?cause.message:'Gagal mengajukan approval.')}
  finally{setBusy(false)}
 }
 const money=(v:unknown)=>Number(v??0).toLocaleString('id-ID',{minimumFractionDigits:2,maximumFractionDigits:4})
 return <><section className="workspace-card">
  <div className="workspace-toolbar"><div><h2>{sales?'Sales Order':'Purchase Order'}</h2><p>Dokumen draft dengan satu header dan beberapa baris item. Perhitungan final dilakukan oleh server.</p></div><button className="secondary-button" type="button" onClick={()=>void load()}>Muat ulang</button></div>
  {error&&<div className="form-error" role="alert">{error}</div>}{notice&&<div className="form-notice" role="status">{notice}</div>}
  {variantsUnavailable&&<div className="form-notice" role="status">Daftar varian tidak dapat dimuat. Pastikan akun memiliki permission master-data.products.view; transaksi tetap dapat dibuat tanpa memilih varian.</div>}
  {!canView?<div className="empty-table">Akun tidak memiliki izin melihat transaksi ini.</div>:<>
   <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Nomor draft</th><th>Tanggal</th><th>{sales?'Pelanggan':'Supplier'}</th><th>Cabang</th><th>Baris</th><th>Total</th><th>Status</th>{(canManage||canSubmitApproval)&&<th>Aksi</th>}</tr></thead><tbody>{rows.map((r,i)=><tr key={String(r.id??i)}><td>{String(r.document_no??'—')}</td><td>{String(r.order_date??'—')}</td><td>{String(((sales?r.customer:r.supplier) as Row|undefined)?.name??'—')}</td><td>{String((r.branch as Row|undefined)?.name??'—')}</td><td>{Array.isArray(r.items)?r.items.length:0}</td><td>{money(r.grand_total)}</td><td>{String(r.status??'—')}</td>{(canManage||canSubmitApproval)&&<td>{(r.status==='draft'||(!sales&&['revision_required','approval_invalidated'].includes(String(r.status))))?<>{canManage&&<button className="table-action" type="button" disabled={busy} onClick={()=>editDraft(r)}>{r.status==='draft'?'Edit draft':'Perbaiki dokumen'}</button>}{canSubmitApproval&&<button className="table-action" type="button" disabled={busy} onClick={()=>void submitApproval(r)}>{r.status==='draft'?'Ajukan approval':'Ajukan ulang'}</button>}</>:'—'}</td>}</tr>)}</tbody></table>{!loading&&rows.length===0&&<p className="empty-table">Belum ada dokumen.</p>}</div>
   {canManage&&<form className="order-form" onSubmit={save}>
    <h3>{editingId?'Edit':'Buat'} {sales?'Sales Order':'Purchase Order'} draft</h3>
    <label>Cabang<select required value={form.branch_id} onChange={e=>setForm(v=>({...v,branch_id:e.target.value}))}><option value="">Pilih cabang</option>{branches.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label>
    {!sales&&<label>Gudang<select required value={form.warehouse_id} onChange={e=>setForm(v=>({...v,warehouse_id:e.target.value}))}><option value=''>Pilih gudang</option>{warehouses.filter(x=>String(x.branch_id)===form.branch_id).map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} - {String(x.name)}</option>)}</select></label>}
    <label>{sales?'Pelanggan':'Supplier'}<select required value={form.partner_id} onChange={e=>setForm(v=>({...v,partner_id:e.target.value}))}><option value="">Pilih {sales?'pelanggan':'supplier'}</option>{partners.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label>
    <label>Tanggal order<input type="date" required value={form.order_date} onChange={e=>setForm(v=>({...v,order_date:e.target.value}))}/></label>
    {!sales&&<label>Perkiraan penerimaan<input type="date" min={form.order_date} required value={form.expected_date} onChange={e=>setForm(v=>({...v,expected_date:e.target.value}))}/></label>}
    <label>Mata uang<select required value={form.currency_id} onChange={e=>setForm(v=>({...v,currency_id:e.target.value}))}><option value="">Pilih mata uang</option>{currencies.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label>
    <label>Kurs<input type="number" min="0.00000001" step="0.00000001" required value={form.exchange_rate} onChange={e=>setForm(v=>({...v,exchange_rate:e.target.value}))}/></label>
    <div className="order-lines"><div className="order-lines-heading"><h4>Item transaksi</h4><button className="secondary-button" type="button" onClick={()=>setItems(v=>[...v,emptyLine()])}>Tambah baris</button></div>
     {items.map((line,index)=><div className="order-line" key={index}>
      <label>Produk<select required value={line.product_id} onChange={e=>{const product=products.find(x=>String(x.id)===e.target.value);updateLine(index,'product_id',e.target.value);updateLine(index,'variant_id','');updateLine(index,'unit_id',String(product?.base_unit_id??''));}}><option value="">Pilih produk</option>{products.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label>
      <label>Varian<select value={line.variant_id} onChange={e=>updateLine(index,'variant_id',e.target.value)}><option value="">Tanpa varian</option>{variants.filter(x=>Number(x.product_id)===Number(line.product_id)&&x.is_active).map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.sku)} — {String(x.variant_name)}</option>)}</select></label>
      <label>Qty<input type="number" min="0.000001" step="0.000001" required value={line.qty_ordered} onChange={e=>updateLine(index,'qty_ordered',e.target.value)}/></label>
      <label>Satuan<select required value={line.unit_id} onChange={e=>updateLine(index,'unit_id',e.target.value)}><option value="">Pilih satuan</option>{units.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label>
      <label>Harga satuan<input type="number" min="0" step="0.0001" required value={line.unit_price} onChange={e=>updateLine(index,'unit_price',e.target.value)}/></label>
      <label>Diskon (%)<input type="number" min="0" max="100" step="0.0001" value={line.discount_rate} onChange={e=>updateLine(index,'discount_rate',e.target.value)}/></label>
      <button className="table-action" type="button" disabled={items.length===1} onClick={()=>setItems(v=>v.filter((_,i)=>i!==index))}>Hapus baris</button>
     </div>)}
    </div>
    <div className="order-summary"><span>Estimasi subtotal</span><strong>{money(estimate)}</strong><small>Pajak belum dihitung sampai keputusan DEC-003 ditetapkan. Nilai final berasal dari respons server.</small></div>
    <div className="form-actions"><button className="primary-button" disabled={busy}>{busy?(editingId?'Memperbarui...':'Menyimpan...'):(editingId?'Perbarui draft':'Simpan draft')}</button>{editingId&&<button className="secondary-button" type="button" disabled={busy} onClick={cancelEdit}>Batal edit</button>}</div>
   </form>}
  </>}
  {loading&&<p className="loading-note">Memuat data...</p>}
 </section>{canViewReceipts&&<GoodsReceiptWorkspace canManage={canManageReceipts}/>}</>
}
