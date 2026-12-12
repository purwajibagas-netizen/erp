import { useCallback, useEffect, useRef, useState } from 'react'
import { api } from '../../../lib/api/client'

type Row = Record<string, unknown> & { id: number }
type OrderLine = Row & { product?: Row; variant?: Row; unit?: Row }
type SalesOrder = Row & { items?: OrderLine[]; customer?: Row; branch?: Row }
type DeliveryOrder = Row & { items?: Row[]; sales_order?: Row; customer?: Row; warehouse?: Row }
type Warehouse = Row & { branch?: Row }
type Reservation = Row & { product?: Row; variant?: Row; warehouse?: Row; dimension?: Row }

const TODAY = new Date().toISOString().slice(0, 10)
const asRows = (value: unknown): Row[] => Array.isArray(value) ? value as Row[] : []
const qty = (value: unknown) => Number(value ?? 0).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 6 })
const statusLabel = (value: unknown) => ({ draft: 'Draft', posted: 'Posted', active: 'Aktif', fulfilled: 'Terpenuhi', released: 'Released' }[String(value)] ?? String(value ?? '—'))

export function SalesFulfillmentWorkspace({ user }: { user: { permissions: string[]; is_super_admin: boolean } }) {
  const canViewOrders = user.is_super_admin || user.permissions.includes('sales.orders.view')
  const canReserve = user.is_super_admin || user.permissions.includes('inventory.stock.reserve')
  const canViewReservations = user.is_super_admin || user.permissions.includes('inventory.stock.view')
  const canViewDelivery = user.is_super_admin || user.permissions.includes('sales.delivery-orders.view')
  const canManageDelivery = user.is_super_admin || user.permissions.includes('sales.delivery-orders.manage')
  const canViewWarehouses = user.is_super_admin || user.permissions.includes('organization.warehouses.view')
  const [orders, setOrders] = useState<SalesOrder[]>([])
  const [warehouses, setWarehouses] = useState<Warehouse[]>([])
  const [deliveryOrders, setDeliveryOrders] = useState<DeliveryOrder[]>([])
  const [reservations, setReservations] = useState<Reservation[]>([])
  const [selectedOrderId, setSelectedOrderId] = useState('')
  const [selectedWarehouseId, setSelectedWarehouseId] = useState('')
  const [reservationLocationId, setReservationLocationId] = useState('')
  const [reservationLocations, setReservationLocations] = useState<Row[]>([])
  const [deliveryDate, setDeliveryDate] = useState(TODAY)
  const [quantities, setQuantities] = useState<Record<string, string>>({})
  const [serialSelection, setSerialSelection] = useState<Record<string, string>>({})
  const [batchesByProduct, setBatchesByProduct] = useState<Record<string, Row[]>>({})
  const [batchSelection, setBatchSelection] = useState<Record<string, string>>({})
  const [batchDoSelection, setBatchDoSelection] = useState<Record<string, string>>({})
  const [serialsByProduct, setSerialsByProduct] = useState<Record<string, Row[]>>({})
  const [serialDoSelection, setSerialDoSelection] = useState<Record<string, string[]>>({})
  const [serialRefresh, setSerialRefresh] = useState(0)
  const [busy, setBusy] = useState(false)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const pending = useRef<Record<string, string>>({})

  const load = useCallback(async () => {
    setLoading(true); setError('')
    try {
      const [so, wh, dos] = await Promise.all([
        canViewOrders ? api('/api/v1/sales/orders') : Promise.resolve({ data: [] }),
        canViewWarehouses ? api('/api/v1/organization/warehouses') : Promise.resolve({ data: [] }),
        canViewDelivery ? api('/api/v1/sales/delivery-orders') : Promise.resolve({ data: [] }),
      ])
      setOrders(asRows(so.data) as SalesOrder[])
      setWarehouses(asRows(wh.data).filter(row => row.is_active) as Warehouse[])
      setDeliveryOrders(asRows(dos.data) as DeliveryOrder[])
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Gagal memuat alur fulfillment.')
    } finally { setLoading(false) }
  }, [canViewOrders, canViewWarehouses, canViewDelivery])

  const loadReservations = useCallback(async (orderId: string) => {
    if (!orderId || !canViewReservations) return
    try {
      const response = await api('/api/v1/inventory/reservations?sales_order_id=' + encodeURIComponent(orderId))
      setReservations(asRows(response.data) as Reservation[])
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Gagal memuat reservation.')
    }
  }, [canViewReservations])

  useEffect(() => { void load() }, [load])
  useEffect(() => { if (selectedOrderId && canViewReservations) void loadReservations(selectedOrderId) }, [loadReservations, selectedOrderId, canViewReservations])

  useEffect(() => {
    setReservationLocationId('')
    if (!selectedWarehouseId) { setReservationLocations([]); return }
    api('/api/v1/inventory/locations?warehouse_id=' + encodeURIComponent(selectedWarehouseId) + '&per_page=100')
      .then(response => setReservationLocations(asRows(response.data)))
      .catch(cause => setError(cause instanceof Error ? cause.message : 'Gagal memuat lokasi reservasi.'))
  }, [selectedWarehouseId])

  useEffect(() => {
    if (!selectedOrderId || !selectedWarehouseId) { setSerialsByProduct({}); return }
    const order = orders.find(item => String(item.id) === selectedOrderId)
    const serialProducts = [...new Set((order?.items ?? []).filter(line => (line.product as Row | undefined)?.tracking_type === 'serial').map(line => String(line.product_id)))]
    if (!serialProducts.length) { setSerialsByProduct({}); return }
    Promise.all(serialProducts.map(async productId => {
      const response = await api('/api/v1/inventory/serial-numbers?product_id=' + encodeURIComponent(productId) + '&available_for_reservation=1&per_page=100')
      const available = asRows(response.data).filter(serial => {
        const dimension = serial.current_dimension as Row | undefined
        return Number(dimension?.warehouse_id) === Number(selectedWarehouseId)
      })
      return [productId, available] as const
    })).then(results => setSerialsByProduct(Object.fromEntries(results)))
      .catch(cause => setError(cause instanceof Error ? cause.message : 'Gagal memuat serial number yang tersedia.'))
  }, [selectedOrderId, selectedWarehouseId, orders, serialRefresh])

  useEffect(() => {
    if (!selectedOrderId) { setBatchesByProduct({}); return }
    const order = orders.find(item => String(item.id) === selectedOrderId)
    const batchProducts = [...new Set((order?.items ?? []).filter(line => (line.product as Row | undefined)?.tracking_type === 'batch').map(line => String(line.product_id)))]
    if (!batchProducts.length) { setBatchesByProduct({}); return }
    Promise.all(batchProducts.map(async productId => {
      const response = await api('/api/v1/inventory/batches?product_id=' + encodeURIComponent(productId) + '&per_page=100')
      return [productId, asRows(response.data)] as const
    })).then(results => setBatchesByProduct(Object.fromEntries(results)))
      .catch(cause => setError(cause instanceof Error ? cause.message : 'Gagal memuat batch produk.'))
  }, [selectedOrderId, orders])

  const selectedOrder = orders.find(order => String(order.id) === selectedOrderId)
  const eligibleWarehouses = warehouses.filter(warehouse => Number(warehouse.branch_id) === Number(selectedOrder?.branch_id))
  const activeReservations = reservations.filter(reservation => reservation.status === 'active')
  const getKey = (line: OrderLine) => String(line.id)
  const remainingToReserve = (line: OrderLine) => Math.max(0, Number(line.qty_ordered ?? 0) - Number(line.qty_reserved ?? 0) - Number(line.qty_delivered ?? 0))
  const remainingForReservation = (reservation: Reservation) => {
    const allocated = deliveryOrders.filter(order => order.status === 'draft' && Number(order.warehouse_id) === Number(selectedWarehouseId))
      .flatMap(order => order.items ?? [])
      .filter(item => Number(item.stock_reservation_id) === Number(reservation.id))
      .reduce((sum, item) => sum + Number(item.qty ?? 0), 0)
    return Math.max(0, Number(reservation.qty_reserved ?? 0) - Number(reservation.qty_fulfilled ?? 0) - Number(reservation.qty_released ?? 0) - allocated)
  }
  const availableBatchReservations = (line: OrderLine) => activeReservations.filter(reservation =>
    Number(reservation.source_line_id) === Number(line.id) &&
    Number(reservation.warehouse_id) === Number(selectedWarehouseId) &&
    remainingForReservation(reservation) > 0
  )
  const remainingReserved = (line: OrderLine) => {
    const outstanding = activeReservations.filter(r => Number(r.source_line_id) === Number(line.id) && Number(r.warehouse_id) === Number(selectedWarehouseId)).reduce((sum, r) => sum + Number(r.qty_reserved ?? 0) - Number(r.qty_fulfilled ?? 0) - Number(r.qty_released ?? 0), 0)
    const allocatedToDrafts = deliveryOrders.filter(order => order.status === 'draft' && Number(order.warehouse_id) === Number(selectedWarehouseId)).flatMap(order => order.items ?? []).filter(item => Number(item.sales_order_item_id) === Number(line.id)).reduce((sum, item) => sum + Number(item.qty ?? 0), 0)
    return Math.max(0, outstanding - allocatedToDrafts)
  }

  const availableSerialReservations = (line: OrderLine) => activeReservations.filter(reservation => {
    if (Number(reservation.source_line_id) !== Number(line.id) || Number(reservation.warehouse_id) !== Number(selectedWarehouseId)) return false
    const dimension = reservation.dimension as Row | undefined
    if (!dimension?.serial) return false
    const allocated = deliveryOrders.filter(order => order.status === 'draft' && Number(order.warehouse_id) === Number(selectedWarehouseId))
      .flatMap(order => order.items ?? [])
      .filter(item => Number(item.stock_reservation_id) === Number(reservation.id))
      .reduce((sum, item) => sum + Number(item.qty ?? 0), 0)
    return Number(reservation.qty_reserved ?? 0) - Number(reservation.qty_fulfilled ?? 0) - Number(reservation.qty_released ?? 0) - allocated > 0
  })

  async function runCommand(key: string, path: string, body: Record<string, unknown>) {
    const signature = JSON.stringify({ path, body })
    if (!pending.current[key] || pending.current[key].startsWith('sig:') && pending.current[key] !== 'sig:' + signature) pending.current[key] = 'sig:' + signature + ':' + crypto.randomUUID()
    const idempotencyKey = pending.current[key].split(':').slice(-1)[0]
    setBusy(true); setError(''); setNotice('')
    try {
      await api(path, { method: 'POST', body: JSON.stringify(body), headers: { 'Idempotency-Key': idempotencyKey } })
      delete pending.current[key]
      setNotice('Perintah berhasil diproses.')
      setSerialDoSelection({})
      await load()
      if (selectedOrderId && canViewReservations) await loadReservations(selectedOrderId)
      setSerialRefresh(value => value + 1)
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Perintah gagal diproses.')
    } finally { setBusy(false) }
  }

  async function reserveLine(line: OrderLine) {
    const trackingType = (line.product as Row | undefined)?.tracking_type
    const serialTracked = trackingType === 'serial'
    const serialId = serialSelection[getKey(line)]
    const batchId = batchSelection[getKey(line)]
    if (serialTracked && !serialId) { setError('Pilih satu serial number untuk reservasi produk serial.'); return }
    const quantity = serialTracked ? '1.000000' : (quantities[getKey(line)] || String(remainingToReserve(line)))
    await runCommand('reserve-' + line.id + (serialId ? '-' + serialId : batchId ? '-batch-' + batchId : ''), '/api/v1/sales/orders/' + selectedOrderId + '/reserve', {
      sales_order_item_id: line.id, warehouse_id: Number(selectedWarehouseId), quantity,
      ...(serialId ? { serial_id: Number(serialId) } : {}),
      ...(reservationLocationId ? { location_id: Number(reservationLocationId) } : {}),
      ...(batchId ? { batch_id: Number(batchId) } : {}),
    })
  }

  async function releaseReservation(reservation: Reservation) {
    const outstanding = Number(reservation.qty_reserved ?? 0) - Number(reservation.qty_fulfilled ?? 0) - Number(reservation.qty_released ?? 0)
    const quantity = window.prompt('Jumlah yang akan dilepas (maksimum ' + qty(outstanding) + ')', String(outstanding))
    if (quantity === null) return
    await runCommand('release-' + reservation.id, '/api/v1/inventory/reservations/' + reservation.id + '/release', { quantity })
  }

  async function createDeliveryOrder() {
    if (!selectedOrder || !selectedWarehouseId) return
    const items = (selectedOrder.items ?? []).flatMap(line => {
      const trackingType = (line.product as Row | undefined)?.tracking_type
      if (trackingType === 'serial') {
        return (serialDoSelection[String(line.id)] ?? []).map(reservationId => ({
          sales_order_item_id: line.id,
          stock_reservation_id: Number(reservationId),
          qty: '1.000000',
        }))
      }
      if (trackingType === 'batch') {
        const reservationId = batchDoSelection[String(line.id)]
        if (!reservationId) return []
        const reservation = activeReservations.find(item => String(item.id) === reservationId)
        const item = { sales_order_item_id: line.id, stock_reservation_id: Number(reservationId), qty: quantities['do-' + line.id] || String(reservation ? remainingForReservation(reservation) : 0) }
        return Number(item.qty) > 0 ? [item] : []
      }
      const item = { sales_order_item_id: line.id, qty: quantities['do-' + line.id] || String(remainingReserved(line)) }
      return Number(item.qty) > 0 ? [item] : []
    })
    if (!items.length) { setError('Pilih reservation serial atau isi kuantitas DO untuk minimal satu baris.'); return }
    await runCommand('do-create-' + selectedOrderId, '/api/v1/sales/delivery-orders', {
      sales_order_id: Number(selectedOrderId), warehouse_id: Number(selectedWarehouseId), delivery_date: deliveryDate, items,
    })
  }

  async function postDeliveryOrder(order: DeliveryOrder) {
    if (!window.confirm('Posting ' + String(order.document_no ?? 'Delivery Order') + '? Stok fisik akan berkurang dan reservation akan dipenuhi.')) return
    await runCommand('do-post-' + order.id, '/api/v1/sales/delivery-orders/' + order.id + '/post', {})
  }

  return <section className="workspace-card fulfillment-workspace">
    <div className="workspace-toolbar"><div><h2>Reservasi Stok & Delivery Order</h2><p>Alokasi stok dari Sales Order dan fulfillment melalui posting DO.</p></div><button className="secondary-button" type="button" onClick={() => void load()} disabled={loading}>Muat ulang</button></div>
    {error && <div className="form-error" role="alert">{error}</div>}
    {notice && <div className="form-notice" role="status">{notice}</div>}
    {!canViewOrders && <p className="empty-table">Anda tidak memiliki izin melihat Sales Order.</p>}
    {canViewOrders && <div className="fulfillment-controls">
      <label>Sales Order<select value={selectedOrderId} onChange={event => { setSelectedOrderId(event.target.value); setSelectedWarehouseId(''); setReservations([]); setQuantities({}); setSerialSelection({}); setSerialDoSelection({}); setBatchSelection({}); setBatchDoSelection({}) }}><option value="">Pilih Sales Order</option>{orders.map(order => <option key={order.id} value={order.id}>{String(order.document_no ?? order.id)} — {String((order.customer as Row | undefined)?.name ?? '')}</option>)}</select></label>
      <label>Gudang<select value={selectedWarehouseId} onChange={event => setSelectedWarehouseId(event.target.value)} disabled={!selectedOrderId}><option value="">Pilih gudang</option>{eligibleWarehouses.map(warehouse => <option key={warehouse.id} value={warehouse.id}>{String(warehouse.code)} — {String(warehouse.name)}</option>)}</select></label>
       <label>Lokasi stok (opsional)<select value={reservationLocationId} onChange={event => setReservationLocationId(event.target.value)}><option value="">Gunakan dimensi lokasi default/serial saat ini</option>{reservationLocations.map(location => <option key={location.id} value={String(location.id)}>{String(location.code)} — {String(location.name)}</option>)}</select></label>
    </div>}
    {selectedOrder && selectedWarehouseId && <div className="fulfillment-section">
      <h3>Item Sales Order · {String(selectedOrder.document_no ?? selectedOrder.id)}</h3>
      <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Produk</th><th>Qty Order</th><th>Reserved</th><th>Delivered</th><th>Sisa dapat direservasi</th><th>Qty reserve</th><th>Aksi</th></tr></thead><tbody>
        {(selectedOrder.items ?? []).map(line => <tr key={line.id}><td>{String((line.product as Row | undefined)?.name ?? line.product_id)}{Boolean(line.variant) && <small> · {String((line.variant as Row).sku ?? '')}</small>}</td><td>{qty(line.qty_ordered)}</td><td>{qty(line.qty_reserved)}</td><td>{qty(line.qty_delivered)}</td><td>{qty(remainingToReserve(line))}</td><td>{(line.product as Row | undefined)?.tracking_type === 'serial'
          ? <select aria-label={'Serial number baris ' + line.id} className="fulfillment-qty" value={serialSelection[getKey(line)] ?? ''} onChange={event => setSerialSelection(value => ({ ...value, [getKey(line)]: event.target.value }))}><option value="">Pilih serial</option>{(serialsByProduct[String(line.product_id)] ?? []).map(serial => <option key={serial.id} value={String(serial.id)}>{String(serial.serial_no ?? serial.id)}</option>)}</select>
          : (line.product as Row | undefined)?.tracking_type === 'batch'
            ? <select aria-label={'Batch baris ' + line.id} className="fulfillment-qty" value={batchSelection[getKey(line)] ?? ''} onChange={event => setBatchSelection(value => ({ ...value, [getKey(line)]: event.target.value }))}><option value="">Batch (jika diwajibkan)</option>{(batchesByProduct[String(line.product_id)] ?? []).map(batch => <option key={batch.id} value={String(batch.id)}>{String(batch.batch_no ?? batch.id)}</option>)}</select>
            : <input aria-label={'Kuantitas reserve baris ' + line.id} className="fulfillment-qty" type="number" min="0.000001" max={remainingToReserve(line)} step="0.000001" value={quantities[getKey(line)] ?? ''} onChange={event => setQuantities(value => ({ ...value, [getKey(line)]: event.target.value }))} placeholder={String(remainingToReserve(line))}/>}</td><td><button className="table-action" type="button" disabled={busy || !canReserve || remainingToReserve(line) <= 0 || ((line.product as Row | undefined)?.tracking_type === 'serial' ? !serialSelection[getKey(line)] : (line.product as Row | undefined)?.tracking_type === 'batch' ? false : !Number(quantities[getKey(line)] || remainingToReserve(line)))} onClick={() => void reserveLine(line)}>Reserve</button></td></tr>)}
      </tbody></table></div>
      {canViewReservations && <><h3>Reservation aktif untuk gudang terpilih</h3>
      <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Nomor</th><th>Produk</th><th>Qty reserve</th><th>Fulfilled</th><th>Released</th><th>Sisa aktif</th><th>Aksi</th></tr></thead><tbody>
        {activeReservations.filter(r => Number(r.warehouse_id) === Number(selectedWarehouseId)).map(reservation => { const outstanding = Number(reservation.qty_reserved ?? 0) - Number(reservation.qty_fulfilled ?? 0) - Number(reservation.qty_released ?? 0); return <tr key={reservation.id}><td>{String(reservation.reservation_no ?? reservation.id)}</td><td>{String((reservation.product as Row | undefined)?.name ?? reservation.product_id)}{reservation.dimension && Boolean((reservation.dimension as Row).batch) && <small> · Batch {String(((reservation.dimension as Row).batch as Row).batch_no ?? '')}</small>}{Boolean(reservation.dimension && (reservation.dimension as Row).serial) && <small> · SN {String(((reservation.dimension as Row).serial as Row).serial_no ?? '')}</small>}</td><td>{qty(reservation.qty_reserved)}</td><td>{qty(reservation.qty_fulfilled)}</td><td>{qty(reservation.qty_released)}</td><td>{qty(outstanding)}</td><td><button className="table-action" type="button" disabled={busy || !canReserve || outstanding <= 0} onClick={() => void releaseReservation(reservation)}>Release</button></td></tr> })}
        {activeReservations.filter(r => Number(r.warehouse_id) === Number(selectedWarehouseId)).length === 0 && <tr><td colSpan={7}>Belum ada reservation aktif untuk gudang ini.</td></tr>}
      </tbody></table></div></>}
      {canManageDelivery && <div className="do-create-panel"><h3>Buat Delivery Order draft</h3><label>Tanggal pengiriman<input type="date" required value={deliveryDate} onChange={event => setDeliveryDate(event.target.value)}/></label><div className="data-table-wrap"><table className="data-table"><thead><tr><th>Produk</th><th>Sisa reservation gudang ini</th><th>Qty DO</th></tr></thead><tbody>
        {(selectedOrder.items ?? []).map(line => <tr key={line.id}><td>{String((line.product as Row | undefined)?.name ?? line.product_id)}</td><td>{qty(remainingReserved(line))}</td><td>{(line.product as Row | undefined)?.tracking_type === 'serial'
          ? <select multiple size={3} aria-label={'Reservation serial DO baris ' + line.id} className="fulfillment-qty" value={serialDoSelection[String(line.id)] ?? []} onChange={event => setSerialDoSelection(value => ({ ...value, [String(line.id)]: Array.from(event.currentTarget.selectedOptions).map(option => option.value) }))}>{availableSerialReservations(line).map(reservation => <option key={reservation.id} value={String(reservation.id)}>{String((((reservation.dimension as Row).serial as Row).serial_no) ?? reservation.id)}</option>)}</select>
          : (line.product as Row | undefined)?.tracking_type === 'batch'
            ? <div className="fulfillment-batch-do"><select aria-label={'Reservation batch DO baris ' + line.id} className="fulfillment-qty" value={batchDoSelection[String(line.id)] ?? ''} onChange={event => setBatchDoSelection(value => ({ ...value, [String(line.id)]: event.target.value }))}><option value="">Pilih reservation batch</option>{availableBatchReservations(line).map(reservation => { const dimension = reservation.dimension as Row | undefined; const batch = dimension?.batch as Row | undefined; return <option key={reservation.id} value={String(reservation.id)}>{String(batch?.batch_no ?? 'Tanpa batch')} · sisa {qty(remainingForReservation(reservation))}</option> })}</select><input aria-label={'Kuantitas DO batch baris ' + line.id} className="fulfillment-qty" type="number" min="0" step="0.000001" max={(() => { const r = activeReservations.find(item => String(item.id) === batchDoSelection[String(line.id)]); return r ? remainingForReservation(r) : 0 })()} value={quantities['do-' + line.id] ?? ''} onChange={event => setQuantities(value => ({ ...value, ['do-' + line.id]: event.target.value }))} placeholder="0"/></div>
            : <input aria-label={'Kuantitas DO baris ' + line.id} className="fulfillment-qty" type="number" min="0" max={remainingReserved(line)} step="0.000001" value={quantities['do-' + line.id] ?? ''} onChange={event => setQuantities(value => ({ ...value, ['do-' + line.id]: event.target.value }))} placeholder="0"/>}</td></tr>)}
      </tbody></table></div><button className="primary-button" type="button" disabled={busy} onClick={() => void createDeliveryOrder()}>Simpan DO draft</button></div>}
    </div>}
    {canViewDelivery && <div className="fulfillment-section"><h3>Daftar Delivery Order</h3><div className="data-table-wrap"><table className="data-table"><thead><tr><th>Nomor DO</th><th>Sales Order</th><th>Gudang</th><th>Tanggal</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
      {deliveryOrders.map(order => <tr key={order.id}><td>{String(order.document_no ?? order.id)}</td><td>{String((order.sales_order as Row | undefined)?.document_no ?? order.sales_order_id)}</td><td>{String((order.warehouse as Row | undefined)?.name ?? order.warehouse_id)}</td><td>{String(order.delivery_date ?? '—')}</td><td>{statusLabel(order.status)}</td><td>{order.status === 'draft' && canManageDelivery ? <button className="table-action" type="button" disabled={busy} onClick={() => void postDeliveryOrder(order)}>Posting</button> : '—'}</td></tr>)}
      {deliveryOrders.length === 0 && !loading && <tr><td colSpan={6}>Belum ada Delivery Order.</td></tr>}
    </tbody></table></div></div>}
    {loading && <p className="loading-note">Memuat alur fulfillment...</p>}
  </section>
}
