import { useEffect, useMemo, useState } from 'react'
import type { FormEvent } from 'react'
import { api } from '../../../lib/api/client'
import { allCollectionRows } from '../utils/response'

type Row = Record<string, unknown> & { id?: number }
type ReceiptLine = {
  purchase_order_item_id: string
  product_id: string
  product_name: string
  tracking_type: string
  requires_batch: boolean
  remaining: string
  qty_received: string
  batch_id: string
  location_id: string
  serial_ids: string[]
}

export function GoodsReceiptWorkspace({ canManage }: { canManage: boolean }) {
  const [orders, setOrders] = useState<Row[]>([])
  const [warehouses, setWarehouses] = useState<Row[]>([])
  const [receipts, setReceipts] = useState<Row[]>([])
  const [batchesByProduct, setBatchesByProduct] = useState<Record<string, Row[]>>({})
  const [serialsByProduct, setSerialsByProduct] = useState<Record<string, Row[]>>({})
  const [locations, setLocations] = useState<Row[]>([])
  const [orderId, setOrderId] = useState('')
  const [warehouseId, setWarehouseId] = useState('')
  const [receivedAt, setReceivedAt] = useState(new Date().toISOString().slice(0, 10))
  const [lines, setLines] = useState<ReceiptLine[]>([])
  const [loading, setLoading] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  async function load() {
    setLoading(true)
    setError('')
    try {
      const [orderResponse, warehouseResponse, receiptResponse] = await Promise.all([
        allCollectionRows<Row>(page => api('/api/v1/purchasing/orders?page=' + page)),
        allCollectionRows<Row>(page => api('/api/v1/organization/warehouses?page=' + page)),
        allCollectionRows<Row>(page => api('/api/v1/purchasing/goods-receipts?page=' + page)),
      ])
      setOrders(orderResponse.filter(order => ['approved', 'partially_received'].includes(String(order.status))))
      setWarehouses(warehouseResponse.filter(row => row.is_active))
      setReceipts(receiptResponse)
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Gagal memuat data penerimaan.')
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => { void load() }, [])

  useEffect(() => {
    if (!warehouseId) { setLocations([]); return }
    api('/api/v1/inventory/locations?warehouse_id=' + encodeURIComponent(warehouseId) + '&per_page=100')
      .then(response => setLocations(Array.isArray(response.data) ? response.data as Row[] : []))
      .catch(cause => setError(cause instanceof Error ? cause.message : 'Gagal memuat lokasi gudang.'))
  }, [warehouseId])

  const selectedOrder = useMemo(() => orders.find(order => String(order.id) === orderId), [orders, orderId])

  async function selectOrder(value: string) {
    setOrderId(value)
    setLines([])
    setBatchesByProduct({})
    setSerialsByProduct({})
    const order = orders.find(row => String(row.id) === value)
    const items = Array.isArray(order?.items) ? order.items as Row[] : []
    const nextLines = items.map(item => {
      const remaining = Math.max(0, Number(item.qty_ordered ?? 0) - Number(item.qty_received ?? 0))
      const product = item.product as Row | undefined
      return {
        purchase_order_item_id: String(item.id ?? ''),
        product_id: String(item.product_id ?? product?.id ?? ''),
        product_name: String(product?.name ?? item.product_id ?? 'Produk'),
        tracking_type: String(product?.tracking_type ?? 'none'),
        requires_batch: product?.tracking_type === 'batch' ? Boolean((product.batch_config as Row | undefined)?.require_batch ?? true) : false,
        remaining: remaining.toFixed(6),
        qty_received: remaining > 0 ? remaining.toFixed(6) : '0.000000',
        batch_id: '',
        location_id: '',
        serial_ids: [],
      }
    }).filter(line => Number(line.remaining) > 0)
    setLines(nextLines)

    const trackedProducts = [...new Set(nextLines.filter(line => ['batch', 'serial'].includes(line.tracking_type)).map(line => line.product_id))]
    if (trackedProducts.length === 0) return
    try {
      const results = await Promise.all(trackedProducts.map(async productId => {
        const [batchResult, serialResult] = await Promise.all([
          api('/api/v1/inventory/batches?product_id=' + encodeURIComponent(productId) + '&per_page=100'),
          api('/api/v1/inventory/serial-numbers?product_id=' + encodeURIComponent(productId) + '&available_for_receipt=1&per_page=100'),
        ])
        return {
          productId,
          batches: (Array.isArray(batchResult.data) ? batchResult.data as Row[] : []),
          serials: (Array.isArray(serialResult.data) ? serialResult.data as Row[] : []).filter(serial => serial.current_stock_dimension_id == null),
        }
      }))
      setBatchesByProduct(Object.fromEntries(results.map(result => [result.productId, result.batches])))
      setSerialsByProduct(Object.fromEntries(results.map(result => [result.productId, result.serials])))
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Gagal memuat referensi batch dan serial number.')
    }
  }

  function updateLine(index: number, patch: Partial<ReceiptLine>) {
    setLines(current => current.map((line, i) => i === index ? { ...line, ...patch } : line))
  }

  async function postReceipt(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!selectedOrder || lines.length === 0) return
    setBusy(true)
    setError('')
    setNotice('')
    try {
      await api('/api/v1/purchasing/goods-receipts', {
        method: 'POST',
        headers: { 'Idempotency-Key': crypto.randomUUID() },
        body: JSON.stringify({
          purchase_order_id: Number(orderId),
          warehouse_id: Number(warehouseId),
          received_at: receivedAt,
          items: lines.filter(line => Number(line.qty_received) > 0).map(line => ({
            purchase_order_item_id: Number(line.purchase_order_item_id),
            qty_received: line.qty_received,
            ...(line.batch_id ? { batch_id: Number(line.batch_id) } : {}),
            ...(line.location_id ? { location_id: Number(line.location_id) } : {}),
            ...(line.serial_ids.length ? { serial_ids: line.serial_ids.map(Number) } : {}),
          })),
        }),
      })
      setNotice('Goods Receipt berhasil diposting. Saldo, Stock Ledger, dan dimensi serial diperbarui dalam satu transaksi.')
      setOrderId('')
      setLines([])
      await load()
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Gagal memposting Goods Receipt.')
    } finally {
      setBusy(false)
    }
  }

  return <section className="workspace-card">
    <div className="workspace-toolbar">
      <div><h2>Goods Receipt</h2><p>Penerimaan barang dari Purchase Order approved. Posting memperbarui stok, kuantitas diterima, serta identitas batch/serial.</p></div>
      <button className="secondary-button" type="button" onClick={() => void load()} disabled={loading}>Muat ulang</button>
    </div>
    {error && <div className="form-error" role="alert">{error}</div>}
    {notice && <div className="form-notice" role="status">{notice}</div>}
    {canManage && <form className="order-form" onSubmit={postReceipt}>
      <label>Purchase Order
        <select required value={orderId} onChange={event => void selectOrder(event.target.value)}>
          <option value="">Pilih PO yang sudah disetujui</option>
          {orders.map(order => <option key={String(order.id)} value={String(order.id)}>{String(order.document_no)} — {String(order.status)}</option>)}
        </select>
      </label>
      <label>Gudang penerimaan
        <select required value={warehouseId} onChange={event => { setWarehouseId(event.target.value); setLines(current => current.map(line => ({ ...line, location_id: '' }))) }}>
          <option value="">Pilih gudang</option>
          {warehouses.map(warehouse => <option key={String(warehouse.id)} value={String(warehouse.id)}>{String(warehouse.code)} — {String(warehouse.name)}</option>)}
        </select>
      </label>
      <label>Tanggal diterima
        <input type="date" required value={receivedAt} onChange={event => setReceivedAt(event.target.value)} />
      </label>
      <div className="order-lines">
        <div className="order-lines-heading"><h4>Item yang diterima</h4></div>
        {lines.length === 0 ? <p className="empty-table">Pilih Purchase Order untuk melihat sisa kuantitas yang belum diterima.</p> : lines.map((line, index) => <div className="order-line" key={line.purchase_order_item_id}>
          <label>Produk<input readOnly value={line.product_name} /></label>
          <label>Sisa PO<input readOnly value={line.remaining} /></label>
          <label>Qty diterima<input type="number" min="0" max={line.remaining} step="0.000001" required value={line.qty_received} onChange={event => updateLine(index, { qty_received: event.target.value })} /></label>
          {line.tracking_type === 'batch' && <label>Batch
            <select required={line.requires_batch} value={line.batch_id} onChange={event => updateLine(index, { batch_id: event.target.value })}>
              <option value="">Pilih batch (jika diwajibkan konfigurasi produk)</option>
              {(batchesByProduct[line.product_id] ?? []).map(batch => <option key={String(batch.id)} value={String(batch.id)}>{String(batch.batch_no ?? '—')} · {String(batch.expiry_date ?? 'tanpa expiry')}</option>)}
            </select>
          </label>}
          <label>Lokasi penerimaan (opsional)
            <select value={line.location_id} onChange={event => updateLine(index, { location_id: event.target.value })}>
              <option value="">Lokasi default gudang</option>
              {locations.map(location => <option key={String(location.id)} value={String(location.id)}>{String(location.code)} — {String(location.name)}</option>)}
            </select>
          </label>
          {line.tracking_type === 'serial' && <label>Serial number (pilih sejumlah qty)
            <select multiple size={Math.min(5, Math.max(3, (serialsByProduct[line.product_id] ?? []).length))} value={line.serial_ids} onChange={event => {
              const serialIds = Array.from(event.currentTarget.selectedOptions).map(option => option.value)
              updateLine(index, { serial_ids: serialIds, qty_received: serialIds.length.toFixed(6) })
            }}>
              {(serialsByProduct[line.product_id] ?? []).map(serial => <option key={String(serial.id)} value={String(serial.id)}>{String(serial.serial_no ?? '—')}{serial.batch ? ' · ' + String((serial.batch as Row).batch_no ?? '') : ''}</option>)}
            </select>
            <small>{line.serial_ids.length} serial dipilih. Qty akan mengikuti jumlah serial.</small>
          </label>}
        </div>)}
      </div>
      <button className="primary-button" disabled={busy || loading || !orderId || !warehouseId || lines.length === 0 || lines.some(line => line.tracking_type === 'serial' && Number(line.qty_received) !== line.serial_ids.length)}>{busy ? 'Memposting...' : 'Posting Goods Receipt'}</button>
    </form>}
    <div className="data-table-wrap">
      <h3>Riwayat penerimaan</h3>
      <table className="data-table"><thead><tr><th>Nomor GR</th><th>Purchase Order</th><th>Gudang</th><th>Tanggal</th><th>Serial</th><th>Status</th></tr></thead>
        <tbody>{receipts.map((receipt, index) => <tr key={String(receipt.id ?? index)}>
          <td>{String(receipt.document_no ?? '—')}</td>
          <td>{String((receipt.purchase_order as Row | undefined)?.document_no ?? '—')}</td>
          <td>{String((receipt.warehouse as Row | undefined)?.name ?? '—')}</td>
          <td>{String(receipt.received_at ?? '—')}</td>
          <td>{(Array.isArray(receipt.items) ? receipt.items as Row[] : []).flatMap(item => Array.isArray(item.serial_links) ? (item.serial_links as Row[]).map(link => String(((link.serial as Row | undefined)?.serial_no) ?? '')) : []).filter(Boolean).join(', ') || '—'}</td>
          <td>{String(receipt.status ?? '—')}</td>
        </tr>)}</tbody>
      </table>
      {!loading && receipts.length === 0 && <p className="empty-table">Belum ada penerimaan barang.</p>}
    </div>
  </section>
}
