import { useEffect, useMemo, useState } from 'react'
import type { FormEvent } from 'react'
import { api } from '../../../lib/api/client'

type Row = Record<string, unknown> & { id?: number }
type ReceiptLine = { purchase_order_item_id: string; product_name: string; remaining: string; qty_received: string }

export function GoodsReceiptWorkspace({ canManage }: { canManage: boolean }) {
  const [orders, setOrders] = useState<Row[]>([])
  const [warehouses, setWarehouses] = useState<Row[]>([])
  const [receipts, setReceipts] = useState<Row[]>([])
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
        api('/api/v1/purchasing/orders'),
        api('/api/v1/organization/warehouses'),
        api('/api/v1/purchasing/goods-receipts'),
      ])
      setOrders((Array.isArray(orderResponse.data) ? orderResponse.data as Row[] : []).filter(order => ['approved', 'partially_received'].includes(String(order.status))))
      setWarehouses((Array.isArray(warehouseResponse.data) ? warehouseResponse.data as Row[] : []).filter(row => row.is_active))
      setReceipts(Array.isArray(receiptResponse.data) ? receiptResponse.data as Row[] : [])
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Gagal memuat data penerimaan.')
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => { void load() }, [])

  const selectedOrder = useMemo(() => orders.find(order => String(order.id) === orderId), [orders, orderId])

  function selectOrder(value: string) {
    setOrderId(value)
    const order = orders.find(row => String(row.id) === value)
    const items = Array.isArray(order?.items) ? order.items as Row[] : []
    setLines(items.map(item => {
      const remaining = Math.max(0, Number(item.qty_ordered ?? 0) - Number(item.qty_received ?? 0))
      return {
        purchase_order_item_id: String(item.id ?? ''),
        product_name: String((item.product as Row | undefined)?.name ?? item.product_id ?? 'Produk'),
        remaining: remaining.toFixed(6),
        qty_received: remaining > 0 ? remaining.toFixed(6) : '0.000000',
      }
    }).filter(line => Number(line.remaining) > 0))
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
          })),
        }),
      })
      setNotice('Goods Receipt berhasil diposting dan saldo Inventory diperbarui.')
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
      <div><h2>Goods Receipt</h2><p>Penerimaan barang dari Purchase Order approved. Posting memperbarui stok dan kuantitas diterima.</p></div>
      <button className="secondary-button" type="button" onClick={() => void load()} disabled={loading}>Muat ulang</button>
    </div>
    {error && <div className="form-error" role="alert">{error}</div>}
    {notice && <div className="form-notice" role="status">{notice}</div>}
    {canManage && <form className="order-form" onSubmit={postReceipt}>
      <label>Purchase Order
        <select required value={orderId} onChange={event => selectOrder(event.target.value)}>
          <option value="">Pilih PO yang sudah disetujui</option>
          {orders.map(order => <option key={String(order.id)} value={String(order.id)}>{String(order.document_no)} — {String(order.status)}</option>)}
        </select>
      </label>
      <label>Gudang penerimaan
        <select required value={warehouseId} onChange={event => setWarehouseId(event.target.value)}>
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
          <label>Qty diterima<input type="number" min="0" max={line.remaining} step="0.000001" required value={line.qty_received} onChange={event => setLines(current => current.map((item, i) => i === index ? { ...item, qty_received: event.target.value } : item))} /></label>
        </div>)}
      </div>
      <button className="primary-button" disabled={busy || loading || !orderId || !warehouseId || lines.length === 0}>{busy ? 'Memposting...' : 'Posting Goods Receipt'}</button>
    </form>}
    <div className="data-table-wrap">
      <h3>Riwayat penerimaan</h3>
      <table className="data-table"><thead><tr><th>Nomor GR</th><th>Purchase Order</th><th>Gudang</th><th>Tanggal</th><th>Status</th></tr></thead>
        <tbody>{receipts.map((receipt, index) => <tr key={String(receipt.id ?? index)}>
          <td>{String(receipt.document_no ?? '—')}</td>
          <td>{String((receipt.purchase_order as Row | undefined)?.document_no ?? '—')}</td>
          <td>{String((receipt.warehouse as Row | undefined)?.name ?? '—')}</td>
          <td>{String(receipt.received_at ?? '—')}</td>
          <td>{String(receipt.status ?? '—')}</td>
        </tr>)}</tbody>
      </table>
      {!loading && receipts.length === 0 && <p className="empty-table">Belum ada penerimaan barang.</p>}
    </div>
  </section>
}
