import { useCallback, useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { api } from '../../lib/api/client'

type Account = {
  id: number
  account_code: string
  account_name: string
  parent_id: number | null
  parent?: { id: number; account_code: string; account_name: string } | null
  account_type: string
  normal_balance: string
  is_control_account: boolean
  is_active: boolean
}
type ApiUser = { permissions: string[]; is_super_admin: boolean }

const emptyForm = {
  account_code: '',
  account_name: '',
  parent_id: '',
  account_type: '',
  normal_balance: '',
  is_control_account: false,
  is_active: true,
}

export function AccountingWorkspace({ user }: { user: ApiUser }) {
  const [rows, setRows] = useState<Account[]>([])
  const [form, setForm] = useState({ ...emptyForm })
  const [editing, setEditing] = useState<number | null>(null)
  const [page, setPage] = useState(1)
  const [searchInput, setSearchInput] = useState('')
  const [search, setSearch] = useState('')
  const [lastPage, setLastPage] = useState(1)
  const [total, setTotal] = useState(0)
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const canView = user.is_super_admin || user.permissions.includes('accounting.coa.view')
  const canManage = user.is_super_admin || user.permissions.includes('accounting.coa.manage')
  const canViewLedger = user.is_super_admin || user.permissions.includes('accounting.ledger.view')

  const load = useCallback(async () => {
    if (!canView) return
    setLoading(true)
    setError('')
    try {
      const params = new URLSearchParams({ page: String(page), per_page: '25' })
      if (search) params.set('search', search)
      const result = await api(`/api/v1/accounting/chart-of-accounts?${params.toString()}`)
      const data = result.data as Account[]
      setRows(Array.isArray(data) ? data : [])
      const pagination = result.meta?.pagination
      setLastPage(pagination?.last_page ?? 1)
      setTotal(pagination?.total ?? 0)
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Gagal memuat bagan akun.')
    } finally {
      setLoading(false)
    }
  }, [canView, page, search])

  useEffect(() => { void load() }, [load])

  function resetForm() {
    setForm({ ...emptyForm })
    setEditing(null)
  }

  function beginEdit(account: Account) {
    setEditing(account.id)
    setForm({
      account_code: account.account_code,
      account_name: account.account_name,
      parent_id: account.parent_id ? String(account.parent_id) : '',
      account_type: account.account_type,
      normal_balance: account.normal_balance,
      is_control_account: account.is_control_account,
      is_active: account.is_active,
    })
    setError('')
    setNotice('')
  }

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setSaving(true)
    setError('')
    setNotice('')
    try {
      const payload = {
        ...form,
        parent_id: form.parent_id ? Number(form.parent_id) : null,
      }
      await api(editing === null
        ? '/api/v1/accounting/chart-of-accounts'
        : `/api/v1/accounting/chart-of-accounts/${editing}`, {
        method: editing === null ? 'POST' : 'PATCH',
        body: JSON.stringify(payload),
      })
      resetForm()
      setNotice('Bagan akun berhasil disimpan.')
      await load()
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Gagal menyimpan bagan akun.')
    } finally {
      setSaving(false)
    }
  }

  if (!canView && !canViewLedger) return <section className="workspace-card"><h2>Akses tidak tersedia</h2><p>Akun ini tidak memiliki izin untuk melihat bagan akun atau buku besar.</p></section>

  return <>
  {canView && <section className="workspace-card">
    <div className="workspace-toolbar">
      <div><h2>Bagan akun (Chart of Accounts)</h2><p>Kelola struktur akun buku besar perusahaan. Nilai jenis akun dan saldo normal mengikuti kebijakan akuntansi yang ditetapkan perusahaan.</p></div>
      <button className="secondary-button" type="button" onClick={() => void load()} disabled={loading}>Muat ulang</button>
    </div>
    {error && <div className="form-error" role="alert">{error}</div>}
    {notice && <div className="form-notice" role="status">{notice}</div>}
    <form className="data-form compact-form ledger-filter" role="search" onSubmit={event => { event.preventDefault(); setPage(1); setSearch(searchInput.trim()) }}>
      <label className="search-field">Cari kode atau nama akun
        <input type="search" value={searchInput} onChange={event => setSearchInput(event.target.value)} placeholder="Masukkan kode atau nama akun" />
      </label>
      <div className="form-actions">
        <button className="primary-button" type="submit" disabled={loading}>Cari</button>
        <button className="secondary-button" type="button" disabled={loading} onClick={() => { setSearchInput(''); setSearch(''); setPage(1) }}>Reset</button>
      </div>
    </form>
    <div className="data-table-wrap">
      <table className="data-table">
        <thead><tr><th>Kode akun</th><th>Nama akun</th><th>Akun induk</th><th>Jenis akun</th><th>Saldo normal</th><th>Kontrol</th><th>Status</th>{canManage && <th>Aksi</th>}</tr></thead>
        <tbody>
          {rows.map(account => <tr key={account.id}>
            <td>{account.account_code}</td><td>{account.account_name}</td>
            <td>{account.parent ? `${account.parent.account_code} — ${account.parent.account_name}` : '—'}</td>
            <td>{account.account_type}</td><td>{account.normal_balance}</td>
            <td>{account.is_control_account ? 'Ya' : 'Tidak'}</td><td>{account.is_active ? 'Aktif' : 'Nonaktif'}</td>
            {canManage && <td><button className="table-action" type="button" onClick={() => beginEdit(account)}>Ubah</button></td>}
          </tr>)}
        </tbody>
      </table>
      {!loading && rows.length === 0 && <p className="empty-table">{search ? 'Tidak ada akun yang cocok dengan pencarian.' : 'Belum ada akun. Tambahkan akun pertama melalui formulir.'}</p>}
      {loading && <p className="empty-table" role="status">Memuat bagan akun...</p>}
    </div>
    <div className="pagination">
      <span>Halaman {page} dari {lastPage} · {total} akun</span>
      <div><button type="button" disabled={page <= 1 || loading} onClick={() => setPage(value => Math.max(1, value - 1))}>Sebelumnya</button><button type="button" disabled={page >= lastPage || loading} onClick={() => setPage(value => value + 1)}>Berikutnya</button></div>
    </div>
    {canManage && <form className="data-form" onSubmit={save}>
      <h3>{editing === null ? 'Tambah akun' : 'Ubah akun'}</h3>
      <label>Kode akun<input required maxLength={64} value={form.account_code} onChange={event => setForm(value => ({ ...value, account_code: event.target.value }))} /></label>
      <label>Nama akun<input required maxLength={180} value={form.account_name} onChange={event => setForm(value => ({ ...value, account_name: event.target.value }))} /></label>
      <label>Akun induk<select value={form.parent_id} onChange={event => setForm(value => ({ ...value, parent_id: event.target.value }))}><option value="">Tanpa akun induk</option>{rows.filter(account => account.id !== editing).map(account => <option key={account.id} value={account.id}>{account.account_code} — {account.account_name}</option>)}</select></label>
      <label>Jenis akun<input required maxLength={40} value={form.account_type} onChange={event => setForm(value => ({ ...value, account_type: event.target.value }))} placeholder="Mengikuti klasifikasi perusahaan" /></label>
      <label>Saldo normal<input required maxLength={20} value={form.normal_balance} onChange={event => setForm(value => ({ ...value, normal_balance: event.target.value }))} placeholder="Mengikuti kebijakan akuntansi" /></label>
      <label className="remember-option"><input type="checkbox" checked={form.is_control_account} onChange={event => setForm(value => ({ ...value, is_control_account: event.target.checked }))} /> Akun kontrol</label>
      <label className="remember-option"><input type="checkbox" checked={form.is_active} onChange={event => setForm(value => ({ ...value, is_active: event.target.checked }))} /> Aktif</label>
      <div className="form-actions"><button className="primary-button" disabled={saving}>{saving ? 'Menyimpan...' : editing === null ? 'Simpan akun' : 'Simpan perubahan'}</button>{editing !== null && <button className="secondary-button" type="button" onClick={resetForm}>Batal</button>}</div>
      <p className="field-hint">Jenis akun dan saldo normal belum dibatasi ke daftar baku karena dokumen spesifikasi belum menetapkan enumerasi nilainya.</p>
    </form>}
  </section>}
  {canViewLedger && <GeneralLedgerPanel accounts={rows} canSelectAccounts={canView} />}
  {user.is_super_admin || user.permissions.includes('accounting.trial-balance.view') ? <TrialBalancePanel /> : null}
  </>
}



type LedgerEntry = {
  id: number
  journal_entry_id: number
  line_no: number
  branch_id: number | null
  line_description: string | null
  base_debit: string
  base_credit: string
  journal_no: string
  journal_date: string
  journal_description: string
}
type LedgerResponse = {
  account: Account
  opening: { debit: string; credit: string }
  period_totals: { debit: string; credit: string }
  net_movement: string
  entries: LedgerEntry[]
}
function GeneralLedgerPanel({ accounts, canSelectAccounts }: { accounts: Account[]; canSelectAccounts: boolean }) {
  const [accountId, setAccountId] = useState('')
  const [dateFrom, setDateFrom] = useState('')
  const [dateTo, setDateTo] = useState('')
  const [branchId, setBranchId] = useState('')
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [total, setTotal] = useState(0)
  const [result, setResult] = useState<LedgerResponse | null>(null)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const [searched, setSearched] = useState(false)

  async function load(nextPage = 1) {
    if (!accountId) { setError('Pilih atau masukkan ID akun terlebih dahulu.'); return }
    if (Boolean(dateFrom) !== Boolean(dateTo)) { setError('Tanggal awal dan akhir harus diisi berpasangan.'); return }
    if (dateFrom && dateTo && dateTo < dateFrom) { setError('Tanggal akhir tidak boleh lebih awal dari tanggal awal.'); return }
    setLoading(true); setError('')
    const params = new URLSearchParams({ account_id: accountId, per_page: '25', page: String(nextPage) })
    if (dateFrom) { params.set('date_from', dateFrom); params.set('date_to', dateTo) }
    if (branchId) params.set('branch_id', branchId)
    try {
      const response = await api(`/api/v1/accounting/general-ledger?${params.toString()}`)
      const data = response.data as LedgerResponse
      setResult(data)
      setLastPage(response.meta?.pagination?.last_page ?? 1)
      setTotal(response.meta?.pagination?.total ?? 0)
      setPage(nextPage); setSearched(true)
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Gagal memuat buku besar.')
      setResult(null)
    } finally { setLoading(false) }
  }
  const amount = (value: string) => new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 4 }).format(Number(value || 0))
  return <section className="workspace-card ledger-panel">
    <div className="workspace-toolbar">
      <div><h2>Buku Besar (General Ledger)</h2><p>Telusuri mutasi akun dari jurnal yang sudah diposting. Saldo dan mutasi menggunakan nilai base debit/credit yang tersimpan.</p></div>
      <button className="secondary-button" type="button" onClick={() => void load(page)} disabled={loading || !searched}>Muat ulang</button>
    </div>
    {error && <div className="form-error" role="alert">{error}</div>}
    <form className="data-form compact-form ledger-filter" onSubmit={event => { event.preventDefault(); void load(1) }}>
      <label>Akun buku besar
        {canSelectAccounts && accounts.length > 0
          ? <select required value={accountId} onChange={event => setAccountId(event.target.value)}><option value="">Pilih akun</option>{accounts.map(account => <option key={account.id} value={account.id}>{account.account_code} — {account.account_name}</option>)}</select>
          : <input required type="number" min="1" step="1" value={accountId} onChange={event => setAccountId(event.target.value)} placeholder="ID akun" />}
      </label>
      <label>Tanggal awal<input type="date" value={dateFrom} onChange={event => setDateFrom(event.target.value)} /></label>
      <label>Tanggal akhir<input type="date" value={dateTo} onChange={event => setDateTo(event.target.value)} /></label>
      <label>ID cabang (opsional)<input type="number" min="1" step="1" value={branchId} onChange={event => setBranchId(event.target.value)} placeholder="Semua cabang yang diizinkan" /></label>
      <div className="form-actions"><button className="primary-button" type="submit" disabled={loading}>{loading ? 'Memuat...' : 'Tampilkan buku besar'}</button></div>
    </form>
    {result && <>
      <div className="ledger-account-heading"><strong>{result.account.account_code} — {result.account.account_name}</strong><span>{total} baris jurnal</span></div>
      <div className="ledger-summary-grid">
        <article><span>Saldo awal · Debit</span><strong>{amount(result.opening.debit)}</strong></article>
        <article><span>Saldo awal · Kredit</span><strong>{amount(result.opening.credit)}</strong></article>
        <article><span>Mutasi periode · Debit</span><strong>{amount(result.period_totals.debit)}</strong></article>
        <article><span>Mutasi periode · Kredit</span><strong>{amount(result.period_totals.credit)}</strong></article>
        <article><span>Mutasi bersih (Debit − Kredit)</span><strong>{amount(result.net_movement)}</strong></article>
      </div>
      <div className="data-table-wrap">
        <table className="data-table"><thead><tr><th>Tanggal</th><th>No. jurnal</th><th>Deskripsi</th><th>Cabang</th><th className="number-cell">Debit</th><th className="number-cell">Kredit</th></tr></thead>
          <tbody>{result.entries.map(entry => <tr key={entry.id}><td>{entry.journal_date}</td><td>{entry.journal_no}</td><td>{entry.line_description || entry.journal_description || '—'}</td><td>{entry.branch_id ?? 'Global'}</td><td className="number-cell">{amount(entry.base_debit)}</td><td className="number-cell">{amount(entry.base_credit)}</td></tr>)}</tbody>
        </table>
        {result.entries.length === 0 && <p className="empty-table">Tidak ada jurnal posted pada rentang tanggal tersebut.</p>}
      </div>
      <div className="pagination"><span>Halaman {page} dari {lastPage} · {total} baris</span><div><button type="button" disabled={page <= 1 || loading} onClick={() => void load(page - 1)}>Sebelumnya</button><button type="button" disabled={page >= lastPage || loading} onClick={() => void load(page + 1)}>Berikutnya</button></div></div>
    </>}
    {!result && !loading && !searched && <p className="empty-table">Pilih akun dan rentang tanggal untuk menampilkan mutasi buku besar.</p>}
  </section>
}


type TrialBalanceRow = {
  account_id: number
  account_code: string
  account_name: string
  account_type: string
  normal_balance: string
  debit: string
  credit: string
  net_debit: string
}
type TrialBalanceResult = {
  as_of: string
  branch_id: number | null
  accounts: TrialBalanceRow[]
  totals: { debit: string; credit: string; difference: string }
}
function TrialBalancePanel() {
  const [asOf, setAsOf] = useState('')
  const [branchId, setBranchId] = useState('')
  const [includeInactive, setIncludeInactive] = useState(false)
  const [result, setResult] = useState<TrialBalanceResult | null>(null)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  async function load(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!asOf) { setError('Tanggal posisi wajib diisi.'); return }
    setLoading(true); setError('')
    const params = new URLSearchParams({ as_of: asOf })
    if (branchId) params.set('branch_id', branchId)
    if (includeInactive) params.set('include_inactive', '1')
    try {
      const response = await api(`/api/v1/accounting/trial-balance?${params.toString()}`)
      setResult(response.data as TrialBalanceResult)
    } catch (cause) {
      setResult(null)
      setError(cause instanceof Error ? cause.message : 'Gagal memuat neraca saldo.')
    } finally { setLoading(false) }
  }
  const amount = (value: string) => new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 4 }).format(Number(value || 0))
  return <section className="workspace-card ledger-panel">
    <div className="workspace-toolbar">
      <div><h2>Neraca Saldo (Trial Balance)</h2><p>Akumulasi debit dan kredit akun dari jurnal berstatus posted sampai tanggal posisi.</p></div>
    </div>
    {error && <div className="form-error" role="alert">{error}</div>}
    <form className="data-form compact-form ledger-filter" onSubmit={load}>
      <label>Tanggal posisi<input required type="date" value={asOf} onChange={event => setAsOf(event.target.value)} /></label>
      <label>ID cabang (opsional)<input type="number" min="1" step="1" value={branchId} onChange={event => setBranchId(event.target.value)} placeholder="Semua cabang yang diizinkan" /></label>
      <label className="remember-option"><input type="checkbox" checked={includeInactive} onChange={event => setIncludeInactive(event.target.checked)} /> Sertakan akun nonaktif</label>
      <div className="form-actions"><button className="primary-button" type="submit" disabled={loading}>{loading ? 'Memuat...' : 'Tampilkan neraca saldo'}</button></div>
    </form>
    {result && <>
      <div className="ledger-account-heading"><strong>Neraca saldo per {result.as_of}</strong><span>{result.accounts.length} akun</span></div>
      <div className="ledger-summary-grid ledger-summary-three">
        <article><span>Total Debit</span><strong>{amount(result.totals.debit)}</strong></article>
        <article><span>Total Kredit</span><strong>{amount(result.totals.credit)}</strong></article>
        <article><span>Selisih Debit − Kredit</span><strong>{amount(result.totals.difference)}</strong></article>
      </div>
      <div className="data-table-wrap">
        <table className="data-table"><thead><tr><th>Kode akun</th><th>Nama akun</th><th>Jenis</th><th>Saldo normal</th><th className="number-cell">Debit</th><th className="number-cell">Kredit</th><th className="number-cell">Net Debit</th></tr></thead>
          <tbody>{result.accounts.map(row => <tr key={row.account_id}><td>{row.account_code}</td><td>{row.account_name}</td><td>{row.account_type}</td><td>{row.normal_balance}</td><td className="number-cell">{amount(row.debit)}</td><td className="number-cell">{amount(row.credit)}</td><td className="number-cell">{amount(row.net_debit)}</td></tr>)}</tbody>
        </table>
        {result.accounts.length === 0 && <p className="empty-table">Tidak ada akun untuk kriteria ini.</p>}
      </div>
    </>}
    {!result && <p className="empty-table">Tentukan tanggal posisi untuk menyusun neraca saldo.</p>}
  </section>
}
