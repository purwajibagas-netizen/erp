import { useEffect, useMemo, useState } from 'react'
import type { FormEvent } from 'react'
import { api } from '../../../lib/api/client'
import '../styles/journal-entry.css'

type Account = {id:number;account_code:string;account_name:string}
type Period = {id:number;period_code:string;start_date:string;end_date:string}
type Currency = {id:number;code:string;name:string;decimal_places:number}
type Line = {account_id:string;debit:string;credit:string;description:string}
type Journal = {id:number;journal_no:string|null;journal_date:string;description:string|null;status:string;currency:{code:string};period:{period_code:string};total_debit:string|null;total_credit:string|null}
type User = {permissions:string[];is_super_admin:boolean}
const blankLine=():Line=>({account_id:'',debit:'',credit:'',description:''})
const money=(v:number)=>new Intl.NumberFormat('id-ID',{minimumFractionDigits:2,maximumFractionDigits:4}).format(v)

export default function JournalEntryPage({user}:{user:User}) {
 const canView=user.is_super_admin||user.permissions.includes('accounting.journals.view')
 const canManage=user.is_super_admin||user.permissions.includes('accounting.journals.manage')
 const [accounts,setAccounts]=useState<Account[]>([]),[periods,setPeriods]=useState<Period[]>([]),[currencies,setCurrencies]=useState<Currency[]>([])
 const [rows,setRows]=useState<Journal[]>([]),[baseCurrencyId,setBaseCurrencyId]=useState<number|null>(null)
 const [loading,setLoading]=useState(true),[saving,setSaving]=useState(false),[error,setError]=useState(''),[notice,setNotice]=useState('')
 const [creating,setCreating]=useState(false)
 const [date,setDate]=useState(new Date().toISOString().slice(0,10)),[periodId,setPeriodId]=useState(''),[currencyId,setCurrencyId]=useState(''),[rate,setRate]=useState('1'),[description,setDescription]=useState('')
 const [lines,setLines]=useState<Line[]>([blankLine(),blankLine()])
 const selectedCurrency=currencies.find(c=>String(c.id)===currencyId)
 const totalDebit=useMemo(()=>lines.reduce((sum,line)=>sum+(Number(line.debit)||0),0),[lines])
 const totalCredit=useMemo(()=>lines.reduce((sum,line)=>sum+(Number(line.credit)||0),0),[lines])
 const balanced=lines.length>=2&&Math.round(totalDebit*10000)===Math.round(totalCredit*10000)&&totalDebit>0
 const baseReady=baseCurrencyId!==null&&selectedCurrency!==undefined&&Number(selectedCurrency.id)===Number(baseCurrencyId)
 async function load(){
  setLoading(true);setError('')
  try{
   const [opt,list]=await Promise.all([api('/api/v1/accounting/journal-entries/options'),api('/api/v1/accounting/journal-entries?per_page=50')])
   const data=opt.data as {accounts:Account[];periods:Period[];currencies:Currency[];base_currency_id:number|null}
   setAccounts(data.accounts);setPeriods(data.periods);setCurrencies(data.currencies);setBaseCurrencyId(data.base_currency_id)
   setRows((list.data as Journal[])??[])
   if(data.periods.length)setPeriodId(v=>v||String(data.periods[0].id))
   if(data.currencies.length)setCurrencyId(v=>v||String(data.base_currency_id??data.currencies[0].id))
  }catch(e){setError(e instanceof Error?e.message:'Gagal memuat data jurnal.')}
  finally{setLoading(false)}
 }
 useEffect(()=>{if(canView)void load()},[canView])
 function updateLine(index:number,key:keyof Line,value:string){setLines(current=>current.map((line,i)=>i===index?{...line,[key]:value,...(key==='debit'&&value?{credit:''}:{}),...(key==='credit'&&value?{debit:''}:{})}:line))}
 async function submit(event:FormEvent){
  event.preventDefault();setSaving(true);setError('');setNotice('')
  try{
   const result=await api('/api/v1/accounting/journal-entries',{method:'POST',body:JSON.stringify({
    journal_date:date,period_id:Number(periodId),currency_id:Number(currencyId),exchange_rate:selectedCurrency?.id===baseCurrencyId?1:Number(rate)||null,
    branch_id:null,description,
    lines:lines.map(line=>({...line,account_id:Number(line.account_id),debit:Number(line.debit)||0,credit:Number(line.credit)||0}))
   })})
   const created=result.data as Journal
   setNotice('Draft jurnal berhasil disimpan. Nomor jurnal akan dialokasikan pada tahap posting.')
   setCreating(false);setLines([blankLine(),blankLine()]);setDescription('');await load()
   if(!created?.id)setError('Respons tersimpan, tetapi ID jurnal tidak diterima.')
  }catch(e){setError(e instanceof Error?e.message:'Gagal menyimpan draft jurnal.')}
  finally{setSaving(false)}
 }
 if(!canView)return <section className="journal-page"><div className="journal-alert">Anda tidak memiliki izin untuk melihat jurnal.</div></section>
 return <section className="journal-page">

  {notice&&<div className="journal-notice" role="status">{notice}</div>}{error&&<div className="journal-alert" role="alert">{error}</div>}
  {creating&&canManage&&<form className="journal-form" onSubmit={submit}>
   <div className="journal-form-heading"><div><span className="journal-eyebrow">TRANSAKSI DRAFT</span><h3>Form Jurnal Umum</h3><p>Draft belum membentuk saldo Buku Besar (General Ledger).</p></div></div>
   <div className="journal-header-grid">
    <label className="journal-field"><span>Tanggal jurnal <b>*</b></span><input className="journal-input" type="date" required value={date} onChange={e=>setDate(e.target.value)}/></label>
    <label className="journal-field"><span>Periode keuangan <b>*</b></span><select className="journal-select" required value={periodId} onChange={e=>setPeriodId(e.target.value)}><option value="">Pilih periode</option>{periods.map(p=><option key={p.id} value={p.id}>{p.period_code} ({p.start_date} – {p.end_date})</option>)}</select></label>
    <label className="journal-field"><span>Mata uang transaksi <b>*</b></span><select className="journal-select" required value={currencyId} onChange={e=>setCurrencyId(e.target.value)}><option value="">Pilih mata uang</option>{currencies.map(c=><option key={c.id} value={c.id}>{c.code} — {c.name}</option>)}</select></label>
    <label className="journal-field"><span>Kurs historis {selectedCurrency?.id!==baseCurrencyId?'*':''}</span><input className="journal-input" type="number" min="0.00000001" step="0.00000001" value={rate} disabled={selectedCurrency?.id===baseCurrencyId} onChange={e=>setRate(e.target.value)} required={selectedCurrency?.id!==baseCurrencyId}/></label>
    <label className="journal-field journal-field-wide"><span>Keterangan jurnal <b>*</b></span><textarea className="journal-input journal-textarea" required maxLength={5000} value={description} onChange={e=>setDescription(e.target.value)} placeholder="Jelaskan tujuan dan dasar transaksi jurnal."/></label>
   </div>
   <div className="journal-lines-heading"><div><h4>Baris jurnal</h4><p>Pilih akun aktif yang dapat diposting. Satu baris hanya boleh debit atau kredit.</p></div><button type="button" className="secondary-button" onClick={()=>setLines(v=>[...v,blankLine()])}>Tambah Baris</button></div>
   <div className="journal-lines-wrap"><table className="journal-lines-table"><thead><tr><th style={{minWidth:230}}>Akun COA</th><th style={{minWidth:150}}>Debit ({selectedCurrency?.code??''})</th><th style={{minWidth:150}}>Kredit ({selectedCurrency?.code??''})</th><th style={{minWidth:180}}>Keterangan baris</th><th>Aksi</th></tr></thead><tbody>{lines.map((line,index)=><tr key={index}>
    <td><select className="journal-select" required value={line.account_id} onChange={e=>updateLine(index,'account_id',e.target.value)}><option value="">Pilih akun</option>{accounts.map(a=><option key={a.id} value={a.id}>{a.account_code} — {a.account_name}</option>)}</select></td>
    <td><input className="journal-input journal-amount" type="number" min="0" step="0.0001" value={line.debit} onChange={e=>updateLine(index,'debit',e.target.value)} placeholder="0.00"/></td>
    <td><input className="journal-input journal-amount" type="number" min="0" step="0.0001" value={line.credit} onChange={e=>updateLine(index,'credit',e.target.value)} placeholder="0.00"/></td>
    <td><input className="journal-input" value={line.description} onChange={e=>updateLine(index,'description',e.target.value)} placeholder="Keterangan (opsional)"/></td>
    <td><button type="button" className="journal-remove" disabled={lines.length<=2} onClick={()=>setLines(v=>v.filter((_,i)=>i!==index))}>Hapus</button></td>
   </tr>)}</tbody></table></div>
   <div className="journal-totals"><div><span>Total debit</span><strong>{money(totalDebit)} {selectedCurrency?.code}</strong></div><div><span>Total kredit</span><strong>{money(totalCredit)} {selectedCurrency?.code}</strong></div><div className={balanced?'is-balanced':'is-unbalanced'}><span>Selisih</span><strong>{money(Math.abs(totalDebit-totalCredit))}</strong><small>{balanced?'Seimbang': 'Belum seimbang'}</small></div></div>
   {!baseCurrencyId&&<div className="journal-alert">Base currency perusahaan belum dikonfigurasi. Draft dapat disimpan, tetapi nilai base currency belum dihitung dan posting belum tersedia.</div>}
   {!baseReady&&baseCurrencyId!==null&&<div className="journal-alert">Kurs historis tersimpan, tetapi konversi base currency belum diaktifkan karena arah kurs dan kebijakan pembulatan belum disahkan.</div>}
   <div className="journal-actions"><button type="button" className="secondary-button" onClick={()=>setCreating(false)} disabled={saving}>Batal</button><button type="submit" className="primary-button" disabled={saving||!balanced||!periodId||!currencyId}>{saving?'Menyimpan...':'Simpan Draft'}</button></div>
  </form>}
  <div className="journal-list-card"><div className="journal-list-heading"><div><h3>Daftar jurnal</h3><p>Daftar jurnal umum yang tersimpan sebagai draft.</p></div><div className="journal-list-actions">{canManage&&<button className="primary-button" onClick={()=>{setCreating(v=>!v);setError('');setNotice('')}}>{creating?'Tutup Form':'Buat Jurnal'}</button>}<button className="secondary-button" onClick={()=>void load()} disabled={loading}>Muat ulang</button></div></div>
   {loading?<div className="journal-empty">Memuat data jurnal...</div>:rows.length===0?<div className="journal-empty">Belum ada jurnal yang tercatat.</div>:<div className="journal-list-wrap"><table className="journal-list-table"><thead><tr><th>Nomor jurnal</th><th>Tanggal</th><th>Periode</th><th>Keterangan</th><th>Mata uang</th><th>Debit base</th><th>Kredit base</th><th>Status</th></tr></thead><tbody>{rows.map(row=><tr key={row.id}><td>{row.journal_no??'Belum bernomor (draft)'}</td><td>{row.journal_date}</td><td>{row.period?.period_code}</td><td>{row.description}</td><td>{row.currency?.code}</td><td>{row.total_debit===null?'—':money(Number(row.total_debit))}</td><td>{row.total_credit===null?'—':money(Number(row.total_credit))}</td><td><span className="journal-status">{row.status}</span></td></tr>)}</tbody></table></div>}
  </div>
 </section>
}
