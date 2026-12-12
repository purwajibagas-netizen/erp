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
  const [lastPage, setLastPage] = useState(1)
  const [total, setTotal] = useState(0)
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const canView = user.is_super_admin || user.permissions.includes('accounting.coa.view')
  const canManage = user.is_super_admin || user.permissions.includes('accounting.coa.manage')

  const load = useCallback(async () => {
    if (!canView) return
    setLoading(true)
    setError('')
    try {
      const result = await api(`/api/v1/accounting/chart-of-accounts?page=${page}`)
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
  }, [canView, page])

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

  if (!canView) return <section className="workspace-card"><h2>Akses tidak tersedia</h2><p>Akun ini tidak memiliki izin untuk melihat bagan akun.</p></section>

  return <section className="workspace-card">
    <div className="workspace-toolbar">
      <div><h2>Bagan akun (Chart of Accounts)</h2><p>Kelola struktur akun buku besar perusahaan. Nilai jenis akun dan saldo normal mengikuti kebijakan akuntansi yang ditetapkan perusahaan.</p></div>
      <button className="secondary-button" type="button" onClick={() => void load()} disabled={loading}>Muat ulang</button>
    </div>
    {error && <div className="form-error" role="alert">{error}</div>}
    {notice && <div className="form-notice" role="status">{notice}</div>}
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
      {!loading && rows.length === 0 && <p className="empty-table">Belum ada akun. Tambahkan akun pertama melalui formulir.</p>}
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
  </section>
}
