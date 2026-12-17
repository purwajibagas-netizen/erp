import { useCallback, useEffect, useState } from 'react'
import { api } from '../../../lib/api/client'
import { allCollectionRows } from '../utils/response'

type Row = Record<string, unknown> & { id?: number }

export function RfqWorkspace({ user }: { user: { permissions: string[]; is_super_admin: boolean } }) {
  const canView = user.is_super_admin || user.permissions.includes('purchasing.rfqs.view')
  const canManage = user.is_super_admin || user.permissions.includes('purchasing.rfqs.manage')
  const [rfqs, setRfqs] = useState<Row[]>([])
  const [requests, setRequests] = useState<Row[]>([])
  const [suppliers, setSuppliers] = useState<Row[]>([])
  const [requestId, setRequestId] = useState('')
  const [supplierIds, setSupplierIds] = useState<string[]>([])
  const [rfqDate, setRfqDate] = useState(new Date().toISOString().slice(0, 10))
  const [closingDate, setClosingDate] = useState(new Date(Date.now() + 7 * 86400000).toISOString().slice(0, 10))
  const [busy, setBusy] = useState(false)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  const load = useCallback(async () => {
    if (!canView) return
    setLoading(true); setError('')
    try {
      const [rfqResult, requestResult, supplierResult] = await Promise.all([
        allCollectionRows<Row>(page => api('/api/v1/purchasing/rfqs?page=' + page)),
        allCollectionRows<Row>(page => api('/api/v1/purchasing/purchase-requests?page=' + page)),
        allCollectionRows<Row>(page => api('/api/v1/master-data/suppliers?page=' + page)),
      ])
      setRfqs(rfqResult)
      setRequests(requestResult.filter(row => row.status === 'approved'))
      setSuppliers(supplierResult.filter(row => row.is_active))
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal memuat data RFQ.') }
    finally { setLoading(false) }
  }, [canView])

  useEffect(() => { void load() }, [load])


  async function issue(id: number) {
    setBusy(true); setError(''); setNotice('')
    try {
      await api('/api/v1/purchasing/rfqs/' + id + '/issue', {
        method: 'POST',
        headers: { 'Idempotency-Key': crypto.randomUUID() },
        body: JSON.stringify({}),
      })
      setNotice('RFQ diterbitkan. Status undangan supplier diperbarui; pengiriman email belum diaktifkan.')
      await load()
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal menerbitkan RFQ.') }
    finally { setBusy(false) }
  }

  async function create(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault(); setBusy(true); setError(''); setNotice('')
    try {
      await api('/api/v1/purchasing/rfqs', {
        method: 'POST',
        headers: { 'Idempotency-Key': crypto.randomUUID() },
        body: JSON.stringify({
          purchase_request_id: Number(requestId),
          rfq_date: rfqDate,
          closing_date: closingDate,
          supplier_ids: supplierIds.map(Number),
        }),
      })
      setNotice('RFQ draft berhasil dibuat dari Purchase Request beserta supplier yang dipilih.')
      setRequestId(''); setSupplierIds([])
      await load()
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal membuat RFQ.') }
    finally { setBusy(false) }
  }

  return <section className="workspace-card">
    <div className="workspace-toolbar"><div><h2>Request for Quotation</h2><p>Permintaan penawaran supplier berdasarkan Purchase Request yang telah disetujui.</p></div><button className="secondary-button" type="button" onClick={() => void load()}>Muat ulang</button></div>
    {error && <div className="form-error" role="alert">{error}</div>}
    {notice && <div className="form-notice" role="status">{notice}</div>}
    {!canView ? <p className="empty-table">Akun tidak memiliki izin melihat RFQ.</p> : <>
      <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Nomor RFQ</th><th>Tanggal</th><th>Batas Penawaran</th><th>Purchase Request</th><th>Cabang</th><th>Item</th><th>Supplier</th><th>Status</th>{canManage && <th>Aksi</th>}</tr></thead><tbody>
        {rfqs.map((row, index) => <tr key={String(row.id ?? index)}><td>{String(row.document_no ?? '-')}</td><td>{String(row.rfq_date ?? '-')}</td><td>{String(row.closing_date ?? '-')}</td><td>{String((row.purchase_request as Row | undefined)?.document_no ?? '-')}</td><td>{String((row.branch as Row | undefined)?.name ?? '-')}</td><td>{Array.isArray(row.items) ? row.items.length : 0}</td><td>{Array.isArray(row.suppliers) ? row.suppliers.length : 0}</td><td>{String(row.status ?? '-')}</td>{canManage && <td>{row.status === 'draft' ? <button className="table-action" type="button" disabled={busy} onClick={() => void issue(Number(row.id))}>Terbitkan</button> : '-'}</td>}</tr>)}
      </tbody></table>{!loading && rfqs.length === 0 && <p className="empty-table">Belum ada RFQ.</p>}</div>
      {canManage && <form className="order-form" onSubmit={create}>
        <h3>Buat RFQ dari Purchase Request</h3>
        <label>Purchase Request disetujui<select required value={requestId} onChange={event => setRequestId(event.target.value)}><option value="">Pilih Purchase Request</option>{requests.map(row => <option key={String(row.id)} value={String(row.id)}>{String(row.document_no)} — {String((row.branch as Row | undefined)?.name ?? '')}</option>)}</select></label>
        <label>Tanggal RFQ<input type="date" required value={rfqDate} onChange={event => setRfqDate(event.target.value)} /></label>
        <label>Batas akhir penawaran<input type="date" min={rfqDate} required value={closingDate} onChange={event => setClosingDate(event.target.value)} /></label>
        <fieldset className="order-lines"><legend>Supplier yang diundang</legend>{suppliers.map(supplier => <label key={String(supplier.id)} className="checkbox-row"><input type="checkbox" checked={supplierIds.includes(String(supplier.id))} onChange={event => setSupplierIds(current => event.target.checked ? [...current, String(supplier.id)] : current.filter(id => id !== String(supplier.id)))} />{String(supplier.code)} — {String(supplier.name)}</label>)}{suppliers.length === 0 && <p className="empty-table">Tidak ada supplier aktif atau akses master supplier tidak tersedia.</p>}</fieldset>
        <div className="form-actions"><button className="primary-button" disabled={busy || supplierIds.length === 0}>{busy ? 'Menyimpan...' : 'Buat RFQ Draft'}</button></div>
      </form>}
    </>}
    {loading && <p className="loading-note">Memuat data...</p>}
  </section>
}
