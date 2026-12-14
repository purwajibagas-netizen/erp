import { useCallback, useEffect, useMemo, useState } from 'react'
import { api } from '../../../lib/api/client'

type Row = Record<string, unknown> & { id?: number }
type Offer = Row & { supplier_quotation_item_id?: number; supplier?: Row; quotation?: Row }
type ComparisonLine = Row & { rfq_item?: Row; offers?: Offer[] }
type GeneratedPurchaseOrderLink = Row & { purchase_order?: Row }

const money = (value: unknown) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 2 }).format(Number(value ?? 0))
const dateLabel = (value: unknown) => value ? new Date(String(value)).toLocaleDateString('id-ID') : '-'

export function QuotationComparisonWorkspace({ user }: { user: { permissions: string[]; is_super_admin: boolean } }) {
  const canView = user.is_super_admin || user.permissions.includes('purchasing.comparisons.view')
  const canManage = user.is_super_admin || user.permissions.includes('purchasing.comparisons.manage')
  const [rows, setRows] = useState<Row[]>([])
  const [rfqs, setRfqs] = useState<Row[]>([])
  const [selectedId, setSelectedId] = useState('')
  const [rfqId, setRfqId] = useState('')
  const [notes, setNotes] = useState('')
  const [awards, setAwards] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  const load = useCallback(async () => {
    if (!canView) return
    setLoading(true); setError('')
    try {
      const [comparisonResult, rfqResult] = await Promise.all([
        api('/api/v1/purchasing/quotation-comparisons'),
        api('/api/v1/purchasing/rfqs'),
      ])
      const comparisons = Array.isArray(comparisonResult.data) ? comparisonResult.data as Row[] : []
      setRows(comparisons)
      setRfqs((Array.isArray(rfqResult.data) ? rfqResult.data as Row[] : []).filter(row => ['issued', 'closed'].includes(String(row.status))))
      if (selectedId && !comparisons.some(row => String(row.id) === selectedId)) setSelectedId('')
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal memuat Quotation Comparison.') }
    finally { setLoading(false) }
  }, [canView, selectedId])

  useEffect(() => { void load() }, [load])

  const selected = rows.find(row => String(row.id) === selectedId)
  const lines = (Array.isArray(selected?.lines) ? selected.lines : []) as ComparisonLine[]
  const generatedPurchaseOrders = (Array.isArray(selected?.purchase_order_links) ? selected.purchase_order_links : []) as GeneratedPurchaseOrderLink[]
  const completeAwards = useMemo(() => lines.length > 0 && lines.every(line => awards[String(line.rfq_item_id)]), [lines, awards])

  function chooseComparison(row: Row) {
    setSelectedId(String(row.id))
    const detailLines = (Array.isArray(row.lines) ? row.lines : []) as ComparisonLine[]
    const initial: Record<string, string> = {}
    detailLines.forEach(line => {
      if (line.awarded_quotation_item_id) initial[String(line.rfq_item_id)] = String(line.awarded_quotation_item_id)
    })
    setAwards(initial)
  }

  async function create(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault(); setBusy(true); setError(''); setNotice('')
    try {
      const result = await api('/api/v1/purchasing/quotation-comparisons', {
        method: 'POST',
        headers: { 'Idempotency-Key': crypto.randomUUID() },
        body: JSON.stringify({ rfq_id: Number(rfqId), notes: notes || null }),
      })
      const comparison = result.data && typeof result.data === 'object' ? (result.data as Row).comparison as Row | undefined : undefined
      setNotice('Quotation Comparison berhasil dibuat berdasarkan seluruh Supplier Quotation yang sudah disubmit.')
      setRfqId(''); setNotes('')
      await load()
      if (comparison?.id) setSelectedId(String(comparison.id))
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal membuat Quotation Comparison.') }
    finally { setBusy(false) }
  }

  async function createPurchaseOrders() {
    if (!selected || selected.status !== 'awarded' || generatedPurchaseOrders.length > 0) return
    setBusy(true); setError(''); setNotice('')
    try {
      await api('/api/v1/purchasing/quotation-comparisons/' + selected.id + '/create-purchase-orders', {
        method: 'POST',
        headers: { 'Idempotency-Key': crypto.randomUUID() },
      })
      setNotice('Purchase Order draft berhasil dibuat per supplier. Dokumen tetap menunggu proses approval.')
      await load()
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal membuat Purchase Order dari hasil pemilihan.') }
    finally { setBusy(false) }
  }

  async function award() {
    if (!selected || !completeAwards) return
    setBusy(true); setError(''); setNotice('')
    try {
      await api('/api/v1/purchasing/quotation-comparisons/' + selected.id + '/award', {
        method: 'POST',
        headers: { 'Idempotency-Key': crypto.randomUUID() },
        body: JSON.stringify({ awards: lines.map(line => ({
          rfq_item_id: Number(line.rfq_item_id),
          supplier_quotation_item_id: Number(awards[String(line.rfq_item_id)]),
        })) }),
      })
      setNotice('Hasil pemilihan supplier berhasil ditetapkan. Purchase Order belum dibuat otomatis.')
      await load()
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal menetapkan hasil perbandingan.') }
    finally { setBusy(false) }
  }

  return <section className="workspace-card">
    <div className="workspace-toolbar"><div><h2>Quotation Comparison</h2><p>Bandingkan penawaran per item dalam Base Currency IDR, dengan kurs dan nilai mata uang asli sebagai snapshot.</p></div><button className="secondary-button" type="button" onClick={() => void load()}>Muat ulang</button></div>
    {error && <div className="form-error" role="alert">{error}</div>}
    {notice && <div className="form-notice" role="status">{notice}</div>}
    {!canView ? <p className="empty-table">Akun tidak memiliki izin melihat Quotation Comparison.</p> : <>
      <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Nomor Comparison</th><th>RFQ</th><th>Status</th><th>Dibuat</th><th>Aksi</th></tr></thead><tbody>
        {rows.map((row, index) => <tr key={String(row.id ?? index)}><td>{String(row.document_no ?? '-')}</td><td>{String((row.rfq as Row | undefined)?.document_no ?? '-')}</td><td>{String(row.status ?? '-')}</td><td>{dateLabel(row.created_at)}</td><td><button className="table-action" type="button" onClick={() => chooseComparison(row)}>Lihat perbandingan</button></td></tr>)}
      </tbody></table>{!loading && rows.length === 0 && <p className="empty-table">Belum ada Quotation Comparison.</p>}</div>
      {canManage && <form className="order-form" onSubmit={create}>
        <h3>Buat Quotation Comparison</h3>
        <label>RFQ diterbitkan<select required value={rfqId} onChange={event => setRfqId(event.target.value)}><option value="">Pilih RFQ</option>{rfqs.filter(rfq => !rows.some(row => Number((row.rfq as Row | undefined)?.id) === Number(rfq.id))).map(row => <option key={String(row.id)} value={String(row.id)}>{String(row.document_no)} - {String(row.status)}</option>)}</select></label>
        <label>Catatan evaluasi<textarea value={notes} onChange={event => setNotes(event.target.value)} rows={3} /></label>
        <div className="form-actions"><button className="primary-button" disabled={busy || !rfqId}>{busy ? 'Memproses...' : 'Buat Perbandingan'}</button></div>
      </form>}
      {selected && <div className="order-form">
        <div className="workspace-toolbar"><div><h3>{String(selected.document_no ?? 'Quotation Comparison')}</h3><p>RFQ: {String((selected.rfq as Row | undefined)?.document_no ?? '-')} · Status: {String(selected.status ?? '-')}</p></div></div>
        {lines.map((line, index) => {
          const rfqItem = line.rfq_item as Row | undefined
          const product = rfqItem?.product as Row | undefined
          const offers = (Array.isArray(line.offers) ? line.offers : []) as Offer[]
          const ranked = [...offers].sort((a, b) => Number(a.base_unit_price ?? 0) - Number(b.base_unit_price ?? 0))
          return <fieldset className="order-lines" key={String(line.id ?? index)}>
            <legend>{String(product?.code ?? '')} - {String(product?.name ?? 'Item RFQ')} · Qty {String(rfqItem?.qty ?? '-')} {String((rfqItem?.unit as Row | undefined)?.code ?? '')}</legend>
            {ranked.length === 0 ? <p className="empty-table">Belum ada penawaran untuk item ini.</p> : <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Pilih</th><th>Supplier</th><th>Harga Asli / Unit</th><th>Harga IDR / Unit</th><th>Total IDR</th><th>Kurs ke IDR</th><th>Lead Time</th><th>Berlaku Sampai</th></tr></thead><tbody>
              {ranked.map((offer, offerIndex) => <tr key={String(offer.id ?? offerIndex)}>
                <td><input aria-label={'Pilih penawaran ' + String((offer.supplier as Row | undefined)?.name ?? '')} type="radio" name={'award-' + String(line.rfq_item_id)} value={String(offer.supplier_quotation_item_id)} checked={awards[String(line.rfq_item_id)] === String(offer.supplier_quotation_item_id)} disabled={!canManage || selected.status !== 'draft'} onChange={event => setAwards(current => ({ ...current, [String(line.rfq_item_id)]: event.target.value }))} /></td>
                <td>{String((offer.supplier as Row | undefined)?.code ?? '')} - {String((offer.supplier as Row | undefined)?.name ?? '-')}</td>
                <td>{String(offer.currency_code)} {String(offer.unit_price)}</td>
                <td>{money(offer.base_unit_price)}</td><td>{money(offer.base_line_total)}</td><td>{String(offer.exchange_rate)}</td><td>{offer.lead_time_days == null ? '-' : String(offer.lead_time_days) + ' hari'}</td><td>{dateLabel(offer.valid_until)}</td>
              </tr>)}
            </tbody></table></div>}
          </fieldset>
        })}
        {selected.status === 'draft' && canManage && <div className="form-actions"><button className="primary-button" type="button" disabled={busy || !completeAwards} onClick={() => void award()}>{busy ? 'Menyimpan...' : 'Tetapkan Hasil Pemilihan'}</button></div>}
        {selected.status === 'awarded' && <>
          <p className="form-notice">Hasil perbandingan telah ditetapkan dan tidak dapat diubah.</p>
          {generatedPurchaseOrders.length > 0
            ? <div className="form-notice">Purchase Order draft telah dibuat: {generatedPurchaseOrders.map(link => String((link.purchase_order as Row | undefined)?.document_no ?? '-')).join(', ')}</div>
            : canManage && <div className="form-actions"><button className="primary-button" type="button" disabled={busy} onClick={() => void createPurchaseOrders()}>{busy ? 'Membuat PO...' : 'Buat Purchase Order Draft'}</button></div>}
        </>}
      </div>}
    </>}
    {loading && <p className="loading-note">Memuat data...</p>}
  </section>
}
