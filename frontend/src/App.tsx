import { useEffect, useMemo, useState } from 'react'
import type { FormEvent } from 'react'
import './App.css'
import { api, API_BASE_URL } from './lib/api/client'
import { NotificationCenter } from './features/notifications'
import { ApprovalWorkspace } from './features/approval'
import { OrganizationWorkspace } from './features/organization'
import { MasterDataWorkspace } from './features/master-data'
import { CommercialMasterDataWorkspace } from './features/commercial-master-data'
import { IdentityWorkspace } from './features/identity'
import { SalesWorkspace } from './features/sales'
import { PurchasingWorkspace } from './features/purchasing'
import { InventoryWorkspace } from './features/inventory/InventoryWorkspace'
import { AccountingWorkspace } from './features/accounting'
import { FinanceWorkspace } from './features/finance/FinanceWorkspace'

type ApiUser = {
  id: number; name: string; email: string; roles: string[]; permissions: string[]
  branch_ids: number[]; warehouse_ids: number[]; is_super_admin: boolean
}
const CURRENT_YEAR = new Date().getFullYear()

const nav = [
  { label: 'Ringkasan', icon: '▦', section: 'Umum' },
  { label: 'Organisasi', icon: '⌂', section: 'Pengaturan' },
  { label: 'Pengguna & Akses', icon: '♙', section: 'Pengaturan' },
  { label: 'Master Data', icon: '▤', section: 'Data' },
  { label: 'Persediaan', icon: '▥', section: 'Operasional' },
  { label: 'Pembelian', icon: '⇩', section: 'Operasional' },
  { label: 'Penjualan', icon: '⇧', section: 'Operasional' },
  { label: 'Approval', icon: '✓', section: 'Operasional' },
  { label: 'Keuangan', icon: '◎', section: 'Operasional' },
  { label: 'Finance', icon: '◉', section: 'Operasional' },
]
async function currentUser(): Promise<ApiUser | null> {
  try { const result = await api('/api/v1/auth/me'); return (result.data as { user: ApiUser }).user }
  catch (error) { if (error instanceof Error && error.message.includes('HTTP 401')) return null; throw error }
}
function Login({ onLogin }: { onLogin: (user: ApiUser) => void }) {
  const [email, setEmail] = useState(''); const [password, setPassword] = useState('')
  const [remember, setRemember] = useState(false); const [error, setError] = useState(''); const [busy, setBusy] = useState(false)
  async function submit(event: FormEvent) {
    event.preventDefault(); setBusy(true); setError('')
    try {
      const csrf = await fetch(API_BASE_URL + '/sanctum/csrf-cookie', { credentials: 'include', headers: { Accept: 'application/json' } })
      if (!csrf.ok) throw new Error('Gagal menyiapkan keamanan sesi.')
      const result = await api('/api/v1/auth/login', { method: 'POST', body: JSON.stringify({ email, password, remember }) })
      onLogin((result.data as { user: ApiUser }).user)
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal masuk.') }
    finally { setBusy(false) }
  }
  return <main className="login-page"><section className="login-card"><Brand /><div className="login-intro"><div className="eyebrow">WORKSPACE INTERNAL</div><h1>Masuk ke ERP</h1><p>Gunakan akun yang telah dibuat oleh administrator perusahaan.</p></div><form className="login-form" onSubmit={submit}><label>Email</label><input type="email" autoComplete="username" required value={email} onChange={e=>setEmail(e.target.value)}/><label>Kata sandi</label><input type="password" autoComplete="current-password" required value={password} onChange={e=>setPassword(e.target.value)}/><label className="remember-option"><input type="checkbox" checked={remember} onChange={e=>setRemember(e.target.checked)}/> Ingat sesi saya</label>{error&&<div className="login-error" role="alert">{error}</div>}<button className="login-submit" disabled={busy}>{busy?'Memverifikasi...':'Masuk'}</button></form><p className="login-footnote">Akses hanya diberikan kepada pengguna terdaftar.</p></section></main>
}
function Brand() { return <a className="brand" href="/" aria-label="ERP Single Company"><span className="brand-mark">E</span><span className="brand-copy"><strong>ERP Single</strong><small>COMPANY PLATFORM</small></span></a> }

function App() {
  const [page,setPage]=useState('Ringkasan');const [user,setUser]=useState<ApiUser|null>(null)
  const [checking,setChecking]=useState(true);const [sessionError,setSessionError]=useState('')
  const [loggingOut,setLoggingOut]=useState(false)
  useEffect(()=>{let active=true;currentUser().then(value=>{if(active)setUser(value)}).catch(e=>{if(active)setSessionError(e instanceof Error?e.message:'API tidak tersedia')}).finally(()=>{if(active)setChecking(false)});return()=>{active=false}},[])
  async function logout(){setLoggingOut(true);try{await api('/api/v1/auth/logout',{method:'POST'})}finally{setUser(null);setPage('Ringkasan');setLoggingOut(false)}}
  const sections=useMemo(()=>[...new Set(nav.map(item=>item.section))],[])
  if(checking)return <main className="auth-loading"><span className="loading-mark">E</span><p>Memeriksa sesi ERP...</p></main>
  if(!user)return sessionError?<main className="auth-loading"><h1>Koneksi API belum tersedia</h1><p>{sessionError}</p><button className="back-button" onClick={()=>location.reload()}>Coba lagi</button></main>:<Login onLogin={setUser}/>
  const isOrg=page==='Organisasi'||page==='Master Data'
  return <div className="app-shell"><aside className="sidebar"><Brand/><div className="workspace-label">WORKSPACE</div><nav aria-label="Navigasi utama">{sections.map(section=><div className="nav-section" key={section}><div className="nav-heading">{section}</div>{nav.filter(item=>item.section===section).map(item=><button className={page===item.label?'nav-item active':'nav-item'} key={item.label} onClick={()=>setPage(item.label)} type="button"><span className="nav-icon">{item.icon}</span>{item.label}</button>)}</div>)}</nav><div className="sidebar-footer"><span className="status-dot"/>Sesi terautentikasi<span className="version">v1</span></div></aside>
    <main className="main-panel"><header className="topbar"><div className="breadcrumb"><span>Workspace</span><span className="crumb-separator">/</span><strong>{page}</strong></div><div className="user-context"><NotificationCenter canView={user.is_super_admin||user.permissions.includes('notifications.view')}/><div className="user-details"><strong>{user.name}</strong><span>{user.email}</span></div><button className="logout-button" onClick={()=>void logout()} disabled={loggingOut}>{loggingOut?'Keluar...':'Keluar'}</button></div></header>
    <div className="page-content"><div className="page-heading"><div><div className="eyebrow">ERP SINGLE COMPANY</div><h1>{page}</h1><p>{page==='Ringkasan'?'Pusat kendali operasional perusahaan.':'Konfigurasi organisasi dan master data perusahaan.'}</p></div><span className="environment-badge">Lingkungan pengembangan</span></div>
      {page==='Master Data'?<><MasterDataWorkspace user={user}/><CommercialMasterDataWorkspace user={user}/></>:page==='Penjualan'?<SalesWorkspace user={user}/>:page==='Persediaan'?<InventoryWorkspace user={user}/>:page==='Pembelian'?<PurchasingWorkspace user={user}/>:page==='Approval'?<ApprovalWorkspace user={user}/>:isOrg?<OrganizationWorkspace key={page} page={page} user={user}/>:page==='Pengguna & Akses'?<IdentityWorkspace user={user}/>:page==='Keuangan'?<AccountingWorkspace user={user}/>:page==='Finance'?<FinanceWorkspace user={user}/>:page==='Ringkasan'?<><section className="welcome-panel"><div className="welcome-copy"><span className="welcome-kicker">SELAMAT DATANG</span><h2>Fondasi ERP sedang disiapkan.</h2><p>Konfigurasi organisasi dan master data kini dapat dikelola melalui menu terkait. Modul transaksi akan diaktifkan mengikuti dependensi bisnis.</p></div><div className="welcome-art" aria-hidden="true"><div className="art-square square-one"/><div className="art-square square-two"/><div className="art-square square-three"/><div className="art-core">E</div></div></section><div className="section-title"><div><h2>Area kerja</h2><p>Pilih modul untuk melanjutkan konfigurasi.</p></div></div><section className="module-grid">{nav.slice(1).map(item=><button className="module-card" key={item.label} onClick={()=>setPage(item.label)}><span className="module-icon">{item.icon}</span><span className="module-name">{item.label}</span><span className="module-status">{['Organisasi','Master Data','Keuangan'].includes(item.label)?'Konfigurasi tersedia':'Belum diimplementasikan'}</span><span className="module-arrow">↗</span></button>)}</section></>:<section className="empty-module"><span className="empty-icon">◫</span><h2>{page} belum tersedia</h2><p>Modul ini belum memiliki proses bisnis atau data produksi. Implementasi mengikuti urutan dependensi pada Development Registry.</p><button className="back-button" onClick={()=>setPage('Ringkasan')}>Kembali ke ringkasan</button></section>}
      <footer className="page-footer"><span>ERP Single Company</span><span>Platform internal · {CURRENT_YEAR}</span></footer>
    </div></main></div>
}
export default App
