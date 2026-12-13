import { useCallback, useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { api } from '../../lib/api/client'

type User = { permissions: string[]; is_super_admin: boolean }
type Row = Record<string, unknown> & { id: number }
type FormValues = Record<string, string>

const blank = (keys: string[]) => Object.fromEntries(keys.map(key => [key, ''])) as FormValues
const money = (value: unknown) => new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 4 }).format(Number(value ?? 0))
const text = (value: unknown) => value === null || value === undefined || value === '' ? '—' : String(value)

export function FinanceWorkspace({ user }: { user: User }) {
  const canViewCash = user.is_super_admin || user.permissions.includes('finance.cash-bank.view')
  const canManageCash = user.is_super_admin || user.permissions.includes('finance.cash-bank.manage')
  const canViewRecon = user.is_super_admin || user.permissions.includes('finance.bank-reconciliation.view')
  const canManageRecon = user.is_super_admin || user.permissions.includes('finance.bank-reconciliation.manage')
  const canViewReceipts = user.is_super_admin || user.permissions.includes('finance.receipts-payments.view')
  const canManageReceipts = user.is_super_admin || user.permissions.includes('finance.receipts-payments.manage')
  const [tab, setTab] = useState(canViewCash ? 'cash' : canViewReceipts ? 'receipts' : 'reconciliation')
  const [accounts, setAccounts] = useState<Row[]>([])
  const [transactions, setTransactions] = useState<Row[]>([])
  const [transfers, setTransfers] = useState<Row[]>([])
  const [reconciliations, setReconciliations] = useState<Row[]>([])
  const [receipts, setReceipts] = useState<Row[]>([])
  const [payments, setPayments] = useState<Row[]>([])
  const [methods, setMethods] = useState<Row[]>([])
  const [arOutstanding, setArOutstanding] = useState<Row[]>([])
  const [apOutstanding, setApOutstanding] = useState<Row[]>([])
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [accountForm, setAccountForm] = useState(blank(['code','name','account_type','branch_id','currency_id','gl_account_id']))
  const [transactionForm, setTransactionForm] = useState(blank(['transaction_no','account_id','transaction_type','transaction_date','currency_id','amount','base_amount','status']))
  const [transferForm, setTransferForm] = useState(blank(['transfer_no','from_account_id','to_account_id','transfer_date','currency_id','amount','fee_amount']))
  const [reconForm, setReconForm] = useState(blank(['account_id','statement_start','statement_end','opening_balance','closing_balance']))
  const [reconLineForm, setReconLineForm] = useState(blank(['statement_date','statement_ref','statement_amount','match_status','bank_transaction_id']))
  const [receiptForm, setReceiptForm] = useState(blank(['document_no','branch_id','customer_id','receipt_date','payment_method_id','cash_bank_account_id','currency_id','exchange_rate','amount','reference_no']))
  const [paymentForm, setPaymentForm] = useState(blank(['document_no','branch_id','supplier_id','payment_date','payment_method_id','cash_bank_account_id','currency_id','exchange_rate','amount','reference_no']))
  const [methodForm, setMethodForm] = useState(blank(['code','name','method_type']))
  const [matchingLineId, setMatchingLineId] = useState<number | null>(null)
  const [lineMatchValues, setLineMatchValues] = useState<Record<number, { bank_transaction_id: string; match_status: string }>>({})

  const load = useCallback(async () => {
    setLoading(true); setError('')
    try {
      const requests: Promise<unknown>[] = []
      if (canViewCash) requests.push(api('/api/v1/finance/cash-bank/accounts').then(r => setAccounts((r.data as Row[]) ?? [])))
      if (canViewCash) requests.push(api('/api/v1/finance/cash-bank/transactions').then(r => setTransactions((r.data as Row[]) ?? [])))
      if (canViewCash) requests.push(api('/api/v1/finance/bank-transfers').then(r => setTransfers((r.data as Row[]) ?? [])))
      if (canViewRecon) requests.push(api('/api/v1/finance/bank-reconciliations').then(r => setReconciliations((r.data as Row[]) ?? [])))
      if (canViewReceipts) {
        requests.push(api('/api/v1/finance/customer-receipts').then(r => setReceipts((r.data as Row[]) ?? [])))
        requests.push(api('/api/v1/finance/supplier-payments').then(r => setPayments((r.data as Row[]) ?? [])))
        requests.push(api('/api/v1/finance/payment-methods').then(r => setMethods((r.data as Row[]) ?? [])))
        requests.push(api('/api/v1/finance/ar/outstanding').then(r => setArOutstanding((r.data as Row[]) ?? [])))
        requests.push(api('/api/v1/finance/ap/outstanding').then(r => setApOutstanding((r.data as Row[]) ?? [])))
      }
      const results = await Promise.allSettled(requests)
      const failed = results.filter((result): result is PromiseRejectedResult => result.status === 'rejected')
      if (failed.length > 0) {
        const messages = failed.map(result => result.reason instanceof Error ? result.reason.message : 'Permintaan data gagal.')
        setError(messages.join(' '))
      }
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal memuat data keuangan.') }
    finally { setLoading(false) }
  }, [canViewCash, canViewRecon, canViewReceipts])

  useEffect(() => { void load() }, [load])

  async function submit(event: FormEvent<HTMLFormElement>, path: string, values: FormValues, reset: (value: FormValues) => void, keys: string[]) {
    event.preventDefault(); setSaving(true); setError(''); setNotice('')
    try {
      const payload = Object.fromEntries(Object.entries(values).map(([key, value]) => [key, value.trim() === '' ? undefined : value]))
      await api(path, { method: 'POST', body: JSON.stringify(payload) })
      reset(blank(keys)); setNotice('Data berhasil disimpan.'); await load()
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal menyimpan data.') }
    finally { setSaving(false) }
  }

  if (!canViewCash && !canViewRecon && !canViewReceipts) return <section className="workspace-card"><h2>Akses tidak tersedia</h2><p>Akun ini tidak memiliki izin untuk mengakses modul Finance.</p></section>

  const tabs = [
    ...(canViewCash ? [{ id: 'cash', label: 'Kas & Bank' }, { id: 'transfers', label: 'Transfer Bank' }] : []),
    ...(canViewRecon ? [{ id: 'reconciliation', label: 'Rekonsiliasi' }] : []),
    ...(canViewReceipts ? [{ id: 'receipts', label: 'Penerimaan & Pembayaran' }, { id: 'outstanding', label: 'AR / AP Outstanding' }] : []),
  ]
  const field = (label: string, key: string, values: FormValues, set: (value: FormValues) => void, type = 'text', required = true) => <label key={key}>{label}<input type={type} step={type === 'number' ? (key.endsWith('_id') ? '1' : 'any') : undefined} min={type === 'number' && key.endsWith('_id') ? '1' : undefined} required={required} value={values[key] ?? ''} onChange={event => set({ ...values, [key]: event.target.value })} /></label>
  const selectField = (label: string, key: string, values: FormValues, set: (value: FormValues) => void, options: Row[], optionLabel: (row: Row) => string) => options.length > 0 ? <label key={key}>{label}<select required value={values[key] ?? ''} onChange={event => set({ ...values, [key]: event.target.value })}><option value="">Pilih</option>{options.map(row => <option key={row.id} value={row.id}>{optionLabel(row)}</option>)}</select></label> : field(label+' (ID)', key, values, set, 'number')
  const formActions = <div className="form-actions"><button className="primary-button" disabled={saving}>{saving ? 'Menyimpan...' : 'Simpan draft/data'}</button></div>

  return <div className="finance-workspace">
    <section className="workspace-card">
      <div className="workspace-toolbar"><div><h2>Finance</h2><p>Pengelolaan akun kas/bank, transaksi, transfer, rekonsiliasi, penerimaan pelanggan, dan pembayaran supplier.</p></div><button className="secondary-button" type="button" onClick={() => void load()} disabled={loading}>{loading ? 'Memuat...' : 'Muat ulang'}</button></div>
      {error && <div className="form-error" role="alert">{error}</div>}
      {notice && <div className="form-notice" role="status">{notice}</div>}
      <div className="workspace-tabs" role="tablist" aria-label="Area Finance">{tabs.map(item => <button key={item.id} type="button" role="tab" aria-selected={tab === item.id} className={tab === item.id ? 'workspace-tab active' : 'workspace-tab'} onClick={() => setTab(item.id)}>{item.label}</button>)}</div>
    </section>

    {tab === 'outstanding' && canViewReceipts && <>
      <section className="workspace-card"><h3>Account Receivable — Outstanding Pelanggan</h3>
        <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Invoice</th><th>Tanggal</th><th>Jatuh tempo</th><th>Pelanggan</th><th>Cabang</th><th>Mata uang</th><th>Total invoice</th><th>Dialokasikan</th><th>Outstanding</th></tr></thead><tbody>{arOutstanding.map(row=><tr key={row.id}><td>{text(row.document_no)}</td><td>{text(row.invoice_date)}</td><td>{text(row.due_date)}</td><td>{text((row.customer as Row|null)?.name)}</td><td>{text((row.branch as Row|null)?.code)}</td><td>{text((row.currency as Row|null)?.code)}</td><td>{money(row.grand_total)}</td><td>{money(row.allocated_amount)}</td><td><strong>{money(row.outstanding_amount)}</strong></td></tr>)}</tbody></table>{arOutstanding.length===0&&<p className="empty-table">Tidak ada Sales Invoice posted dengan outstanding.</p>}</div>
      </section>
      <section className="workspace-card"><h3>Account Payable — Outstanding Supplier</h3>
        <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Invoice</th><th>Tanggal</th><th>Jatuh tempo</th><th>Supplier</th><th>Cabang</th><th>Mata uang</th><th>Total invoice</th><th>Dialokasikan</th><th>Outstanding</th></tr></thead><tbody>{apOutstanding.map(row=><tr key={row.id}><td>{text(row.document_no)}</td><td>{text(row.invoice_date)}</td><td>{text(row.due_date)}</td><td>{text((row.supplier as Row|null)?.name)}</td><td>{text((row.branch as Row|null)?.code)}</td><td>{text((row.currency as Row|null)?.code)}</td><td>{money(row.grand_total)}</td><td>{money(row.allocated_amount)}</td><td><strong>{money(row.outstanding_amount)}</strong></td></tr>)}</tbody></table>{apOutstanding.length===0&&<p className="empty-table">Tidak ada Purchase Invoice posted dengan outstanding.</p>}</div>
      </section>
    </>}
    {tab === 'cash' && canViewCash && <>
      <section className="workspace-card"><h3>Akun Kas & Bank</h3>
        <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Kode</th><th>Nama</th><th>Jenis</th><th>Cabang</th><th>Mata uang</th><th>Akun GL</th><th>Status</th></tr></thead><tbody>{accounts.map(row => <tr key={row.id}><td>{text(row.code)}</td><td>{text(row.name)}</td><td>{text(row.account_type)}</td><td>{text((row.branch as Row | null)?.name)}</td><td>{text((row.currency as Row | null)?.code)}</td><td>{text((row.gl_account as Row | null)?.account_code)}</td><td>{row.is_active ? 'Aktif' : 'Nonaktif'}</td></tr>)}</tbody></table>{accounts.length === 0 && <p className="empty-table">Belum ada akun kas/bank.</p>}</div>
        {canManageCash && <form className="data-form compact-form" onSubmit={event => void submit(event,'/api/v1/finance/cash-bank/accounts',accountForm,setAccountForm,['code','name','account_type','branch_id','currency_id','gl_account_id'])}><h3>Tambah akun kas/bank</h3>{field('Kode','code',accountForm,setAccountForm)}{field('Nama','name',accountForm,setAccountForm)}{field('Jenis akun','account_type',accountForm,setAccountForm)}{field('ID cabang (opsional)','branch_id',accountForm,setAccountForm,'number',false)}{field('ID mata uang','currency_id',accountForm,setAccountForm,'number')}{field('ID akun GL','gl_account_id',accountForm,setAccountForm,'number')}{formActions}<p className="field-hint">ID master diisi dari data cabang, mata uang, dan Chart of Accounts yang sudah terdaftar.</p></form>}
      </section>
      <section className="workspace-card"><h3>Transaksi Kas & Bank</h3>
        <div className="data-table-wrap"><table className="data-table"><thead><tr><th>No. transaksi</th><th>Tanggal</th><th>Akun</th><th>Jenis</th><th>Mata uang</th><th>Jumlah</th><th>Status</th></tr></thead><tbody>{transactions.map(row => <tr key={row.id}><td>{text(row.transaction_no)}</td><td>{text(row.transaction_date)}</td><td>{text((row.account as Row | null)?.code)}</td><td>{text(row.transaction_type)}</td><td>{text((row.currency as Row | null)?.code)}</td><td>{money(row.amount)}</td><td>{text(row.status)}</td></tr>)}</tbody></table>{transactions.length === 0 && <p className="empty-table">Belum ada transaksi kas/bank.</p>}</div>
        {canManageCash && <form className="data-form compact-form" onSubmit={event => void submit(event,'/api/v1/finance/cash-bank/transactions',transactionForm,setTransactionForm,['transaction_no','account_id','transaction_type','transaction_date','currency_id','amount','base_amount','status'])}><h3>Catat transaksi kas/bank</h3>{field('Nomor transaksi','transaction_no',transactionForm,setTransactionForm)}{selectField('Akun kas/bank','account_id',transactionForm,setTransactionForm,accounts,row=>String(row.code)+' — '+String(row.name))}{field('Jenis transaksi','transaction_type',transactionForm,setTransactionForm)}{field('Tanggal','transaction_date',transactionForm,setTransactionForm,'date')}{field('ID mata uang','currency_id',transactionForm,setTransactionForm,'number')}{field('Jumlah transaksi','amount',transactionForm,setTransactionForm,'number')}{field('Jumlah base currency','base_amount',transactionForm,setTransactionForm,'number')}{field('Status','status',transactionForm,setTransactionForm)}{formActions}<p className="field-hint">Status, base amount, dan exchange rate mengikuti nilai yang dimasukkan serta validasi API; belum ada proses posting jurnal otomatis.</p></form>}
      </section>
    </>}

    {tab === 'transfers' && canViewCash && <section className="workspace-card"><h3>Transfer Antar Akun</h3>
      <div className="data-table-wrap"><table className="data-table"><thead><tr><th>No. transfer</th><th>Tanggal</th><th>Dari</th><th>Ke</th><th>Mata uang</th><th>Jumlah</th><th>Status</th></tr></thead><tbody>{transfers.map(row => <tr key={row.id}><td>{text(row.transfer_no)}</td><td>{text(row.transfer_date)}</td><td>{text((row.from_account as Row | null)?.code)}</td><td>{text((row.to_account as Row | null)?.code)}</td><td>{text((row.currency as Row | null)?.code)}</td><td>{money(row.amount)}</td><td>{text(row.status)}</td></tr>)}</tbody></table>{transfers.length === 0 && <p className="empty-table">Belum ada transfer.</p>}</div>
      {canManageCash && <form className="data-form compact-form" onSubmit={event => void submit(event,'/api/v1/finance/bank-transfers',transferForm,setTransferForm,['transfer_no','from_account_id','to_account_id','transfer_date','currency_id','amount','fee_amount'])}><h3>Buat transfer</h3>{field('Nomor transfer','transfer_no',transferForm,setTransferForm)}{selectField('Akun sumber','from_account_id',transferForm,setTransferForm,accounts,row=>String(row.code)+' — '+String(row.name))}{selectField('Akun tujuan','to_account_id',transferForm,setTransferForm,accounts,row=>String(row.code)+' — '+String(row.name))}{field('Tanggal transfer','transfer_date',transferForm,setTransferForm,'date')}{field('ID mata uang','currency_id',transferForm,setTransferForm,'number')}{field('Jumlah','amount',transferForm,setTransferForm,'number')}{field('Biaya (opsional)','fee_amount',transferForm,setTransferForm,'number',false)}<p className="field-hint">Transfer baru selalu dibuat sebagai draft. Posting transfer belum tersedia.</p>{formActions}<p className="field-hint">Endpoint saat ini mencatat header transfer; belum memindahkan saldo atau membuat jurnal.</p></form>}
    </section>}

    {tab === 'reconciliation' && canViewRecon && <section className="workspace-card"><h3>Rekonsiliasi Bank</h3>
      <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Akun</th><th>Periode</th><th>Saldo awal</th><th>Saldo akhir</th><th>Status</th><th>Baris</th></tr></thead><tbody>{reconciliations.map(row => <tr key={row.id}><td>{text((row.account as Row | null)?.code)}</td><td>{text(row.statement_start)} – {text(row.statement_end)}</td><td>{money(row.opening_balance)}</td><td>{money(row.closing_balance)}</td><td>{text(row.status)}</td><td>{Array.isArray(row.lines) ? row.lines.length : 0}</td></tr>)}</tbody></table>{reconciliations.length === 0 && <p className="empty-table">Belum ada rekonsiliasi bank.</p>}</div>
      {reconciliations.map(reconciliation => <section className="workspace-card reconciliation-lines" key={reconciliation.id}><h4>Baris rekonsiliasi #{reconciliation.id} · {text((reconciliation.account as Row | null)?.code)}</h4>
        {Array.isArray(reconciliation.lines) && reconciliation.lines.map((lineValue) => { const line=lineValue as Row; const values=lineMatchValues[line.id] ?? {bank_transaction_id: line.bank_transaction_id ? String(line.bank_transaction_id) : '', match_status: String(line.match_status ?? '')}; return <div className="reconciliation-line" key={line.id}><div><strong>{text(line.statement_date)}</strong><span>{text(line.statement_ref)}</span><span>{money(line.statement_amount)}</span><span>Status: {text(line.match_status)}</span><span>Transaksi: {text((line.bank_transaction as Row | null)?.transaction_no)}</span></div>{canManageRecon && <form className="data-form compact-form" onSubmit={async event => {event.preventDefault();setMatchingLineId(line.id);setError('');setNotice('');try{const payload={bank_transaction_id:values.bank_transaction_id===''?null:Number(values.bank_transaction_id),match_status:values.match_status};await api(`/api/v1/finance/bank-reconciliation-lines/${line.id}/match`,{method:'PATCH',body:JSON.stringify(payload)});setNotice('Pencocokan baris diperbarui.');await load()}catch(cause){setError(cause instanceof Error?cause.message:'Gagal memperbarui pencocokan.')}finally{setMatchingLineId(null)}}}>
          {transactions.length>0?<label>Transaksi kas/bank<select value={values.bank_transaction_id} onChange={event=>setLineMatchValues({...lineMatchValues,[line.id]:{...values,bank_transaction_id:event.target.value}})}><option value="">Tidak ditautkan</option>{transactions.filter(tx=>Number(tx.account_id)===Number(reconciliation.account_id)).map(tx=><option key={tx.id} value={tx.id}>{String(tx.transaction_no)} · {String(tx.transaction_date)} · {money(tx.amount)}</option>)}</select></label>:field('ID transaksi kas/bank (kosongkan untuk melepas tautan)','bank_transaction_id',{bank_transaction_id:values.bank_transaction_id},v=>setLineMatchValues({...lineMatchValues,[line.id]:{...values,bank_transaction_id:v.bank_transaction_id}}),'number',false)}
          {field('Status pencocokan','match_status',{match_status:values.match_status},v=>setLineMatchValues({...lineMatchValues,[line.id]:{...values,match_status:v.match_status}}))}
          <div className="form-actions"><button className="primary-button" disabled={matchingLineId===line.id}>{matchingLineId===line.id?'Menyimpan...':'Simpan pencocokan'}</button></div>
        </form>}</div>})}
      </section>)}
      {canManageRecon && <form className="data-form compact-form" onSubmit={async event => {event.preventDefault();setSaving(true);setError('');setNotice('');try{const hasLine=reconLineForm.statement_date.trim()!==''||reconLineForm.statement_amount.trim()!=='';const payload={...Object.fromEntries(Object.entries(reconForm).map(([key,value])=>[key,value.trim()===''?undefined:value])),lines:hasLine?[{statement_date:reconLineForm.statement_date,statement_ref:reconLineForm.statement_ref.trim()||undefined,statement_amount:reconLineForm.statement_amount,match_status:reconLineForm.match_status,bank_transaction_id:reconLineForm.bank_transaction_id.trim()===''?undefined:Number(reconLineForm.bank_transaction_id)}]:[]};await api('/api/v1/finance/bank-reconciliations',{method:'POST',body:JSON.stringify(payload)});setReconForm(blank(['account_id','statement_start','statement_end','opening_balance','closing_balance']));setReconLineForm(blank(['statement_date','statement_ref','statement_amount','match_status','bank_transaction_id']));setNotice('Rekonsiliasi berhasil dibuat.');await load()}catch(cause){setError(cause instanceof Error?cause.message:'Gagal membuat rekonsiliasi.')}finally{setSaving(false)}}}><h3>Buat rekonsiliasi</h3>{selectField('Akun kas/bank','account_id',reconForm,setReconForm,accounts,row=>String(row.code)+' — '+String(row.name))}{field('Tanggal awal','statement_start',reconForm,setReconForm,'date')}{field('Tanggal akhir','statement_end',reconForm,setReconForm,'date')}{field('Saldo awal rekening koran','opening_balance',reconForm,setReconForm,'number')}{field('Saldo akhir rekening koran','closing_balance',reconForm,setReconForm,'number')}<p className="field-hint">Rekonsiliasi baru selalu dibuat sebagai draft. Finalisasi belum tersedia.</p><h4>Baris rekening koran awal (opsional)</h4>{field('Tanggal baris','statement_date',reconLineForm,setReconLineForm,'date',false)}{field('Referensi bank','statement_ref',reconLineForm,setReconLineForm,'text',false)}{field('Jumlah pada rekening koran','statement_amount',reconLineForm,setReconLineForm,'number',false)}{field('Status pencocokan','match_status',reconLineForm,setReconLineForm,'text',false)}{field('ID transaksi kas/bank (opsional)','bank_transaction_id',reconLineForm,setReconLineForm,'number',false)}<div className="form-actions"><button className="primary-button" disabled={saving}>{saving?'Menyimpan...':'Simpan rekonsiliasi'}</button></div><p className="field-hint">Form ini mendukung satu baris rekening koran awal. Backend memvalidasi tanggal baris dan akun transaksi yang ditautkan.</p></form>}
    </section>}
    {tab === 'receipts' && canViewReceipts && <>
      <section className="workspace-card"><h3>Metode Pembayaran</h3><div className="data-table-wrap"><table className="data-table"><thead><tr><th>Kode</th><th>Nama</th><th>Jenis</th><th>Status</th></tr></thead><tbody>{methods.map(row=><tr key={row.id}><td>{text(row.code)}</td><td>{text(row.name)}</td><td>{text(row.method_type)}</td><td>{row.is_active?'Aktif':'Nonaktif'}</td></tr>)}</tbody></table>{methods.length===0&&<p className="empty-table">Belum ada metode pembayaran aktif.</p>}</div>
      {canManageReceipts&&<form className="data-form compact-form" onSubmit={event=>void submit(event,'/api/v1/finance/payment-methods',methodForm,setMethodForm,['code','name','method_type'])}><h3>Tambah metode pembayaran</h3>{field('Kode','code',methodForm,setMethodForm)}{field('Nama','name',methodForm,setMethodForm)}{field('Jenis metode','method_type',methodForm,setMethodForm)}{formActions}</form>}</section>
      <section className="workspace-card"><h3>Customer Receipt</h3><div className="data-table-wrap"><table className="data-table"><thead><tr><th>Nomor</th><th>Tanggal</th><th>Pelanggan</th><th>Cabang</th><th>Metode</th><th>Akun</th><th>Jumlah</th><th>Status</th></tr></thead><tbody>{receipts.map(row=><tr key={row.id}><td>{text(row.document_no)}</td><td>{text(row.receipt_date)}</td><td>{text((row.customer as Row|null)?.name)}</td><td>{text((row.branch as Row|null)?.code)}</td><td>{text((row.payment_method as Row|null)?.name)}</td><td>{text((row.cash_bank_account as Row|null)?.code)}</td><td>{money(row.amount)}</td><td>{text(row.status)}</td></tr>)}</tbody></table>{receipts.length===0&&<p className="empty-table">Belum ada customer receipt.</p>}</div>
      {canManageReceipts&&<form className="data-form compact-form" onSubmit={event=>void submit(event,'/api/v1/finance/customer-receipts',receiptForm,setReceiptForm,['document_no','branch_id','customer_id','receipt_date','payment_method_id','cash_bank_account_id','currency_id','exchange_rate','amount','reference_no'])}><h3>Buat customer receipt (draft)</h3>{field('Nomor dokumen','document_no',receiptForm,setReceiptForm)}{field('ID cabang','branch_id',receiptForm,setReceiptForm,'number')}{field('ID pelanggan','customer_id',receiptForm,setReceiptForm,'number')}{field('Tanggal receipt','receipt_date',receiptForm,setReceiptForm,'date')}{selectField('Metode pembayaran','payment_method_id',receiptForm,setReceiptForm,methods,row=>String(row.name))}{selectField('Akun kas/bank','cash_bank_account_id',receiptForm,setReceiptForm,accounts,row=>String(row.code)+' — '+String(row.name))}{field('ID mata uang','currency_id',receiptForm,setReceiptForm,'number')}{field('Kurs (opsional)','exchange_rate',receiptForm,setReceiptForm,'number',false)}{field('Jumlah','amount',receiptForm,setReceiptForm,'number')}{field('Referensi (opsional)','reference_no',receiptForm,setReceiptForm,'text',false)}{formActions}</form>}</section>
      <section className="workspace-card"><h3>Supplier Payment</h3><div className="data-table-wrap"><table className="data-table"><thead><tr><th>Nomor</th><th>Tanggal</th><th>Supplier</th><th>Cabang</th><th>Metode</th><th>Akun</th><th>Jumlah</th><th>Status</th></tr></thead><tbody>{payments.map(row=><tr key={row.id}><td>{text(row.document_no)}</td><td>{text(row.payment_date)}</td><td>{text((row.supplier as Row|null)?.name)}</td><td>{text((row.branch as Row|null)?.code)}</td><td>{text((row.payment_method as Row|null)?.name)}</td><td>{text((row.cash_bank_account as Row|null)?.code)}</td><td>{money(row.amount)}</td><td>{text(row.status)}</td></tr>)}</tbody></table>{payments.length===0&&<p className="empty-table">Belum ada supplier payment.</p>}</div>
      {canManageReceipts&&<form className="data-form compact-form" onSubmit={event=>void submit(event,'/api/v1/finance/supplier-payments',paymentForm,setPaymentForm,['document_no','branch_id','supplier_id','payment_date','payment_method_id','cash_bank_account_id','currency_id','exchange_rate','amount','reference_no'])}><h3>Buat supplier payment (draft)</h3>{field('Nomor dokumen','document_no',paymentForm,setPaymentForm)}{field('ID cabang','branch_id',paymentForm,setPaymentForm,'number')}{field('ID supplier','supplier_id',paymentForm,setPaymentForm,'number')}{field('Tanggal payment','payment_date',paymentForm,setPaymentForm,'date')}{selectField('Metode pembayaran','payment_method_id',paymentForm,setPaymentForm,methods,row=>String(row.name))}{selectField('Akun kas/bank','cash_bank_account_id',paymentForm,setPaymentForm,accounts,row=>String(row.code)+' — '+String(row.name))}{field('ID mata uang','currency_id',paymentForm,setPaymentForm,'number')}{field('Kurs (opsional)','exchange_rate',paymentForm,setPaymentForm,'number',false)}{field('Jumlah','amount',paymentForm,setPaymentForm,'number')}{field('Referensi (opsional)','reference_no',paymentForm,setPaymentForm,'text',false)}{formActions}</form>}</section>
    </>}
  </div>
}
