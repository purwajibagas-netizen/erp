import { useCallback, useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { api } from '../../lib/api/client'
import './inventory.css'
import { StockTransferPanel } from './components/StockTransferPanel'
import { StockOpnamePanel } from './components/StockOpnamePanel'

type Row = Record<string, unknown> & { id: number }
type PageMeta = { pagination?: { current_page: number; last_page: number; total: number; per_page: number } }
const rows = (value: unknown): Row[] => Array.isArray(value) ? value as Row[] : []
const number = (value: unknown) => Number(value ?? 0).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 6 })

export function InventoryWorkspace({ user, activeRoute = '/inventory/dashboard' }: { user: { permissions: string[]; is_super_admin: boolean }; activeRoute?: string }) {
  const routeTitles: Record<string, string> = {
    '/inventory/dashboard': 'Dashboard Persediaan', '/inventory/stock-overview': 'Saldo Persediaan', '/inventory/stock-ledger': 'Stock Ledger', '/inventory/reconciliation': 'Rekonsiliasi Persediaan', '/inventory/stock-adjustment': 'Penyesuaian Stok', '/inventory/stock-transfer': 'Transfer Stok', '/inventory/stock-opname': 'Stock Opname', '/inventory/stock-reservation': 'Stock Reservation', '/inventory/batch-tracking': 'Batch / Lot Tracking', '/inventory/serial-tracking': 'Serial Number Tracking', '/warehouse/locations': 'Lokasi Gudang',   }
  const activeTitle = routeTitles[activeRoute] ?? 'Modul Persediaan'
  const isDashboard = activeRoute === '/inventory/dashboard', isOverview = activeRoute === '/inventory/stock-overview', isLedger = activeRoute === '/inventory/stock-ledger', isAdjustment = activeRoute === '/inventory/stock-adjustment', isTransfer = activeRoute === '/inventory/stock-transfer', isBatchTracking = activeRoute === '/inventory/batch-tracking', isSerialTracking = activeRoute === '/inventory/serial-tracking', isLocations = activeRoute === '/warehouse/locations', isReservation = activeRoute === '/inventory/stock-reservation', isReconciliation = activeRoute === '/inventory/reconciliation'
  const isOpname = activeRoute === '/inventory/stock-opname'
  const isSupportedRoute = Object.prototype.hasOwnProperty.call(routeTitles, activeRoute)
  const canView = user.is_super_admin || user.permissions.includes('inventory.stock.view')
  const canManage = user.is_super_admin || user.permissions.includes('inventory.stock.manage')
  const canReserve = user.is_super_admin || user.permissions.includes('inventory.stock.reserve')
  const canViewWarehouses = user.is_super_admin || user.permissions.includes('organization.warehouses.view')
  const [balances, setBalances] = useState<Row[]>([])
  const [ledger, setLedger] = useState<Row[]>([])
  const [reservations, setReservations] = useState<Row[]>([])
  const [reconciliation, setReconciliation] = useState<Row[]>([])
  const [warehouses, setWarehouses] = useState<Row[]>([])
  const [warehouseId, setWarehouseId] = useState('')
  const [balancePage, setBalancePage] = useState(1)
  const [ledgerPage, setLedgerPage] = useState(1)
  const [reservationPage, setReservationPage] = useState(1)
  const [reconciliationPage, setReconciliationPage] = useState(1)
  const [balanceMeta, setBalanceMeta] = useState<PageMeta>({})
  const [ledgerMeta, setLedgerMeta] = useState<PageMeta>({})
  const [reservationMeta, setReservationMeta] = useState<PageMeta>({})
  const [reconciliationMeta, setReconciliationMeta] = useState<PageMeta>({})
  const [loading, setLoading] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [adjustment, setAdjustment] = useState({ warehouse_id: '', product_id: '', variant_id: '', batch_id: '', location_id: '', direction: 'in', quantity: '', unit_cost_base: '', source_reference: '', reason: '' })
  const [products, setProducts] = useState<Row[]>([])
  const [variants, setVariants] = useState<Row[]>([])
  const [batches, setBatches] = useState<Row[]>([])
  const [serialNumbers, setSerialNumbers] = useState<Row[]>([])
  const [locations, setLocations] = useState<Row[]>([])
  const [adjustmentLocations, setAdjustmentLocations] = useState<Row[]>([])
  const [batchForm, setBatchForm] = useState({ product_id: '', batch_no: '', manufacture_date: '', expiry_date: '' })
  const [serialForm, setSerialForm] = useState({ product_id: '', serial_no: '', batch_id: '' })
  const [locationForm, setLocationForm] = useState({ warehouse_id: '', code: '', name: '', location_type: 'storage' })

  const load = useCallback(async () => {
    if (!canView || isOpname) return
    setLoading(true); setError('')
    try {
      const suffix = warehouseId ? '&warehouse_id=' + encodeURIComponent(warehouseId) : ''
      const locationQuery = warehouseId ? api('/api/v1/inventory/locations?warehouse_id=' + encodeURIComponent(warehouseId) + '&per_page=20') : Promise.resolve({ data: [] })
      const [balanceResult, ledgerResult, reservationResult, reconciliationResult, warehouseResult, batchResult, serialResult, locationResult] = await Promise.all([
        api('/api/v1/inventory/balances?page=' + balancePage + suffix),
        api('/api/v1/inventory/ledger?page=' + ledgerPage + suffix),
        isReservation ? api('/api/v1/inventory/reservations?page=' + reservationPage + suffix) : Promise.resolve({ data: [], meta: {} }),
        api('/api/v1/inventory/reconciliation?page=' + reconciliationPage + suffix),
        canViewWarehouses ? api('/api/v1/organization/warehouses') : Promise.resolve({ data: [] }),
        api('/api/v1/inventory/batches?per_page=20'),
        api('/api/v1/inventory/serial-numbers?per_page=20'),
        locationQuery,
      ])
      setBalances(rows(balanceResult.data))
      setLedger(rows(ledgerResult.data))
      setReservations(rows(reservationResult.data))
      setReconciliation(rows(reconciliationResult.data))
      setBalanceMeta((balanceResult.meta ?? {}) as PageMeta)
      setLedgerMeta((ledgerResult.meta ?? {}) as PageMeta)
      setReservationMeta((reservationResult.meta ?? {}) as PageMeta)
      setReconciliationMeta((reconciliationResult.meta ?? {}) as PageMeta)
      setWarehouses(rows(warehouseResult.data).filter(row => row.is_active))
      setBatches(rows(batchResult.data))
      setSerialNumbers(rows(serialResult.data))
      setLocations(rows(locationResult.data))
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal memuat data persediaan.') }
    finally { setLoading(false) }
  }, [canView, canViewWarehouses, isReservation, isOpname, warehouseId, balancePage, ledgerPage, reservationPage, reconciliationPage])

  useEffect(() => { void load() }, [load])

  useEffect(() => {
    if (!adjustment.warehouse_id) { setAdjustmentLocations([]); return }
    api('/api/v1/inventory/locations?warehouse_id=' + encodeURIComponent(adjustment.warehouse_id) + '&per_page=100')
      .then(response => setAdjustmentLocations(rows(response.data)))
      .catch(cause => setError(cause instanceof Error ? cause.message : 'Gagal memuat lokasi adjustment.'))
  }, [adjustment.warehouse_id])

  useEffect(() => {
    if (!canManage) return
    Promise.all([api('/api/v1/master-data/products'), api('/api/v1/master-data/variants')])
      .then(([p, v]) => { setProducts(rows(p.data).filter(row => row.is_active && row.is_stock_item)); setVariants(rows(v.data)) })
      .catch(cause => setError(cause instanceof Error ? cause.message : 'Gagal memuat referensi adjustment.'))
  }, [canManage])

  const onProductChange = (productId: string) => setAdjustment(value => ({ ...value, product_id: productId, variant_id: '', batch_id: '' }))
  async function submitAdjustment(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); setBusy(true); setError(''); setNotice('')
    try {
      await api('/api/v1/inventory/adjustments', {
        method: 'POST',
        headers: { 'Idempotency-Key': crypto.randomUUID() },
        body: JSON.stringify({
          warehouse_id: Number(adjustment.warehouse_id), product_id: Number(adjustment.product_id),
          ...(adjustment.variant_id ? { variant_id: Number(adjustment.variant_id) } : {}),
          ...(adjustment.batch_id ? { batch_id: Number(adjustment.batch_id) } : {}),
          ...(adjustment.location_id ? { location_id: Number(adjustment.location_id) } : {}),
          direction: adjustment.direction, quantity: adjustment.quantity,
          ...(adjustment.direction === 'in' ? { unit_cost_base: adjustment.unit_cost_base, source_reference: adjustment.source_reference } : {}), reason: adjustment.reason,
        }),
      })
      setAdjustment(value => ({ ...value, quantity: '', unit_cost_base: '', source_reference: '', reason: '' }))
      setNotice('Penyesuaian stok berhasil dicatat pada Stock Ledger.')
      await load()
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal menyimpan penyesuaian stok.') }
    finally { setBusy(false) }
  }

  async function submitTracking(path: string, payload: Record<string, unknown>, successMessage: string): Promise<boolean> {
    setBusy(true); setError(''); setNotice('')
    try {
      await api(path, { method: 'POST', headers: { 'Idempotency-Key': crypto.randomUUID() }, body: JSON.stringify(payload) })
      setNotice(successMessage)
      await load()
      return true
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal menyimpan data tracking persediaan.'); return false }
    finally { setBusy(false) }
  }

  async function submitBatch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const saved = await submitTracking('/api/v1/inventory/batches', {
      product_id: Number(batchForm.product_id),
      batch_no: batchForm.batch_no,
      ...(batchForm.manufacture_date ? { manufacture_date: batchForm.manufacture_date } : {}),
      ...(batchForm.expiry_date ? { expiry_date: batchForm.expiry_date } : {}),
    }, 'Batch berhasil didaftarkan.')
    if (saved) setBatchForm(value => ({ ...value, batch_no: '', manufacture_date: '', expiry_date: '' }))
  }

  async function submitSerial(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const saved = await submitTracking('/api/v1/inventory/serial-numbers', {
      product_id: Number(serialForm.product_id),
      serial_no: serialForm.serial_no,
      ...(serialForm.batch_id ? { batch_id: Number(serialForm.batch_id) } : {}),
    }, 'Serial number berhasil didaftarkan.')
    if (saved) setSerialForm(value => ({ ...value, serial_no: '', batch_id: '' }))
  }

  async function submitLocation(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const saved = await submitTracking('/api/v1/inventory/locations', {
      warehouse_id: Number(locationForm.warehouse_id),
      code: locationForm.code,
      name: locationForm.name,
      location_type: locationForm.location_type,
    }, 'Lokasi gudang berhasil dibuat.')
    if (saved) {
      setWarehouseId(locationForm.warehouse_id)
      setLocationForm(value => ({ ...value, code: '', name: '' }))
    }
  }

  async function releaseReservation(reservation: Row) {
    if (!canReserve) return
    const outstanding = Number(reservation.qty_reserved ?? 0) - Number(reservation.qty_fulfilled ?? 0) - Number(reservation.qty_released ?? 0)
    if (!Number.isFinite(outstanding) || outstanding <= 0) return
    const entered = window.prompt('Jumlah yang akan dilepas (maksimum ' + number(outstanding) + ')', String(outstanding))
    if (entered === null) return
    const quantity = Number(entered)
    if (!Number.isFinite(quantity) || quantity <= 0 || quantity > outstanding) {
      setError('Jumlah release harus lebih dari 0 dan tidak boleh melebihi sisa reservation.')
      return
    }
    setBusy(true); setError(''); setNotice('')
    try {
      await api('/api/v1/inventory/reservations/' + reservation.id + '/release', {
        method: 'POST',
        headers: { 'Idempotency-Key': crypto.randomUUID() },
        body: JSON.stringify({ quantity: entered.trim() }),
      })
      setNotice('Reservation berhasil dilepas.')
      await load()
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal melepas reservation.') }
    finally { setBusy(false) }
  }

  const selectedProduct = products.find(product => String(product.id) === adjustment.product_id)
  const balanceTotal = balances.reduce((sum, row) => sum + Number(row.on_hand ?? 0), 0)
  const reservedTotal = balances.reduce((sum, row) => sum + Number(row.reserved_quantity ?? 0), 0)
  const availableTotal = balances.reduce((sum, row) => sum + Number(row.available_quantity ?? 0), 0)
  const inTransitTotal = balances.reduce((sum, row) => sum + Number(row.qty_in_transit ?? 0), 0)
  const quarantineTotal = balances.reduce((sum, row) => sum + Number(row.qty_quarantine ?? 0), 0)
  const damagedTotal = balances.reduce((sum, row) => sum + Number(row.qty_damaged ?? 0), 0)

  if (isOpname) return <StockOpnamePanel user={user} />

  return <section className="workspace-card inventory-workspace">
    <div className="workspace-toolbar"><div><h2>{activeTitle}</h2><p>{isDashboard ? "Ringkasan saldo dan kondisi persediaan." : isOverview ? "Saldo persediaan berdasarkan gudang, produk, varian, lokasi, batch, dan serial." : isLedger ? "Riwayat pergerakan persediaan yang tercatat pada ledger." : isAdjustment ? "Catat koreksi kuantitas melalui transaksi adjustment yang dapat diaudit." : isTransfer ? "Kelola perpindahan stok antar gudang." : isBatchTracking ? "Kelola nomor batch dan tanggal produksi atau kedaluwarsa." : isSerialTracking ? "Kelola nomor serial untuk produk yang menggunakan serial tracking." : isLocations ? "Kelola lokasi penyimpanan di dalam gudang." : isReservation ? "Pantau reservation aktif dan lepaskan kuantitas yang belum dipenuhi." : isReconciliation ? "Bandingkan saldo operasional dengan Stock Ledger, reservation aktif, dan transfer in-transit. Laporan bersifat read-only." : "Halaman ini belum memiliki alur operasional yang terverifikasi."}</p></div><button className="secondary-button" type="button" onClick={() => void load()} disabled={loading}>Muat ulang</button></div>
    {error && <div className="form-error" role="alert">{error}</div>}
    {notice && <div className="form-notice" role="status">{notice}</div>}
    {!canView ? <p className="empty-table">Akun tidak memiliki izin melihat persediaan.</p> : !isSupportedRoute ? <div className="empty-table" role="status"><strong>Halaman belum tersedia.</strong><p>Route ini tercantum pada navigasi, tetapi alur bisnis dan API-nya belum diimplementasikan. Panel modul lain tidak ditampilkan sebagai pengganti.</p></div> : <>
      <div className="inventory-toolbar"><label>Filter gudang<select value={warehouseId} onChange={event => { setWarehouseId(event.target.value); setBalancePage(1); setLedgerPage(1); setReconciliationPage(1) }}><option value="">Semua gudang yang dapat diakses</option>{warehouses.map(warehouse => <option key={warehouse.id} value={warehouse.id}>{String(warehouse.code)} — {String(warehouse.name)}</option>)}</select></label><span className="inventory-count">Saldo dan ledger dipaginasi oleh server (50 baris per halaman).</span></div>
      {isReservation && <div className="inventory-section">
        <h3>Daftar Stock Reservation</h3>
        <p>Reservation mengurangi available quantity, bukan on-hand. Kuantitas yang sudah fulfilled atau released tidak dapat dilepas kembali.</p>
        <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Nomor</th><th>Sales Order</th><th>Gudang</th><th>Produk</th><th>Reserved</th><th>Fulfilled</th><th>Released</th><th>Sisa aktif</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
          {reservations.map(reservation => {
            const outstanding = Number(reservation.qty_reserved ?? 0) - Number(reservation.qty_fulfilled ?? 0) - Number(reservation.qty_released ?? 0)
            const product = reservation.product as Row | undefined
            const warehouse = reservation.warehouse as Row | undefined
            const dimension = reservation.dimension as Row | undefined
            const batch = dimension?.batch as Row | undefined
            const serial = dimension?.serial as Row | undefined
            return <tr key={reservation.id}>
              <td>{String(reservation.reservation_no ?? reservation.id)}</td>
              <td>{String(reservation.source_id ?? '?')}</td>
              <td>{String(warehouse?.code ?? reservation.warehouse_id ?? '?')}</td>
              <td>{String(product?.code ?? reservation.product_id ?? '?')} ? {String(product?.name ?? '')}{batch && <small> ? Batch {String(batch.batch_no)}</small>}{serial && <small> ? SN {String(serial.serial_no)}</small>}</td>
              <td>{number(reservation.qty_reserved)}</td><td>{number(reservation.qty_fulfilled)}</td><td>{number(reservation.qty_released)}</td><td><strong>{number(outstanding)}</strong></td><td>{String(reservation.status ?? '?')}</td>
              <td>{canReserve && outstanding > 0 ? <button className="table-action" type="button" disabled={busy} onClick={() => void releaseReservation(reservation)}>Release</button> : '?'}</td>
            </tr>
          })}
          {!reservations.length && !loading && <tr><td colSpan={10}>Belum ada reservation untuk filter gudang ini.</td></tr>}
        </tbody></table></div>
        <div className="inventory-pagination"><span>{reservationMeta.pagination?.total ?? 0} reservation</span><button className="secondary-button" disabled={reservationPage <= 1 || loading} onClick={() => setReservationPage(page => page - 1)}>Sebelumnya</button><span>Halaman {reservationMeta.pagination?.current_page ?? 1} / {reservationMeta.pagination?.last_page ?? 1}</span><button className="secondary-button" disabled={reservationPage >= (reservationMeta.pagination?.last_page ?? 1) || loading} onClick={() => setReservationPage(page => page + 1)}>Berikutnya</button></div>
      </div>}
      {(isDashboard || isOverview) && <div className="inventory-kpis"><article><span>On-hand · halaman ini</span><strong>{number(balanceTotal)}</strong></article><article><span>Reserved · halaman ini</span><strong>{number(reservedTotal)}</strong></article><article><span>Available · halaman ini</span><strong>{number(availableTotal)}</strong></article><article><span>In-transit · halaman ini</span><strong>{number(inTransitTotal)}</strong></article><article><span>Quarantine · halaman ini</span><strong>{number(quarantineTotal)}</strong></article><article><span>Damaged · halaman ini</span><strong>{number(damagedTotal)}</strong></article></div>}
      {canManage && (isBatchTracking || isSerialTracking || isLocations) && <section className="inventory-tracking">
        <div><h3>{activeTitle}</h3><p>{isBatchTracking ? "Daftarkan dan tinjau batch produk." : isSerialTracking ? "Daftarkan dan tinjau nomor serial produk." : "Daftarkan lokasi penyimpanan untuk gudang."}</p></div>
        <div className="inventory-tracking-grid">
          {isBatchTracking && <form className="inventory-tracking-form" onSubmit={submitBatch}>
            <h4>Daftarkan Batch</h4>
            <label>Produk<select required value={batchForm.product_id} onChange={event => setBatchForm(value => ({ ...value, product_id: event.target.value }))}><option value="">Pilih produk batch/serial</option>{products.filter(product => ['batch', 'serial'].includes(String(product.tracking_type))).map(product => <option key={product.id} value={product.id}>{String(product.code)} — {String(product.name)}</option>)}</select></label>
            <label>Nomor Batch<input required maxLength={190} value={batchForm.batch_no} onChange={event => setBatchForm(value => ({ ...value, batch_no: event.target.value }))}/></label>
            <label>Tanggal Produksi<input type="date" value={batchForm.manufacture_date} onChange={event => setBatchForm(value => ({ ...value, manufacture_date: event.target.value }))}/></label>
            <label>Tanggal Kedaluwarsa<input type="date" value={batchForm.expiry_date} onChange={event => setBatchForm(value => ({ ...value, expiry_date: event.target.value }))}/></label>
            <button className="primary-button" disabled={busy || !batchForm.product_id || !batchForm.batch_no}>Simpan Batch</button>
            <p>{batches.length} batch terbaru dimuat.</p><ul className="inventory-tracking-list">{batches.slice(0,5).map(batch => <li key={batch.id}><strong>{String(batch.batch_no ?? '—')}</strong><span>{String(((batch.product as Row | undefined)?.code ?? ''))} · {String(batch.expiry_date ?? 'tanpa expiry')}</span></li>)}{!batches.length && <li>Belum ada batch.</li>}</ul>
          </form>}
          {isSerialTracking && <form className="inventory-tracking-form" onSubmit={submitSerial}>
            <h4>Daftarkan Serial Number</h4>
            <label>Produk<select required value={serialForm.product_id} onChange={event => setSerialForm(value => ({ ...value, product_id: event.target.value, batch_id: '' }))}><option value="">Pilih produk serial</option>{products.filter(product => product.tracking_type === 'serial').map(product => <option key={product.id} value={product.id}>{String(product.code)} — {String(product.name)}</option>)}</select></label>
            <label>Nomor Serial<input required maxLength={100} value={serialForm.serial_no} onChange={event => setSerialForm(value => ({ ...value, serial_no: event.target.value }))}/></label>
            <label>Batch (opsional)<select value={serialForm.batch_id} onChange={event => setSerialForm(value => ({ ...value, batch_id: event.target.value }))}><option value="">Tanpa batch</option>{batches.filter(batch => Number(batch.product_id) === Number(serialForm.product_id)).map(batch => <option key={batch.id} value={batch.id}>{String(batch.batch_no)}</option>)}</select></label>
            <button className="primary-button" disabled={busy || !serialForm.product_id || !serialForm.serial_no}>Simpan Serial</button>
            <p>{serialNumbers.length} serial number terbaru dimuat.</p><ul className="inventory-tracking-list">{serialNumbers.slice(0,5).map(serial => <li key={serial.id}><strong>{String(serial.serial_no ?? '—')}</strong><span>{String(((serial.product as Row | undefined)?.code ?? ''))} · {String(serial.status ?? '—')}</span></li>)}{!serialNumbers.length && <li>Belum ada serial number.</li>}</ul>
          </form>}
          {isLocations && canViewWarehouses && <form className="inventory-tracking-form" onSubmit={submitLocation}>
            <h4>Tambah Lokasi Gudang</h4>
            <label>Gudang<select required value={locationForm.warehouse_id} onChange={event => setLocationForm(value => ({ ...value, warehouse_id: event.target.value }))}><option value="">Pilih gudang</option>{warehouses.map(warehouse => <option key={warehouse.id} value={warehouse.id}>{String(warehouse.code)} — {String(warehouse.name)}</option>)}</select></label>
            <label>Kode Lokasi<input required maxLength={64} value={locationForm.code} onChange={event => setLocationForm(value => ({ ...value, code: event.target.value }))}/></label>
            <label>Nama Lokasi<input required maxLength={150} value={locationForm.name} onChange={event => setLocationForm(value => ({ ...value, name: event.target.value }))}/></label>
            <label>Tipe Lokasi<select value={locationForm.location_type} onChange={event => setLocationForm(value => ({ ...value, location_type: event.target.value }))}><option value="storage">Storage</option><option value="zone">Zone</option><option value="rack">Rack</option><option value="bin">Bin</option></select></label>
            <button className="primary-button" disabled={busy || !locationForm.warehouse_id || !locationForm.code || !locationForm.name}>Simpan Lokasi</button>
            <p>{locations.length} lokasi pada filter gudang dimuat.</p><ul className="inventory-tracking-list">{locations.slice(0,5).map(location => <li key={location.id}><strong>{String(location.code ?? '—')}</strong><span>{String(location.name ?? '')} · {String(location.location_type ?? 'storage')}</span></li>)}{!locations.length && <li>Pilih filter gudang untuk melihat lokasi.</li>}</ul>
          </form>}
        </div>
      </section>}
      {isReconciliation && <div className="inventory-section"><h3>Rekonsiliasi Stock Ledger</h3><p>Membandingkan on-hand terhadap ledger, reserved terhadap reservation aktif, dan in-transit terhadap transfer yang belum diterima. Laporan bersifat read-only; koreksi harus dibuat sebagai transaksi adjustment/reversal yang dapat diaudit.</p><div className="data-table-wrap"><table className="data-table"><thead><tr><th>Gudang</th><th>Produk</th><th>Dimension ID</th><th>On-hand</th><th>Ledger net</th><th>Δ On-hand</th><th>Reserved</th><th>Reservation net</th><th>Δ Reserved</th><th>In-transit</th><th>Transfer net</th><th>Δ In-transit</th></tr></thead><tbody>
        {reconciliation.map(row => <tr key={row.id}><td>{String(row.warehouse_code ?? '—')}</td><td>{String(row.product_code ?? '—')} — {String(row.product_name ?? '')}</td><td>{String(row.stock_dimension_id ?? '—')}</td><td>{number(row.on_hand)}</td><td>{number(row.ledger_quantity)}</td><td><strong>{number(row.discrepancy)}</strong></td><td>{number(row.reserved_quantity)}</td><td>{number(row.reservation_quantity)}</td><td><strong>{number(row.reserved_discrepancy)}</strong></td><td>{number(row.qty_in_transit)}</td><td>{number(row.transfer_in_transit_quantity)}</td><td><strong>{number(row.in_transit_discrepancy)}</strong></td></tr>)}
        {!reconciliation.length && !loading && <tr><td colSpan={12}>Tidak ditemukan selisih on-hand, reservation, atau in-transit pada filter ini.</td></tr>}
      </tbody></table></div><div className="inventory-pagination"><span>{reconciliationMeta.pagination?.total ?? 0} selisih</span><button className="secondary-button" disabled={reconciliationPage <= 1 || loading} onClick={() => setReconciliationPage(page => page - 1)}>Sebelumnya</button><span>Halaman {reconciliationMeta.pagination?.current_page ?? 1} / {reconciliationMeta.pagination?.last_page ?? 1}</span><button className="secondary-button" disabled={reconciliationPage >= (reconciliationMeta.pagination?.last_page ?? 1) || loading} onClick={() => setReconciliationPage(page => page + 1)}>Berikutnya</button></div></div>}
      {(isDashboard || isOverview) && <div className="inventory-section"><h3>Saldo Persediaan</h3><div className="data-table-wrap"><table className="data-table"><thead><tr><th>Gudang</th><th>Produk</th><th>Varian</th><th>Lokasi</th><th>Batch</th><th>Serial</th><th>On-hand</th><th>Reserved</th><th>Quarantine</th><th>Damaged</th><th>Available</th><th>In-transit</th></tr></thead><tbody>
        {balances.map(row => {
          const dimension = row.dimension as Row | undefined
          const location = dimension?.location as Row | undefined
          const batch = dimension?.batch as Row | undefined
          const serial = dimension?.serial as Row | undefined
          return <tr key={row.id}>
            <td>{String(((row.warehouse as Row | undefined)?.code ?? '—'))}</td>
            <td>{String(((row.product as Row | undefined)?.code ?? '—'))} — {String(((row.product as Row | undefined)?.name ?? ''))}</td>
            <td>{String(((row.variant as Row | undefined)?.sku ?? '—'))}</td>
            <td>{String(location?.code ?? '—')}</td>
            <td>{String(batch?.batch_no ?? '—')}</td>
            <td>{String(serial?.serial_no ?? '—')}</td>
            <td>{number(row.on_hand)}</td>
            <td>{number(row.reserved_quantity)}</td>
            <td>{number(row.qty_quarantine)}</td>
            <td>{number(row.qty_damaged)}</td>
            <td><strong>{number(row.available_quantity)}</strong></td>
            <td>{number(row.qty_in_transit)}</td>
          </tr>
        })}
        {!balances.length && !loading && <tr><td colSpan={12}>Belum ada saldo persediaan untuk filter ini.</td></tr>}
      </tbody></table></div><div className="inventory-pagination"><span>{balanceMeta.pagination?.total ?? 0} saldo</span><button className="secondary-button" disabled={balancePage <= 1 || loading} onClick={() => setBalancePage(page => page - 1)}>Sebelumnya</button><span>Halaman {balanceMeta.pagination?.current_page ?? 1} / {balanceMeta.pagination?.last_page ?? 1}</span><button className="secondary-button" disabled={balancePage >= (balanceMeta.pagination?.last_page ?? 1) || loading} onClick={() => setBalancePage(page => page + 1)}>Berikutnya</button></div></div>}
      {isAdjustment && canManage && <form className="inventory-adjustment" onSubmit={submitAdjustment}><div><h3>Penyesuaian Stok Manual</h3><p>Pengeluaran manual hanya dapat menggunakan kuantitas available; reservation aktif tetap terlindungi.</p></div>
        <label>Gudang<select required value={adjustment.warehouse_id} onChange={event => setAdjustment(value => ({ ...value, warehouse_id: event.target.value, location_id: '' }))}><option value="">Pilih gudang</option>{warehouses.map(warehouse => <option key={warehouse.id} value={warehouse.id}>{String(warehouse.code)} — {String(warehouse.name)}</option>)}</select></label>
         <label>Lokasi (opsional)<select value={adjustment.location_id} onChange={event => setAdjustment(value => ({ ...value, location_id: event.target.value }))}><option value="">Lokasi default gudang</option>{adjustmentLocations.map(location => <option key={location.id} value={location.id}>{String(location.code)} — {String(location.name)}</option>)}</select></label>
        <label>Produk<select required value={adjustment.product_id} onChange={event => onProductChange(event.target.value)}><option value="">Pilih produk stok</option>{products.map(product => <option key={product.id} value={product.id}>{String(product.code)} — {String(product.name)}</option>)}</select></label>
        <label>Varian<select value={adjustment.variant_id} onChange={event => setAdjustment(value => ({ ...value, variant_id: event.target.value }))}><option value="">Tanpa varian</option>{variants.filter(variant => Number(variant.product_id) === Number(adjustment.product_id) && variant.is_active).map(variant => <option key={variant.id} value={variant.id}>{String(variant.sku)} — {String(variant.variant_name)}</option>)}</select></label>
        {selectedProduct?.tracking_type === 'batch' && <label>Batch<select value={adjustment.batch_id} onChange={event => setAdjustment(value => ({ ...value, batch_id: event.target.value }))}><option value="">Pilih batch jika diwajibkan konfigurasi</option>{batches.filter(batch => Number(batch.product_id) === Number(adjustment.product_id)).map(batch => <option key={batch.id} value={batch.id}>{String(batch.batch_no)}</option>)}</select></label>}
        <label>Arah<select value={adjustment.direction} onChange={event => setAdjustment(value => ({ ...value, direction: event.target.value }))}><option value="in">Masuk</option><option value="out">Keluar</option></select></label>
        <label>Kuantitas<input required type="number" min="0.000001" step="0.000001" value={adjustment.quantity} onChange={event => setAdjustment(value => ({ ...value, quantity: event.target.value }))}/></label>
        {adjustment.direction === 'in' && <label>Biaya per unit (mata uang dasar perusahaan)<input required type="number" min="0" step="0.00000001" value={adjustment.unit_cost_base} onChange={event => setAdjustment(value => ({ ...value, unit_cost_base: event.target.value }))}/><small>Wajib diisi berdasarkan dokumen/eviden biaya. Nilai ini membentuk layer FIFO atau penerimaan MWA.</small></label>}
        {adjustment.direction === 'in' && <label>Referensi dokumen sumber<input required minLength={3} maxLength={100} value={adjustment.source_reference} onChange={event => setAdjustment(value => ({ ...value, source_reference: event.target.value }))} placeholder="Nomor dokumen biaya / berita acara saldo awal"/></label>}
        <label className="inventory-reason">Alasan<input required minLength={3} maxLength={500} value={adjustment.reason} onChange={event => setAdjustment(value => ({ ...value, reason: event.target.value }))}/></label>
        <button className="primary-button" disabled={busy || selectedProduct?.tracking_type === 'serial'}>{busy ? 'Menyimpan...' : 'Catat penyesuaian'}</button>
        {selectedProduct?.tracking_type === 'serial' && <p className="form-error">Penyesuaian serial belum tersedia sampai kebijakan lifecycle serial ditetapkan.</p>}
      </form>}
      {isTransfer && <StockTransferPanel user={user} />}
      {isLedger && <div className="inventory-section"><h3>Stock Ledger</h3><div className="data-table-wrap"><table className="data-table"><thead><tr><th>Waktu</th><th>Gudang</th><th>Produk</th><th>Jenis</th><th>Qty In</th><th>Qty Out</th><th>Sumber</th><th>Alasan</th></tr></thead><tbody>
        {ledger.map(row => <tr key={row.id}><td>{String(row.transaction_date ?? row.occurred_at ?? '—')}</td><td>{String(((row.warehouse as Row | undefined)?.code ?? '—'))}</td><td>{String(((row.product as Row | undefined)?.code ?? '—'))}</td><td>{String(row.movement_type ?? '—')}</td><td>{number(row.qty_in)}</td><td>{number(row.qty_out)}</td><td>{String(row.source_reference ?? row.source_type ?? '—')}</td><td>{String(row.reason ?? '—')}</td></tr>)}
        {!ledger.length && !loading && <tr><td colSpan={8}>Belum ada pergerakan stok.</td></tr>}
      </tbody></table></div><div className="inventory-pagination"><span>{ledgerMeta.pagination?.total ?? 0} pergerakan</span><button className="secondary-button" disabled={ledgerPage <= 1 || loading} onClick={() => setLedgerPage(page => page - 1)}>Sebelumnya</button><span>Halaman {ledgerMeta.pagination?.current_page ?? 1} / {ledgerMeta.pagination?.last_page ?? 1}</span><button className="secondary-button" disabled={ledgerPage >= (ledgerMeta.pagination?.last_page ?? 1) || loading} onClick={() => setLedgerPage(page => page + 1)}>Berikutnya</button></div></div>}
    </>}
    {loading && <p className="loading-note">Memuat saldo dan Stock Ledger...</p>}
  </section>
}
