import { useCallback, useEffect, useState } from 'react'
import { api } from '../../../lib/api/client'

type Row = Record<string, unknown> & { id?: number }

export function SupplierQuotationWorkspace({ user }: { user: { permissions: string[]; is_super_admin: boolean } }) {
  const canView = user.is_super_admin || user.permissions.includes('purchasing.quotations.view')
  const canManage = user.is_super_admin || user.permissions.includes('purchasing.quotations.manage')
  const [rows, setRows] = useState<Row[]>([])
  const [rfqs, setRfqs] = useState<Row[]>([])
  const [currencies, setCurrencies] = useState<Row[]>([])
  const [rfqId, setRfqId] = useState('')
  const [supplierId, setSupplierId] = useState('')
  const [currencyId, setCurrencyId] = useState('')
  const [quotationDate, setQuotationDate] = useState(new Date().toISOString().slice(0, 10))
  const [validUntil, setValidUntil] = useState('')
  const [leadTime, setLeadTime] = useState('')
  const [reference, setReference] = useState('')
  const [items, setItems] = useState<Array<{ rfq_item_id: string; label: string; qty: string; unit_price: string }>>([])
  const [busy, setBusy] = useState(false)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  const load = useCallback(async () => {
    if (!canView) return
    setLoading(true); setError('')
    try {
      const [quotationResult, rfqResult, currencyResult] = await Promise.all([
        api('/api/v1/purchasing/quotations'),
        api('/api/v1/purchasing/rfqs'),
        api('/api/v1/organization/currencies'),
      ])
      setRows(Array.isArray(quotationResult.data) ? quotationResult.data as Row[] : [])
      setRfqs((Array.isArray(rfqResult.data) ? rfqResult.data as Row[] : []).filter(row => row.status === 'issued'))
      setCurrencies((Array.isArray(currencyResult.data) ? currencyResult.data as Row[] : []).filter(row => row.is_active))
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal memuat Supplier Quotation.') }
    finally { setLoading(false) }
  }, [canView])

  useEffect(() => { void load() }, [load])

  function selectRfq(value: string) {
    setRfqId(value); setSupplierId(''); setItems([])
    const rfq = rfqs.find(row => String(row.id) === value)
    if (!rfq) return
    const sourceItems = Array.isArray(rfq.items) ? rfq.items as Row[] : []
    setItems(sourceItems.map(item => ({
      rfq_item_id: String(item.id),
      label: String((item.product as Row | undefined)?.code ?? '') + ' - ' + String((item.product as Row | undefined)?.name ?? ''),
      qty: String(item.qty ?? ''),
      unit_price: '',
    })))
  }

  async function create(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault(); setBusy(true); setError(''); setNotice('')
    try {
      await api('/api/v1/purchasing/quotations', {
        method: 'POST',
        headers: { 'Idempotency-Key': crypto.randomUUID() },
        body: JSON.stringify({
          rfq_id: Number(rfqId), supplier_id: Number(supplierId), currency_id: Number(currencyId),
          quotation_date: quotationDate, valid_until: validUntil || null,
          lead_time_days: leadTime ? Number(leadTime) : null,
          supplier_reference: reference || null,
          items: items.map(item => ({ rfq_item_id: Number(item.rfq_item_id), unit_price: item.unit_price })),
        }),
      })
      setNotice('Supplier Quotation draft berhasil dicatat. Kurs dan nilai ekuivalen IDR disimpan sebagai snapshot.')
      setRfqId(''); setSupplierId(''); setCurrencyId(''); setItems([]); setReference(''); setLeadTime(''); setValidUntil('')
      await load()
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal mencatat Supplier Quotation.') }
    finally { setBusy(false) }
  }

  async function submit(id: number) {
    setBusy(true); setError(''); setNotice('')
    try {
      await api('/api/v1/purchasing/quotations/' + id + '/submit', {
        method: 'POST', headers: { 'Idempotency-Key': crypto.randomUUID() }, body: JSON.stringify({}),
      })
      setNotice('Supplier Quotation berhasil disubmit.')
      await load()
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal submit Supplier Quotation.') }
    finally { setBusy(false) }
  }

  const selectedRfq = rfqs.find(row => String(row.id) === rfqId)
  const invitedSuppliers = Array.isArray(selectedRfq?.suppliers) ? selectedRfq.suppliers as Row[] : []

  return <section className="workspace-card">
    <div className="workspace-toolbar"><div><h2>Supplier Quotation</h2><p>Pencatatan penawaran supplier atas RFQ yang telah diterbitkan. Konversi menggunakan kurs historis ke IDR.</p></div><button className="secondary-button" type="button" onClick={() => void load()}>Muat ulang</button></div>
    {error && <div className="form-error" role="alert">{error}</div>}
    {notice && <div className="form-notice" role="status">{notice}</div>}
    {!canView ? <p className="empty-table">Akun tidak memiliki izin melihat Supplier Quotation.</p> : <>
      <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Nomor Quotation</th><th>RFQ</th><th>Supplier</th><th>Mata Uang</th><th>Total Asli</th><th>Total IDR</th><th>Kurs IDR</th><th>Status</th>{canManage && <th>Aksi</th>}</tr></thead><tbody>
        {rows.map((row, index) => <tr key={String(row.id ?? index)}><td>{String(row.document_no ?? '-')}</td><td>{String((row.rfq as Row | undefined)?.document_no ?? '-')}</td><td>{String((row.supplier as Row | undefined)?.name ?? '-')}</td><td>{String((row.currency as Row | undefined)?.code ?? '-')}</td><td>{String(row.subtotal ?? '-')}</td><td>{String(row.base_subtotal ?? '-')}</td><td>{String(row.exchange_rate ?? '-')}</td><td>{String(row.status ?? '-')}</td>{canManage && <td>{row.status === 'draft' ? <button className="table-action" type="button" disabled={busy} onClick={() => void submit(Number(row.id))}>Submit</button> : '-'}</td>}</tr>)}
      </tbody></table>{!loading && rows.length === 0 && <p className="empty-table">Belum ada Supplier Quotation.</p>}</div>
      {canManage && <form className="order-form" onSubmit={create}>
        <h3>Catat penawaran supplier</h3>
        <label>RFQ diterbitkan<select required value={rfqId} onChange={event => selectRfq(event.target.value)}><option value="">Pilih RFQ</option>{rfqs.map(row => <option key={String(row.id)} value={String(row.id)}>{String(row.document_no)}</option>)}</select></label>
        <label>Supplier yang diundang<select required value={supplierId} onChange={event => setSupplierId(event.target.value)}><option value="">Pilih supplier</option>{invitedSuppliers.map(link => { const supplier = link.supplier as Row | undefined; return <option key={String(supplier?.id)} value={String(supplier?.id)}>{String(supplier?.code ?? '')} - {String(supplier?.name ?? '')}</option> })}</select></label>
        <label>Mata uang penawaran<select required value={currencyId} onChange={event => setCurrencyId(event.target.value)}><option value="">Pilih mata uang</option>{currencies.map(currency => <option key={String(currency.id)} value={String(currency.id)}>{String(currency.code)} - {String(currency.name)}</option>)}</select></label>
        <label>Tanggal quotation<input type="date" required value={quotationDate} onChange={event => setQuotationDate(event.target.value)} /></label>
        <label>Berlaku sampai<input type="date" min={quotationDate} value={validUntil} onChange={event => setValidUntil(event.target.value)} /></label>
        <label>Lead time (hari)<input type="number" min="0" value={leadTime} onChange={event => setLeadTime(event.target.value)} /></label>
        <label>Nomor referensi supplier<input value={reference} onChange={event => setReference(event.target.value)} /></label>
        {items.length > 0 && <fieldset className="order-lines"><legend>Harga penawaran per item</legend>{items.map((item, index) => <div className="order-line" key={item.rfq_item_id}><label>{item.label} - Qty {item.qty}<input type="number" min="0" step="0.0001" required placeholder="Harga satuan dalam mata uang quotation" value={item.unit_price} onChange={event => setItems(current => current.map((line, i) => i === index ? { ...line, unit_price: event.target.value } : line))} /></label></div>)}</fieldset>}
        <div className="form-actions"><button className="primary-button" disabled={busy || items.length === 0}>{busy ? 'Menyimpan...' : 'Simpan Quotation Draft'}</button></div>
      </form>}
    </>}
    {loading && <p className="loading-note">Memuat data...</p>}
  </section>
}
