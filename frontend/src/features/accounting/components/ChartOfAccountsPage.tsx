import { useCallback, useEffect, useRef, useState } from 'react'
import type { FormEvent } from 'react'
import { api } from '../../../lib/api/client'
import '../styles/chart-of-accounts.css'

type AccountType = 'ASSET' | 'LIABILITY' | 'EQUITY' | 'REVENUE' | 'EXPENSE'
type Account = { id:number; account_code:string; account_name:string; parent_id:number|null; account_type:AccountType; normal_balance:'DEBIT'|'CREDIT'; cash_bank_type:'CASH'|'BANK'|null; is_control_account:boolean; is_active:boolean; children?:Account[]; parent?:{account_code:string;account_name:string}|null }
export type ChartOfAccountsUser = { permissions:string[]; is_super_admin:boolean }
type FormState = { account_code:string; account_name:string; parent_id:string; account_type:AccountType; normal_balance:'DEBIT'|'CREDIT'; cash_bank_type:'CASH'|'BANK'|''; is_control_account:boolean; is_active:boolean }
const blank = ():FormState => ({account_code:'',account_name:'',parent_id:'',account_type:'ASSET',normal_balance:'DEBIT',cash_bank_type:'',is_control_account:false,is_active:true})
const types:AccountType[] = ['ASSET','LIABILITY','EQUITY','REVENUE','EXPENSE']

export default function ChartOfAccountsPage({user}:{user:ChartOfAccountsUser}) {
 const [rows,setRows]=useState<Account[]>([]),[parents,setParents]=useState<Account[]>([])
 const [page,setPage]=useState(1),[perPage,setPerPage]=useState(50),[pagination,setPagination]=useState({current_page:1,last_page:1,total:0})
 const [searchText,setSearchText]=useState(''),[search,setSearch]=useState(''),[type,setType]=useState(''),[active,setActive]=useState('')
 const [loading,setLoading]=useState(true),[saving,setSaving]=useState(false),[parentLoading,setParentLoading]=useState(false),[error,setError]=useState(''),[parentError,setParentError]=useState(''),[notice,setNotice]=useState('')
 const [formOpen,setFormOpen]=useState(false),[editing,setEditing]=useState<number|null>(null),[form,setForm]=useState<FormState>(blank)
 const [detail,setDetail]=useState<Account|null>(null)
 const formDialogRef=useRef<HTMLDivElement>(null)
 const detailDialogRef=useRef<HTMLElement>(null)
 const detailTriggerRef=useRef<HTMLButtonElement|null>(null)
 const loadSequence=useRef(0)
 const parentSequence=useRef(0)
 const editSequence=useRef(0)
 const detailSequence=useRef(0)
 const canView=!!user&&(user.is_super_admin||user.permissions.includes('accounting.coa.view'))
 const canManage=!!user&&(user.is_super_admin||user.permissions.includes('accounting.coa.manage'))
 // Exclude the edited account and every known descendant from its parent choices.
 const excludedParentIds=new Set<number>()
 if(editing!==null){
  const childrenByParent=new Map<number,number[]>()
  for(const account of parents){if(account.parent_id!==null){const siblings=childrenByParent.get(account.parent_id)??[];siblings.push(account.id);childrenByParent.set(account.parent_id,siblings)}}
  const pending=[editing]
  while(pending.length){const current=pending.pop()!;if(excludedParentIds.has(current))continue;excludedParentIds.add(current);pending.push(...(childrenByParent.get(current)??[]))}
 }

 const load=useCallback(async()=>{if(!canView)return;const request=++loadSequence.current;setLoading(true);setError('');try{
  const q=new URLSearchParams({page:String(page),per_page:String(perPage)});if(search)q.set('search',search);if(type)q.set('account_type',type);if(active)q.set('is_active',active)
  const r=await api('/api/v1/accounting/chart-of-accounts?'+q.toString())
  if(request!==loadSequence.current)return
  setRows((r.data as Account[])??[])
  const p=r.meta?.pagination;setPagination(p?{current_page:p.current_page,last_page:p.last_page,total:p.total}:{current_page:1,last_page:1,total:0})
 }catch(e){if(request===loadSequence.current)setError(e instanceof Error?e.message:'Gagal memuat akun.')}finally{if(request===loadSequence.current)setLoading(false)}},[canView,page,perPage,search,type,active])
 useEffect(()=>{void load()},[load])
 useEffect(()=>()=>{loadSequence.current++;parentSequence.current++;editSequence.current++;detailSequence.current++},[])
 useEffect(()=>{
  if(!formOpen)return
  const dialog=formDialogRef.current
  const previousFocus=document.activeElement instanceof HTMLElement?document.activeElement:null
  const getFocusable=()=>Array.from(dialog?.querySelectorAll<HTMLElement>('button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])')??[]).filter(element=>element.getAttribute('aria-hidden')!=='true')
  getFocusable()[0]?.focus()
  function handleKeyDown(event:KeyboardEvent){
   if(event.key==='Escape'){
    event.preventDefault()
    if(!saving){editSequence.current++;setFormOpen(false)}
    return
   }
   if(event.key!=='Tab')return
   const focusable=getFocusable()
   if(focusable.length===0){event.preventDefault();dialog?.focus();return}
   const first=focusable[0],last=focusable[focusable.length-1]
   if(event.shiftKey&&(document.activeElement===first||!dialog?.contains(document.activeElement))){event.preventDefault();last.focus()}
   else if(!event.shiftKey&&(document.activeElement===last||!dialog?.contains(document.activeElement))){event.preventDefault();first.focus()}
  }
  document.addEventListener('keydown',handleKeyDown)
  return ()=>{document.removeEventListener('keydown',handleKeyDown);previousFocus?.focus()}
 },[formOpen,saving])
 useEffect(()=>{
  if(!detail)return
  const dialog=detailDialogRef.current
  const trigger=detailTriggerRef.current
  const getFocusable=()=>Array.from(dialog?.querySelectorAll<HTMLElement>('button:not([disabled]),a[href],input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])')??[]).filter(element=>element.getAttribute('aria-hidden')!=='true')
  const focusable=getFocusable()
  ;(focusable[0]??dialog)?.focus()
  function handleKeyDown(event:KeyboardEvent){
   if(event.key==='Escape'){
    event.preventDefault()
    detailSequence.current++
    setDetail(null)
    return
   }
   if(event.key!=='Tab')return
   const items=getFocusable()
   if(items.length===0){event.preventDefault();dialog?.focus();return}
   const first=items[0],last=items[items.length-1]
   if(event.shiftKey&&(document.activeElement===first||!dialog?.contains(document.activeElement))){event.preventDefault();last.focus()}
   else if(!event.shiftKey&&(document.activeElement===last||!dialog?.contains(document.activeElement))){event.preventDefault();first.focus()}
  }
  document.addEventListener('keydown',handleKeyDown)
  return ()=>{
   document.removeEventListener('keydown',handleKeyDown)
   if(trigger?.isConnected)trigger.focus()
  }
 },[detail])
 const loadParents=useCallback(async()=>{if(!canView)return;const request=++parentSequence.current;setParentLoading(true);setParentError('');try{const first=await api('/api/v1/accounting/chart-of-accounts?per_page=100&page=1');if(request!==parentSequence.current)return;const all=[...((first.data as Account[])??[])];const lastPage=first.meta?.pagination?.last_page??1;for(let current=2;current<=lastPage;current++){const r=await api('/api/v1/accounting/chart-of-accounts?per_page=100&page='+current);if(request!==parentSequence.current)return;all.push(...((r.data as Account[])??[]))}if(request===parentSequence.current)setParents(all)}catch(e){if(request===parentSequence.current){setParents([]);setParentError(e instanceof Error?e.message:'Gagal memuat daftar akun induk.')}}finally{if(request===parentSequence.current)setParentLoading(false)}},[canView])

 function submitSearch(e:FormEvent){e.preventDefault();setPage(1);setSearch(searchText.trim())}
 async function edit(account:Account){const request=++editSequence.current;setError('');try{const r=await api('/api/v1/accounting/chart-of-accounts/'+account.id);if(request!==editSequence.current)return;const a=r.data as Account;setEditing(a.id);setForm({account_code:a.account_code,account_name:a.account_name,parent_id:a.parent_id===null?'':String(a.parent_id),account_type:a.account_type,normal_balance:a.normal_balance,cash_bank_type:a.cash_bank_type??'',is_control_account:a.is_control_account,is_active:a.is_active});setFormOpen(true);void loadParents()}catch(e){if(request===editSequence.current)setError(e instanceof Error?e.message:'Gagal memuat detail akun.')}}
 async function showDetail(account:Account,trigger:HTMLButtonElement){detailTriggerRef.current=trigger;const request=++detailSequence.current;setDetail(null);setError('');try{const r=await api('/api/v1/accounting/chart-of-accounts/'+account.id);if(request===detailSequence.current)setDetail(r.data as Account)}catch(e){if(request===detailSequence.current)setError(e instanceof Error?e.message:'Gagal memuat detail akun.')}}
 async function save(e:FormEvent){e.preventDefault();if(saving||parentLoading||parentError)return;setSaving(true);setError('');setNotice('')
  const payload={...form,account_code:form.account_code.trim(),account_name:form.account_name.trim(),parent_id:form.parent_id===''?null:Number(form.parent_id)}
  try{await api(editing?'/api/v1/accounting/chart-of-accounts/'+editing:'/api/v1/accounting/chart-of-accounts',{method:editing?'PATCH':'POST',body:JSON.stringify(payload)});setFormOpen(false);setNotice(editing?'Perubahan akun berhasil disimpan.':'Akun berhasil dibuat.');await load();try{await loadParents()}catch(e){setParentError(e instanceof Error?e.message:'Akun tersimpan, tetapi daftar akun induk gagal diperbarui.')}} 
  catch(e){setError(e instanceof Error?e.message:'Gagal menyimpan akun.')}finally{setSaving(false)}
 }
 if(!canView)return <section className="workspace-card"><div className="product-create-access-message" role="alert"><strong>Akses tidak tersedia</strong><p>Akun Anda belum memiliki izin <code>accounting.coa.view</code>.</p></div></section>

 return <section className="workspace-card">
  <div className="workspace-toolbar"><div><h2>Daftar akun perkiraan</h2><p>Kelola struktur Chart of Accounts perusahaan.</p></div><div className="workspace-toolbar-actions">{canManage&&<button className="primary-button" type="button" disabled={saving} onClick={()=>{editSequence.current++;setEditing(null);setForm(blank());setFormOpen(true);setError('');void loadParents()}}>Tambah akun</button>}<button className="secondary-button" type="button" disabled={loading} onClick={()=>void load()}>{loading?'Memuat...':'Muat ulang'}</button></div></div>
  <form className="coa-filter-form" onSubmit={submitSearch}>
   <div className="coa-filter-field"><label className="coa-field-label" htmlFor="coa-search">Pencarian</label><input id="coa-search" className="coa-input" value={searchText} onChange={e=>setSearchText(e.target.value)} placeholder="Kode atau nama akun"/></div>
   <div className="coa-filter-field"><label className="coa-field-label" htmlFor="coa-type-filter">Jenis akun</label><select id="coa-type-filter" className="coa-select" value={type} onChange={e=>{setPage(1);setType(e.target.value)}}><option value="">Semua jenis</option>{types.map(v=><option key={v}>{v}</option>)}</select></div>
   <div className="coa-filter-field"><label className="coa-field-label" htmlFor="coa-status-filter">Status</label><select id="coa-status-filter" className="coa-select" value={active} onChange={e=>{setPage(1);setActive(e.target.value)}}><option value="">Semua status</option><option value="true">Aktif</option><option value="false">Nonaktif</option></select></div>
   <div className="coa-filter-actions"><button className="primary-button" type="submit">Cari</button><button className="secondary-button" type="button" onClick={()=>{setSearchText('');setSearch('');setType('');setActive('');setPage(1)}}>Reset</button></div>
  </form>
  {error&&<div className="form-error" role="alert">{error}</div>}{parentError&&<div className="form-error" role="alert">Daftar akun induk tidak tersedia: {parentError} <button className="secondary-button" type="button" onClick={()=>void loadParents()}>Coba lagi</button></div>}{notice&&<div className="form-notice" role="status">{notice}</div>}
  <div className="data-table-wrap" aria-busy={loading}><table className="data-table"><thead><tr><th>Kode akun</th><th>Nama akun</th><th>Induk</th><th>Jenis</th><th>Saldo normal</th><th>Kas / Bank</th><th>Akun kontrol</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
   {rows.map(a=><tr key={a.id}><td>{a.account_code}</td><td>{a.account_name}</td><td>{a.parent?a.parent.account_code+' — '+a.parent.account_name:'—'}</td><td>{a.account_type}</td><td>{a.normal_balance}</td><td>{a.cash_bank_type==='CASH'?'Kas':a.cash_bank_type==='BANK'?'Bank':'?'}</td><td>{a.is_control_account?'Ya':'Tidak'}</td><td>{a.is_active?'Aktif':'Nonaktif'}</td><td><div className="workspace-toolbar-actions"><button className="secondary-button" type="button" onClick={event=>void showDetail(a,event.currentTarget)}>Detail</button>{canManage&&<button className="secondary-button" type="button" disabled={saving} onClick={()=>void edit(a)}>Ubah</button>}</div></td></tr>)}
   {!loading&&rows.length===0&&<tr><td className="empty-table-cell" colSpan={9}>{search||type||active?'Tidak ada akun yang sesuai dengan filter.':'Belum ada akun COA.'}</td></tr>}
  </tbody></table></div>{loading&&<p className="loading-note" role="status">Memuat daftar akun...</p>}
  <div className="pagination"><span>{pagination.total===0?'0 akun':`Menampilkan ${(pagination.current_page-1)*perPage+1}–${Math.min(pagination.current_page*perPage,pagination.total)} dari ${pagination.total} akun`}</span><div className="workspace-toolbar-actions"><label className="coa-page-size-label">Baris per halaman<select className="coa-select coa-page-size" aria-label="Baris per halaman" value={perPage} disabled={loading} onChange={e=>{setPerPage(Number(e.target.value));setPage(1)}}><option value={25}>25</option><option value={50}>50</option><option value={100}>100</option></select></label><button type="button" disabled={loading||page<=1} onClick={()=>setPage(v=>v-1)}>Sebelumnya</button><span>Halaman {pagination.current_page} dari {pagination.last_page}</span><button type="button" disabled={loading||page>=pagination.last_page} onClick={()=>setPage(v=>v+1)}>Berikutnya</button></div></div>
  {formOpen&&<div className="simple-modal-form coa-modal" ref={formDialogRef} role="dialog" aria-modal="true" aria-labelledby="coa-form-title" tabIndex={-1}><form className="data-form coa-form" onSubmit={save}>
   <div className="data-form-heading coa-form-heading"><div><span className="coa-form-eyebrow">MASTER DATA AKUNTANSI</span><h3 id="coa-form-title">{editing?'Ubah akun':'Tambah akun'}</h3><p>Lengkapi identitas dan pengaturan akun perkiraan.</p></div><button className="modal-close" type="button" aria-label="Tutup form" disabled={saving} onClick={()=>{editSequence.current++;setFormOpen(false)}}>×</button></div>
   <div className="coa-form-grid">
    <div className="coa-form-field"><label className="coa-field-label" htmlFor="coa-account-code">Kode akun <span className="coa-required">*</span></label><input id="coa-account-code" className="coa-input" required maxLength={64} autoComplete="off" value={form.account_code} onChange={e=>setForm(v=>({...v,account_code:e.target.value}))} aria-describedby="coa-code-hint"/><small className="coa-field-hint" id="coa-code-hint">Gunakan kode unik sesuai struktur COA perusahaan.</small></div>
    <div className="coa-form-field"><label className="coa-field-label" htmlFor="coa-account-name">Nama akun <span className="coa-required">*</span></label><input id="coa-account-name" className="coa-input" required maxLength={200} value={form.account_name} onChange={e=>setForm(v=>({...v,account_name:e.target.value}))}/></div>
    <div className="coa-form-field coa-form-field-wide"><label className="coa-field-label" htmlFor="coa-parent-account">Akun induk</label><select id="coa-parent-account" className="coa-select" disabled={parentLoading||!!parentError} value={form.parent_id} onChange={e=>setForm(v=>({...v,parent_id:e.target.value}))}><option value="">{parentLoading?'Memuat akun induk...':'Tanpa induk (akun root)'}</option>{parents.filter(p=>!excludedParentIds.has(p.id)).map(p=><option key={p.id} value={String(p.id)}>{p.account_code} — {p.account_name}</option>)}</select><small className="coa-field-hint">Kosongkan jika akun ini merupakan akun level tertinggi.</small></div>
    <div className="coa-form-field"><label className="coa-field-label" htmlFor="coa-account-type">Jenis akun</label><select id="coa-account-type" className="coa-select" value={form.account_type} onChange={e=>setForm(v=>({...v,account_type:e.target.value as AccountType}))}>{types.map(v=><option key={v}>{v}</option>)}</select></div>
    <div className="coa-form-field"><label className="coa-field-label" htmlFor="coa-normal-balance">Saldo normal</label><select id="coa-normal-balance" className="coa-select" value={form.normal_balance} onChange={e=>setForm(v=>({...v,normal_balance:e.target.value as FormState['normal_balance']}))}><option>DEBIT</option><option>CREDIT</option></select></div>
    <div className="coa-form-field"><label className="coa-field-label" htmlFor="coa-cash-bank-type">Klasifikasi kas / bank</label><select id="coa-cash-bank-type" className="coa-select" value={form.cash_bank_type} onChange={e=>setForm(v=>({...v,cash_bank_type:e.target.value as FormState['cash_bank_type']}))}><option value="">Bukan akun kas / bank</option><option value="CASH">Kas</option><option value="BANK">Bank</option></select><small className="coa-field-hint">Hanya akun ASSET leaf dengan saldo normal DEBIT yang dapat dipilih sebagai sumber pembayaran.</small></div>
   </div>
   <div className="coa-form-options"><label className="coa-checkbox-field"><input className="coa-checkbox" type="checkbox" checked={form.is_control_account} onChange={e=>setForm(v=>({...v,is_control_account:e.target.checked}))}/><span><strong>Akun kontrol</strong><small>Tandai jika akun digunakan sebagai akun kontrol.</small></span></label><label className="coa-checkbox-field"><input className="coa-checkbox" type="checkbox" checked={form.is_active} onChange={e=>setForm(v=>({...v,is_active:e.target.checked}))}/><span><strong>Aktif</strong><small>Akun dapat digunakan dalam transaksi.</small></span></label></div>
   {parentError&&<div className="form-error coa-inline-error" role="alert">Daftar akun induk tidak tersedia. <button className="secondary-button" type="button" onClick={()=>void loadParents()}>Coba lagi</button></div>}
   <div className="data-form-actions coa-form-actions"><button className="secondary-button" type="button" disabled={saving} onClick={()=>{editSequence.current++;setFormOpen(false)}}>Batal</button><button className="primary-button" disabled={saving||parentLoading||!!parentError}>{saving?'Menyimpan...':parentLoading?'Memuat akun induk...':parentError?'Akun induk belum tersedia':'Simpan akun'}</button></div>
  </form></div>}
  {detail&&<div className="simple-modal-form coa-detail-modal"><section ref={detailDialogRef} className="data-form coa-detail-dialog" role="dialog" aria-modal="true" aria-labelledby="coa-detail-title" tabIndex={-1}><div className="data-form-heading"><h3 id="coa-detail-title">Detail akun</h3><button className="modal-close" type="button" aria-label="Tutup detail" onClick={()=>{detailSequence.current++;setDetail(null)}}>×</button></div><p><strong>{detail.account_code}</strong> — {detail.account_name}</p><p>Induk: {detail.parent?detail.parent.account_code+' — '+detail.parent.account_name:'Akun root'}</p><p>Jenis: {detail.account_type} ? Saldo normal: {detail.normal_balance}</p><p>Klasifikasi kas / bank: {detail.cash_bank_type==='CASH'?'Kas':detail.cash_bank_type==='BANK'?'Bank':'Bukan akun kas / bank'}</p><p>Akun kontrol: {detail.is_control_account?'Ya':'Tidak'} · Status: {detail.is_active?'Aktif':'Nonaktif'}</p><p>Jumlah akun turunan langsung: {detail.children?.length??0}</p></section></div>}
 </section>
}
