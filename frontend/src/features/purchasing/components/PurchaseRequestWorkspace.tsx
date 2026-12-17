import { useCallback, useEffect, useState } from 'react'
import { api } from '../../../lib/api/client'
import { allCollectionRows } from '../utils/response'

type Row = Record<string, unknown> & { id?: number }

export function PurchaseRequestWorkspace({ user }: { user: { permissions: string[]; is_super_admin: boolean; default_branch_id?: number | null } }) {
  const canView = user.is_super_admin || user.permissions.includes('purchasing.requests.view')
  const canManage = user.is_super_admin || user.permissions.includes('purchasing.requests.manage')
  const canSubmit = user.is_super_admin || user.permissions.includes('workflow.requests.submit')
  const [rows, setRows] = useState<Row[]>([])
  const [branches, setBranches] = useState<Row[]>([])
  const [products, setProducts] = useState<Row[]>([])
  const [units, setUnits] = useState<Row[]>([])
  const [warehouses, setWarehouses] = useState<Row[]>([])
  const [branchId, setBranchId] = useState(user.default_branch_id ? String(user.default_branch_id) : '')
  const [warehouseId, setWarehouseId] = useState('')
  const [editingId, setEditingId] = useState<number | null>(null)
  const [requestDate, setRequestDate] = useState(new Date().toISOString().slice(0, 10))
  const [requiredDate, setRequiredDate] = useState(new Date().toISOString().slice(0, 10))
  const [justification, setJustification] = useState('')
  const [items, setItems] = useState([{ product_id: '', qty: '1', unit_id: '', estimated_price: '' }])
  const [loading, setLoading] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  const load = useCallback(async () => {
    if (!canView) return
    setLoading(true); setError('')
    try {
      const [requests, branchResult, productResult, unitResult, warehouseResult] = await Promise.all([
        allCollectionRows<Row>(page => api('/api/v1/purchasing/purchase-requests?page=' + page)),
        allCollectionRows<Row>(page => api('/api/v1/organization/branches?page=' + page)),
        allCollectionRows<Row>(page => api('/api/v1/master-data/products?page=' + page)),
        allCollectionRows<Row>(page => api('/api/v1/master-data/units?page=' + page)),
        allCollectionRows<Row>(page => api('/api/v1/organization/warehouses?page=' + page)),
      ])
      setRows(requests)
      setBranches(branchResult.filter(row => row.is_active))
      setProducts(productResult.filter(row => row.is_active && row.is_purchasable))
      setUnits(unitResult.filter(row => row.is_active))
      setWarehouses(warehouseResult.filter(row => row.is_active))
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal memuat Purchase Request.') }
    finally { setLoading(false) }
  }, [canView])

  useEffect(() => { void load() }, [load])

  useEffect(() => {
    const available = warehouses.filter(row => String(row.branch_id) === branchId)
    if (available.length === 1) setWarehouseId(String(available[0].id))
    else if (!available.some(row => String(row.id) === warehouseId)) setWarehouseId('')
  }, [branchId, warehouses])


  function updateItem(index: number, key: keyof typeof items[number], value: string) {
    setItems(current => current.map((item, itemIndex) => itemIndex === index ? { ...item, [key]: value, ...(key === 'product_id' ? { unit_id: String(products.find(product => String(product.id) === value)?.base_unit_id ?? '') } : {}) } : item))
  }

  function startEdit(row: Row) {
    setEditingId(Number(row.id))
    setBranchId(String(row.branch_id ?? ''))
    setWarehouseId(String(row.warehouse_id ?? ''))
    setRequestDate(String(row.request_date ?? '').slice(0, 10))
    setRequiredDate(String(row.required_date ?? '').slice(0, 10))
    setJustification(String(row.justification ?? ''))
    const lines = Array.isArray(row.items) ? row.items as Row[] : []
    setItems(lines.map(line => ({
      product_id: String(line.product_id ?? ''),
      qty: String(line.qty ?? '1'),
      unit_id: String(line.unit_id ?? ''),
      estimated_price: line.estimated_price == null ? '' : String(line.estimated_price),
    })))
    setError('')
    setNotice('')
    window.scrollTo({ top: 0, behavior: 'smooth' })
  }

  function resetForm() {
    setEditingId(null)
    setBranchId(user.default_branch_id ? String(user.default_branch_id) : '')
    setWarehouseId('')
    setRequestDate(new Date().toISOString().slice(0, 10))
    setRequiredDate(new Date().toISOString().slice(0, 10))
    setJustification('')
    setItems([{ product_id: '', qty: '1', unit_id: '', estimated_price: '' }])
  }

  async function submitForApproval(row: Row) {
    setBusy(true); setError(''); setNotice('')
    try {
      await api('/api/v1/workflow/approval-requests', {
        method: 'POST',
        headers: { 'Idempotency-Key': crypto.randomUUID() },
        body: JSON.stringify({
          document_type: 'purchase_request',
          document_id: String(row.id),
          branch_id: Number(row.branch_id),
          amount: String(row.estimated_total),
          currency_id: Number(row.currency_id),
        }),
      })
      setNotice('Purchase Request berhasil diajukan untuk approval.')
      await load()
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal mengajukan approval Purchase Request.') }
    finally { setBusy(false) }
  }


  async function save(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault(); setBusy(true); setError(''); setNotice('')
    try {
      await api(editingId
        ? '/api/v1/purchasing/purchase-requests/' + editingId
        : '/api/v1/purchasing/purchase-requests', {
        method: editingId ? 'PUT' : 'POST',
        headers: { 'Idempotency-Key': crypto.randomUUID() },
        body: JSON.stringify({
          branch_id: Number(branchId), warehouse_id: Number(warehouseId), request_date: requestDate, required_date: requiredDate, justification,
          items: items.map(item => ({
            product_id: Number(item.product_id), qty: item.qty, unit_id: Number(item.unit_id),
            estimated_price: item.estimated_price,
          })),
        }),
      })
      setNotice(editingId ? 'Perubahan Purchase Request draft berhasil disimpan.' : 'Purchase Request berhasil disimpan sebagai draft.')
      resetForm()
      await load()
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal menyimpan Purchase Request.') }
    finally { setBusy(false) }
  }

  return <section className="workspace-card">
    <div className="workspace-toolbar"><div><h2>Purchase Request</h2><p>Permintaan kebutuhan barang internal sebelum proses RFQ dan pemilihan supplier.</p></div><button className="secondary-button" type="button" onClick={() => void load()}>Muat ulang</button></div>
    {error && <div className="form-error" role="alert">{error}</div>}
    {notice && <div className="form-notice" role="status">{notice}</div>}
    {!canView ? <p className="empty-table">Akun tidak memiliki izin melihat Purchase Request.</p> : <>
      <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Nomor PR</th><th>Tanggal</th><th>Dibutuhkan</th><th>Cabang</th><th>Pemohon</th><th>Warehouse</th><th>Item</th><th>Estimasi Total (Mata Uang Dasar)</th><th>Status</th>{(canManage || canSubmit) && <th>Aksi</th>}</tr></thead><tbody>
        {rows.map((row, index) => <tr key={String(row.id ?? index)}><td>{String(row.document_no ?? '-')}</td><td>{String(row.request_date ?? '-')}</td><td>{String(row.required_date ?? '-')}</td><td>{String((row.branch as Row | undefined)?.name ?? '-')}</td><td>{String((row.requester as Row | undefined)?.name ?? '-')}</td><td>{String((row.warehouse as Row | undefined)?.name ?? '-')}</td><td>{Array.isArray(row.items) ? row.items.length : 0}</td><td>{new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(Number(row.estimated_total ?? 0))} {String((row.currency as Row | undefined)?.code ?? '')}</td><td>{String(row.status ?? '-')}</td>{(canManage || canSubmit) && <td>{['draft', 'revision_required', 'approval_invalidated'].includes(String(row.status)) ? <>{canManage && <button className="table-action" type="button" onClick={() => startEdit(row)}>{row.status === 'draft' ? 'Ubah Draft' : 'Perbaiki Dokumen'}</button>}{canSubmit && <button className="table-action" type="button" disabled={busy} onClick={() => void submitForApproval(row)}>{row.status === 'draft' ? 'Ajukan Approval' : 'Ajukan Ulang'}</button>}</> : '-'}</td>}</tr>)}
      </tbody></table>{!loading && rows.length === 0 && <p className="empty-table">Belum ada Purchase Request.</p>}</div>
      {canManage && <form className="order-form" onSubmit={save}>
        <h3>{editingId ? 'Ubah Purchase Request draft' : 'Buat Purchase Request draft'}</h3>
        <label>Cabang<select required value={branchId} onChange={event => { setBranchId(event.target.value); setWarehouseId('') }}><option value="">Pilih cabang</option>{branches.map(row => <option key={String(row.id)} value={String(row.id)}>{String(row.code)} - {String(row.name)}</option>)}</select></label>
        <label>Warehouse<select required value={warehouseId} onChange={event => setWarehouseId(event.target.value)}><option value="">Pilih warehouse</option>{warehouses.filter(row => !branchId || String(row.branch_id) === branchId).map(row => <option key={String(row.id)} value={String(row.id)}>{String(row.code)} - {String(row.name)}</option>)}</select></label>
        <label>Tanggal permintaan<input type="date" required value={requestDate} onChange={event => setRequestDate(event.target.value)} /></label>
        <label>Tanggal dibutuhkan<input type="date" min={requestDate} required value={requiredDate} onChange={event => setRequiredDate(event.target.value)} /></label>
        <label>Justifikasi / alasan kebutuhan<textarea required maxLength={5000} value={justification} onChange={event => setJustification(event.target.value)} /></label>
        <div className="order-lines"><div className="order-lines-heading"><h4>Item permintaan</h4><button className="secondary-button" type="button" onClick={() => setItems(current => [...current, { product_id: '', qty: '1', unit_id: '', estimated_price: '' }])}>Tambah baris</button></div>
          {items.map((item, index) => <div className="order-line" key={index}>
            <label>Produk<select required value={item.product_id} onChange={event => updateItem(index, 'product_id', event.target.value)}><option value="">Pilih produk</option>{products.map(row => <option key={String(row.id)} value={String(row.id)}>{String(row.code)} - {String(row.name)}</option>)}</select></label>
            <label>Jumlah<input type="number" min="0.000001" step="0.000001" required value={item.qty} onChange={event => updateItem(index, 'qty', event.target.value)} /></label>
            <label>Satuan<select required value={item.unit_id} onChange={event => updateItem(index, 'unit_id', event.target.value)}><option value="">Pilih satuan</option>{units.map(row => <option key={String(row.id)} value={String(row.id)}>{String(row.code)} - {String(row.name)}</option>)}</select></label>
            <label>Estimasi harga satuan (IDR)<input type="number" min="0" step="0.0001" required value={item.estimated_price} onChange={event => updateItem(index, 'estimated_price', event.target.value)} /></label>
            <button className="table-action" type="button" disabled={items.length === 1} onClick={() => setItems(current => current.filter((_, itemIndex) => itemIndex !== index))}>Hapus baris</button>
          </div>)}
        </div>
        <div className="form-actions"><button className="primary-button" disabled={busy}>{busy ? 'Menyimpan...' : editingId ? 'Simpan Perubahan' : 'Simpan Draft'}</button>{editingId && <button className="secondary-button" type="button" disabled={busy} onClick={resetForm}>Batal Ubah</button>}</div>
      </form>}
    </>}
    {loading && <p className="loading-note">Memuat data...</p>}
  </section>
}
