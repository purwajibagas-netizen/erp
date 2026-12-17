import { useEffect, useState } from 'react'
import { api } from '../../../lib/api/client'

type Row = {
  stock_dimension_id: number
  warehouse_code: string
  warehouse_name: string
  product_code: string
  product_name: string
  valuation_method: string
  on_hand_quantity: number | string
  valued_quantity: number | string
  unvalued_or_overvalued_quantity_gap: number | string
  pending_receipt_quantity: number | string
  remaining_value_base: number | string
}

type MwaScope = { warehouse_id:number; warehouse_code:string; warehouse_name:string; product_id:number; product_code:string; product_name:string; quantity_on_hand:number|string; inventory_value_base:number|string; average_unit_cost_base:number|string }
type Props = { user: { permissions: string[]; is_super_admin: boolean } }
const fmt = (value: unknown) => Number(value ?? 0).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 6 })

export default function StockValuationPage({ user }: Props) {
  const canView = user.is_super_admin || user.permissions.includes('inventory.stock.view')
  const [rows, setRows] = useState<Row[]>([])
  const [mwaScopes, setMwaScopes] = useState<MwaScope[]>([])
  const [mwaPagination, setMwaPagination] = useState({ current_page: 1, last_page: 1, total: 0 })
  const [warehouseId, setWarehouseId] = useState('')
  const [productId, setProductId] = useState('')
  const [page, setPage] = useState(1)
  const [pagination, setPagination] = useState({ current_page: 1, last_page: 1, total: 0 })
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')

  useEffect(() => {
    if (!canView) return
    let active = true
    setLoading(true)
    setError('')
    const query = new URLSearchParams({ page: String(page) })
    if (warehouseId) query.set('warehouse_id', warehouseId)
    if (productId) query.set('product_id', productId)
    Promise.all([api('/api/v1/inventory/valuation-reconciliation?' + query.toString()), api('/api/v1/inventory/mwa-valuation-scopes?' + query.toString())])
      .then(([result, mwaResult]) => {
        if (!active) return
        setRows(Array.isArray(result.data) ? result.data as Row[] : [])
        setPagination(result.meta?.pagination ?? { current_page: 1, last_page: 1, total: 0 })
        setMwaScopes(Array.isArray(mwaResult.data) ? mwaResult.data as MwaScope[] : [])
        setMwaPagination(mwaResult.meta?.pagination ?? { current_page: 1, last_page: 1, total: 0 })
      })
      .catch(cause => { if (active) setError(cause instanceof Error ? cause.message : 'Gagal memuat rekonsiliasi valuasi.') })
      .finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [canView, page, warehouseId, productId])

  if (!canView) return <section className="workspace-card"><h2>Stock Valuation</h2><p className="form-error">Akun tidak memiliki izin melihat persediaan.</p></section>

  return <section className="workspace-card">
    <div className="workspace-toolbar"><div><h2>Rekonsiliasi Valuasi Persediaan</h2><p>Bandingkan kuantitas fisik dengan kuantitas yang sudah memiliki FIFO cost layer. Laporan ini hanya membaca data dan tidak membuat koreksi otomatis.</p></div><button className="secondary-button" type="button" disabled={loading} onClick={() => setPage(value => value)}>Muat ulang</button></div>
    {error && <div className="form-error" role="alert">{error}</div>}
    <div className="inventory-toolbar">
      <label>Warehouse ID<input inputMode="numeric" value={warehouseId} onChange={event => { setWarehouseId(event.target.value.replace(/\D/g, '')); setPage(1) }} placeholder="Semua warehouse" /></label>
      <label>Product ID<input inputMode="numeric" value={productId} onChange={event => { setProductId(event.target.value.replace(/\D/g, '')); setPage(1) }} placeholder="Semua produk" /></label>
      <span className="inventory-count">{pagination.total} dimensi stok</span>
    </div>
    <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Gudang</th><th>Produk</th><th>Metode</th><th>On-hand</th><th>Valued qty</th><th>Gap qty</th><th>GR pending</th><th>Remaining value (base)</th></tr></thead><tbody>
      {rows.map(row => <tr key={row.stock_dimension_id}><td>{row.warehouse_code} – {row.warehouse_name}</td><td>{row.product_code} – {row.product_name}<small>Dimension #{row.stock_dimension_id}</small></td><td>{row.valuation_method.toUpperCase()}</td><td>{fmt(row.on_hand_quantity)}</td><td>{fmt(row.valued_quantity)}</td><td><strong>{fmt(row.unvalued_or_overvalued_quantity_gap)}</strong></td><td>{fmt(row.pending_receipt_quantity)}</td><td>{fmt(row.remaining_value_base)}</td></tr>)}
      {!rows.length && !loading && <tr><td colSpan={8}>Tidak ada dimensi stok pada filter ini.</td></tr>}
    </tbody></table></div>
    <section className="valuation-scope-section"><div className="workspace-toolbar"><div><h3>Saldo Valuasi MWA per Gudang + Produk</h3><p>Setiap kombinasi gudang dan produk ditampilkan satu kali. Angka ini adalah saldo agregat MWA, bukan angka per dimensi; jangan dijumlahkan kembali dari tabel dimensi di atas.</p></div><span className="inventory-count">{mwaPagination.total} scope MWA</span></div><div className="data-table-wrap"><table className="data-table"><thead><tr><th>Gudang</th><th>Produk</th><th>Qty MWA</th><th>Nilai Persediaan (base)</th><th>Average Unit Cost (base)</th></tr></thead><tbody>{mwaScopes.map(scope=><tr key={`${scope.warehouse_id}-${scope.product_id}`}><td>{scope.warehouse_code} - {scope.warehouse_name}</td><td>{scope.product_code} - {scope.product_name}</td><td>{fmt(scope.quantity_on_hand)}</td><td>{fmt(scope.inventory_value_base)}</td><td>{fmt(scope.average_unit_cost_base)}</td></tr>)}{!mwaScopes.length&&!loading&&<tr><td colSpan={5}>Tidak ada saldo MWA pada filter ini.</td></tr>}</tbody></table></div><div className="inventory-pagination"><span>Halaman {mwaPagination.current_page} / {mwaPagination.last_page}</span></div></section>
    <div className="inventory-pagination"><span>Halaman {pagination.current_page} / {pagination.last_page}</span><button className="secondary-button" disabled={page <= 1 || loading} onClick={() => setPage(value => value - 1)}>Sebelumnya</button><button className="secondary-button" disabled={page >= pagination.last_page || loading} onClick={() => setPage(value => value + 1)}>Berikutnya</button></div>
    {loading && <p className="loading-note">Memuat data valuasi...</p>}
    <p className="loading-note">Gap kuantitas bukan otomatis kesalahan: stok legacy dan Goods Receipt yang masih pending valuasi juga dapat menimbulkan gap. Remaining value dihitung dari sisa open FIFO layer dalam mata uang dasar perusahaan.</p>
  </section>
}