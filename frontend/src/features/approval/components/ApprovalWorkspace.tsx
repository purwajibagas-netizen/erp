import { useCallback, useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { api, type ApiResult } from '../../../lib/api/client'
import '../styles/approval.css'

type ApiUser = { permissions: string[]; is_super_admin: boolean }
type Row = Record<string, unknown> & { id?: number }

export function ApprovalWorkspace({user}:{user:ApiUser}){
 const canInbox=user.is_super_admin||user.permissions.includes('workflow.requests.inbox')
 const canViewDefinitions=user.is_super_admin||user.permissions.includes('workflow.definitions.view')
 const canManageDefinitions=user.is_super_admin||user.permissions.includes('workflow.definitions.manage')
 const canSeeRoles=user.is_super_admin||user.permissions.includes('identity.roles.view')
 const [tab,setTab]=useState<'inbox'|'definitions'>('inbox')
 const [tasks,setTasks]=useState<Row[]>([]),[definitions,setDefinitions]=useState<Row[]>([]),[roles,setRoles]=useState<Row[]>([])
 const [comments,setComments]=useState<Record<string,string>>({})
 const [loading,setLoading]=useState(false),[busy,setBusy]=useState(false),[error,setError]=useState(''),[notice,setNotice]=useState('')
 const [versionFor,setVersionFor]=useState<number|null>(null)
 const [form,setForm]=useState({code:'',name:'',document_type:'sales_order',role_id:'',branch_id:'',approval_mode:'serial',prevent_self_approval:true})
 const load=useCallback(async()=>{
  setLoading(true);setError('');
  try{
   const requests:Promise<ApiResult>[]=[]
   if(canInbox)requests.push(api('/api/v1/workflow/approval-inbox'))
   if(canViewDefinitions)requests.push(api('/api/v1/workflow/definitions'))
   if(canManageDefinitions&&canSeeRoles)requests.push(api('/api/v1/identity/roles'))
   const results=await Promise.all(requests);let index=0
   if(canInbox){const result=results[index++];const page=result.data as {data?:Row[]}|undefined;setTasks(Array.isArray(page?.data)?page.data:[])}else setTasks([])
   if(canViewDefinitions){const result=results[index++];const page=result.data as {data?:Row[]}|undefined;setDefinitions(Array.isArray(page?.data)?page.data:[])}else setDefinitions([])
   if(canManageDefinitions&&canSeeRoles){const result=results[index++];const data=result.data as {roles?:Row[]}|undefined;setRoles(Array.isArray(data?.roles)?data.roles:[])}else setRoles([])
  }catch(cause){setError(cause instanceof Error?cause.message:'Gagal memuat data approval.')}
  finally{setLoading(false)}
 },[canInbox,canViewDefinitions,canManageDefinitions,canSeeRoles])
 useEffect(()=>{void load()},[load])
 async function decide(task:Row,action:'approve'|'reject'|'request-changes'){
  const request=task.approval_request as Row|undefined;const id=Number(request?.id);if(!id)return
  const comment=comments[String(task.id)]??''
  if(action!=='approve'&&!comment.trim()){setError('Komentar wajib diisi untuk menolak atau meminta revisi.');return}
  const actionLabel=action==='approve'?'menyetujui':action==='reject'?'menolak':'meminta revisi atas'
  if(!window.confirm(`Anda akan ${actionLabel} dokumen ${String(request?.document_type??'')} #${String(request?.document_id??'')}. Lanjutkan?`))return
  setBusy(true);setError('');setNotice('')
  try{await api(`/api/v1/workflow/approval-requests/${id}/${action}`,{method:'POST',body:JSON.stringify({comment})});setNotice('Keputusan approval berhasil dicatat.');await load()}
  catch(cause){setError(cause instanceof Error?cause.message:'Gagal mencatat keputusan approval.')}
  finally{setBusy(false)}
 }
 async function publishVersion(versionId:number){
  if(!window.confirm('Publikasikan versi workflow ini? Versi yang dipublikasikan tidak dapat diubah; perubahan berikutnya harus melalui versi baru.'))return
  setBusy(true);setError('');setNotice('')
  try{await api(`/api/v1/workflow/versions/${versionId}/publish`,{method:'POST'});setNotice('Workflow berhasil dipublikasikan.');await load()}
  catch(cause){setError(cause instanceof Error?cause.message:'Gagal mempublikasikan workflow.')}
  finally{setBusy(false)}
 }
 function resetForm(){setVersionFor(null);setForm({code:'',name:'',document_type:'sales_order',role_id:'',branch_id:'',approval_mode:'serial',prevent_self_approval:true})}
 async function saveDefinition(event:FormEvent){
  event.preventDefault();setBusy(true);setError('');setNotice('')
  try{
   const creatingVersion=versionFor!==null
   const step={step_no:1,name:'Persetujuan',approval_mode:form.approval_mode,approver_type:'role',approver_role_id:Number(form.role_id),...(form.branch_id?{branch_id:Number(form.branch_id)}:{}),is_required:true}
   const payload=versionFor===null?{code:form.code,name:form.name,document_type:form.document_type,prevent_self_approval:form.prevent_self_approval,steps:[step]}:{prevent_self_approval:form.prevent_self_approval,steps:[step]}
   const endpoint=versionFor===null?'/api/v1/workflow/definitions':`/api/v1/workflow/definitions/${versionFor}/versions`
   await api(endpoint,{method:'POST',body:JSON.stringify(payload),headers:{'Idempotency-Key':crypto.randomUUID()}})
   resetForm();setNotice(creatingVersion?'Versi workflow baru berhasil dibuat sebagai draft.':'Workflow berhasil dibuat sebagai draft.');await load()
  }catch(cause){setError(cause instanceof Error?cause.message:'Gagal menyimpan konfigurasi workflow.')}
  finally{setBusy(false)}
 }
 const money=(value:unknown)=>Number(value??0).toLocaleString('id-ID',{minimumFractionDigits:2,maximumFractionDigits:4})
 return <section className="workspace-card">
  <div className="workspace-tabs" role="tablist">
   <button type="button" className={tab==='inbox'?'workspace-tab selected':'workspace-tab'} onClick={()=>setTab('inbox')}>Kotak Approval</button>
   <button type="button" className={tab==='definitions'?'workspace-tab selected':'workspace-tab'} onClick={()=>setTab('definitions')}>Konfigurasi Workflow</button>
  </div>
  <div className="workspace-toolbar"><div><h2>{tab==='inbox'?'Tugas approval saya':'Workflow approval'}</h2><p>{tab==='inbox'?'Dokumen yang menunggu keputusan Anda.':'Definisi dan versi workflow yang berlaku untuk jenis dokumen.'}</p></div><button className="secondary-button" type="button" onClick={()=>void load()} disabled={loading}>Muat ulang</button></div>
  {error&&<div className="form-error" role="alert">{error}</div>}{notice&&<div className="form-notice" role="status">{notice}</div>}
  {tab==='inbox'&&(!canInbox?<div className="empty-table">Akun tidak memiliki izin melihat kotak approval.</div>:<div className="approval-task-list">
   {tasks.map(task=>{const request=task.approvalRequest as Row|undefined;const id=String(task.id);return <article className="approval-task" key={id}>
    <div className="approval-task-heading"><div><span className="approval-kicker">{String(request?.document_type??'Dokumen')}</span><h3>{String(request?.document_id??'—')}</h3></div><span className="status-pill waiting">Menunggu keputusan</span></div>
    <div className="approval-task-meta"><span>Level {String(task.step_no??'—')} · {String(task.step_name??'Persetujuan')}</span><strong>{money(request?.amount)} · Currency ID {String(request?.currency_id??'—')}</strong><span>Diajukan oleh ID pengguna {String(request?.submitted_by??'—')}</span><span>Waktu pengajuan: {request?.submitted_at?new Date(String(request.submitted_at)).toLocaleString('id-ID'):'—'}</span></div>
    <label className="approval-comment">Komentar keputusan<textarea rows={2} value={comments[id]??''} onChange={event=>setComments(value=>({...value,[id]:event.target.value}))} placeholder="Tambahkan catatan untuk keputusan ini..."/></label>
    <div className="approval-actions"><button className="primary-button" type="button" disabled={busy} onClick={()=>void decide(task,'approve')}>Setujui</button><button className="secondary-button" type="button" disabled={busy} onClick={()=>void decide(task,'request-changes')}>Minta revisi</button><button className="danger-button" type="button" disabled={busy} onClick={()=>void decide(task,'reject')}>Tolak</button></div>
   </article>})}
   {!loading&&tasks.length===0&&<p className="empty-table">Tidak ada tugas approval yang menunggu keputusan.</p>}
  </div>)}
  {tab==='definitions'&&(!canViewDefinitions?<div className="empty-table">Akun tidak memiliki izin melihat konfigurasi workflow.</div>:<><div className="data-table-wrap"><table className="data-table"><thead><tr><th>Kode</th><th>Nama workflow</th><th>Jenis dokumen</th><th>Versi</th><th>Status</th>{canManageDefinitions&&<th>Aksi</th>}</tr></thead><tbody>{definitions.map(definition=>{const versions=Array.isArray(definition.versions)?definition.versions as Row[]:[];const latest=[...versions].sort((a,b)=>Number(b.version_no)-Number(a.version_no))[0];return <tr key={String(definition.id)}><td>{String(definition.code??'—')}</td><td>{String(definition.name??'—')}</td><td>{String(definition.document_type??'—')}</td><td>{latest?`v${String(latest.version_no)}`:'—'}</td><td>{String(latest?.status??'Belum dibuat')}</td>{canManageDefinitions&&<td>{latest?.status==='draft'&&<button className="table-action" type="button" disabled={busy} onClick={()=>void publishVersion(Number(latest.id))}>Publikasikan</button>}{latest?.status==='published'&&<button className="table-action" type="button" onClick={()=>{setVersionFor(Number(definition.id));setForm(value=>({...value,code:String(definition.code??''),name:String(definition.name??''),document_type:String(definition.document_type??'sales_order')}));setError('');setNotice('')}}>Buat versi baru</button>}</td>}</tr>})}</tbody></table>{!loading&&definitions.length===0&&<p className="empty-table">Belum ada definisi workflow.</p>}</div>
   {canManageDefinitions&&<form className="data-form workflow-form" onSubmit={saveDefinition}><h3>{versionFor===null?'Buat workflow baru':'Buat versi workflow baru'}</h3>
    {versionFor===null&&<><label>Kode workflow<input required maxLength={80} value={form.code} onChange={e=>setForm(v=>({...v,code:e.target.value}))}/></label><label>Nama workflow<input required maxLength={150} value={form.name} onChange={e=>setForm(v=>({...v,name:e.target.value}))}/></label><label>Jenis dokumen<select value={form.document_type} onChange={e=>setForm(v=>({...v,document_type:e.target.value}))}><option value="sales_order">Sales Order</option><option value="purchase_order">Purchase Order</option></select></label></>}
    <label>Role approver<select required value={form.role_id} onChange={e=>setForm(v=>({...v,role_id:e.target.value}))}><option value="">Pilih role</option>{roles.filter(role=>!role.is_super_admin).map(role=><option key={String(role.id)} value={String(role.id)}>{String(role.code)} — {String(role.name)}</option>)}</select></label>
    <label>Cabang khusus (opsional)<input type="number" min="1" value={form.branch_id} onChange={e=>setForm(v=>({...v,branch_id:e.target.value}))}/></label>
    <label>Mode approval<select value={form.approval_mode} onChange={e=>setForm(v=>({...v,approval_mode:e.target.value}))}><option value="serial">Serial</option><option value="parallel">Parallel</option></select></label>
    <label className="approval-self-option"><input type="checkbox" checked={form.prevent_self_approval} onChange={e=>setForm(v=>({...v,prevent_self_approval:e.target.checked}))}/> Cegah pembuat dokumen menyetujui dokumennya sendiri</label>
    <div className="workflow-form-actions"><button className="primary-button" disabled={busy||!canSeeRoles||roles.length===0}>{busy?'Menyimpan...':versionFor===null?'Buat draft workflow':'Buat draft versi'}</button>{versionFor!==null&&<button className="secondary-button" type="button" onClick={resetForm}>Batal</button>}</div>
    {!canSeeRoles&&<p className="field-hint">Untuk memilih approver, akun juga memerlukan permission identity.roles.view.</p>}
   </form>}
  </>)}
  {loading&&<p className="loading-note">Memuat data approval...</p>}
 </section>
}
