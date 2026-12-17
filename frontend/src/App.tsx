import { lazy, Suspense, useEffect, useMemo, useState } from 'react'
import type { FormEvent, ReactNode } from 'react'
import './App.css'
import { api, API_BASE_URL } from './lib/api/client'
const NotificationCenter = lazy(() => import('./features/notifications').then(module => ({ default: module.NotificationCenter })))
const ApprovalWorkspace = lazy(() => import('./features/approval').then(module => ({ default: module.ApprovalWorkspace })))
const OrganizationWorkspace = lazy(() => import('./features/organization').then(module => ({ default: module.OrganizationWorkspace })))
const MasterDataWorkspace = lazy(() => import('./features/master-data').then(module => ({ default: module.MasterDataWorkspace })))
const CommercialMasterDataWorkspace = lazy(() => import('./features/commercial-master-data').then(module => ({ default: module.CommercialMasterDataWorkspace })))
const IdentityWorkspace = lazy(() => import('./features/identity').then(module => ({ default: module.IdentityWorkspace })))
const SalesWorkspace = lazy(() => import('./features/sales').then(module => ({ default: module.SalesWorkspace })))
const PurchasingWorkspace = lazy(() => import('./features/purchasing').then(module => ({ default: module.PurchasingWorkspace })))
const PurchaseRequestWorkspace = lazy(() => import('./features/purchasing/components/PurchaseRequestWorkspace').then(module => ({ default: module.PurchaseRequestWorkspace })))
const RfqWorkspace = lazy(() => import('./features/purchasing/components/RfqWorkspace').then(module => ({ default: module.RfqWorkspace })))
const SupplierQuotationWorkspace = lazy(() => import('./features/purchasing/components/SupplierQuotationWorkspace').then(module => ({ default: module.SupplierQuotationWorkspace })))
const QuotationComparisonWorkspace = lazy(() => import('./features/purchasing/components/QuotationComparisonWorkspace').then(module => ({ default: module.QuotationComparisonWorkspace })))
const PurchaseInvoiceWorkspace = lazy(() => import('./features/purchasing/components/PurchaseInvoiceWorkspace').then(module => ({ default: module.PurchaseInvoiceWorkspace })))
const PurchaseReturnWorkspace = lazy(() => import('./features/purchasing/components/PurchaseReturnWorkspace').then(module => ({ default: module.PurchaseReturnWorkspace })))
const SupplierCreditNoteWorkspace = lazy(() => import('./features/purchasing/components/SupplierCreditNoteWorkspace').then(module => ({ default: module.SupplierCreditNoteWorkspace })))
const SupplierCreditSettlementWorkspace = lazy(() => import('./features/purchasing/components/SupplierCreditSettlementWorkspace').then(module => ({ default: module.SupplierCreditSettlementWorkspace })))
const InventoryWorkspace = lazy(() => import('./features/inventory/InventoryWorkspace').then(module => ({ default: module.InventoryWorkspace })))
const ChartOfAccountsPage = lazy(() => import('./features/accounting').then(module => ({ default: module.ChartOfAccountsPage })))
const JournalEntryPage = lazy(() => import('./features/accounting').then(module => ({ default: module.JournalEntryPage })))
const AccountPostingMappingPage = lazy(() => import('./features/accounting').then(module => ({ default: module.AccountPostingMappingPage })))
const ApSubledgerPage = lazy(() => import('./features/accounting').then(module => ({ default: module.ApSubledgerPage })))
const BankReconciliationPage = lazy(() => import('./features/accounting/components/BankReconciliationPage'))
import { erpMenu, type MenuItem } from './menu/menu'
import { MenuPage } from './pages/MenuPage'
import StockValuationPage from './modules/inventory/pages/Stock-ValuationPage'

type ApiUser = {
  id: number; name: string; email: string; roles: string[]; permissions: string[]
  branch_ids: number[]; warehouse_ids: number[]; is_super_admin: boolean
}
const CURRENT_YEAR = new Date().getFullYear()

async function currentUser(): Promise<ApiUser | null> {
  try { const result = await api('/api/v1/auth/me'); return (result.data as { user: ApiUser }).user }
  catch (error) { if (error instanceof Error && error.message.includes('HTTP 401')) return null; throw error }
}

function findMenu(path: string, items: MenuItem[], parents: string[] = []): { item: MenuItem; parents: string[] } | null {
  for (const item of items) {
    if (item.path === path) return { item, parents }
    if (item.children) {
      const found = findMenu(path, item.children, [...parents, item.label])
      if (found) return found
    }
  }
  return null
}

function containsPath(item: MenuItem, path: string): boolean {
  return item.path === path || Boolean(item.children?.some(child => containsPath(child, path)))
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
  const [path, setPath] = useState(() => window.location.pathname === '/' ? '/dashboard' : window.location.pathname)
  const [expanded, setExpanded] = useState<string[]>([])
  const [user,setUser]=useState<ApiUser|null>(null)
  const [checking,setChecking]=useState(true);const [sessionError,setSessionError]=useState('')
  const [loggingOut,setLoggingOut]=useState(false)

  useEffect(()=>{let active=true;currentUser().then(value=>{if(active)setUser(value)}).catch(e=>{if(active)setSessionError(e instanceof Error?e.message:'API tidak tersedia')}).finally(()=>{if(active)setChecking(false)});return()=>{active=false}},[])
  useEffect(() => {
    const onPopState = () => setPath(window.location.pathname)
    window.addEventListener('popstate', onPopState)
    return () => window.removeEventListener('popstate', onPopState)
  }, [])

  const current = useMemo(() => findMenu(path, erpMenu), [path])
  const activeItem = current?.item ?? { label: 'Dashboard', path: '/dashboard' }
  const parentLabel = current?.parents.at(-1) ?? 'Beranda'
  function navigate(nextPath: string) {
    if (window.location.pathname !== nextPath) window.history.pushState({}, '', nextPath)
    setPath(nextPath)
    const match = findMenu(nextPath, erpMenu)
    if (match) setExpanded(previous => [...new Set([...previous, ...match.parents])])
  }
  function toggleGroup(label: string) {
    setExpanded(previous => previous.includes(label) ? previous.filter(value => value !== label) : [...previous, label])
  }
  async function logout(){setLoggingOut(true);try{await api('/api/v1/auth/logout',{method:'POST'})}finally{setUser(null);navigate('/dashboard');setLoggingOut(false)}}

  if(checking)return <main className="auth-loading"><span className="loading-mark">E</span><p>Memeriksa sesi ERP...</p></main>
  if(!user)return sessionError?<main className="auth-loading"><h1>Koneksi API belum tersedia</h1><p>{sessionError}</p><button className="back-button" onClick={()=>location.reload()}>Coba lagi</button></main>:<Login onLogin={setUser}/>

  const renderMenu = (items: MenuItem[], depth = 0): ReactNode => items.map(item => {
    const hasChildren = Boolean(item.children?.length)
    const open = expanded.includes(item.label) || Boolean(item.children?.some(child => child.path === path))
    const active = item.path === path || Boolean(item.children?.some(child => containsPath(child, path)))
    return <div className={`menu-node depth-${depth}`} key={item.path}>
      <button type="button" className={`nav-item ${active ? 'active' : ''} ${hasChildren ? 'nav-parent' : ''}`} aria-expanded={hasChildren ? open : undefined}
        onClick={() => hasChildren ? toggleGroup(item.label) : navigate(item.path)}>
        <span className="nav-icon">{hasChildren ? (open ? '▾' : '▸') : '•'}</span><span className="nav-label">{item.label}</span>
        {hasChildren && <span className="nav-chevron">{open ? '−' : '+'}</span>}
      </button>
      {hasChildren && open && <div className="nav-children">{renderMenu(item.children!, depth + 1)}</div>}
    </div>
  })

  const renderPage = (): ReactNode => {
    if (path === '/dashboard' || path === '/') {
      const quickLinks = [
        { label: 'Daftar Produk', path: '/master-data/products/list', permissions: ['master-data.products.view'] },
        { label: 'Daftar Pelanggan', path: '/master-data/customers/list', permissions: ['master-data.customers.view'] },
        { label: 'Daftar Supplier', path: '/master-data/suppliers/list', permissions: ['master-data.suppliers.view'] },
        { label: 'Sales Order', path: '/sales/orders', permissions: ['sales.orders.view'] },
        { label: 'Delivery Order', path: '/sales/delivery-orders', permissions: ['sales.delivery-orders.view'] },
        { label: 'Purchase Order', path: '/purchasing/orders', permissions: ['purchasing.orders.view'] },
        { label: 'Goods Receipt', path: '/purchasing/goods-receipts', permissions: ['purchasing.receipts.view'] },
        { label: 'Stock Overview', path: '/inventory/stock-overview', permissions: ['inventory.stock.view'] },
        { label: 'Stock Transfer', path: '/inventory/stock-transfer', permissions: ['inventory.transfers.view'] },
        { label: 'Approval Workflow', path: '/settings/approval-workflow', permissions: ['workflow.definitions.view'] },
        { label: 'Pengguna', path: '/settings/users', permissions: ['identity.users.view'] },
      ].filter(item => user.is_super_admin || item.permissions.some(permission => user.permissions.includes(permission)))
      return <><section className="welcome-panel"><div className="welcome-copy"><span className="welcome-kicker">SELAMAT DATANG</span><h2>Workspace ERP Single Company</h2><p>Pilih modul dan halaman dari navigasi untuk menjalankan pekerjaan operasional perusahaan.</p></div><div className="welcome-art" aria-hidden="true"><div className="art-square square-one"/><div className="art-square square-two"/><div className="art-square square-three"/><div className="art-core">E</div></div></section><div className="section-title"><div><h2>Akses cepat</h2><p>Menampilkan modul aktif yang sesuai dengan hak akses akun Anda.</p></div></div>{quickLinks.length ? <section className="module-grid">{quickLinks.map(item=><button className="module-card" key={item.path} onClick={()=>navigate(item.path)}><span className="module-icon">▤</span><span className="module-name">{item.label}</span><span className="module-status">Buka workspace</span><span className="module-arrow">↗</span></button>)}</section> : <p className="empty-table">Belum ada modul aktif yang tersedia untuk hak akses akun ini.</p>}</>;
    }
    if (path === '/master-data/products/create') return <MenuPage item={activeItem} parent={parentLabel} implemented><MasterDataWorkspace key={path} user={user} showTabs={false} initialTab='products' productCreatePage onProductSaved={()=>navigate('/master-data/products/list')} onProductCancelled={()=>navigate('/master-data/products/list')}/></MenuPage>;
    if (path === '/master-data/categories' || path === '/master-data/brands' || path === '/master-data/measurement-units' || path === '/master-data/products/list' || path === '/master-data/products/categories' || path === '/master-data/products/brands' || path === '/master-data/products/variants' || path === '/master-data/products/units' || path === '/master-data/products/unit-conversions' || path === '/master-data/products/batch-configuration') return <MenuPage item={activeItem} parent={parentLabel} implemented><MasterDataWorkspace key={path} user={user} showTabs={false} onCreateProduct={()=>navigate('/master-data/products/create')} initialTab={({'/master-data/products/list':'products','/master-data/products/categories':'categories','/master-data/products/brands':'brands','/master-data/products/variants':'variants','/master-data/products/units':'units','/master-data/products/unit-conversions':'conversions','/master-data/products/batch-configuration':'batch','/master-data/categories':'categories','/master-data/brands':'brands','/master-data/measurement-units':'units'} as Record<string,'products'|'categories'|'brands'|'units'|'conversions'|'variants'|'barcodes'|'batch'>)[path] ?? 'products'}/></MenuPage>
    if (path === '/sales/price-lists' || path === '/master-data/customers/list' || path === '/master-data/customers/groups' || path === '/master-data/customers/price-lists' || path === '/master-data/suppliers/list' || path === '/master-data/suppliers/groups' || path === '/master-data/suppliers/products') return <MenuPage item={activeItem} parent={parentLabel} implemented><CommercialMasterDataWorkspace key={path} user={user} showTabs={false} initialTab={({'/master-data/customers/list':'customers','/master-data/customers/groups':'customerGroups','/master-data/customers/price-lists':'priceLists','/master-data/suppliers/list':'suppliers','/master-data/suppliers/groups':'supplierGroups','/master-data/suppliers/products':'supplierProducts','/sales/price-lists':'priceLists'} as Record<string,'customerGroups'|'customers'|'supplierGroups'|'suppliers'|'supplierProducts'|'priceLists'>)[path] ?? 'customers'}/></MenuPage>
    if (path === '/sales/orders' || path === '/sales/delivery-orders') return <MenuPage item={activeItem} parent={parentLabel} implemented><SalesWorkspace user={user}/></MenuPage>
    if (path === '/purchasing/requests') return <MenuPage item={activeItem} parent={parentLabel} implemented><PurchaseRequestWorkspace user={user}/></MenuPage>
    if (path === '/purchasing/rfqs') return <MenuPage item={activeItem} parent={parentLabel} implemented><RfqWorkspace user={user}/></MenuPage>
      if (path === '/purchasing/supplier-quotations') return <MenuPage item={activeItem} parent={parentLabel} implemented><SupplierQuotationWorkspace user={user}/></MenuPage>
    if (path === '/purchasing/quotation-comparison') return <MenuPage item={activeItem} parent={parentLabel} implemented><QuotationComparisonWorkspace user={user}/></MenuPage>
    if (path === '/purchasing/invoices') return <MenuPage item={activeItem} parent={parentLabel} implemented><PurchaseInvoiceWorkspace user={user}/></MenuPage>
    if (path === '/purchasing/returns') return <MenuPage item={activeItem} parent={parentLabel} implemented><PurchaseReturnWorkspace user={user}/></MenuPage>
    if (path === '/purchasing/credit-notes') return <MenuPage item={activeItem} parent={parentLabel} implemented><SupplierCreditNoteWorkspace user={user}/></MenuPage>
    if (path === '/purchasing/orders' || path === '/purchasing/goods-receipts') return <MenuPage item={activeItem} parent={parentLabel} implemented><PurchasingWorkspace user={user}/></MenuPage>
    if (path === '/inventory/stock-valuation') return <MenuPage item={activeItem} parent={parentLabel} implemented><StockValuationPage user={user}/></MenuPage>
    if (path.startsWith('/inventory/') || path === '/warehouse/locations') return <MenuPage item={activeItem} parent={parentLabel} implemented><InventoryWorkspace key={path} user={user} activeRoute={path}/></MenuPage>
    if (path === '/settings/company-profile' || path === '/settings/branches' || path === '/settings/currencies' || path === '/warehouse/list') return <MenuPage item={activeItem} parent={parentLabel} implemented><OrganizationWorkspace key={path} page={path === '/settings/company-profile' ? 'Organisasi' : 'Pengaturan'} initialTab={({'/settings/company-profile':'profile','/settings/branches':'branches','/settings/currencies':'currencies','/warehouse/list':'warehouses'} as Record<string,string>)[path] ?? 'branches'} showTabs={false} user={user}/></MenuPage>
    if (path === '/settings/users' || path === '/settings/roles' || path === '/settings/permissions') return <MenuPage item={activeItem} parent={parentLabel} implemented><IdentityWorkspace key={path} user={user} showTabs={false} initialTab={path === '/settings/roles' || path === '/settings/permissions' ? 'roles' : 'users'}/></MenuPage>
    if (path === '/settings/approval-workflow') return <MenuPage item={activeItem} parent={parentLabel} implemented><ApprovalWorkspace user={user} initialTab='definitions' showTabs={false}/></MenuPage>
    if (path === '/accounting/chart-of-accounts') return <MenuPage item={activeItem} parent={parentLabel} implemented><ChartOfAccountsPage key={path} user={user}/></MenuPage>
    if (path === '/accounting/journal-entries') return <MenuPage item={activeItem} parent={parentLabel} implemented><JournalEntryPage key={path} user={user}/></MenuPage>;
    if (path === '/accounting/ap') return <MenuPage item={activeItem} parent={parentLabel} implemented><ApSubledgerPage key={path} user={user}/></MenuPage>;
    if (path === '/purchasing/supplier-payments') return <MenuPage item={activeItem} parent={parentLabel} implemented><ApSubledgerPage key={path} user={user} initialTab='payments'/></MenuPage>;
    if (path === '/purchasing/payment-allocations') return <MenuPage item={activeItem} parent={parentLabel} implemented><ApSubledgerPage key={path} user={user} initialTab='open'/></MenuPage>;
    if (path === '/purchasing/supplier-outstanding') return <MenuPage item={activeItem} parent={parentLabel} implemented><ApSubledgerPage key={path} user={user} initialTab='open'/><SupplierCreditSettlementWorkspace user={user}/></MenuPage>;
    if (path === '/accounting/bank-reconciliation') return <MenuPage item={activeItem} parent={parentLabel} implemented><BankReconciliationPage key={path} user={user}/></MenuPage>;
    if (path === '/accounting/account-posting-mappings') return <MenuPage item={activeItem} parent={parentLabel} implemented><AccountPostingMappingPage key={path} user={user}/></MenuPage>;
    return <MenuPage item={activeItem} parent={parentLabel}/>
  }

  return <div className="app-shell"><aside className="sidebar"><Brand/><div className="workspace-label">WORKSPACE</div><nav className="erp-navigation" aria-label="Navigasi utama">{renderMenu(erpMenu)}</nav><div className="sidebar-footer"><span className="status-dot"/>Sesi terautentikasi<span className="version">v1</span></div></aside>
    <main className="main-panel"><header className="topbar"><div className="breadcrumb"><button type="button" className="breadcrumb-home" onClick={()=>navigate('/dashboard')}>Workspace</button><span className="crumb-separator">/</span><span>{parentLabel}</span><span className="crumb-separator">/</span><strong>{activeItem.label}</strong></div><div className="user-context"><Suspense fallback={<span role="status">Memuat notifikasi...</span>}><NotificationCenter canView={user.is_super_admin||user.permissions.includes('notifications.view')}/></Suspense><div className="user-details"><strong>{user.name}</strong><span>{user.email}</span></div><button className="logout-button" onClick={()=>void logout()} disabled={loggingOut}>{loggingOut?'Keluar...':'Keluar'}</button></div></header>
    <div className="page-content">{path === '/dashboard' && <div className="page-heading"><div><div className="eyebrow">BERANDA</div><h1>Dashboard</h1><p>Ringkasan dan akses cepat workspace ERP Single Company.</p></div><span className="environment-badge">Lingkungan pengembangan</span></div>}
      <Suspense fallback={<div className="auth-loading" role="status">Memuat modul...</div>}>{renderPage()}</Suspense>
      <footer className="page-footer"><span>ERP Single Company</span><span>Platform internal · {CURRENT_YEAR}</span></footer>
    </div></main></div>
}
export default App
