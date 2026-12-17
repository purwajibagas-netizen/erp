import { useCallback, useEffect, useState } from 'react'
import { api } from '../../../lib/api/client'
import { allCollectionRows, collectionRows } from '../utils/response'

type Row = Record<string, unknown> & { id?: number }
type MatchAllocationDraft = {
  key: string
  purchase_invoice_item_id: string
  purchase_order_id: string
  purchase_order_item_id: string
  goods_receipt_item_id: string
  matched_qty: string
  serial_ids: string[]
}
type InvoiceDraftItem = { key: string; product_id: string; unit_id: string; qty: string; unit_price: string }

export function PurchaseInvoiceWorkspace({ user }: { user: { permissions: string[]; is_super_admin: boolean } }) {
  const canView = user.is_super_admin || user.permissions.includes('purchasing.invoices.view')
  const canManage = user.is_super_admin || user.permissions.includes('purchasing.invoices.manage')
  const canSubmitApproval = user.is_super_admin || user.permissions.includes('workflow.requests.submit')
  const [rows, setRows] = useState<Row[]>([])
  const [disputes, setDisputes] = useState<Row[]>([])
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
  const [draftItems, setDraftItems] = useState<InvoiceDraftItem[]>([{ key: crypto.randomUUID(), product_id: '', unit_id: '', qty: '1', unit_price: '0' }])
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [selectedInvoice, setSelectedInvoice] = useState<Row | null>(null)
  const [purchaseOrders, setPurchaseOrders] = useState<Row[]>([])
  const [selectedOrderId, setSelectedOrderId] = useState('')
  const [receipts, setReceipts] = useState<Row[]>([])
  const [allocations, setAllocations] = useState<MatchAllocationDraft[]>([])
  const [detailLoading, setDetailLoading] = useState(false)
  const [matchBusy, setMatchBusy] = useState(false)

  const load = useCallback(async () => {
    if (!canView) return
    setError('')
    try {
      const [invoiceResult, disputeResult, branchResult, supplierResult, currencyResult, productResult, unitResult] = await Promise.all([
        api('/api/v1/purchasing/purchase-invoices'), api('/api/v1/purchasing/match-disputes'), api('/api/v1/organization/branches'),
        api('/api/v1/master-data/suppliers'), api('/api/v1/organization/currencies'),
        api('/api/v1/master-data/products'), api('/api/v1/master-data/units'),
      ])
      setRows(collectionRows<Row>(invoiceResult.data))
      setDisputes(collectionRows<Row>(disputeResult.data))
      setBranches(Array.isArray(branchResult.data) ? branchResult.data as Row[] : [])
      setSuppliers(Array.isArray(supplierResult.data) ? supplierResult.data as Row[] : [])
      setCurrencies(Array.isArray(currencyResult.data) ? currencyResult.data as Row[] : [])
      setProducts(Array.isArray(productResult.data) ? productResult.data as Row[] : [])
      setUnits(Array.isArray(unitResult.data) ? unitResult.data as Row[] : [])
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal memuat Purchase Invoice.') }
  }, [canView])

  useEffect(() => { void load() }, [load])


  async function openMatching(invoiceId: number) {
    setDetailLoading(true)
    setError('')
    setNotice('')
    setSelectedInvoice(null)
    setSelectedOrderId('')
    setReceipts([])
    setAllocations([])
    try {
      const [detailResult, compatibleOrderRows] = await Promise.all([
        api('/api/v1/purchasing/purchase-invoices/' + invoiceId),
        allCollectionRows<Row>(page => api('/api/v1/purchasing/orders?page=' + page)),
      ])
      const detail = detailResult.data as Row
      const invoice = (detail.purchase_invoice ?? detail) as Row
      const supplierId = String(invoice.supplier_id ?? (invoice.supplier as Row | undefined)?.id ?? '')
      const branchId = String(invoice.branch_id ?? (invoice.branch as Row | undefined)?.id ?? '')
      const currencyId = String(invoice.currency_id ?? (invoice.currency as Row | undefined)?.id ?? '')
      const exchangeRate = String(invoice.exchange_rate ?? '')
      const compatibleOrders = compatibleOrderRows.filter(order =>
        String(order.supplier_id ?? (order.supplier as Row | undefined)?.id ?? '') === supplierId &&
        String(order.branch_id ?? (order.branch as Row | undefined)?.id ?? '') === branchId &&
        String(order.currency_id ?? (order.currency as Row | undefined)?.id ?? '') === currencyId &&
        Number(order.exchange_rate ?? 0) === Number(exchangeRate) &&
        ['received', 'partially_received'].includes(String(order.status)),
      )
      const receiptRows = await Promise.all(compatibleOrders.map(po =>
        allCollectionRows<Row>(page => api('/api/v1/purchasing/goods-receipts?purchase_order_id=' + encodeURIComponent(String(po.id)) + '&page=' + page)),
      ))
      setReceipts(receiptRows.flat())
      setSelectedInvoice(invoice)
      setSelectedOrderId(compatibleOrders.length > 0 ? 'all' : '')
      setPurchaseOrders(compatibleOrders)
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Gagal memuat data matching invoice.')
    } finally {
      setDetailLoading(false)
    }
  }

  const invoiceItems = Array.isArray(selectedInvoice?.items) ? selectedInvoice.items as Row[] : []
  const orderItems: Row[] = purchaseOrders.flatMap(po => (Array.isArray(po.items) ? po.items as Row[] : []).map(item => ({ ...item, purchase_order_id: po.id, purchase_order_document_no: po.document_no })))
  const receiptItems: Row[] = receipts.flatMap(receipt => {
    const items = Array.isArray(receipt.items) ? receipt.items as Row[] : []
    return items.map(item => ({ ...item, purchase_order_id: receipt.purchase_order_id, receipt_document_no: receipt.document_no, receipt_status: receipt.status } as Row))
  }).filter(item => String(item.receipt_status) === 'posted')

  function addAllocation() {
    const firstInvoiceItem = invoiceItems[0]
    setAllocations(current => [...current, {
      key: crypto.randomUUID(),
      purchase_invoice_item_id: String(firstInvoiceItem?.id ?? ''),
      purchase_order_id: '',
      purchase_order_item_id: '',
      goods_receipt_item_id: '',
      matched_qty: '',
      serial_ids: [],
    }])
  }

  function updateAllocation(key: string, patch: Partial<MatchAllocationDraft>) {
    setAllocations(current => current.map(row => row.key === key ? { ...row, ...patch } : row))
  }

  function removeAllocation(key: string) {
    setAllocations(current => current.filter(row => row.key !== key))
  }

  function allocatedQty(invoiceItemId: string) {
    return allocations.filter(row => row.purchase_invoice_item_id === invoiceItemId)
      .reduce((total, row) => total + (Number(row.matched_qty) || 0), 0)
  }

  async function submitMatching() {
    if (!selectedInvoice) return
    setError('')
    setNotice('')
    const invalid = allocations.some(row => !row.purchase_invoice_item_id || !row.purchase_order_item_id || !row.goods_receipt_item_id || !(Number(row.matched_qty) > 0))
    if (invalid || allocations.length === 0) {
      setError('Lengkapi seluruh referensi invoice, PO, Goods Receipt, dan kuantitas alokasi.')
      return
    }
    const incomplete = invoiceItems.find(item => Math.abs(allocatedQty(String(item.id)) - Number(item.qty ?? 0)) > 0.0000005)
    if (incomplete) {
      setError('Total alokasi untuk setiap baris invoice harus sama persis dengan kuantitas invoice.')
      return
    }
    setMatchBusy(true)
    try {
      await api('/api/v1/purchasing/purchase-invoices/' + String(selectedInvoice.id) + '/match', {
        method: 'POST',
        headers: { 'Idempotency-Key': crypto.randomUUID() },
        body: JSON.stringify({ allocations: allocations.map(row => ({
          purchase_invoice_item_id: Number(row.purchase_invoice_item_id),
          purchase_order_item_id: Number(row.purchase_order_item_id),
          goods_receipt_item_id: Number(row.goods_receipt_item_id),
          matched_qty: row.matched_qty,
          ...(row.serial_ids.length > 0 ? { serial_ids: row.serial_ids.map(Number) } : {}),
        })) }),
      })
      setNotice('Matching berhasil diproses. Selisih harga akan menghasilkan status exception dan memerlukan tindak lanjut.')
      setSelectedInvoice(null)
      setSelectedOrderId('')
      setReceipts([])
      setAllocations([])
      await load()
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Gagal memproses matching invoice.')
    } finally {
      setMatchBusy(false)
    }
  }

  async function submitForApproval(invoice: Row) {
    setBusy(true)
    setError('')
    setNotice('')
    try {
      await api('/api/v1/workflow/approval-requests', {
        method: 'POST',
        headers: { 'Idempotency-Key': crypto.randomUUID() },
        body: JSON.stringify({
          document_type: 'purchase_invoice',
          document_id: String(invoice.id),
          branch_id: Number(invoice.branch_id),
          amount: String(invoice.grand_total),
          currency_id: Number(invoice.currency_id),
        }),
      })
      setNotice('Purchase Invoice berhasil diajukan ke workflow approval. Invoice belum diposting ke AP.')
      await load()
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Gagal mengajukan Purchase Invoice untuk approval.')
    } finally {
      setBusy(false)
    }
  }

  function updateDraftItem(key: string, patch: Partial<InvoiceDraftItem>) {
    setDraftItems(current => current.map(item => item.key === key ? { ...item, ...patch } : item))
  }

  function addDraftItem() {
    setDraftItems(current => [...current, { key: crypto.randomUUID(), product_id: '', unit_id: '', qty: '1', unit_price: '0' }])
  }

  function removeDraftItem(key: string) {
    setDraftItems(current => current.length > 1 ? current.filter(item => item.key !== key) : current)
  }

  async function create(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault(); setBusy(true); setError(''); setNotice('')
    try {
      await api('/api/v1/purchasing/purchase-invoices', {
        method: 'POST', headers: { 'Idempotency-Key': crypto.randomUUID() },
        body: JSON.stringify({
          branch_id: Number(branchId), supplier_id: Number(supplierId), supplier_invoice_no: supplierInvoiceNo,
          invoice_date: invoiceDate, due_date: dueDate || null, currency_id: Number(currencyId),
          items: draftItems.map(item => ({ product_id: Number(item.product_id), unit_id: Number(item.unit_id), qty: item.qty, unit_price: item.unit_price })),
        }),
      })
      setNotice('Purchase Invoice draft berhasil dicatat. Invoice belum diposting.')
      setSupplierInvoiceNo(''); setDraftItems([{ key: crypto.randomUUID(), product_id: '', unit_id: '', qty: '1', unit_price: '0' }]); await load()
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal membuat Purchase Invoice.') }
    finally { setBusy(false) }
  }

  return <section className="workspace-card">
    <div className="workspace-toolbar"><div><h2>Purchase Invoice</h2><p>Pencatatan invoice supplier. Matching mendukung alokasi lintas PO dan Goods Receipt; posting AP tetap mengikuti kontrak Finance dan workflow approval.</p></div><button className="secondary-button" type="button" onClick={() => void load()}>Muat ulang</button></div>
    {error && <div className="form-error" role="alert">{error}</div>}
    {notice && <div className="form-notice" role="status">{notice}</div>}
    {!canView ? <p className="empty-table">Akun tidak memiliki izin melihat Purchase Invoice.</p> : <>
      <section className="order-form">
        <h3>Match Dispute &amp; Exception</h3>
        <p>Daftar dispute hasil Three-Way Matching. Bagian ini read-only; keputusan override, penyelesaian dispute, dan perubahan status belum diaktifkan karena matriks otorisasi serta alur approval exception belum ditetapkan.</p>
        <div className="data-table-wrap">
          <table className="data-table">
            <thead><tr><th>Purchase Invoice</th><th>Supplier</th><th>Alasan</th><th>PO / Goods Receipt</th><th>Qty Match</th><th>Variance Harga</th><th>Status</th><th>Histori</th></tr></thead>
            <tbody>
              {disputes.map((dispute, index) => {
                const invoice = (dispute.invoice ?? {}) as Row
                const allocation = (dispute.allocation ?? {}) as Row
                const poItem = (allocation.purchase_order_item ?? {}) as Row
                const po = (poItem.purchase_order ?? {}) as Row
                const grItem = (allocation.goods_receipt_item ?? {}) as Row
                const gr = (grItem.goods_receipt ?? {}) as Row
                const variance = (dispute.variance_detail ?? {}) as Row
                const events = Array.isArray(dispute.events) ? dispute.events as Row[] : []
                return <tr key={String(dispute.id ?? index)}>
                  <td>{String(invoice.document_no ?? '-')}<br />{String(invoice.supplier_invoice_no ?? '')}</td>
                  <td>{String(((invoice.supplier ?? {}) as Row).name ?? '-')}</td>
                  <td>{String(dispute.reason_code ?? '-')}</td>
                  <td>{String(po.document_no ?? '-')}<br />{String(gr.document_no ?? '-')}</td>
                  <td>{String(allocation.matched_qty ?? '-')}</td>
                  <td>Invoice {String(variance.invoice_unit_price ?? '-')}<br />PO {String(variance.po_unit_price ?? '-')}<br />Selisih {String(variance.variance_amount ?? allocation.variance_amount ?? '-')}</td>
                  <td>{String(dispute.status ?? '-')}</td>
                  <td>
                    {events.length === 0 ? <span>Histori belum tersedia untuk dispute ini.</span> : events.map((event, eventIndex) => <div key={String(event.id ?? eventIndex)}>
                      <strong>{String(event.event_type ?? '-')}</strong><br />
                      {String(event.from_status ?? '-')} -&gt; {String(event.to_status ?? '-')}<br />
                      {String(((event.actor ?? {}) as Row).name ?? 'System')} - {String(event.occurred_at ?? '-')}
                    </div>)}
                  </td>
                </tr>
              })}
            </tbody>
          </table>
          {disputes.length === 0 && <p className="empty-table">Tidak ada dispute terbuka.</p>}
        </div>
      </section>
      <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Nomor Invoice</th><th>No. Supplier</th><th>Supplier</th><th>Tanggal</th><th>Total</th><th>Matching</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
        {rows.map((row, index) => <tr key={String(row.id ?? index)}><td>{String(row.document_no ?? '-')}</td><td>{String(row.supplier_invoice_no ?? '-')}</td><td>{String((row.supplier as Row | undefined)?.name ?? '-')}</td><td>{String(row.invoice_date ?? '-')}</td><td>{String(row.grand_total ?? '-')} {String((row.currency as Row | undefined)?.code ?? '')}</td><td>{String(row.matching_status ?? '-')}</td><td>{String(row.status ?? '-')}</td><td><div className="form-actions">{canManage && row.status === 'draft' && ['unmatched', 'pending'].includes(String(row.matching_status)) && <button className="secondary-button" type="button" onClick={() => void openMatching(Number(row.id))}>Three-Way Match</button>}{canSubmitApproval && ['draft', 'revision_required', 'approval_invalidated'].includes(String(row.status)) && row.matching_status === 'matched' && <button className="secondary-button" type="button" disabled={busy} onClick={() => void submitForApproval(row)}>Ajukan Approval AP</button>}{row.status === 'pending_approval' && <span>Menunggu approval</span>}</div></td></tr>)}
      </tbody></table>{rows.length === 0 && <p className="empty-table">Belum ada Purchase Invoice.</p>}</div>

      {canManage && <section className="order-form">
        <h3>Three-Way Matching PO - Goods Receipt - Invoice</h3>
        <p>Pilih invoice draft, lalu alokasikan setiap baris invoice ke item PO dan Goods Receipt posted. Satu invoice dapat menggunakan beberapa PO, selama supplier, cabang, mata uang, dan kurs sama. Toleransi selisih harga mengikuti keputusan 0%; selisih sekecil apa pun menjadi exception.</p>
        {detailLoading && <p role="status">Memuat detail invoice dan PO...</p>}
        {selectedInvoice && <>
          <div className="form-grid">
            <label>Purchase Invoice<input readOnly value={String(selectedInvoice.document_no ?? '') + ' - ' + String(selectedInvoice.supplier_invoice_no ?? '')} /></label>
            <label>Supplier<input readOnly value={String((selectedInvoice.supplier as Row | undefined)?.name ?? '')} /></label>
            <label>Purchase Order tersedia<input readOnly value={String(purchaseOrders.length) + ' PO kompatibel; pilih PO pada setiap alokasi item.'} /></label>
          </div>
          {purchaseOrders.length === 0 && <p className="empty-table">Tidak ditemukan PO dengan supplier, cabang, mata uang, dan kurs yang sama serta status sudah diterima.</p>}
          {selectedOrderId && <>
            <div className="order-lines">
              <div className="order-lines-heading"><h4>Alokasi matching</h4><button className="secondary-button" type="button" onClick={addAllocation}>Tambah alokasi</button></div>
              {allocations.map(allocation => {
                const invoiceItem = invoiceItems.find(item => String(item.id) === allocation.purchase_invoice_item_id)
                const compatiblePoItems = orderItems.filter(item =>
                  String(item.product_id) === String(invoiceItem?.product_id) &&
                  String(item.unit_id) === String(invoiceItem?.unit_id) &&
                  (!allocation.purchase_order_id || String(item.purchase_order_id) === allocation.purchase_order_id),
                )
                const compatibleReceiptItems = receiptItems.filter(item =>
                  compatiblePoItems.some(poItem => String(poItem.id) === String(item.purchase_order_item_id)) &&
                  (!allocation.purchase_order_id || String(item.purchase_order_id ?? (item.purchase_order as Row | undefined)?.id ?? '') === allocation.purchase_order_id),
                )
                const selectedReceiptItem = compatibleReceiptItems.find(item => String(item.id) === allocation.goods_receipt_item_id)
                const selectedProduct = (selectedReceiptItem?.product ?? {}) as Row
                const requiresSerialSelection = selectedProduct.tracking_type === 'serial' && selectedProduct.valuation_method === 'fifo'
                const serialLinks = Array.isArray(selectedReceiptItem?.serial_links) ? selectedReceiptItem.serial_links as Row[] : []
                return <div className="order-line" key={allocation.key}>
                  <label>Baris Invoice<select required value={allocation.purchase_invoice_item_id} onChange={event => updateAllocation(allocation.key, { purchase_invoice_item_id: event.target.value, purchase_order_id: '', purchase_order_item_id: '', goods_receipt_item_id: '', serial_ids: [] })}><option value="">Pilih baris invoice</option>{invoiceItems.map(item => <option key={String(item.id)} value={String(item.id)}>{String((item.product as Row | undefined)?.code ?? item.product_id)} - {String((item.product as Row | undefined)?.name ?? '')} (Qty {String(item.qty)})</option>)}</select></label>
                  <label>Item PO<select required value={allocation.purchase_order_item_id} onChange={event => { const selected = compatiblePoItems.find(item => String(item.id) === event.target.value); updateAllocation(allocation.key, { purchase_order_id: String(selected?.purchase_order_id ?? ''), purchase_order_item_id: event.target.value, goods_receipt_item_id: '', serial_ids: [] }) }}><option value="">Pilih item PO</option>{compatiblePoItems.map(item => <option key={String(item.id)} value={String(item.id)}>{String(item.purchase_order_document_no)} / #{String(item.line_no ?? item.id)} - Qty {String(item.qty_ordered)} / diterima {String(item.qty_received)}</option>)}</select></label>
                  <label>Item Goods Receipt<select required value={allocation.goods_receipt_item_id} onChange={event => updateAllocation(allocation.key, { goods_receipt_item_id: event.target.value, serial_ids: [] })}><option value="">Pilih item GR posted</option>{compatibleReceiptItems.filter(item => !allocation.purchase_order_item_id || String(item.purchase_order_item_id) === allocation.purchase_order_item_id).map(item => <option key={String(item.id)} value={String(item.id)}>{String(item.receipt_document_no)} - Qty diterima {String(item.qty_received)}</option>)}</select></label>
                  <label>Qty dialokasikan<input required type="number" min="0.000001" step="0.000001" value={allocation.matched_qty} onChange={event => updateAllocation(allocation.key, { matched_qty: event.target.value, serial_ids: requiresSerialSelection ? allocation.serial_ids : [] })} /></label>
                  {requiresSerialSelection && <label>Serial yang ditagihkan
                    <select multiple size={Math.min(6, Math.max(2, serialLinks.length))} value={allocation.serial_ids} onChange={event => updateAllocation(allocation.key, { serial_ids: Array.from(event.currentTarget.selectedOptions, option => option.value) })}>
                      {serialLinks.map(link => {
                        const serial = (link.serial ?? {}) as Row
                        return <option key={String(link.id)} value={String(serial.id ?? '')} disabled={Boolean(link.match_allocation)}>{String(serial.serial_no ?? 'Serial #' + String(serial.id ?? link.id))}{link.match_allocation ? ' (sudah dialokasikan)' : ''}</option>
                      })}
                    </select>
                    <small>Pilih serial yang tercantum pada invoice. Jumlah pilihan harus sama dengan Qty dialokasikan.</small>
                  </label>}
                  <button className="secondary-button" type="button" onClick={() => removeAllocation(allocation.key)}>Hapus</button>
                </div>
              })}
              {allocations.length === 0 && <p className="empty-table">Tambahkan alokasi. Satu baris invoice dapat dialokasikan ke beberapa item penerimaan.</p>}
            </div>
            <div className="data-table-wrap">
              <h4>Rekap kuantitas alokasi</h4>
              <table className="data-table"><thead><tr><th>Produk</th><th>Qty Invoice</th><th>Qty Dialokasikan</th><th>Status</th></tr></thead><tbody>
                {invoiceItems.map(item => {
                  const total = allocatedQty(String(item.id))
                  const expected = Number(item.qty ?? 0)
                  const complete = Math.abs(total - expected) <= 0.0000005
                  return <tr key={String(item.id)}><td>{String((item.product as Row | undefined)?.name ?? item.product_id)}</td><td>{expected.toFixed(6)}</td><td>{total.toFixed(6)}</td><td>{complete ? 'Lengkap' : 'Belum lengkap'}</td></tr>
                })}
              </tbody></table>
            </div>
            <button className="primary-button" type="button" disabled={matchBusy || allocations.length === 0 || invoiceItems.some(item => Math.abs(allocatedQty(String(item.id)) - Number(item.qty ?? 0)) > 0.0000005)} onClick={() => void submitMatching()}>{matchBusy ? 'Memproses...' : 'Proses Three-Way Matching'}</button>
          </>}
        </>}
      </section>}
      {canManage && <form className="order-form" onSubmit={create}>
        <h3>Catat Purchase Invoice Draft</h3>
        <p>Masukkan header invoice supplier, lalu tambahkan seluruh baris barang/jasa yang tercantum pada invoice supplier. Matching dilakukan kemudian per baris.</p>
        <div className="form-grid">
          <label>Cabang<select required value={branchId} onChange={event => setBranchId(event.target.value)}><option value="">Pilih cabang</option>{branches.map(row => <option key={String(row.id)} value={String(row.id)}>{String(row.code)} - {String(row.name)}</option>)}</select></label>
          <label>Supplier<select required value={supplierId} onChange={event => setSupplierId(event.target.value)}><option value="">Pilih supplier</option>{suppliers.map(row => <option key={String(row.id)} value={String(row.id)}>{String(row.code)} - {String(row.name)}</option>)}</select></label>
          <label>No. Invoice Supplier<input required value={supplierInvoiceNo} onChange={event => setSupplierInvoiceNo(event.target.value)} /></label>
          <label>Tanggal Invoice<input type="date" required value={invoiceDate} onChange={event => setInvoiceDate(event.target.value)} /></label>
          <label>Jatuh Tempo<input type="date" value={dueDate} onChange={event => setDueDate(event.target.value)} /></label>
          <label>Mata Uang<select required value={currencyId} onChange={event => setCurrencyId(event.target.value)}><option value="">Pilih mata uang</option>{currencies.filter(row => row.is_active).map(row => <option key={String(row.id)} value={String(row.id)}>{String(row.code)} - {String(row.name)}</option>)}</select></label>
        </div>
        <div className="order-lines">
          <div className="order-lines-heading"><h4>Detail Item Invoice ({draftItems.length})</h4><button className="secondary-button" type="button" onClick={addDraftItem}><span aria-hidden="true">+</span> Tambah Item</button></div>
          {draftItems.map((item, index) => <div className="order-line" key={item.key}>
            <strong>Item {index + 1}</strong>
            <label>Produk<select required value={item.product_id} onChange={event => updateDraftItem(item.key, { product_id: event.target.value })}><option value="">Pilih produk</option>{products.filter(row => row.is_active && row.is_purchasable).map(row => <option key={String(row.id)} value={String(row.id)}>{String(row.code)} - {String(row.name)}</option>)}</select></label>
            <label>Satuan<select required value={item.unit_id} onChange={event => updateDraftItem(item.key, { unit_id: event.target.value })}><option value="">Pilih satuan</option>{units.filter(row => row.is_active).map(row => <option key={String(row.id)} value={String(row.id)}>{String(row.code)}</option>)}</select></label>
            <label>Qty Invoice<input required type="number" min="0.000001" step="0.000001" value={item.qty} onChange={event => updateDraftItem(item.key, { qty: event.target.value })} /></label>
            <label>Harga Satuan<input required type="number" min="0" step="0.0001" value={item.unit_price} onChange={event => updateDraftItem(item.key, { unit_price: event.target.value })} /></label>
            <button className="secondary-button" type="button" disabled={draftItems.length === 1} onClick={() => removeDraftItem(item.key)}>Hapus Item</button>
          </div>)}
        </div>
        <div className="form-actions"><button className="primary-button" disabled={busy || draftItems.some(item => !item.product_id || !item.unit_id || !(Number(item.qty) > 0) || !(Number(item.unit_price) >= 0))}>{busy ? 'Menyimpan...' : 'Simpan Draft Invoice'}</button></div>
      </form>}
    </>}
  </section>
}
