import { useCallback, useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { api } from '../../../lib/api/client'

type Row = Record<string, unknown> & { id: number }
const rows = (value: unknown): Row[] => Array.isArray(value) ? value as Row[] : []
const label = (value: unknown) => String(value ?? '—')

export function StockTransferPanel({ user }: { user: { permissions: string[]; is_super_admin: boolean } }) {
  const canView = user.is_super_admin || user.permissions.includes('inventory.transfers.view')
  const canManage = user.is_super_admin || user.permissions.includes('inventory.transfers.manage')
  const canLoadWarehouses = user.is_super_admin || user.permissions.includes('organization.warehouses.view')
  const canLoadProducts = user.is_super_admin || user.permissions.includes('master-data.products.view')
  const canCreate = canManage && canLoadWarehouses && canLoadProducts
  const [transfers, setTransfers] = useState<Row[]>([])
  const [warehouses, setWarehouses] = useState<Row[]>([])
  const [products, setProducts] = useState<Row[]>([])
  const [batches, setBatches] = useState<Row[]>([])
  const [serials, setSerials] = useState<Row[]>([])
  const [batchId, setBatchId] = useState('')
  const [serialId, setSerialId] = useState('')
  const [sourceLocationId, setSourceLocationId] = useState('')
  const [destinationLocationId, setDestinationLocationId] = useState('')
  const [sourceLocations, setSourceLocations] = useState<Row[]>([])
  const [destinationLocations, setDestinationLocations] = useState<Row[]>([])
  const [source, setSource] = useState('')
  const [destination, setDestination] = useState('')
  const [product, setProduct] = useState('')
  const [quantity, setQuantity] = useState('')
  const [busy, setBusy] = useState(false)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  const load = useCallback(async () => {
    if (!canView) return
    setLoading(true); setError('')
    try {
      const [transferResult, warehouseResult, productResult] = await Promise.all([
        api('/api/v1/inventory/transfers'),
        canLoadWarehouses ? api('/api/v1/organization/warehouses') : Promise.resolve({ data: [] }),
        canLoadProducts ? api('/api/v1/master-data/products') : Promise.resolve({ data: [] }),
      ])
      setTransfers(rows(transferResult.data))
      setWarehouses(rows(warehouseResult.data).filter(row => row.is_active))
      setProducts(rows(productResult.data).filter(row => row.is_active && row.is_stock_item && ['none', 'batch', 'serial'].includes(String(row.tracking_type))))
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal memuat transfer stok.') }
    finally { setLoading(false) }
  }, [canView, canLoadWarehouses, canLoadProducts])

  useEffect(() => { void load() }, [load])

  useEffect(() => {
    setSourceLocationId('')
    if (!source) { setSourceLocations([]); return }
    api('/api/v1/inventory/locations?warehouse_id=' + encodeURIComponent(source) + '&per_page=100')
      .then(response => setSourceLocations(rows(response.data)))
      .catch(cause => setError(cause instanceof Error ? cause.message : 'Gagal memuat lokasi gudang asal.'))
  }, [source])

  useEffect(() => {
    setDestinationLocationId('')
    if (!destination) { setDestinationLocations([]); return }
    api('/api/v1/inventory/locations?warehouse_id=' + encodeURIComponent(destination) + '&per_page=100')
      .then(response => setDestinationLocations(rows(response.data)))
      .catch(cause => setError(cause instanceof Error ? cause.message : 'Gagal memuat lokasi gudang tujuan.'))
  }, [destination])

  useEffect(() => {
    setBatchId(''); setSerialId(''); setBatches([]); setSerials([])
    if (!product) return
    Promise.all([
      api('/api/v1/inventory/batches?product_id=' + encodeURIComponent(product) + '&per_page=100'),
      api('/api/v1/inventory/serial-numbers?product_id=' + encodeURIComponent(product) + '&per_page=100'),
    ]).then(([batchResult, serialResult]) => {
      setBatches(rows(batchResult.data))
      setSerials(rows(serialResult.data).filter(row => Number(((row.current_dimension as Row | undefined)?.warehouse_id) ?? 0) === Number(source)))
    }).catch(cause => setError(cause instanceof Error ? cause.message : 'Gagal memuat batch dan serial number.'))
  }, [product, source])


  const selectedProduct = products.find(row => String(row.id) === product)

  async function createDraft(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); setBusy(true); setError(''); setNotice('')
    try {
      await api('/api/v1/inventory/transfers', {
        method: 'POST', headers: { 'Idempotency-Key': crypto.randomUUID() },
        body: JSON.stringify({ source_warehouse_id: Number(source), destination_warehouse_id: Number(destination), items: [{ product_id: Number(product), quantity: selectedProduct?.tracking_type === 'serial' ? '1.000000' : quantity, ...(batchId ? { batch_id: Number(batchId) } : {}), ...(serialId ? { serial_id: Number(serialId) } : {}), ...(sourceLocationId ? { source_location_id: Number(sourceLocationId) } : {}), ...(destinationLocationId ? { destination_location_id: Number(destinationLocationId) } : {}) }] }),
      })
      setQuantity(''); setBatchId(''); setSerialId(''); setSourceLocationId(''); setDestinationLocationId(''); setNotice('Draft transfer berhasil dibuat. Stok belum berubah sebelum Dispatch.')
      await load()
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal membuat transfer.') }
    finally { setBusy(false) }
  }

  async function act(id: number, action: 'dispatch' | 'receive') {
    const message = action === 'dispatch' ? 'Dispatch akan mengurangi stok gudang asal dan memindahkannya ke status in-transit.' : 'Receipt akan menambahkan stok ke gudang tujuan.'
    if (!window.confirm(message)) return
    setBusy(true); setError(''); setNotice('')
    try {
      await api(`/api/v1/inventory/transfers/${id}/${action}`, { method: 'POST', headers: { 'Idempotency-Key': crypto.randomUUID() } })
      setNotice(action === 'dispatch' ? 'Transfer berhasil di-dispatch.' : 'Transfer berhasil diterima.')
      await load()
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Aksi transfer gagal.') }
    finally { setBusy(false) }
  }

  if (!canView) return <section className="inventory-section"><h3>Stock Transfer</h3><p className="empty-table">Akun tidak memiliki izin melihat transfer stok.</p></section>

  return <section className="inventory-section stock-transfer-panel">
    <div className="workspace-toolbar"><div><h3>Stock Transfer Antar-Gudang</h3><p>Dispatch mengurangi stok asal; Receipt menambah stok tujuan. Di antara keduanya, kuantitas tercatat sebagai in-transit pada dokumen transfer.</p></div><button className="secondary-button" type="button" onClick={() => void load()} disabled={loading}>Muat ulang</button></div>
    {error && <div className="form-error" role="alert">{error}</div>}
    {notice && <div className="form-notice" role="status">{notice}</div>}
    {canCreate && <form className="inventory-adjustment" onSubmit={createDraft}>
      <div><h3>Buat Draft Transfer</h3><p>Batch dipilih sesuai kebijakan produk; serial dipindahkan satu unit per nomor seri.</p></div>
      <label>Gudang asal<select required value={source} onChange={event => setSource(event.target.value)}><option value="">Pilih gudang asal</option>{warehouses.map(row => <option key={row.id} value={row.id}>{label(row.code)} — {label(row.name)}</option>)}</select></label>
      <label>Lokasi asal (opsional)<select value={sourceLocationId} onChange={event => setSourceLocationId(event.target.value)}><option value="">Lokasi default / serial saat ini</option>{sourceLocations.map(row => <option key={row.id} value={String(row.id)}>{label(row.code)} — {label(row.name)}</option>)}</select></label>
      <label>Gudang tujuan<select required value={destination} onChange={event => setDestination(event.target.value)}><option value="">Pilih gudang tujuan</option>{warehouses.filter(row => String(row.id) !== source).map(row => <option key={row.id} value={row.id}>{label(row.code)} — {label(row.name)}</option>)}</select></label>
      <label>Lokasi tujuan (opsional)<select value={destinationLocationId} onChange={event => setDestinationLocationId(event.target.value)}><option value="">Lokasi default gudang</option>{destinationLocations.map(row => <option key={row.id} value={String(row.id)}>{label(row.code)} — {label(row.name)}</option>)}</select></label>
      <label>Produk<select required value={product} onChange={event => setProduct(event.target.value)}><option value="">Pilih produk</option>{products.map(row => <option key={row.id} value={row.id}>{label(row.code)} — {label(row.name)} · {label(row.tracking_type)}</option>)}</select></label>
      {selectedProduct?.tracking_type === 'batch' && <label>Batch<select value={batchId} onChange={event => setBatchId(event.target.value)}><option value="">Pilih batch (jika diwajibkan konfigurasi)</option>{batches.map(row => <option key={row.id} value={row.id}>{label(row.batch_no)} · {label(row.expiry_date ?? 'tanpa expiry')}</option>)}</select></label>}{selectedProduct?.tracking_type === 'serial' ? <label>Serial number<select required value={serialId} onChange={event => { setSerialId(event.target.value); setQuantity('1.000000') }}><option value="">Pilih serial di gudang asal</option>{serials.map(row => <option key={row.id} value={row.id}>{label(row.serial_no)}</option>)}</select></label> : <label>Kuantitas<input required type="number" min="0.000001" step="0.000001" value={quantity} onChange={event => setQuantity(event.target.value)}/></label>}
      <button className="primary-button" disabled={busy || !source || !destination || source === destination || !product || (selectedProduct?.tracking_type === 'serial' && !serialId)}>{busy ? 'Memproses...' : 'Simpan Draft Transfer'}</button>
    </form>}
    {canManage && !canCreate && <p className="form-error">Untuk membuat transfer, akun memerlukan izin melihat gudang dan produk selain izin mengelola transfer.</p>}
    <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Dokumen</th><th>Asal</th><th>Tujuan</th><th>Item</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
      {transfers.map(row => {
        const items = rows(row.items)
        return <tr key={row.id}><td>{label(row.document_no)}</td><td>{label((row.source_warehouse as Row | undefined)?.code)}</td><td>{label((row.destination_warehouse as Row | undefined)?.code)}</td><td>{items.map(item => `${label((item.product as Row | undefined)?.code)}${item.serial ? ' · SN ' + label((item.serial as Row).serial_no) : ''}${item.source_location ? ' · ' + label((item.source_location as Row).code) + ' → ' + label((item.destination_location as Row | undefined)?.code) : ''} × ${label(item.quantity)}`).join(', ')}</td><td>{label(row.status)}</td><td className="stock-transfer-actions">
          {canManage && row.status === 'draft' && <button className="secondary-button" disabled={busy} onClick={() => void act(row.id, 'dispatch')}>Dispatch</button>}
          {canManage && row.status === 'in_transit' && <button className="secondary-button" disabled={busy} onClick={() => void act(row.id, 'receive')}>Receipt</button>}
        </td></tr>
      })}
      {!transfers.length && !loading && <tr><td colSpan={6}>Belum ada dokumen transfer.</td></tr>}
    </tbody></table></div>
    {loading && <p className="loading-note">Memuat dokumen transfer...</p>}
  </section>
}
