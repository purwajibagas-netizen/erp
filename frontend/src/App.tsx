import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import './App.css'

type ApiUser = {
  id: number
  name: string
  email: string
  roles: string[]
  permissions: string[]
  branch_ids: number[]
  warehouse_ids: number[]
  is_super_admin: boolean
}

const API_BASE_URL = import.meta.env.VITE_API_BASE_URL ?? ''
const navigation = [
  { label: 'Ringkasan', icon: '▦', section: 'Umum' },
  { label: 'Organisasi', icon: '⌂', section: 'Pengaturan' },
  { label: 'Pengguna & Akses', icon: '♙', section: 'Pengaturan' },
  { label: 'Master Data', icon: '▤', section: 'Data' },
  { label: 'Persediaan', icon: '▥', section: 'Operasional' },
  { label: 'Pembelian', icon: '⇩', section: 'Operasional' },
  { label: 'Penjualan', icon: '⇧', section: 'Operasional' },
  { label: 'Keuangan', icon: '◎', section: 'Operasional' },
]

function readXsrfToken(): string {
  const cookie = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))
  return cookie ? decodeURIComponent(cookie.substring('XSRF-TOKEN='.length)) : ''
}

async function fetchCurrentUser(): Promise<ApiUser | null> {
  const response = await fetch(API_BASE_URL + '/api/v1/auth/me', {
    credentials: 'include',
    headers: { Accept: 'application/json' },
  })
  if (response.status === 401) return null
  if (!response.ok) throw new Error('Tidak dapat memeriksa sesi pengguna.')
  const result = await response.json() as { data: { user: ApiUser } }
  return result.data.user
}

function LoginPage({ onLogin }: { onLogin: (user: ApiUser) => void }) {
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [remember, setRemember] = useState(false)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(false)

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError('')
    setLoading(true)
    try {
      const csrf = await fetch(API_BASE_URL + '/sanctum/csrf-cookie', {
        credentials: 'include',
        headers: { Accept: 'application/json' },
      })
      if (!csrf.ok) throw new Error('Gagal menyiapkan keamanan sesi. Periksa konfigurasi API.')

      const response = await fetch(API_BASE_URL + '/api/v1/auth/login', {
        method: 'POST',
        credentials: 'include',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-XSRF-TOKEN': readXsrfToken(),
        },
        body: JSON.stringify({ email, password, remember }),
      })
      const result = await response.json() as {
        data?: { user?: ApiUser }
        message?: string
        errors?: { email?: string[]; password?: string[] }
      }
      if (!response.ok || !result.data?.user) {
        throw new Error(result.errors?.email?.[0] ?? result.errors?.password?.[0] ?? result.message ?? 'Email atau kata sandi tidak valid.')
      }
      onLogin(result.data.user)
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Terjadi kesalahan saat masuk.')
    } finally {
      setLoading(false)
    }
  }

  return (
    <main className="login-page">
      <section className="login-card">
        <a className="brand login-brand" href="/" aria-label="ERP Single Company">
          <span className="brand-mark">E</span>
          <span className="brand-copy"><strong>ERP Single</strong><small>COMPANY PLATFORM</small></span>
        </a>
        <div className="login-intro">
          <div className="eyebrow">WORKSPACE INTERNAL</div>
          <h1>Masuk ke ERP</h1>
          <p>Gunakan akun yang telah dibuat oleh administrator perusahaan.</p>
        </div>
        <form className="login-form" onSubmit={handleSubmit}>
          <label htmlFor="email">Email</label>
          <input id="email" type="email" autoComplete="username" required value={email} onChange={(event) => setEmail(event.target.value)} />
          <label htmlFor="password">Kata sandi</label>
          <input id="password" type="password" autoComplete="current-password" required value={password} onChange={(event) => setPassword(event.target.value)} />
          <label className="remember-option">
            <input type="checkbox" checked={remember} onChange={(event) => setRemember(event.target.checked)} />
            <span>Ingat sesi saya</span>
          </label>
          {error && <div className="login-error" role="alert">{error}</div>}
          <button className="login-submit" type="submit" disabled={loading}>{loading ? 'Memverifikasi...' : 'Masuk'}</button>
        </form>
        <p className="login-footnote">Akses hanya diberikan kepada pengguna terdaftar. Pendaftaran mandiri tidak tersedia.</p>
      </section>
    </main>
  )
}

function App() {
  const [activePage, setActivePage] = useState('Ringkasan')
  const [user, setUser] = useState<ApiUser | null>(null)
  const [checkingSession, setCheckingSession] = useState(true)
  const [sessionError, setSessionError] = useState('')
  const [loggingOut, setLoggingOut] = useState(false)
  const sections = [...new Set(navigation.map((item) => item.section))]

  useEffect(() => {
    let mounted = true
    fetchCurrentUser()
      .then((currentUser) => { if (mounted) setUser(currentUser) })
      .catch((cause: unknown) => {
        if (mounted) setSessionError(cause instanceof Error ? cause.message : 'Tidak dapat menghubungi API.')
      })
      .finally(() => { if (mounted) setCheckingSession(false) })
    return () => { mounted = false }
  }, [])

  async function handleLogout() {
    setLoggingOut(true)
    try {
      await fetch(API_BASE_URL + '/api/v1/auth/logout', {
        method: 'POST',
        credentials: 'include',
        headers: { Accept: 'application/json', 'X-XSRF-TOKEN': readXsrfToken() },
      })
    } finally {
      setUser(null)
      setActivePage('Ringkasan')
      setLoggingOut(false)
    }
  }

  if (checkingSession) {
    return <main className="auth-loading"><span className="loading-mark">E</span><p>Memeriksa sesi ERP...</p></main>
  }
  if (!user) {
    if (sessionError) {
      return (
        <main className="auth-loading">
          <span className="loading-mark">!</span>
          <h1>Koneksi API belum tersedia</h1>
          <p>{sessionError}</p>
          <button className="back-button" onClick={() => window.location.reload()} type="button">Coba lagi</button>
        </main>
      )
    }
    return <LoginPage onLogin={setUser} />
  }

  return (
    <div className="app-shell">
      <aside className="sidebar">
        <a className="brand" href="/" aria-label="ERP Single Company beranda">
          <span className="brand-mark">E</span>
          <span className="brand-copy"><strong>ERP Single</strong><small>COMPANY PLATFORM</small></span>
        </a>
        <div className="workspace-label">WORKSPACE</div>
        <nav aria-label="Navigasi utama">
          {sections.map((section) => (
            <div className="nav-section" key={section}>
              <div className="nav-heading">{section}</div>
              {navigation.filter((item) => item.section === section).map((item) => (
                <button className={activePage === item.label ? 'nav-item active' : 'nav-item'} key={item.label} onClick={() => setActivePage(item.label)} type="button">
                  <span className="nav-icon" aria-hidden="true">{item.icon}</span>{item.label}
                </button>
              ))}
            </div>
          ))}
        </nav>
        <div className="sidebar-footer"><span className="status-dot" />Sesi terautentikasi<span className="version">v1</span></div>
      </aside>
      <main className="main-panel">
        <header className="topbar">
          <div className="breadcrumb"><span>Workspace</span><span className="crumb-separator">/</span><strong>{activePage}</strong></div>
          <div className="user-context">
            <div className="user-details"><strong>{user.name}</strong><span>{user.email}</span></div>
            <button className="logout-button" onClick={handleLogout} disabled={loggingOut} type="button">{loggingOut ? 'Keluar...' : 'Keluar'}</button>
          </div>
        </header>
        <div className="page-content">
          <div className="page-heading">
            <div>
              <div className="eyebrow">ERP SINGLE COMPANY</div>
              <h1>{activePage === 'Ringkasan' ? 'Ringkasan' : activePage}</h1>
              <p>{activePage === 'Ringkasan' ? 'Pusat kendali operasional perusahaan.' : 'Modul ini disiapkan dalam kerangka aplikasi dan belum diaktifkan.'}</p>
            </div>
            <span className="environment-badge">Lingkungan pengembangan</span>
          </div>
          {activePage === 'Ringkasan' ? (
            <>
              <section className="welcome-panel">
                <div className="welcome-copy">
                  <span className="welcome-kicker">SELAMAT DATANG</span>
                  <h2>Fondasi ERP sedang disiapkan.</h2>
                  <p>Struktur aplikasi telah tersedia. Data operasional akan muncul setelah modul, hak akses, dan konfigurasi organisasi diterapkan.</p>
                </div>
                <div className="welcome-art" aria-hidden="true"><div className="art-square square-one" /><div className="art-square square-two" /><div className="art-square square-three" /><div className="art-core">E</div></div>
              </section>
              <div className="section-title">
                <div><h2>Area kerja</h2><p>Modul yang direncanakan dalam platform ERP.</p></div>
                <span className="section-caption">STATUS IMPLEMENTASI</span>
              </div>
              <section className="module-grid" aria-label="Daftar modul ERP">
                {navigation.slice(1).map((item) => (
                  <button className="module-card" key={item.label} onClick={() => setActivePage(item.label)} type="button">
                    <span className="module-icon">{item.icon}</span><span className="module-name">{item.label}</span><span className="module-status">Belum diimplementasikan</span><span className="module-arrow" aria-hidden="true">↗</span>
                  </button>
                ))}
              </section>
              <section className="notice-panel">
                <span className="notice-icon" aria-hidden="true">i</span>
                <div><strong>Data belum tersedia</strong><p>Dashboard ini tidak menampilkan angka simulasi. Ringkasan KPI, transaksi, dan saldo akan terhubung ke API setelah modul terkait selesai dibangun.</p></div>
              </section>
            </>
          ) : (
            <section className="empty-module">
              <span className="empty-icon">◫</span><h2>{activePage} belum tersedia</h2>
              <p>Modul ini belum memiliki proses bisnis atau data produksi. Implementasi akan mengikuti urutan dependensi pada Development Registry.</p>
              <button className="back-button" onClick={() => setActivePage('Ringkasan')} type="button">Kembali ke ringkasan</button>
            </section>
          )}
          <footer className="page-footer"><span>ERP Single Company</span><span>Platform internal · {new Date().getFullYear()}</span></footer>
        </div>
      </main>
    </div>
  )
}

export default App
