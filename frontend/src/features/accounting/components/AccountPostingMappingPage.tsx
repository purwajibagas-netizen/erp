import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { api } from '../../../lib/api/client'
import '../styles/account-posting-mapping.css'

type Account={id:number;account_code:string;account_name:string;account_type:string}
type Leg={side:'DEBIT'|'CREDIT';account_id:string;description:string}
type Mapping={id:number;mapping_code:string;mapping_name:string;source_module:string;source_event_key:string;event_schema_version:string;effect_key:string;effective_from:string;effective_to:string|null;version:number;status:string;legs:{id:number;line_no:number;side:string;account:{id:number;account_code:string;account_name:string};description:string|null}[];creator?:{name:string}|null;activator?:{name:string}|null}
type User={permissions:string[];is_super_admin:boolean}
const blankLeg=():Leg=>({side:'DEBIT',account_id:'',description:''})
const transactionTypes=[
 {label:'Faktur penjualan',module:'sales',event:'sales.invoice.posted',effect:'invoice_receivable_revenue_tax',purpose:'Pengakuan piutang dan pendapatan'},
 {label:'Harga pokok penjualan',module:'sales',event:'sales.invoice.posted',effect:'invoice_cost_of_goods_sold',purpose:'Pengakuan HPP dan pengurangan persediaan'},
 {label:'Faktur pembelian',module:'purchasing',event:'purchasing.invoice.posted',effect:'purchase_invoice_inventory_tax_ap',purpose:'Pengakuan persediaan, pajak masukan, dan utang'},
 {label:'Penerimaan pembayaran pelanggan',module:'finance',event:'finance.customer-receipt.allocated',effect:'customer_receipt_allocation',purpose:'Pelunasan piutang pelanggan'},
 {label:'Pembayaran kepada supplier',module:'finance',event:'finance.supplier-payment.allocated',effect:'supplier_payment_allocation',purpose:'Pelunasan utang supplier'},
 {label:'Pengeluaran bahan produksi',module:'inventory',event:'manufacturing.material.issued',effect:'material_issue_to_wip',purpose:'Pemindahan bahan baku ke barang dalam proses'},
 {label:'Penerimaan hasil produksi',module:'manufacturing',event:'manufacturing.production-output.received',effect:'production_output_receipt',purpose:'Pemindahan barang dalam proses ke barang jadi'},
 {label:'Persetujuan penggajian',module:'payroll',event:'payroll.run.approved',effect:'payroll_gross_salary_accrual',purpose:'Pengakuan beban dan utang gaji'},
 {label:'Penyusutan aset tetap',module:'fixed-assets',event:'fixed-assets.depreciation.posted',effect:'depreciation_machinery_equipment',purpose:'Pengakuan beban penyusutan'},
 {label:'Penerimaan setoran modal investor',module:'finance',event:'finance.investor-capital.received',effect:'investor_capital_contribution',purpose:'Penambahan kas/bank dan modal'},
 {label:'Pengumuman pembagian dividen',module:'finance',event:'finance.dividend.declared',effect:'dividend_declaration',purpose:'Pengakuan dividen dan utang dividen'},
 {label:'Pembayaran dividen',module:'finance',event:'finance.dividend.paid',effect:'dividend_payment',purpose:'Pelunasan utang dividen'}
]
const moduleLabels:Record<string,string>={sales:'Penjualan',purchasing:'Pembelian',inventory:'Persediaan',manufacturing:'Produksi',payroll:'Penggajian','fixed-assets':'Aset Tetap',finance:'Keuangan'}
const findTransaction=(event:string,effect:string)=>transactionTypes.find(item=>item.event===event&&item.effect===effect)
const today=()=>new Date().toISOString().slice(0,10)

export default function AccountPostingMappingPage({user}:{user:User}){
 const canView=user.is_super_admin||user.permissions.includes('accounting.mappings.view')
 const canManage=user.is_super_admin||user.permissions.includes('accounting.mappings.manage')
 const [accounts,setAccounts]=useState<Account[]>([]),[rows,setRows]=useState<Mapping[]>([])
 const [loading,setLoading]=useState(true),[saving,setSaving]=useState(false),[error,setError]=useState(''),[notice,setNotice]=useState('')
 const [creating,setCreating]=useState(false)
 const [code,setCode]=useState(''),[name,setName]=useState(''),[module,setModule]=useState('sales')
 const [eventKey,setEventKey]=useState('sales.invoice.posted'),[schemaVersion,setSchemaVersion]=useState('1')
 const [effect,setEffect]=useState('invoice_receivable_revenue_tax'),[from,setFrom]=useState(today()),[to,setTo]=useState('')
 const [legs,setLegs]=useState<Leg[]>([{...blankLeg(),side:'DEBIT'},{...blankLeg(),side:'CREDIT'}])
 const [previewType,setPreviewType]=useState('Faktur penjualan'),[previewDate,setPreviewDate]=useState(today())
 const [preview,setPreview]=useState<{matched:boolean;reason?:string;notice?:string;mapping?:Record<string,unknown>;legs?:{line_no:number;side:string;account:{code:string;name:string}|null;description:string|null}[]}|null>(null)
 async function load(){
  setLoading(true);setError('')
  try{
   const [options,list]=await Promise.all([api('/api/v1/accounting/account-posting-mappings/options'),api('/api/v1/accounting/account-posting-mappings?per_page=100')])
   setAccounts((options.data as {accounts:Account[]}).accounts??[])
   setRows((list.data as Mapping[])??[])
  }catch(e){setError(e instanceof Error?e.message:'Gagal memuat konfigurasi mapping.')}
  finally{setLoading(false)}
 }
 useEffect(()=>{if(canView)void load()},[canView])
 function updateLeg(i:number,key:keyof Leg,value:string){setLegs(current=>current.map((leg,index)=>index===i?{...leg,[key]:value}:leg))}
 async function submit(e:FormEvent){
  e.preventDefault();setSaving(true);setError('');setNotice('')
  try{
   await api('/api/v1/accounting/account-posting-mappings',{method:'POST',body:JSON.stringify({
    mapping_code:code.trim().toUpperCase(),mapping_name:name,source_module:module,source_event_key:eventKey.trim(),
    event_schema_version:schemaVersion.trim(),effect_key:effect.trim(),effective_from:from,effective_to:to||null,
    legs:legs.map(leg=>({...leg,account_id:Number(leg.account_id)}))
   })})
   setNotice('Versi draft mapping berhasil dibuat. Mapping belum digunakan sampai diaktifkan.')
   setCreating(false);setCode('');setName('');setModule('sales');setEventKey('sales.invoice.posted');setEffect('invoice_receivable_revenue_tax');setLegs([{...blankLeg(),side:'DEBIT'},{...blankLeg(),side:'CREDIT'}]);await load()
  }catch(e){setError(e instanceof Error?e.message:'Gagal menyimpan mapping.')}
  finally{setSaving(false)}
 }
 async function activate(id:number){
  if(!window.confirm('Aktifkan versi mapping ini? Versi aktif akan dapat dipakai resolver untuk preview event.'))return
  setSaving(true);setError('');setNotice('')
  try{await api('/api/v1/accounting/account-posting-mappings/'+id+'/activate',{method:'POST'});setNotice('Mapping berhasil diaktifkan.');await load()}
  catch(e){setError(e instanceof Error?e.message:'Mapping tidak dapat diaktifkan.')}
  finally{setSaving(false)}
 }
 async function runPreview(e:FormEvent){
  e.preventDefault();setError('');setPreview(null)
  try{const result=await api('/api/v1/accounting/account-posting-mappings/preview',{method:'POST',body:JSON.stringify({source_event_key:transactionTypes.find(t=>t.label===previewType)?.event,effect_key:transactionTypes.find(t=>t.label===previewType)?.effect,effective_date:previewDate})});setPreview(result.data as typeof preview)}
  catch(e){setError(e instanceof Error?e.message:'Preview gagal dijalankan.')}
 }
 if(!canView)return <section className="mapping-page"><div className="mapping-alert">Anda tidak memiliki izin untuk melihat pemetaan akun jurnal.</div></section>
 return <section className="mapping-page">

  {notice&&<div className="mapping-notice" role="status">{notice}</div>}{error&&<div className="mapping-alert" role="alert">{error}</div>}
  {creating&&canManage&&<form className="mapping-card" onSubmit={submit}>
   <div className="mapping-card-heading"><div><h3>Versi Mapping Baru</h3><p>Perubahan konfigurasi disimpan sebagai versi baru; versi aktif tidak diedit.</p></div><span className="mapping-pill">DRAFT</span></div>
   <div className="mapping-section"><h4>Identitas dan jenis transaksi</h4><div className="mapping-grid">
    <label className="mapping-field"><span>Kode mapping *</span><input className="mapping-input" required maxLength={64} pattern="[A-Za-z0-9][A-Za-z0-9._-]*" value={code} onChange={e=>setCode(e.target.value)} placeholder="SALES-INVOICE"/></label>
    <label className="mapping-field"><span>Nama mapping *</span><input className="mapping-input" required maxLength={160} value={name} onChange={e=>setName(e.target.value)} placeholder="Pengakuan invoice penjualan"/></label>
    <label className="mapping-field"><span>Jenis transaksi *</span><select className="mapping-select" value={transactionTypes.find(t=>t.module===module&&t.event===eventKey&&t.effect===effect)?.label??transactionTypes[0].label} onChange={e=>{const selected=transactionTypes.find(t=>t.label===e.target.value);if(selected){setModule(selected.module);setEventKey(selected.event);setEffect(selected.effect)}}}>{transactionTypes.map(t=><option key={t.label} value={t.label}>{t.label}</option>)}</select></label>
    <label className="mapping-field"><span>Modul</span><input className="mapping-input" value={moduleLabels[module]??module} readOnly/></label>
    <label className="mapping-field"><span>Tujuan pencatatan</span><input className="mapping-input" value={transactionTypes.find(t=>t.module===module&&t.event===eventKey&&t.effect===effect)?.purpose??'Pencatatan transaksi'} readOnly/></label>

    <label className="mapping-field"><span>Versi format data *</span><input className="mapping-input" required maxLength={24} value={schemaVersion} onChange={e=>setSchemaVersion(e.target.value)} placeholder="1"/></label>
    <label className="mapping-field"><span>Berlaku mulai *</span><input className="mapping-input" type="date" required value={from} onChange={e=>setFrom(e.target.value)}/></label>
    <label className="mapping-field"><span>Berlaku sampai</span><input className="mapping-input" type="date" min={from} value={to} onChange={e=>setTo(e.target.value)}/></label>
   </div></div>
   <div className="mapping-section"><div className="mapping-section-heading"><div><h4>Baris jurnal</h4><p>Pilih akun COA aktif dan leaf. Minimal satu debit dan satu kredit.</p></div><button type="button" className="secondary-button" onClick={()=>setLegs(v=>[...v,blankLeg()])}>Tambah Baris</button></div>
    <div className="mapping-table-wrap"><table className="mapping-table"><thead><tr><th>Sisi</th><th>Akun COA</th><th>Deskripsi leg</th><th>Aksi</th></tr></thead><tbody>{legs.map((leg,i)=><tr key={i}>
     <td><select className="mapping-select" value={leg.side} onChange={e=>updateLeg(i,'side',e.target.value)}><option value="DEBIT">DEBIT</option><option value="CREDIT">CREDIT</option></select></td>
     <td><select className="mapping-select" required value={leg.account_id} onChange={e=>updateLeg(i,'account_id',e.target.value)}><option value="">Pilih akun aktif leaf</option>{accounts.map(a=><option key={a.id} value={a.id}>{a.account_code} — {a.account_name}</option>)}</select></td>
     <td><input className="mapping-input" maxLength={500} value={leg.description} onChange={e=>updateLeg(i,'description',e.target.value)} placeholder="Keterangan leg (opsional)"/></td>
     <td><button type="button" className="mapping-remove" disabled={legs.length<=2} onClick={()=>setLegs(v=>v.filter((_,index)=>index!==i))}>Hapus</button></td>
    </tr>)}</tbody></table></div>
   </div>
   <div className="mapping-warning">Mapping ini hanya menentukan sisi dan akun COA. Nominal, pajak, dimensi, dan resolver nilai belum dikonfigurasi karena kontrak source event dan kebijakan akuntansi terkait belum disahkan. Draft tidak membuat jurnal.</div>
   <div className="mapping-actions"><button type="button" className="secondary-button" disabled={saving} onClick={()=>setCreating(false)}>Batal</button><button type="submit" className="primary-button" disabled={saving||accounts.length===0}>{saving?'Menyimpan...':'Simpan Draft Mapping'}</button></div>
  </form>}
  <section className="mapping-card"><div className="mapping-card-heading"><div><h3>Daftar konfigurasi</h3><p>Setiap perubahan disimpan sebagai versi terpisah.</p></div><div className="mapping-list-actions">{canManage&&<button className="primary-button" onClick={()=>{setCreating(v=>!v);setError("");setNotice("")}}>{creating?"Tutup Form":"Buat Pemetaan"}</button>}<button className="secondary-button" disabled={loading} onClick={()=>void load()}>Muat ulang</button></div></div>
   {loading?<div className="mapping-empty">Memuat mapping...</div>:rows.length===0?<div className="mapping-empty">Belum ada konfigurasi mapping.</div>:<div className="mapping-table-wrap"><table className="mapping-table mapping-list-table"><thead><tr><th>Kode / Nama</th><th>Modul / Jenis transaksi</th><th>Tujuan pencatatan</th><th>Efektif</th><th>Versi</th><th>Legs</th><th>Status</th><th>Aksi</th></tr></thead><tbody>{rows.map(row=><tr key={row.id}>
    <td><strong>{row.mapping_code}</strong><small>{row.mapping_name}</small></td><td>{moduleLabels[row.source_module]??'Modul lainnya'}<small>{findTransaction(row.source_event_key,row.effect_key)?.label??'Jenis transaksi lainnya'}</small></td><td>{findTransaction(row.source_event_key,row.effect_key)?.purpose??'Pencatatan transaksi'}</td><td>{row.effective_from}<small>{row.effective_to??'Tanpa tanggal akhir'}</small></td><td>v{row.version}</td><td>{row.legs.map(l=><small key={l.id}>{l.side}: {l.account?.account_code} — {l.account?.account_name}</small>)}</td><td><span className={'mapping-pill '+(row.status==='active'?'is-active':'')}>{row.status}</span></td><td>{row.status==='draft'&&canManage?<button className="secondary-button" disabled={saving} onClick={()=>void activate(row.id)}>Aktifkan</button>:<span className="mapping-muted">{row.activator?.name??'—'}</span>}</td>
   </tr>)}</tbody></table></div>}
  </section>
  <section className="mapping-card"><div className="mapping-card-heading"><div><h3>Preview resolver</h3><p>Uji mapping aktif berdasarkan event, effect, dan tanggal efektif tanpa membuat jurnal.</p></div></div>
   <form className="mapping-preview-form" onSubmit={runPreview}>
    <label className="mapping-field"><span>Jenis transaksi</span><select className="mapping-select" value={previewType} onChange={e=>setPreviewType(e.target.value)}>{transactionTypes.map(t=><option key={t.label} value={t.label}>{t.label}</option>)}</select></label>
    <label className="mapping-field"><span>Tanggal transaksi</span><input className="mapping-input" type="date" required value={previewDate} onChange={e=>setPreviewDate(e.target.value)}/></label>
    <button className="primary-button" type="submit">Jalankan Preview</button>
   </form>
   {preview&&<div className="mapping-preview-result"><strong>{preview.matched?'Mapping ditemukan':'Mapping tidak dapat digunakan'}</strong><p>{preview.reason??(preview.mapping?String(preview.mapping.mapping_code)+' / versi '+String(preview.mapping.version):'')}</p>{preview.legs?.map((leg)=><div className="mapping-preview-leg" key={leg.line_no}><span>{leg.side}</span><strong>{leg.account?.code??'Akun tidak tersedia'} — {leg.account?.name??''}</strong><small>{leg.description}</small></div>)}{preview.notice&&<p className="mapping-muted">{preview.notice}</p>}</div>}
  </section>
 </section>
}
