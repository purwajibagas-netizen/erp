import { useCallback, useEffect, useMemo, useState } from 'react'
import { api } from '../../../lib/api/client'

type User = { permissions: string[]; is_super_admin: boolean }
type Note = { id:number; document_no:string; status:string; amount:string; allocated_amount:string; credit_balance_amount:string; available_credit_balance_amount:string; supplier_id:number; branch_id:number; currency_id:number; supplier:{code:string;name:string}; branch:{code:string;name:string}; currency:{code:string} }
type OpenItem = { id:number; supplier_id:number; branch_id:number; currency_id:number; outstanding_amount:string; status:string; supplier:{code:string;name:string}; invoice:{document_no:string}; currency:{code:string} }
type Balance = { id:number; supplier_id:number; currency_id:number; balance_amount:string; supplier:{code:string;name:string}; currency:{code:string} }
type Bank = { id:number; account_code:string; account_name:string; cash_bank_type:'CASH'|'BANK' }
type Refund = { id:number; document_no:string; supplier_id:number; branch_id:number; currency_id:number; amount:string; status:string; reference_no:string|null; reason:string; supplier:{code:string;name:string}; bank_account:{account_code:string;account_name:string}; journal_entry?:{journal_no:string;status:string}|null }
type Tab = 'application'|'refund'
const today=()=>new Date().toISOString().slice(0,10)
const key=()=>crypto.randomUUID()
const money=(value:string|number)=>new Intl.NumberFormat('id-ID',{minimumFractionDigits:2,maximumFractionDigits:4}).format(Number(value)||0)
const allowed=(user:User,permission:string)=>user.is_super_admin||user.permissions.includes(permission)

export function SupplierCreditSettlementWorkspace({user}:{user:User}) {
  const canView=allowed(user,'purchasing.credit-notes.view')
  const canApply=allowed(user,'purchasing.credit-notes.apply')
  const canRefundView=allowed(user,'purchasing.credit-notes.refund.view')
  const canRefundManage=allowed(user,'purchasing.credit-notes.refund.manage')
  const canRefundApprove=allowed(user,'purchasing.credit-notes.refund.approve')
  const canRefundProcess=allowed(user,'purchasing.credit-notes.refund.process')
  const [tab,setTab]=useState<Tab>(canView?'application':'refund')
  const [notes,setNotes]=useState<Note[]>([])
  const [refundNotes,setRefundNotes]=useState<Note[]>([])
  const [openItems,setOpenItems]=useState<OpenItem[]>([])
  const [balances,setBalances]=useState<Balance[]>([])
  const [banks,setBanks]=useState<Bank[]>([])
  const [refunds,setRefunds]=useState<Refund[]>([])
  const [noteId,setNoteId]=useState('')
  const [openItemId,setOpenItemId]=useState('')
  const [applicationAmount,setApplicationAmount]=useState('')
  const [applicationDate,setApplicationDate]=useState(today())
  const [refundNoteId,setRefundNoteId]=useState('')
  const [bankId,setBankId]=useState('')
  const [refundAmount,setRefundAmount]=useState('')
  const [refundReason,setRefundReason]=useState('')
  const [refundEvidence,setRefundEvidence]=useState('')
  const [reference,setReference]=useState('')
  const [loading,setLoading]=useState(false)
  const [saving,setSaving]=useState(false)
  const [error,setError]=useState('')
  const [notice,setNotice]=useState('')

  const load=useCallback(async()=>{
    if(!canView&&!canRefundView)return
    setLoading(true);setError('')
    try{
      const tasks:Promise<unknown>[]=[]
      if(canView)tasks.push(api('/api/v1/purchasing/supplier-credit-notes?status=posted&per_page=100'),api('/api/v1/purchasing/supplier-credit-notes/options'))
      if(canRefundView)tasks.push(api('/api/v1/purchasing/supplier-refunds/options'),api('/api/v1/purchasing/supplier-refunds?per_page=100'))
      const results=await Promise.all(tasks)
      let cursor=0
      if(canView){
        const noteResult=results[cursor++] as {data:{data:Note[]}}
        const optionResult=results[cursor++] as {data:{ap_open_items:OpenItem[]}}
        setNotes(noteResult.data?.data??[])
        setOpenItems(optionResult.data?.ap_open_items??[])
      }
      if(canRefundView){
        const optionResult=results[cursor++] as {data:{balances:Balance[];credit_notes:Note[];bank_accounts:Bank[]}}
        const refundResult=results[cursor++] as {data:{data:Refund[]}}
        setBalances(optionResult.data?.balances??[])
        setRefundNotes(optionResult.data?.credit_notes??[])
        setBanks(optionResult.data?.bank_accounts??[])
        setRefunds(refundResult.data?.data??[])
      }
    }catch(cause){setError(cause instanceof Error?cause.message:'Gagal memuat data Supplier Credit Settlement.')}
    finally{setLoading(false)}
  },[canView,canRefundView])

  useEffect(()=>{void load()},[load])
  const selectedNote=notes.find(row=>String(row.id)===noteId)
  const eligibleItems=useMemo(()=>openItems.filter(row=>selectedNote&&row.status==='open'&&row.supplier_id===selectedNote.supplier_id&&row.branch_id===selectedNote.branch_id&&row.currency_id===selectedNote.currency_id),[openItems,selectedNote])
  const selectedRefundNote=refundNotes.find(row=>String(row.id)===refundNoteId)
  const selectedBalance=selectedRefundNote?balances.find(row=>row.supplier_id===selectedRefundNote.supplier_id&&row.currency_id===selectedRefundNote.currency_id):undefined

  async function apply(event:React.FormEvent<HTMLFormElement>){
    event.preventDefault()
    if(!selectedNote||!openItemId)return
    setSaving(true);setError('');setNotice('')
    try{
      const result=await api('/api/v1/purchasing/supplier-credit-balances/apply',{method:'POST',headers:{'Idempotency-Key':key()},body:JSON.stringify({supplier_id:selectedNote.supplier_id,branch_id:selectedNote.branch_id,currency_id:selectedNote.currency_id,supplier_credit_note_id:selectedNote.id,ap_open_item_id:Number(openItemId),amount:applicationAmount,application_date:applicationDate})})
      const row=result.data as {document_no?:string;journal_entry?:{journal_no?:string}}
      setNotice('Aplikasi saldo kredit '+(row.document_no??'')+' berhasil diposting'+(row.journal_entry?.journal_no?' dengan jurnal '+row.journal_entry.journal_no:'')+'.')
      setApplicationAmount('');setOpenItemId('');await load()
    }catch(cause){setError(cause instanceof Error?cause.message:'Aplikasi Supplier Credit Balance gagal.')}
    finally{setSaving(false)}
  }

  async function requestRefund(event:React.FormEvent<HTMLFormElement>){
    event.preventDefault()
    if(!selectedRefundNote||!selectedBalance)return
    setSaving(true);setError('');setNotice('')
    try{
      const result=await api('/api/v1/purchasing/supplier-refunds',{method:'POST',headers:{'Idempotency-Key':key()},body:JSON.stringify({supplier_id:selectedRefundNote.supplier_id,branch_id:selectedRefundNote.branch_id,currency_id:selectedRefundNote.currency_id,bank_account_id:Number(bankId),amount:refundAmount,reason:refundReason,evidence:refundEvidence.split(/\r?\n/).map(value=>value.trim()).filter(Boolean),reference_no:reference||null})})
      const row=result.data as Refund
      setNotice('Permintaan refund '+row.document_no+' berhasil diajukan. Saldo belum berkurang sampai refund diproses.')
      setRefundAmount('');setRefundReason('');setRefundEvidence('');setReference('');await load()
    }catch(cause){setError(cause instanceof Error?cause.message:'Permintaan Supplier Refund gagal.')}
    finally{setSaving(false)}
  }

  async function refundAction(row:Refund,action:'approve'|'process'){
    if(action==='process'&&!window.confirm('Proses refund '+row.document_no+' sebesar '+money(row.amount)+'? Tindakan ini memposting jurnal dan mengurangi Supplier Credit Balance.'))return
    setSaving(true);setError('');setNotice('')
    try{
      const result=await api('/api/v1/purchasing/supplier-refunds/'+row.id+'/'+action,{method:'POST',headers:{'Idempotency-Key':key()},body:JSON.stringify({})})
      const data=result.data as Refund
      setNotice(action==='approve'?'Refund '+row.document_no+' disetujui.':'Refund '+row.document_no+' diproses'+(data.journal_entry?.journal_no?' dengan jurnal '+data.journal_entry.journal_no:'')+'.')
      await load()
    }catch(cause){setError(cause instanceof Error?cause.message:'Aksi Supplier Refund gagal.')}
    finally{setSaving(false)}
  }

  if(!canView&&!canRefundView)return <section className="workspace-card"><h2>Supplier Credit Settlement</h2><p className="form-error">Anda tidak memiliki izin melihat proses settlement supplier.</p></section>
  return <section className="workspace-card supplier-settlement">
    <div className="workspace-toolbar"><div><h2>Supplier Credit Settlement</h2><p>Gunakan saldo kredit posted untuk mengurangi AP atau ajukan pengembalian dana supplier.</p></div><button type="button" className="secondary-button" disabled={loading} onClick={()=>void load()}>Muat ulang</button></div>
    {error&&<div className="form-error" role="alert">{error}</div>}{notice&&<div className="form-notice" role="status">{notice}</div>}
    <div className="workspace-tabs" role="tablist" aria-label="Supplier credit settlement">
      {canView&&<button type="button" className={'workspace-tab '+(tab==='application'?'selected':'')} role="tab" aria-selected={tab==='application'} onClick={()=>setTab('application')}>Aplikasi ke AP</button>}
      {canRefundView&&<button type="button" className={'workspace-tab '+(tab==='refund'?'selected':'')} role="tab" aria-selected={tab==='refund'} onClick={()=>setTab('refund')}>Supplier Refund</button>}
    </div>
    {tab==='application'&&canView&&<>
      {canApply&&<form className="order-form" onSubmit={apply}>
        <h3>Aplikasi Supplier Credit Balance ke Invoice</h3>
        <p className="field-hint">Hanya Credit Note posted dan AP Open Item dengan supplier, cabang, serta mata uang yang sama yang dapat dipilih. Batas saldo divalidasi kembali oleh backend saat posting.</p>
        <label>Supplier Credit Note<select required value={noteId} onChange={event=>{setNoteId(event.target.value);setOpenItemId('')}}><option value="">Pilih Credit Note posted</option>{notes.filter(row=>Number(row.available_credit_balance_amount)>0).map(row=><option key={row.id} value={row.id}>{row.document_no} · {row.supplier.code} · {row.currency.code} · saldo tersedia {money(row.available_credit_balance_amount)}</option>)}</select></label>
        <label>Invoice AP<select required value={openItemId} onChange={event=>setOpenItemId(event.target.value)} disabled={!selectedNote}><option value="">Pilih invoice outstanding</option>{eligibleItems.map(row=><option key={row.id} value={row.id}>{row.invoice.document_no} · outstanding {money(row.outstanding_amount)}</option>)}</select></label>
        <label>Tanggal aplikasi<input type="date" required value={applicationDate} onChange={event=>setApplicationDate(event.target.value)}/></label>
        <label>Jumlah aplikasi<input type="number" min="0.0001" step="0.0001" required value={applicationAmount} onChange={event=>setApplicationAmount(event.target.value)} placeholder="0.0000"/></label>
        <div className="form-actions"><button className="primary-button" disabled={saving||!selectedNote||!openItemId||Number(applicationAmount)<=0}>{saving?'Memproses...':'Posting Aplikasi Kredit'}</button></div>
      </form>}
      <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Credit Note</th><th>Supplier</th><th>Cabang</th><th>Mata Uang</th><th>Nilai CN</th><th>Saldo Kredit CN</th><th>Status</th></tr></thead><tbody>{notes.map(row=><tr key={row.id}><td><strong>{row.document_no}</strong></td><td>{row.supplier.code} · {row.supplier.name}</td><td>{row.branch.code}</td><td>{row.currency.code}</td><td>{money(row.amount)}</td><td>{money(row.available_credit_balance_amount)}</td><td>{row.status}</td></tr>)}{!notes.length&&!loading&&<tr><td colSpan={7} className="empty-table">Belum ada Supplier Credit Note posted.</td></tr>}</tbody></table></div>
    </>}
    {tab==='refund'&&canRefundView&&<>
      {canRefundManage&&<form className="order-form" onSubmit={requestRefund}>
        <h3>Ajukan Supplier Refund</h3>
        <p className="field-hint">Permintaan harus disetujui pengguna lain. Saldo kredit baru berkurang setelah processor yang berbeda memproses refund dan jurnal berhasil diposting.</p>
        <label>Referensi Credit Note / Cabang<select required value={refundNoteId} onChange={event=>setRefundNoteId(event.target.value)}><option value="">Pilih supplier dan cabang sumber</option>{refundNotes.filter(row=>balances.some(balance=>balance.supplier_id===row.supplier_id&&balance.currency_id===row.currency_id&&Number(balance.balance_amount)>0)).map(row=><option key={row.id} value={row.id}>{row.supplier.code} · {row.branch.code} · {row.currency.code}</option>)}</select></label>
        <label>Saldo supplier tersedia<input readOnly value={selectedBalance?money(selectedBalance.balance_amount):'Pilih referensi Credit Note'}/></label>
        <label>Akun Kas / Bank<select required value={bankId} onChange={event=>setBankId(event.target.value)}><option value="">Pilih akun kas/bank</option>{banks.map(row=><option key={row.id} value={row.id}>{row.account_code} · {row.account_name} ({row.cash_bank_type})</option>)}</select></label>
        <label>Jumlah refund<input type="number" min="0.0001" step="0.0001" max={selectedBalance?.balance_amount} required value={refundAmount} onChange={event=>setRefundAmount(event.target.value)}/></label>
        <label>Referensi transfer<input maxLength={120} value={reference} onChange={event=>setReference(event.target.value)}/></label>
        <label>Alasan refund<textarea required minLength={5} maxLength={1000} value={refundReason} onChange={event=>setRefundReason(event.target.value)}/></label>
        <label>Bukti pendukung (satu referensi per baris)<textarea required value={refundEvidence} onChange={event=>setRefundEvidence(event.target.value)} placeholder="Nomor dokumen / URL bukti / referensi"/></label>
        <div className="form-actions"><button className="primary-button" disabled={saving||!selectedRefundNote||!selectedBalance||!bankId||Number(refundAmount)<=0}>{saving?'Mengajukan...':'Ajukan Refund'}</button></div>
      </form>}
      <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Nomor Refund</th><th>Supplier</th><th>Jumlah</th><th>Akun Kas / Bank</th><th>Referensi</th><th>Status</th><th>Jurnal</th><th>Aksi</th></tr></thead><tbody>{refunds.map(row=><tr key={row.id}><td><strong>{row.document_no}</strong></td><td>{row.supplier.code} · {row.supplier.name}</td><td>{money(row.amount)}</td><td>{row.bank_account.account_code}</td><td>{row.reference_no??'—'}</td><td>{row.status}</td><td>{row.journal_entry?.journal_no??'—'}</td><td><div className="inventory-pagination">{canRefundApprove&&row.status==='submitted'&&<button type="button" className="secondary-button" disabled={saving} onClick={()=>void refundAction(row,'approve')}>Setujui</button>}{canRefundProcess&&row.status==='approved'&&<button type="button" className="primary-button" disabled={saving} onClick={()=>void refundAction(row,'process')}>Proses Refund</button>}</div></td></tr>)}{!refunds.length&&!loading&&<tr><td colSpan={8} className="empty-table">Belum ada permintaan Supplier Refund.</td></tr>}</tbody></table></div>
    </>}
    {loading&&<p className="loading-note" role="status">Memuat data settlement...</p>}
  </section>
}
