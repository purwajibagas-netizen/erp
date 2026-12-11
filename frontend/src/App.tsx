import { useCallback, useEffect, useMemo, useState } from 'react'
import type { FormEvent } from 'react'
import './App.css'

type ApiUser = {
  id: number; name: string; email: string; roles: string[]; permissions: string[]
  branch_ids: number[]; warehouse_ids: number[]; is_super_admin: boolean
}
type Row = Record<string, unknown> & { id?: number }
type Profile = Row & { legal_name?: string; base_currency_id?: number | null }
type ApiResult = { data?: unknown; message?: string; errors?: Record<string, string[]>; meta?: { pagination?: { current_page: number; last_page: number; total: number } } }

const API = import.meta.env.VITE_API_BASE_URL ?? ''
const nav = [
  { label: 'Ringkasan', icon: '▦', section: 'Umum' },
  { label: 'Organisasi', icon: '⌂', section: 'Pengaturan' },
  { label: 'Pengguna & Akses', icon: '♙', section: 'Pengaturan' },
  { label: 'Master Data', icon: '▤', section: 'Data' },
  { label: 'Persediaan', icon: '▥', section: 'Operasional' },
  { label: 'Pembelian', icon: '⇩', section: 'Operasional' },
  { label: 'Penjualan', icon: '⇧', section: 'Operasional' },
  { label: 'Keuangan', icon: '◎', section: 'Operasional' },
]
function xsrf() {
  const value = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))
  return value ? decodeURIComponent(value.slice(11)) : ''
}
async function api(path: string, init: RequestInit = {}): Promise<ApiResult> {
  const method = (init.method ?? 'GET').toUpperCase()
  const response = await fetch(API + path, {
    ...init, credentials: 'include',
    headers: { Accept: 'application/json', ...(method !== 'GET' ? { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf() } : {}), ...init.headers },
  })
  const body = await response.json().catch(() => ({})) as ApiResult
  if (!response.ok) {
    const validation = body.errors ? Object.values(body.errors).flat()[0] : undefined
    throw new Error(validation ?? body.message ?? `Permintaan gagal (HTTP ${response.status}).`)
  }
  return body
}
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
      const csrf = await fetch(API + '/sanctum/csrf-cookie', { credentials: 'include', headers: { Accept: 'application/json' } })
      if (!csrf.ok) throw new Error('Gagal menyiapkan keamanan sesi.')
      const result = await api('/api/v1/auth/login', { method: 'POST', body: JSON.stringify({ email, password, remember }) })
      onLogin((result.data as { user: ApiUser }).user)
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Gagal masuk.') }
    finally { setBusy(false) }
  }
  return <main className="login-page"><section className="login-card"><Brand /><div className="login-intro"><div className="eyebrow">WORKSPACE INTERNAL</div><h1>Masuk ke ERP</h1><p>Gunakan akun yang telah dibuat oleh administrator perusahaan.</p></div><form className="login-form" onSubmit={submit}><label>Email</label><input type="email" autoComplete="username" required value={email} onChange={e=>setEmail(e.target.value)}/><label>Kata sandi</label><input type="password" autoComplete="current-password" required value={password} onChange={e=>setPassword(e.target.value)}/><label className="remember-option"><input type="checkbox" checked={remember} onChange={e=>setRemember(e.target.checked)}/> Ingat sesi saya</label>{error&&<div className="login-error" role="alert">{error}</div>}<button className="login-submit" disabled={busy}>{busy?'Memverifikasi...':'Masuk'}</button></form><p className="login-footnote">Akses hanya diberikan kepada pengguna terdaftar.</p></section></main>
}
function Brand() { return <a className="brand" href="/" aria-label="ERP Single Company"><span className="brand-mark">E</span><span className="brand-copy"><strong>ERP Single</strong><small>COMPANY PLATFORM</small></span></a> }

type Field = { key: string; label: string; type?: string; required?: boolean; options?: { value: string; label: string }[]; placeholder?: string }
type ModuleConfig = { title: string; endpoint: string; permission: string; manage: string; fields: Field[]; columns: string[]; labels: Record<string,string>; extract?: (data: unknown) => Row[]; createKey?: string }
const modules: Record<string, ModuleConfig> = {
  branches: { title:'Cabang', endpoint:'/api/v1/organization/branches', permission:'organization.branches.view', manage:'organization.branches.manage', fields:[{key:'code',label:'Kode cabang',required:true},{key:'name',label:'Nama cabang',required:true},{key:'address',label:'Alamat'},{key:'phone',label:'Telepon'},{key:'email',label:'Email',type:'email'}], columns:['code','name','address','is_active'], labels:{code:'Kode',name:'Nama cabang',address:'Alamat',is_active:'Status'} },
  warehouses: { title:'Gudang', endpoint:'/api/v1/organization/warehouses', permission:'organization.warehouses.view', manage:'organization.warehouses.manage', fields:[{key:'branch_id',label:'ID cabang',type:'number',required:true},{key:'code',label:'Kode gudang',required:true},{key:'name',label:'Nama gudang',required:true},{key:'address',label:'Alamat'}], columns:['code','name','branch','is_active'], labels:{code:'Kode',name:'Gudang',branch:'Cabang',is_active:'Status'} },
  currencies: { title:'Mata uang', endpoint:'/api/v1/organization/currencies', permission:'organization.currencies.view', manage:'organization.currencies.manage', fields:[{key:'code',label:'Kode ISO (3 huruf)',required:true},{key:'name',label:'Nama mata uang',required:true},{key:'symbol',label:'Simbol'},{key:'decimal_places',label:'Jumlah desimal',type:'number'}], columns:['code','name','symbol','decimal_places','is_active'], labels:{code:'Kode',name:'Nama',symbol:'Simbol',decimal_places:'Desimal',is_active:'Status'} },
  rates: { title:'Kurs mata uang', endpoint:'/api/v1/organization/exchange-rates', permission:'organization.exchange-rates.view', manage:'organization.exchange-rates.manage', fields:[{key:'from_currency_id',label:'ID mata uang asal',type:'number',required:true},{key:'to_currency_id',label:'ID mata uang tujuan',type:'number',required:true},{key:'effective_date',label:'Tanggal berlaku',type:'date',required:true},{key:'rate',label:'Nilai kurs',type:'number',required:true},{key:'source',label:'Sumber'}], columns:['from_currency','to_currency','effective_date','rate','source'], labels:{from_currency:'Dari',to_currency:'Ke',effective_date:'Tanggal',rate:'Kurs',source:'Sumber'} },
  years: { title:'Tahun & periode buku', endpoint:'/api/v1/organization/financial-years', permission:'organization.financial-periods.view', manage:'organization.financial-periods.manage', fields:[{key:'name',label:'Nama tahun buku',required:true},{key:'start_date',label:'Tanggal mulai',type:'date',required:true},{key:'end_date',label:'Tanggal selesai',type:'date',required:true}], columns:['name','start_date','end_date','periods_count'], labels:{name:'Tahun buku',start_date:'Mulai',end_date:'Selesai',periods_count:'Jumlah periode'} },
}
function OrganizationWorkspace({ page, user }: { page: string; user: ApiUser }) {
  const [tab,setTab] = useState(page==='Organisasi'?'profile':'branches')
  const [profile,setProfile] = useState<Profile>({})
  const [rows,setRows] = useState<Row[]>([])
  const [currencies,setCurrencies] = useState<Row[]>([])
  const [selectedYear,setSelectedYear] = useState<number|null>(null)
  const [periods,setPeriods] = useState<Row[]>([])
  const [form,setForm] = useState<Record<string,string>>({})
  const [busy,setBusy] = useState(false); const [loading,setLoading] = useState(false)
  const [error,setError] = useState(''); const [notice,setNotice] = useState('')
  const allowed = (permission:string) => user.is_super_admin || user.permissions.includes(permission)
  const config = modules[tab]
  const canManage = config ? allowed(config.manage) : allowed('organization.profile.manage')
  const load = useCallback(async () => {
    setLoading(true); setError(''); setNotice('')
    try {
      if (tab === 'profile') {
        const result = await api('/api/v1/organization/profile')
        setProfile(((result.data as {profile:Profile}).profile) ?? {})
        if (allowed('organization.currencies.view')) {
          const currencyResult = await api('/api/v1/organization/currencies')
          setCurrencies(Array.isArray(currencyResult.data) ? currencyResult.data as Row[] : [])
        }
      } else if (tab === 'periods') {
        const result = await api('/api/v1/organization/financial-years')
        setRows(Array.isArray(result.data) ? result.data as Row[] : [])
      } else if (config) {
        const result = await api(config.endpoint)
        setRows(Array.isArray(result.data) ? result.data as Row[] : [])
        if (tab === 'currencies') setCurrencies(Array.isArray(result.data) ? result.data as Row[] : [])
      }
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Gagal memuat data.')
    } finally {
      setLoading(false)
    }
  }, [tab, config, user])
  useEffect(() => { void load() }, [load])
  useEffect(() => {
    if (tab !== 'periods' || !selectedYear) { setPeriods([]); return }
    let active = true
    api(`/api/v1/organization/financial-years/${selectedYear}/periods`)
      .then(result => { if (active) setPeriods((result.data as {periods:Row[]}).periods ?? []) })
      .catch(cause => { if (active) setError(cause instanceof Error ? cause.message : 'Gagal memuat periode.') })
    return () => { active = false }
  }, [tab, selectedYear])
  async function save(event:FormEvent) {
    event.preventDefault(); setBusy(true);setError('');setNotice('')
    try {
      if(tab==='profile') {
        const payload={...profile,base_currency_id:profile.base_currency_id?Number(profile.base_currency_id):null}
        const result=await api('/api/v1/organization/profile',{method:'PUT',body:JSON.stringify(payload)})
        setProfile((result.data as {profile:Profile}).profile)
      } else if(config) {
        const payload={...form}
        for(const key of ['branch_id','from_currency_id','to_currency_id','decimal_places']) if(payload[key]) payload[key]=String(Number(payload[key]))
        await api(config.endpoint,{method:'POST',body:JSON.stringify(payload)})
        setForm({})
      } else if(tab==='periods' && selectedYear) {
        await api(`/api/v1/organization/financial-years/${selectedYear}/periods`,{method:'POST',body:JSON.stringify(form)})
        setForm({})
      }
      setNotice('Perubahan berhasil disimpan.'); await load()
    } catch(cause) { setError(cause instanceof Error?cause.message:'Gagal menyimpan data.') }
    finally {setBusy(false)}
  }
  const tabs=[['profile','Profil perusahaan'],['branches','Cabang'],['warehouses','Gudang'],['currencies','Mata uang'],['rates','Kurs'],['years','Tahun buku'],['periods','Periode buku']] as const
  const profileFields:Field[]=[{key:'legal_name',label:'Nama legal',required:true},{key:'trade_name',label:'Nama dagang'},{key:'tax_number',label:'NPWP'},{key:'address',label:'Alamat'},{key:'phone',label:'Telepon'},{key:'email',label:'Email',type:'email'},{key:'timezone',label:'Zona waktu',required:true},{key:'fiscal_year_start_month',label:'Bulan awal tahun buku',type:'number'}]
  const displayValue=(row:Row,key:string) => {
    const value=row[key]
    if(key==='is_active') return value===true?'Aktif':value===false?'Nonaktif':'—'
    if(value && typeof value==='object') return String((value as Row).name ?? (value as Row).code ?? '—')
    return value===null||value===undefined||value===''?'—':String(value)
  }
  return (
    <section className="workspace-card">
      <div className="workspace-tabs" role="tablist">
        {tabs.map(([key,label]) => (
          <button key={key} className={tab===key?'workspace-tab selected':'workspace-tab'}
            onClick={()=>{setTab(key);setForm({});setError('')}} type="button">{label}</button>
        ))}
      </div>
      <div className="workspace-toolbar">
        <div><h2>{tab==='profile'?'Profil perusahaan':config?.title ?? 'Periode buku'}</h2>
          <p>Data ditampilkan dari API sesuai hak akses akun.</p></div>
        <button className="secondary-button" onClick={()=>void load()} type="button">Muat ulang</button>
      </div>
      {error && <div className="form-error" role="alert">{error}</div>}
      {notice && <div className="form-notice" role="status">{notice}</div>}
      {tab === 'profile' && (
        <form className="data-form" onSubmit={save}>
          {profileFields.map(field => (
            <label key={field.key}>{field.label}
              <input type={field.type??'text'} required={field.required}
                value={String(profile[field.key]??'')}
                onChange={e=>setProfile(old=>({...old,[field.key]:e.target.value}))}
                disabled={!canManage}/>
            </label>
          ))}
          <label>Mata uang dasar
            <select value={String(profile.base_currency_id??'')}
              onChange={e=>setProfile(old=>({...old,base_currency_id:e.target.value?Number(e.target.value):null}))}
              disabled={!canManage}>
              <option value="">Belum ditentukan</option>
              {currencies.map(currency => <option key={String(currency.id)} value={String(currency.id)}>{String(currency.code)} — {String(currency.name)}</option>)}
            </select>
          </label>
          {canManage && <button className="primary-button" disabled={busy}>{busy?'Menyimpan...':'Simpan profil'}</button>}
          <p className="field-hint">Mata uang dasar belum ditentukan dalam keputusan DEC-002; kolom ini boleh tetap kosong.</p>
        </form>
      )}
      {tab === 'periods' && (
        <>
          <label className="year-select">Pilih tahun buku
            <select value={selectedYear??''} onChange={e=>setSelectedYear(e.target.value?Number(e.target.value):null)}>
              <option value="">Pilih tahun buku</option>
              {rows.map(year => <option key={String(year.id)} value={String(year.id)}>{String(year.name)}</option>)}
            </select>
          </label>
          {selectedYear && (
            <>
              <div className="data-table-wrap">
                <table className="data-table"><thead><tr>{['Kode periode','Mulai','Selesai','Status'].map(x=><th key={x}>{x}</th>)}</tr></thead>
                  <tbody>{periods.map(period=><tr key={String(period.id)}>
                    <td>{displayValue(period,'period_code')}</td><td>{displayValue(period,'start_date')}</td>
                    <td>{displayValue(period,'end_date')}</td><td>{displayValue(period,'status')}</td>
                  </tr>)}</tbody>
                </table>
                {!loading && periods.length===0 && <p className="empty-table">Belum ada periode buku.</p>}
              </div>
              {canManage && <form className="data-form compact-form" onSubmit={save}>
                <label>Kode periode<input required value={form.period_code??''} onChange={e=>setForm(v=>({...v,period_code:e.target.value}))}/></label>
                <label>Tanggal mulai<input type="date" required value={form.start_date??''} onChange={e=>setForm(v=>({...v,start_date:e.target.value}))}/></label>
                <label>Tanggal selesai<input type="date" required value={form.end_date??''} onChange={e=>setForm(v=>({...v,end_date:e.target.value}))}/></label>
                <button className="primary-button" disabled={busy}>{busy?'Menyimpan...':'Tambah periode'}</button>
              </form>}
            </>
          )}
          {!selectedYear && <p className="field-hint">Pilih tahun buku untuk melihat dan mengelola periodenya.</p>}
        </>
      )}
      {config && (
        <>
          <div className="data-table-wrap">
            <table className="data-table">
              <thead><tr>{config.columns.map(key=><th key={key}>{config.labels[key]??key}</th>)}</tr></thead>
              <tbody>{rows.map((row,i)=><tr key={String(row.id??i)}>
                {config.columns.map(key=><td key={key}>{displayValue(row,key)}</td>)}
              </tr>)}</tbody>
            </table>
            {!loading && rows.length===0 && <p className="empty-table">Belum ada data.</p>}
          </div>
          {canManage && <form className="data-form" onSubmit={save}>
            <h3>Tambah {config.title.toLowerCase()}</h3>
            {config.fields.map(field=><label key={field.key}>{field.label}
              <input type={field.type??'text'} required={field.required} value={form[field.key]??''}
                onChange={e=>setForm(v=>({...v,[field.key]:e.target.value}))}/>
            </label>)}
            <button className="primary-button" disabled={busy}>{busy?'Menyimpan...':'Simpan data'}</button>
          </form>}
        </>
      )}
      {loading && <p className="loading-note">Memuat data...</p>}
    </section>
  )
}
function App() {
  const [page,setPage]=useState('Ringkasan');const [user,setUser]=useState<ApiUser|null>(null)
  const [checking,setChecking]=useState(true);const [sessionError,setSessionError]=useState('')
  const [loggingOut,setLoggingOut]=useState(false)
  useEffect(()=>{let active=true;currentUser().then(value=>{if(active)setUser(value)}).catch(e=>{if(active)setSessionError(e instanceof Error?e.message:'API tidak tersedia')}).finally(()=>{if(active)setChecking(false)});return()=>{active=false}},[])
  async function logout(){setLoggingOut(true);try{await api('/api/v1/auth/logout',{method:'POST'})}finally{setUser(null);setPage('Ringkasan');setLoggingOut(false)}}
  const sections=useMemo(()=>[...new Set(nav.map(item=>item.section))],[])
  if(checking)return <main className="auth-loading"><span className="loading-mark">E</span><p>Memeriksa sesi ERP...</p></main>
  if(!user)return sessionError?<main className="auth-loading"><h1>Koneksi API belum tersedia</h1><p>{sessionError}</p><button className="back-button" onClick={()=>location.reload()}>Coba lagi</button></main>:<Login onLogin={setUser}/>
  const isOrg=page==='Organisasi'||page==='Master Data'||page==='Keuangan'
  return <div className="app-shell"><aside className="sidebar"><Brand/><div className="workspace-label">WORKSPACE</div><nav aria-label="Navigasi utama">{sections.map(section=><div className="nav-section" key={section}><div className="nav-heading">{section}</div>{nav.filter(item=>item.section===section).map(item=><button className={page===item.label?'nav-item active':'nav-item'} key={item.label} onClick={()=>setPage(item.label)} type="button"><span className="nav-icon">{item.icon}</span>{item.label}</button>)}</div>)}</nav><div className="sidebar-footer"><span className="status-dot"/>Sesi terautentikasi<span className="version">v1</span></div></aside>
    <main className="main-panel"><header className="topbar"><div className="breadcrumb"><span>Workspace</span><span className="crumb-separator">/</span><strong>{page}</strong></div><div className="user-context"><div className="user-details"><strong>{user.name}</strong><span>{user.email}</span></div><button className="logout-button" onClick={()=>void logout()} disabled={loggingOut}>{loggingOut?'Keluar...':'Keluar'}</button></div></header>
    <div className="page-content"><div className="page-heading"><div><div className="eyebrow">ERP SINGLE COMPANY</div><h1>{page}</h1><p>{page==='Ringkasan'?'Pusat kendali operasional perusahaan.':'Konfigurasi organisasi dan master data perusahaan.'}</p></div><span className="environment-badge">Lingkungan pengembangan</span></div>
      {isOrg?<OrganizationWorkspace key={page} page={page} user={user}/>:page==='Ringkasan'?<><section className="welcome-panel"><div className="welcome-copy"><span className="welcome-kicker">SELAMAT DATANG</span><h2>Fondasi ERP sedang disiapkan.</h2><p>Konfigurasi organisasi dan master data kini dapat dikelola melalui menu terkait. Modul transaksi akan diaktifkan mengikuti dependensi bisnis.</p></div><div className="welcome-art" aria-hidden="true"><div className="art-square square-one"/><div className="art-square square-two"/><div className="art-square square-three"/><div className="art-core">E</div></div></section><div className="section-title"><div><h2>Area kerja</h2><p>Pilih modul untuk melanjutkan konfigurasi.</p></div></div><section className="module-grid">{nav.slice(1).map(item=><button className="module-card" key={item.label} onClick={()=>setPage(item.label)}><span className="module-icon">{item.icon}</span><span className="module-name">{item.label}</span><span className="module-status">{['Organisasi','Master Data','Keuangan'].includes(item.label)?'Konfigurasi tersedia':'Belum diimplementasikan'}</span><span className="module-arrow">↗</span></button>)}</section></>:<section className="empty-module"><span className="empty-icon">◫</span><h2>{page} belum tersedia</h2><p>Modul ini belum memiliki proses bisnis atau data produksi. Implementasi mengikuti urutan dependensi pada Development Registry.</p><button className="back-button" onClick={()=>setPage('Ringkasan')}>Kembali ke ringkasan</button></section>}
      <footer className="page-footer"><span>ERP Single Company</span><span>Platform internal · {new Date().getFullYear()}</span></footer>
    </div></main></div>
}
export default App
