import { useCallback, useEffect, useState } from 'react'
import { api } from '../../../lib/api/client'

type Row = Record<string, unknown> & { id?: number }

export function PurchaseInvoiceWorkspace({ user }: { user: { permissions: string[]; is_super_admin: boolean } }) {
  const canView = user.is_super_admin || user.permissions.includes('purchasing.invoices.view')
  const canManage = user.is_super_admin || user.permissions.includes('purchasing.invoices.manage')
  const [rows, setRows] = useState<Row[]>([])
  const [branches, setBranches] = useState<Row[]>([])
  const [suppliers, setSuppliers] = useState<Row[]>([])
  const [currencies, setCurrencies] = useState<Row[]>([])
  const [products, setProducts] = useState<Row[]>([])
  const [units, setUnits] = useState<Row[]>([])
  const [branchId, setBranchId] = useState('')
  const [supplierId, setSupplierId] = useState('')
  const [currencyId, setCurrencyId] = useState('')
  const [supplierInvoiceNo, setSupplierInvoiceNo] = useState('')
  const [invoiceDate, setInvoiceDate] = useState(new Date().toISOString().slice(0, 10))
  const [dueDate, setDueDate] = useState('')
  const [productId, setProductId] = useState('')
  const [unitId, setUnitId] = useState('')
  const [qty, setQty] = useState('1')
  const [unitPrice, setUnitPrice] = useState('0')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  const load = useCallback(async () => {
    if (!canView) return
    setError('')
    try {
      const [invoiceResult, branchResult, supplierResult, currencyResult, productResult, unitResult] = await Promise.all([
        api('/api/v1/purchasing/purchase-invoices'), api('/api/v1/organization/branches'),
        api('/api/v1/master-data/suppliers'), api('/api/v1/organization/currencies'),
        api('/api/v1/master-data/products'), api('/api/v1/master-data/units'),
      ])
      setRows(Array.isArray(invoiceResult.data) ? invoiceResult.data as Row[] : [])
      setBranches(Array.isArray(branchResult.data) ? branchResult.data as Row[] : [])
      setSuppliers(Array.isArray(supplierResult.data) ? supplierResult.data as Row[] : [])
      setCurrencies(Array.isArray(currencyResult.data) ? currencyResult.data as Row[] : [])
      setProducts(Array.isArray(productResult.data) ? productResult.data as Row[] : [])
      setUnits(Array.isArray(unitResult.data) ? unitResult.data as Row[] : [])
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal memuat Purchase Invoice.') }
  }, [canView])

  useEffect(() => { void load() }, [load])

  async function create(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault(); setBusy(true); setError(''); setNotice('')
    try {
      await api('/api/v1/purchasing/purchase-invoices', {
        method: 'POST', headers: { 'Idempotency-Key': crypto.randomUUID() },
        body: JSON.stringify({
          branch_id: Number(branchId), supplier_id: Number(supplierId), supplier_invoice_no: supplierInvoiceNo,
          invoice_date: invoiceDate, due_date: dueDate || null, currency_id: Number(currencyId),
          items: [{ product_id: Number(productId), unit_id: Number(unitId), qty, unit_price: unitPrice }],
        }),
      })
      setNotice('Purchase Invoice draft berhasil dicatat. Invoice belum diposting.')
      setSupplierInvoiceNo(''); setProductId(''); setUnitId(''); setQty('1'); setUnitPrice('0'); await load()
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal membuat Purchase Invoice.') }
    finally { setBusy(false) }
  }

  return <section className="workspace-card">
    <div className="workspace-toolbar"><div><h2>Purchase Invoice</h2><p>Pencatatan invoice supplier. Tahap matching PO–Goods Receipt–Invoice tersedia melalui API; posting AP menunggu konfigurasi akuntansi dan kebijakan toleransi.</p></div><button className="secondary-button" type="button" onClick={() => void load()}>Muat ulang</button></div>
    {error && <div className="form-error" role="alert">{error}</div>}
    {notice && <div className="form-notice" role="status">{notice}</div>}
    {!canView ? <p className="empty-table">Akun tidak memiliki izin melihat Purchase Invoice.</p> : <>
      <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Nomor Invoice</th><th>No. Supplier</th><th>Supplier</th><th>Tanggal</th><th>Total</th><th>Matching</th><th>Status</th></tr></thead><tbody>
        {rows.map((row, index) => <tr key={String(row.id ?? index)}><td>{String(row.document_no ?? '-')}</td><td>{String(row.supplier_invoice_no ?? '-')}</td><td>{String((row.supplier as Row | undefined)?.name ?? '-')}</td><td>{String(row.invoice_date ?? '-')}</td><td>{String(row.grand_total ?? '-')} {String((row.currency as Row | undefined)?.code ?? '')}</td><td>{String(row.matching_status ?? '-')}</td><td>{String(row.status ?? '-')}</td></tr>)}
      </tbody></table>{rows.length === 0 && <p className="empty-table">Belum ada Purchase Invoice.</p>}</div>
      {canManage && <form className="order-form" onSubmit={create}>
        <h3>Catat Purchase Invoice Draft</h3>
        <div className="form-grid">
          <label>Cabang<select required value={branchId} onChange={event => setBranchId(event.target.value)}><option value="">Pilih cabang</option>{branches.map(row => <option key={String(row.id)} value={String(row.id)}>{String(row.code)} - {String(row.name)}</option>)}</select></label>
          <label>Supplier<select required value={supplierId} onChange={event => setSupplierId(event.target.value)}><option value="">Pilih supplier</option>{suppliers.map(row => <option key={String(row.id)} value={String(row.id)}>{String(row.code)} - {String(row.name)}</option>)}</select></label>
          <label>No. Invoice Supplier<input required value={supplierInvoiceNo} onChange={event => setSupplierInvoiceNo(event.target.value)} /></label>
          <label>Tanggal Invoice<input type="date" required value={invoiceDate} onChange={event => setInvoiceDate(event.target.value)} /></label>
          <label>Jatuh Tempo<input type="date" value={dueDate} onChange={event => setDueDate(event.target.value)} /></label>
          <label>Mata Uang<select required value={currencyId} onChange={event => setCurrencyId(event.target.value)}><option value="">Pilih mata uang</option>{currencies.filter(row => row.is_active).map(row => <option key={String(row.id)} value={String(row.id)}>{String(row.code)} - {String(row.name)}</option>)}</select></label>
          <label>Produk<select required value={productId} onChange={event => setProductId(event.target.value)}><option value="">Pilih produk</option>{products.filter(row => row.is_active && row.is_purchasable).map(row => <option key={String(row.id)} value={String(row.id)}>{String(row.code)} - {String(row.name)}</option>)}</select></label>
          <label>Satuan<select required value={unitId} onChange={event => setUnitId(event.target.value)}><option value="">Pilih satuan</option>{units.filter(row => row.is_active).map(row => <option key={String(row.id)} value={String(row.id)}>{String(row.code)}</option>)}</select></label>
          <label>Qty<input required type="number" min="0.000001" step="0.000001" value={qty} onChange={event => setQty(event.target.value)} /></label>
          <label>Harga Satuan<input required type="number" min="0" step="0.0001" value={unitPrice} onChange={event => setUnitPrice(event.target.value)} /></label>
        </div>
        <div className="form-actions"><button className="primary-button" disabled={busy}>{busy ? 'Menyimpan...' : 'Simpan Draft Invoice'}</button></div>
      </form>}
    </>}
  </section>
}
