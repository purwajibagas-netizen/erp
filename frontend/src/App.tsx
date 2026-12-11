import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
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
  { label: 'Approval', icon: '✓', section: 'Operasional' },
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
    if (response.status === 401) throw new Error('HTTP 401')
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

type Field = { key: string; label: string; type?: string; required?: boolean; options?: { value: string; label: string }[] }
type ModuleConfig = { title: string; endpoint: string; permission: string; manage: string; fields: Field[]; columns: string[]; labels: Record<string,string>; editable: boolean }
const modules: Record<string, ModuleConfig> = {
  branches: { title:'Cabang', endpoint:'/api/v1/organization/branches', permission:'organization.branches.view', manage:'organization.branches.manage', editable:true, fields:[{key:'code',label:'Kode cabang',required:true},{key:'name',label:'Nama cabang',required:true},{key:'address',label:'Alamat'},{key:'phone',label:'Telepon'},{key:'email',label:'Email',type:'email'},{key:'is_active',label:'Status',type:'select',options:[{value:'1',label:'Aktif'},{value:'0',label:'Nonaktif'}]}], columns:['code','name','address','is_active'], labels:{code:'Kode',name:'Nama cabang',address:'Alamat',is_active:'Status'} },
  warehouses: { title:'Gudang', endpoint:'/api/v1/organization/warehouses', permission:'organization.warehouses.view', manage:'organization.warehouses.manage', editable:true, fields:[{key:'branch_id',label:'Cabang',type:'branch',required:true},{key:'code',label:'Kode gudang',required:true},{key:'name',label:'Nama gudang',required:true},{key:'address',label:'Alamat'},{key:'is_active',label:'Status',type:'select',options:[{value:'1',label:'Aktif'},{value:'0',label:'Nonaktif'}]}], columns:['code','name','branch','is_active'], labels:{code:'Kode',name:'Gudang',branch:'Cabang',is_active:'Status'} },
  currencies: { title:'Mata uang', endpoint:'/api/v1/organization/currencies', permission:'organization.currencies.view', manage:'organization.currencies.manage', editable:true, fields:[{key:'code',label:'Kode ISO (3 huruf)',required:true},{key:'name',label:'Nama mata uang',required:true},{key:'symbol',label:'Simbol'},{key:'decimal_places',label:'Jumlah desimal',type:'number'},{key:'is_active',label:'Status',type:'select',options:[{value:'1',label:'Aktif'},{value:'0',label:'Nonaktif'}]}], columns:['code','name','symbol','decimal_places','is_active'], labels:{code:'Kode',name:'Nama',symbol:'Simbol',decimal_places:'Desimal',is_active:'Status'} },
  rates: { title:'Kurs mata uang', endpoint:'/api/v1/organization/exchange-rates', permission:'organization.exchange-rates.view', manage:'organization.exchange-rates.manage', editable:false, fields:[{key:'from_currency_id',label:'Mata uang asal',type:'currency',required:true},{key:'to_currency_id',label:'Mata uang tujuan',type:'currency',required:true},{key:'effective_date',label:'Tanggal berlaku',type:'date',required:true},{key:'rate',label:'Nilai kurs',type:'number',required:true},{key:'source',label:'Sumber'}], columns:['from_currency','to_currency','effective_date','rate','source'], labels:{from_currency:'Dari',to_currency:'Ke',effective_date:'Tanggal',rate:'Kurs',source:'Sumber'} },
  years: { title:'Tahun buku', endpoint:'/api/v1/organization/financial-years', permission:'organization.financial-periods.view', manage:'organization.financial-periods.manage', editable:false, fields:[{key:'name',label:'Nama tahun buku',required:true},{key:'start_date',label:'Tanggal mulai',type:'date',required:true},{key:'end_date',label:'Tanggal selesai',type:'date',required:true}], columns:['name','start_date','end_date','periods_count'], labels:{name:'Tahun buku',start_date:'Mulai',end_date:'Selesai',periods_count:'Jumlah periode'} },
}
function OrganizationWorkspace({ page, user }: { page: string; user: ApiUser }) {
  const [tab,setTab]=useState(page==='Organisasi'?'profile':'branches')
  const [profile,setProfile]=useState<Profile>({})
  const [rows,setRows]=useState<Row[]>([])
  const [branches,setBranches]=useState<Row[]>([])
  const [currencies,setCurrencies]=useState<Row[]>([])
  const [selectedYear,setSelectedYear]=useState<number|null>(null)
  const [periods,setPeriods]=useState<Row[]>([])
  const [form,setForm]=useState<Record<string,string>>({})
  const [editing,setEditing]=useState<number|null>(null)
  const [pageNumber,setPageNumber]=useState(1)
  const [pagination,setPagination]=useState({current_page:1,last_page:1,total:0})
  const [busy,setBusy]=useState(false)
  const [loading,setLoading]=useState(false)
  const [error,setError]=useState('')
  const [notice,setNotice]=useState('')
  const allowed=(permission:string)=>user.is_super_admin||user.permissions.includes(permission)
  const config=modules[tab]
  const canManage=config?allowed(config.manage):allowed('organization.profile.manage')
  const load=useCallback(async()=>{
    setLoading(true);setError('');setNotice('')
    try{
      if(tab==='profile'){
        const result=await api('/api/v1/organization/profile')
        setProfile(((result.data as {profile:Profile}).profile)??{})
      }else if(tab==='periods'||tab==='years'){
        const result=await api(`/api/v1/organization/financial-years?page=${pageNumber}`)
        setRows(Array.isArray(result.data)?result.data as Row[]:[])
        setPagination(result.meta?.pagination??{current_page:1,last_page:1,total:0})
      }else if(config){
        const result=await api(`${config.endpoint}?page=${pageNumber}`)
        setRows(Array.isArray(result.data)?result.data as Row[]:[])
        setPagination(result.meta?.pagination??{current_page:1,last_page:1,total:0})
      }
    }catch(cause){setError(cause instanceof Error?cause.message:'Gagal memuat data.')}
    finally{setLoading(false)}
  },[tab,config,pageNumber])
  useEffect(()=>{void load()},[load])
  useEffect(()=>{
    if(!['warehouses','rates','profile'].includes(tab))return
    let active=true
    const tasks:Promise<void>[]=[]
    if(tab==='warehouses'||tab==='profile')tasks.push(api('/api/v1/organization/branches').then(r=>{if(active)setBranches(Array.isArray(r.data)?r.data as Row[]:[])}))
    if(tab==='rates'||tab==='profile')tasks.push(api('/api/v1/organization/currencies').then(r=>{if(active)setCurrencies(Array.isArray(r.data)?r.data as Row[]:[])}))
    Promise.all(tasks).catch(cause=>{if(active)setError(cause instanceof Error?cause.message:'Gagal memuat referensi.')})
    return()=>{active=false}
  },[tab])
  useEffect(()=>{
    if(tab!=='periods'||!selectedYear){setPeriods([]);return}
    let active=true
    api(`/api/v1/organization/financial-years/${selectedYear}/periods`).then(r=>{if(active)setPeriods((r.data as {periods:Row[]}).periods??[])}).catch(cause=>{if(active)setError(cause instanceof Error?cause.message:'Gagal memuat periode.')})
    return()=>{active=false}
  },[tab,selectedYear])
  function beginEdit(row:Row){
    setEditing(Number(row.id))
    const values:Record<string,string>={}
    for(const field of config?.fields??[]) {
      const raw=row[field.key]
      values[field.key]=raw===null||raw===undefined?'':String(raw===true?1:raw===false?0:raw)
    }
    setForm(values);setError('');setNotice('')
  }
  function cancelEdit(){setEditing(null);setForm({})}
  async function save(event:FormEvent){
    event.preventDefault();setBusy(true);setError('');setNotice('')
    try{
      if(tab==='profile'){
        const payload={...profile,base_currency_id:profile.base_currency_id?Number(profile.base_currency_id):null}
        const result=await api('/api/v1/organization/profile',{method:'PUT',body:JSON.stringify(payload)})
        setProfile((result.data as {profile:Profile}).profile)
      }else if(config){
        const payload:Record<string,unknown>={...form}
        for(const key of ['branch_id','from_currency_id','to_currency_id','decimal_places','is_active'])if(payload[key]!==undefined&&payload[key]!=='')payload[key]=Number(payload[key])
        const method=editing!==null?'PATCH':'POST'
        const endpoint=editing!==null?`${config.endpoint}/${editing}`:config.endpoint
        await api(endpoint,{method,body:JSON.stringify(payload)})
        cancelEdit()
      }else if(tab==='periods'&&selectedYear){
        await api(`/api/v1/organization/financial-years/${selectedYear}/periods`,{method:'POST',body:JSON.stringify(form)})
        setForm({})
      }
      setNotice('Perubahan berhasil disimpan.')
      await load()
    }catch(cause){setError(cause instanceof Error?cause.message:'Gagal menyimpan data.')}
    finally{setBusy(false)}
  }
  const tabs=[['profile','Profil perusahaan'],['branches','Cabang'],['warehouses','Gudang'],['currencies','Mata uang'],['rates','Kurs'],['years','Tahun buku'],['periods','Periode buku']] as const
  const visibleTabs=tabs.filter(([key])=>key==='profile'?allowed('organization.profile.view'):key==='periods'||key==='years'?allowed('organization.financial-periods.view'):allowed(modules[key]?.permission??''))
  const profileFields:Field[]=[{key:'legal_name',label:'Nama legal',required:true},{key:'trade_name',label:'Nama dagang'},{key:'tax_number',label:'NPWP'},{key:'address',label:'Alamat'},{key:'phone',label:'Telepon'},{key:'email',label:'Email',type:'email'},{key:'timezone',label:'Zona waktu',required:true},{key:'fiscal_year_start_month',label:'Bulan awal tahun buku',type:'number'}]
  const displayValue=(row:Row,key:string)=>{
    const value=row[key]
    if(key==='is_active')return value===true||value===1?'Aktif':value===false||value===0?'Nonaktif':'—'
    if(value&&typeof value==='object')return String((value as Row).name??(value as Row).code??'—')
    return value===null||value===undefined||value===''?'—':String(value)
  }
  const renderField=(field:Field)=>{
    const value=form[field.key]??''
    if(field.type==='branch'||field.type==='currency'){
      const options=field.type==='branch'?branches:currencies
      return <select required={field.required} value={value} onChange={e=>setForm(v=>({...v,[field.key]:e.target.value}))}><option value="">Pilih {field.type==='branch'?'cabang':'mata uang'}</option>{options.map(option=><option key={String(option.id)} value={String(option.id)}>{String(option.code)} — {String(option.name)}</option>)}</select>
    }
    if(field.type==='select')return <select required={field.required} value={value} onChange={e=>setForm(v=>({...v,[field.key]:e.target.value}))}><option value="">Pilih status</option>{field.options?.map(option=><option key={option.value} value={option.value}>{option.label}</option>)}</select>
    return <input type={field.type??'text'} required={field.required} value={value} onChange={e=>setForm(v=>({...v,[field.key]:e.target.value}))}/>
  }
  return <section className="workspace-card">
    <div className="workspace-tabs" role="tablist">{visibleTabs.map(([key,label])=><button key={key} className={tab===key?'workspace-tab selected':'workspace-tab'} onClick={()=>{setTab(key);setPageNumber(1);cancelEdit();setError('')}} type="button">{label}</button>)}</div>
    <div className="workspace-toolbar"><div><h2>{tab==='profile'?'Profil perusahaan':config?.title??'Periode buku'}</h2><p>Data ditampilkan dari API sesuai hak akses akun.</p></div><button className="secondary-button" onClick={()=>void load()} type="button">Muat ulang</button></div>
    {error&&<div className="form-error" role="alert">{error}</div>}{notice&&<div className="form-notice" role="status">{notice}</div>}
    {tab==='profile'&&<form className="data-form" onSubmit={save}>{profileFields.map(field=><label key={field.key}>{field.label}<input type={field.type??'text'} required={field.required} value={String(profile[field.key]??'')} onChange={e=>setProfile(v=>({...v,[field.key]:e.target.value}))} disabled={!canManage}/></label>)}<label>Mata uang dasar<select value={String(profile.base_currency_id??'')} onChange={e=>setProfile(v=>({...v,base_currency_id:e.target.value?Number(e.target.value):null}))} disabled={!canManage}><option value="">Belum ditentukan</option>{currencies.map(currency=><option key={String(currency.id)} value={String(currency.id)}>{String(currency.code)} — {String(currency.name)}</option>)}</select></label>{canManage&&<button className="primary-button" disabled={busy}>{busy?'Menyimpan...':'Simpan profil'}</button>}<p className="field-hint">Mata uang dasar tetap opsional sampai DEC-002 diputuskan.</p></form>}
    {config&&tab!=='years'&&tab!=='periods'&&<><div className="data-table-wrap"><table className="data-table"><thead><tr>{config.columns.map(key=><th key={key}>{config.labels[key]??key}</th>)}{canManage&&config.editable&&<th>Aksi</th>}</tr></thead><tbody>{rows.map((row,i)=><tr key={String(row.id??i)}>{config.columns.map(key=><td key={key}>{displayValue(row,key)}</td>)}{canManage&&config.editable&&<td><button className="table-action" type="button" onClick={()=>beginEdit(row)}>Ubah</button></td>}</tr>)}</tbody></table>{!loading&&rows.length===0&&<p className="empty-table">Belum ada data.</p>}</div>
      {pagination.last_page>1&&<div className="pagination"><span>Halaman {pagination.current_page} dari {pagination.last_page} · {pagination.total} data</span><div><button type="button" disabled={pageNumber<=1||loading} onClick={()=>setPageNumber(v=>Math.max(1,v-1))}>Sebelumnya</button><button type="button" disabled={pageNumber>=pagination.last_page||loading} onClick={()=>setPageNumber(v=>v+1)}>Berikutnya</button></div></div>}
      {canManage&&(tab!=='branches'||user.is_super_admin||editing!==null)&&<form className="data-form" onSubmit={save}><h3>{editing!==null?'Ubah':'Tambah'} {config.title.toLowerCase()}</h3>{config.fields.map(field=><label key={field.key}>{field.label}{renderField(field)}</label>)}<button className="primary-button" disabled={busy}>{busy?'Menyimpan...':editing!==null?'Simpan perubahan':'Simpan data'}</button>{editing!==null&&<button className="secondary-button" type="button" onClick={cancelEdit}>Batal</button>}</form>}
    </>}
    {(tab==='years'||tab==='periods')&&<div className="financial-year-panel">
      <div className="data-table-wrap">
        <table className="data-table">
          <thead><tr><th>Tahun buku</th><th>Mulai</th><th>Selesai</th><th>Jumlah periode</th></tr></thead>
          <tbody>{rows.map(row=><tr key={String(row.id)}><td>{displayValue(row,'name')}</td><td>{displayValue(row,'start_date')}</td><td>{displayValue(row,'end_date')}</td><td>{displayValue(row,'periods_count')}</td></tr>)}</tbody>
        </table>
        {!loading&&rows.length===0&&<p className="empty-table">Belum ada tahun buku.</p>}
      </div>
      {pagination.last_page>1&&<div className="pagination">
        <span>Halaman {pagination.current_page} dari {pagination.last_page} · {pagination.total} data</span>
        <div><button type="button" disabled={pageNumber<=1||loading} onClick={()=>setPageNumber(v=>Math.max(1,v-1))}>Sebelumnya</button><button type="button" disabled={pageNumber>=pagination.last_page||loading} onClick={()=>setPageNumber(v=>v+1)}>Berikutnya</button></div>
      </div>}
      {tab==='years'&&canManage&&<form className="data-form" onSubmit={save}>
        <h3>Tambah tahun buku</h3>
        {modules.years.fields.map(field=><label key={field.key}>{field.label}<input type={field.type??'text'} required={field.required} value={form[field.key]??''} onChange={e=>setForm(v=>({...v,[field.key]:e.target.value}))}/></label>)}
    <button className="primary-button" disabled={busy}>{busy?'Menyimpan...':'Simpan tahun buku'}</button>
      </form>}
      {tab==='periods'&&<div className="periods-panel">
        <label className="year-select">Pilih tahun buku
          <select value={selectedYear??''} onChange={e=>setSelectedYear(e.target.value?Number(e.target.value):null)}>
            <option value="">Pilih tahun buku</option>
            {rows.map(year=><option key={String(year.id)} value={String(year.id)}>{String(year.name)}</option>)}
          </select>
        </label>
        {selectedYear&&<div>
          <div className="data-table-wrap"><table className="data-table">
            <thead><tr><th>Kode periode</th><th>Mulai</th><th>Selesai</th><th>Status</th></tr></thead>
            <tbody>{periods.map(period=><tr key={String(period.id)}><td>{displayValue(period,'period_code')}</td><td>{displayValue(period,'start_date')}</td><td>{displayValue(period,'end_date')}</td><td>{displayValue(period,'status')}</td></tr>)}</tbody>
          </table>{!loading&&periods.length===0&&<p className="empty-table">Belum ada periode buku.</p>}</div>
          {canManage&&<form className="data-form compact-form" onSubmit={save}>
            <label>Kode periode<input required value={form.period_code??''} onChange={e=>setForm(v=>({...v,period_code:e.target.value}))}/></label>
            <label>Tanggal mulai<input type="date" required value={form.start_date??''} onChange={e=>setForm(v=>({...v,start_date:e.target.value}))}/></label>
            <label>Tanggal selesai<input type="date" required value={form.end_date??''} onChange={e=>setForm(v=>({...v,end_date:e.target.value}))}/></label>
            <button className="primary-button" disabled={busy}>{busy?'Menyimpan...':'Tambah periode'}</button>
          </form>}
        </div>}
      </div>}
    </div>}
    {loading&&<p className="loading-note">Memuat data...</p>}
  </section>
}
function MasterDataWorkspace({user}:{user:ApiUser}){
 const [tab,setTab]=useState<'products'|'categories'|'brands'|'units'|'conversions'|'variants'|'barcodes'|'batch'>('products')
 const [rows,setRows]=useState<Row[]>([]);const [productOptions,setProductOptions]=useState<Row[]>([]);const [categories,setCategories]=useState<Row[]>([]);const [brands,setBrands]=useState<Row[]>([]);const [units,setUnits]=useState<Row[]>([])
 const [form,setForm]=useState<Record<string,string>>({});const [pageNumber,setPageNumber]=useState(1);const [pagination,setPagination]=useState({current_page:1,last_page:1,total:0})
 const [loading,setLoading]=useState(false);const [busy,setBusy]=useState(false);const [error,setError]=useState('');const [notice,setNotice]=useState('')
 const permission=tab==='products'||tab==='variants'||tab==='barcodes'||tab==='batch'?'master-data.products':tab==='units'||tab==='conversions'?'master-data.units':'master-data.catalog'
 const canView=user.is_super_admin||user.permissions.includes(permission+'.view');const canManage=user.is_super_admin||user.permissions.includes(permission+'.manage')
 const endpoints={products:'/api/v1/master-data/products',categories:'/api/v1/master-data/categories',brands:'/api/v1/master-data/brands',units:'/api/v1/master-data/units',conversions:'/api/v1/master-data/unit-conversions',variants:'/api/v1/master-data/variants',barcodes:'/api/v1/master-data/barcodes',batch:'/api/v1/master-data/batch-configs'}
 const load=useCallback(async()=>{
  setLoading(true);setError('')
  try{const result=await api(endpoints[tab]+'?page='+pageNumber);setRows(Array.isArray(result.data)?result.data as Row[]:[]);setPagination(result.meta?.pagination??{current_page:1,last_page:1,total:0})
   if(tab==='products'||tab==='categories'){const r=await api('/api/v1/master-data/categories');setCategories(Array.isArray(r.data)?r.data as Row[]:[])}
   if(['products','variants','barcodes','batch'].includes(tab)){const [b,u,p]=await Promise.all([api('/api/v1/master-data/brands'),api('/api/v1/master-data/units'),api('/api/v1/master-data/products')]);setBrands(Array.isArray(b.data)?b.data as Row[]:[]);setUnits(Array.isArray(u.data)?u.data as Row[]:[]);setProductOptions(Array.isArray(p.data)?p.data as Row[]:[])}
   if(tab==='conversions'){const r=await api('/api/v1/master-data/units');setUnits(Array.isArray(r.data)?r.data as Row[]:[])}
  }catch(e){setError(e instanceof Error?e.message:'Gagal memuat master data.')}finally{setLoading(false)}
 },[tab,pageNumber])
 useEffect(()=>{void load()},[load])
 function set(key:string,value:string){setForm(v=>({...v,[key]:value}))}
 async function save(e:FormEvent){e.preventDefault();setBusy(true);setError('');setNotice('')
  try{const payload:Record<string,unknown>={...form};if(tab==='variants'&&typeof payload.attributes==='string'){try{payload.attributes=JSON.parse(payload.attributes as string)}catch{throw new Error('Atribut varian harus berupa JSON yang valid.')}}for(const key of ['category_id','brand_id','base_unit_id','from_unit_id','to_unit_id','decimal_places','product_id','unit_id'])if(payload[key]!==undefined&&payload[key]!=='')payload[key]=Number(payload[key])
   for(const key of ['is_primary','require_batch','expiry_required'])if(payload[key]!==undefined)payload[key]=payload[key]==='true';let endpoint=tab==='conversions'?endpoints.conversions:endpoints[tab];let method='POST';if(tab==='variants'||tab==='barcodes'){endpoint=endpoints.products+'/'+String(payload.product_id)+'/'+(tab==='variants'?'variants':'barcodes');delete payload.product_id}if(tab==='batch'){endpoint=endpoints.products+'/'+String(payload.product_id)+'/batch-config';delete payload.product_id;method='PUT'}
   await api(endpoint,{method,body:JSON.stringify(payload)});setForm({});setNotice('Data berhasil disimpan.');await load()
  }catch(e){setError(e instanceof Error?e.message:'Gagal menyimpan data.')}finally{setBusy(false)}
 }
 const columns=tab==='variants'?['product','sku','variant_name','is_active']:tab==='barcodes'?['product','barcode','unit','is_primary']:tab==='batch'?['product','require_batch','expiry_required','batch_policy']:tab==='products'?['code','name','category','brand','product_type','base_unit','tracking_type','is_active']:tab==='categories'?['code','name','parent','is_active']:tab==='brands'?['code','name','is_active']:tab==='units'?['code','name','unit_type','decimal_places','is_active']:['from_unit','to_unit','factor','effective_from','effective_until']
 const labels:Record<string,string>={product:'Produk',sku:'SKU',variant_name:'Nama varian',barcode:'Barcode',unit:'Satuan',is_primary:'Barcode utama',require_batch:'Wajib batch',expiry_required:'Wajib kedaluwarsa',batch_policy:'Kebijakan batch',code:'Kode',name:'Nama',category:'Kategori',brand:'Merek',product_type:'Jenis',base_unit:'Satuan dasar',tracking_type:'Pelacakan',is_active:'Status',parent:'Induk',unit_type:'Jenis satuan',decimal_places:'Desimal',from_unit:'Dari',to_unit:'Ke',factor:'Faktor',effective_from:'Berlaku mulai',effective_until:'Berlaku sampai'}
 const value=(row:Row,key:string)=>{const v=row[key];if(['is_active','is_primary','require_batch','expiry_required'].includes(key))return v?'Ya':'Tidak';if(v&&typeof v==='object')return String((v as Row).name??(v as Row).code??'—');return v===null||v===undefined?'—':String(v)}
 return <section className="workspace-card">
  <div className="workspace-tabs">{(['products','categories','brands','units','conversions','variants','barcodes','batch'] as const).map(k=><button key={k} type="button" className={tab===k?'workspace-tab selected':'workspace-tab'} onClick={()=>{setTab(k);setPageNumber(1);setForm({});setError('')}}>{({products:'Produk',categories:'Kategori',brands:'Merek',units:'Satuan',conversions:'Konversi satuan',variants:'Varian',barcodes:'Barcode',batch:'Kebijakan batch'} as const)[k]}</button>)}</div>
  <div className="workspace-toolbar"><div><h2>{({products:'Katalog produk',categories:'Kategori produk',brands:'Merek',units:'Satuan ukur',conversions:'Konversi satuan',variants:'Varian produk',barcodes:'Barcode produk',batch:'Konfigurasi batch'} as const)[tab]}</h2><p>Master data terpusat untuk transaksi lintas cabang dan gudang.</p></div><button className="secondary-button" type="button" onClick={()=>void load()}>Muat ulang</button></div>
  {error&&<div className="form-error" role="alert">{error}</div>}{notice&&<div className="form-notice" role="status">{notice}</div>}
  {!canView?<div className="empty-table">Akun tidak memiliki izin melihat data ini.</div>:<>
   <div className="data-table-wrap"><table className="data-table"><thead><tr>{columns.map(k=><th key={k}>{labels[k]??k}</th>)}</tr></thead><tbody>{rows.map((r,i)=><tr key={String(r.id??i)}>{columns.map(k=><td key={k}>{value(r,k)}</td>)}</tr>)}</tbody></table>{!loading&&rows.length===0&&<p className="empty-table">Belum ada data.</p>}</div>
   {pagination.last_page>1&&<div className="pagination"><span>Halaman {pagination.current_page} dari {pagination.last_page} · {pagination.total} data</span><div><button type="button" disabled={pageNumber<=1||loading} onClick={()=>setPageNumber(v=>v-1)}>Sebelumnya</button><button type="button" disabled={pageNumber>=pagination.last_page||loading} onClick={()=>setPageNumber(v=>v+1)}>Berikutnya</button></div></div>}
   {canManage&&<form className="data-form" onSubmit={save}><h3>Tambah {({products:'produk',categories:'kategori',brands:'merek',units:'satuan',conversions:'konversi satuan',variants:'varian produk',barcodes:'barcode produk',batch:'konfigurasi batch'} as const)[tab]}</h3>
    {tab==='products'?<><label>Kode produk<input required value={form.code??''} onChange={e=>set('code',e.target.value)}/></label><label>Nama produk<input required value={form.name??''} onChange={e=>set('name',e.target.value)}/></label><label>Kategori<select required value={form.category_id??''} onChange={e=>set('category_id',e.target.value)}><option value="">Pilih kategori</option>{categories.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label><label>Merek<select value={form.brand_id??''} onChange={e=>set('brand_id',e.target.value)}><option value="">Tanpa merek</option>{brands.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label><label>Jenis produk<select value={form.product_type??'stock'} onChange={e=>set('product_type',e.target.value)}><option value="stock">Barang stok</option><option value="service">Jasa</option><option value="non_stock">Non-stok</option></select></label><label>Satuan dasar<select required value={form.base_unit_id??''} onChange={e=>set('base_unit_id',e.target.value)}><option value="">Pilih satuan</option>{units.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label><label>Pelacakan<select value={form.tracking_type??'none'} onChange={e=>set('tracking_type',e.target.value)}><option value="none">Tanpa pelacakan</option><option value="batch">Batch</option><option value="serial">Serial</option></select></label></>:null}
    {tab==='categories'&&<><label>Kode kategori<input required value={form.code??''} onChange={e=>set('code',e.target.value)}/></label><label>Nama kategori<input required value={form.name??''} onChange={e=>set('name',e.target.value)}/></label><label>Kategori induk<select value={form.parent_id??''} onChange={e=>set('parent_id',e.target.value)}><option value="">Tanpa induk</option>{categories.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label></>}
    {tab==='brands'&&<><label>Kode merek<input required value={form.code??''} onChange={e=>set('code',e.target.value)}/></label><label>Nama merek<input required value={form.name??''} onChange={e=>set('name',e.target.value)}/></label></>}
    {tab==='units'&&<><label>Kode satuan<input required value={form.code??''} onChange={e=>set('code',e.target.value)}/></label><label>Nama satuan<input required value={form.name??''} onChange={e=>set('name',e.target.value)}/></label><label>Jenis satuan<input required placeholder="quantity, mass, length..." value={form.unit_type??''} onChange={e=>set('unit_type',e.target.value)}/></label><label>Jumlah desimal<input type="number" min="0" max="6" value={form.decimal_places??'0'} onChange={e=>set('decimal_places',e.target.value)}/></label></>}
    {['variants','barcodes','batch'].includes(tab)&&<label>Produk<select required value={form.product_id??''} onChange={e=>set('product_id',e.target.value)}><option value="">Pilih produk</option>{productOptions.filter(x=>x.product_type==='stock').map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label>}
    {tab==='variants'&&<><label>SKU<input required value={form.sku??''} onChange={e=>set('sku',e.target.value)}/></label><label>Nama varian<input required value={form.variant_name??''} onChange={e=>set('variant_name',e.target.value)}/></label><label>Atribut varian (JSON)<textarea value={form.attributes??'{}'} onChange={e=>set('attributes',e.target.value)} placeholder='{"warna":"Hitam","ukuran":"M"}'/></label></>}
    {tab==='barcodes'&&<><label>Barcode<input required value={form.barcode??''} onChange={e=>set('barcode',e.target.value)}/></label><label>Satuan barcode<select required value={form.unit_id??''} onChange={e=>set('unit_id',e.target.value)}><option value="">Pilih satuan</option>{units.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label><label className="remember-option"><input type="checkbox" checked={form.is_primary==='true'} onChange={e=>set('is_primary',String(e.target.checked))}/> Jadikan barcode utama</label></>}
    {tab==='batch'&&<><label className="remember-option"><input type="checkbox" checked={form.require_batch==='true'} onChange={e=>set('require_batch',String(e.target.checked))}/> Wajib mencatat nomor batch</label><label className="remember-option"><input type="checkbox" checked={form.expiry_required==='true'} onChange={e=>set('expiry_required',String(e.target.checked))}/> Wajib mencatat tanggal kedaluwarsa</label><label>Kebijakan batch<input value={form.batch_policy??''} onChange={e=>set('batch_policy',e.target.value)} placeholder="FEFO / FIFO (kebijakan operasional)"/></label></>}
    {tab==='conversions'&&<><label>Satuan asal<select required value={form.from_unit_id??''} onChange={e=>set('from_unit_id',e.target.value)}><option value="">Pilih satuan</option>{units.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label><label>Satuan tujuan<select required value={form.to_unit_id??''} onChange={e=>set('to_unit_id',e.target.value)}><option value="">Pilih satuan</option>{units.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label><label>Faktor konversi<input type="number" step="0.0000000001" min="0.0000000001" required value={form.factor??''} onChange={e=>set('factor',e.target.value)}/></label><label>Berlaku mulai<input type="date" required value={form.effective_from??''} onChange={e=>set('effective_from',e.target.value)}/></label><label>Berlaku sampai<input type="date" value={form.effective_until??''} onChange={e=>set('effective_until',e.target.value)}/></label></>}
    <button className="primary-button" disabled={busy}>{busy?'Menyimpan...':'Simpan data'}</button>
   </form>}
  </>}
  {loading&&<p className="loading-note">Memuat data...</p>}
 </section>
}

function CommercialMasterDataWorkspace({user}:{user:ApiUser}){
 const [tab,setTab]=useState<'customerGroups'|'customers'|'supplierGroups'|'suppliers'|'supplierProducts'|'priceLists'>('customers')
 const [rows,setRows]=useState<Row[]>([]);const [groups,setGroups]=useState<Row[]>([]);const [suppliers,setSuppliers]=useState<Row[]>([]);const [products,setProducts]=useState<Row[]>([]);const [currencies,setCurrencies]=useState<Row[]>([])
 const [form,setForm]=useState<Record<string,string>>({});const [editingId,setEditingId]=useState<number|null>(null);const [pageNumber,setPageNumber]=useState(1);const [pagination,setPagination]=useState({current_page:1,last_page:1,total:0})
 const [loading,setLoading]=useState(false);const [busy,setBusy]=useState(false);const [error,setError]=useState('');const [notice,setNotice]=useState('')
 const [selectedPriceList,setSelectedPriceList]=useState('');const [priceItems,setPriceItems]=useState<Row[]>([]);const [priceProducts,setPriceProducts]=useState<Row[]>([]);const [priceVariants,setPriceVariants]=useState<Row[]>([]);const [priceUnits,setPriceUnits]=useState<Row[]>([]);const [itemForm,setItemForm]=useState({product_id:'',variant_id:'',unit_id:'',min_qty:'1',unit_price:'0',discount_rate:'0'});const [itemEditingId,setItemEditingId]=useState<number|null>(null);const [itemLoading,setItemLoading]=useState(false)
 const customerTabs=['customerGroups','customers','priceLists'];const permission=customerTabs.includes(tab)?'master-data.customers':'master-data.suppliers'
 const canView=user.is_super_admin||user.permissions.includes(permission+'.view');const canManage=user.is_super_admin||user.permissions.includes(permission+'.manage')
 const endpoints={customerGroups:'/api/v1/master-data/customer-groups',customers:'/api/v1/master-data/customers',supplierGroups:'/api/v1/master-data/supplier-groups',suppliers:'/api/v1/master-data/suppliers',supplierProducts:'/api/v1/master-data/supplier-products',priceLists:'/api/v1/master-data/price-lists'}
 const load=useCallback(async()=>{setLoading(true);setError('');try{
  const r=await api(endpoints[tab]+'?page='+pageNumber);setRows(Array.isArray(r.data)?r.data as Row[]:[]);setPagination(r.meta?.pagination??{current_page:1,last_page:1,total:0})
  if(tab==='customers'||tab==='customerGroups'){const g=await api(endpoints.customerGroups);setGroups(Array.isArray(g.data)?g.data as Row[]:[])}
  if(tab==='suppliers'||tab==='supplierGroups'){const g=await api(endpoints.supplierGroups);setGroups(Array.isArray(g.data)?g.data as Row[]:[])}
  if(tab==='supplierProducts'){const [s,p]=await Promise.all([api(endpoints.suppliers),api('/api/v1/master-data/products')]);setSuppliers(Array.isArray(s.data)?s.data as Row[]:[]);setProducts(Array.isArray(p.data)?p.data as Row[]:[])}
  if(tab==='priceLists'){const q=await api('/api/v1/organization/currencies');setCurrencies(Array.isArray(q.data)?q.data as Row[]:[])}
 }catch(e){setError(e instanceof Error?e.message:'Gagal memuat master data komersial.')}finally{setLoading(false)}},[tab,pageNumber])
 useEffect(()=>{void load()},[load])
 async function loadPriceItems(priceListId:string){setSelectedPriceList(priceListId);if(!priceListId){setPriceItems([]);return}setItemLoading(true);setError('');try{const [i,p,v,u]=await Promise.all([api('/api/v1/master-data/price-lists/'+priceListId+'/items'),api('/api/v1/master-data/products'),api('/api/v1/master-data/variants'),api('/api/v1/master-data/units')]);setPriceItems(Array.isArray(i.data)?i.data as Row[]:[]);setPriceProducts(Array.isArray(p.data)?p.data as Row[]:[]);setPriceVariants(Array.isArray(v.data)?v.data as Row[]:[]);setPriceUnits(Array.isArray(u.data)?u.data as Row[]:[])}catch(e){setError(e instanceof Error?e.message:'Gagal memuat item price list.')}finally{setItemLoading(false)}}
 function editPriceItem(row:Row){setItemEditingId(Number(row.id));setItemForm({product_id:String(row.product_id??''),variant_id:row.variant_id?String(row.variant_id):'',unit_id:String(row.unit_id??''),min_qty:row.min_qty===null?'':String(row.min_qty??''),unit_price:row.unit_price===null?'':String(row.unit_price??''),discount_rate:row.discount_rate===null?'':String(row.discount_rate??'')});setError('');setNotice('')}
 function cancelPriceItemEdit(){setItemEditingId(null);setItemForm({product_id:'',variant_id:'',unit_id:'',min_qty:'1',unit_price:'0',discount_rate:'0'})}
 async function savePriceItem(e:FormEvent){e.preventDefault();if(!selectedPriceList)return;setBusy(true);setError('');setNotice('');try{const payload={...itemForm,product_id:Number(itemForm.product_id),unit_id:Number(itemForm.unit_id),variant_id:itemForm.variant_id?Number(itemForm.variant_id):null,min_qty:itemForm.min_qty===''?null:Number(itemForm.min_qty),unit_price:itemForm.unit_price===''?null:Number(itemForm.unit_price),discount_rate:itemForm.discount_rate===''?null:Number(itemForm.discount_rate)};await api('/api/v1/master-data/price-lists/'+selectedPriceList+'/items'+(itemEditingId!==null?'/'+itemEditingId:''),{method:itemEditingId!==null?'PATCH':'POST',body:JSON.stringify(payload)});setNotice('Item price list berhasil disimpan.');cancelPriceItemEdit();await loadPriceItems(selectedPriceList)}catch(e){setError(e instanceof Error?e.message:'Gagal menyimpan item price list.')}finally{setBusy(false)}}
 function set(k:string,v:string){setForm(x=>({...x,[k]:v}))}
 function beginEdit(row:Row){
  const keys=tab==='customerGroups'||tab==='supplierGroups'?['code','name','is_active']:tab==='customers'?['code','name','customer_group_id','tax_number','billing_address','shipping_address','email','phone','credit_limit','payment_terms_days','is_active']:tab==='suppliers'?['code','name','supplier_group_id','tax_number','address','email','phone','payment_terms_days','is_active']:tab==='priceLists'?['code','name','currency_id','valid_from','valid_until','is_active']:['supplier_sku','last_price','lead_time_days','min_order_qty','is_preferred'];
  const values:Record<string,string>={};for(const key of keys){const value=row[key];values[key]=value===null||value===undefined?'':key==='is_preferred'?String(Boolean(value)):String(value===true?1:value===false?0:value)}
  setEditingId(Number(row.id));setForm(values);setError('');setNotice('');
 }
 function cancelEdit(){setEditingId(null);setForm({})}
 async function save(e:FormEvent){e.preventDefault();setBusy(true);setError('');setNotice('');try{const payload:Record<string,unknown>={...form};for(const k of ['customer_group_id','supplier_group_id','supplier_id','product_id','currency_id'])if(payload[k])payload[k]=Number(payload[k]);for(const k of ['credit_limit','last_price','lead_time_days','min_order_qty'])if(payload[k]!==undefined&&payload[k]!=='')payload[k]=Number(payload[k]);if(payload.is_active!==undefined)payload.is_active=payload.is_active==='1'||payload.is_active===true;if(payload.is_preferred!==undefined)payload.is_preferred=payload.is_preferred==='true'||payload.is_preferred===true;const method=editingId!==null?'PATCH':'POST';const endpoint=editingId!==null?endpoints[tab]+'/'+editingId:endpoints[tab];await api(endpoint,{method,body:JSON.stringify(payload)});setForm({});setEditingId(null);setNotice('Data berhasil disimpan.');await load()}catch(e){setError(e instanceof Error?e.message:'Gagal menyimpan data.')}finally{setBusy(false)}}
 const columns=tab==='customerGroups'||tab==='supplierGroups'?['code','name','is_active']:tab==='customers'?['code','name','group','email','phone','credit_limit','payment_terms_days','is_active']:tab==='suppliers'?['code','name','group','email','phone','payment_terms_days','is_active']:tab==='supplierProducts'?['supplier','product','supplier_sku','last_price','lead_time_days','min_order_qty','is_preferred']:['code','name','currency','valid_from','valid_until','items_count','is_active']
 const editable=['customerGroups','customers','supplierGroups','suppliers','supplierProducts','priceLists'].includes(tab)&&canManage
 const labels:Record<string,string>={code:'Kode',name:'Nama',group:'Grup',email:'Email',phone:'Telepon',credit_limit:'Limit kredit',payment_terms_days:'Termin pembayaran (hari)',is_active:'Status',supplier:'Supplier',product:'Produk',supplier_sku:'SKU supplier',last_price:'Harga terakhir',lead_time_days:'Lead time (hari)',min_order_qty:'Minimum order',is_preferred:'Supplier utama',currency:'Mata uang',valid_from:'Berlaku mulai',valid_until:'Berlaku sampai',items_count:'Jumlah item'}
 const val=(r:Row,k:string)=>{const v=r[k];if(['is_active','is_preferred'].includes(k))return v?'Aktif/Ya':'Tidak';if(v&&typeof v==='object')return String((v as Row).name??(v as Row).code??'—');return v===null||v===undefined?'—':String(v)}
 return <section className="workspace-card"><div className="workspace-toolbar"><div><h2>Master Data Komersial</h2><p>Pelanggan, supplier, grup, hubungan produk supplier, dan daftar harga.</p></div><button className="secondary-button" type="button" onClick={()=>void load()}>Muat ulang</button></div>
  <div className="workspace-tabs">{(['customers','customerGroups','suppliers','supplierGroups','supplierProducts','priceLists'] as const).map(k=><button key={k} type="button" className={tab===k?'workspace-tab selected':'workspace-tab'} onClick={()=>{setTab(k);setPageNumber(1);setForm({});setEditingId(null);setError('')}}>{({customers:'Pelanggan',customerGroups:'Grup pelanggan',suppliers:'Supplier',supplierGroups:'Grup supplier',supplierProducts:'Produk supplier',priceLists:'Customer price list'} as const)[k]}</button>)}</div>
  {error&&<div className="form-error" role="alert">{error}</div>}{notice&&<div className="form-notice" role="status">{notice}</div>}
  {!canView?<div className="empty-table">Akun tidak memiliki izin melihat data ini.</div>:<>
   <div className="data-table-wrap"><table className="data-table"><thead><tr>{columns.map(k=><th key={k}>{labels[k]??k}</th>)}{editable&&<th>Aksi</th>}</tr></thead><tbody>{rows.map((r,i)=><tr key={String(r.id??i)}>{columns.map(k=><td key={k}>{val(r,k)}</td>)}{editable&&<td><button className="table-action" type="button" onClick={()=>beginEdit(r)}>Ubah</button></td>}</tr>)}</tbody></table>{!loading&&rows.length===0&&<p className="empty-table">Belum ada data.</p>}</div>
   {tab==='priceLists'&&<div className="data-form"><h3>Kelola item customer price list</h3><label>Daftar harga<select value={selectedPriceList} onChange={e=>void loadPriceItems(e.target.value)}><option value="">Pilih price list</option>{rows.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label>{selectedPriceList&&<><div className="data-table-wrap"><table className="data-table"><thead><tr><th>Produk</th><th>Varian</th><th>Satuan</th><th>Qty minimum</th><th>Harga</th><th>Diskon</th>{canManage&&<th>Aksi</th>}</tr></thead><tbody>{priceItems.map((x,i)=><tr key={String(x.id??i)}><td>{val(x,"product")}</td><td>{val(x,"variant")}</td><td>{val(x,"unit")}</td><td>{val(x,"min_qty")}</td><td>{val(x,"unit_price")}</td><td>{val(x,"discount_rate")}</td>{canManage&&<td><button className="table-action" type="button" onClick={()=>editPriceItem(x)}>Ubah</button></td>}</tr>)}</tbody></table>{!itemLoading&&priceItems.length===0&&<p className="empty-table">Belum ada item pada price list ini.</p>}</div>{canManage&&<form className="data-form" onSubmit={savePriceItem}><h3>{itemEditingId!==null?'Ubah item harga':'Tambah item harga'}</h3><label>Produk<select required value={itemForm.product_id} onChange={e=>setItemForm(x=>({...x,product_id:e.target.value,variant_id:""}))}><option value="">Pilih produk</option>{priceProducts.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label><label>Varian (opsional)<select value={itemForm.variant_id} onChange={e=>setItemForm(x=>({...x,variant_id:e.target.value}))}><option value="">Tanpa varian</option>{priceVariants.filter(x=>String(x.product_id)===itemForm.product_id).map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.sku)} — {String(x.variant_name??"")}</option>)}</select></label><label>Satuan<select required value={itemForm.unit_id} onChange={e=>setItemForm(x=>({...x,unit_id:e.target.value}))}><option value="">Pilih satuan</option>{priceUnits.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label><label>Qty minimum<input type="number" min="0" step="0.000001" value={itemForm.min_qty} onChange={e=>setItemForm(x=>({...x,min_qty:e.target.value}))}/></label><label>Harga satuan<input required type="number" min="0" step="0.000001" value={itemForm.unit_price} onChange={e=>setItemForm(x=>({...x,unit_price:e.target.value}))}/></label><label>Diskon (0–1)<input type="number" min="0" max="1" step="0.000001" value={itemForm.discount_rate} onChange={e=>setItemForm(x=>({...x,discount_rate:e.target.value}))}/></label><button className="primary-button" disabled={busy}>{busy?"Menyimpan...":itemEditingId!==null?"Simpan perubahan":"Simpan item harga"}</button>{itemEditingId!==null&&<button className="secondary-button" type="button" onClick={cancelPriceItemEdit}>Batal</button>}</form>}</>}</div>}
   {pagination.last_page>1&&<div className="pagination"><span>Halaman {pagination.current_page} dari {pagination.last_page} · {pagination.total} data</span><div><button type="button" disabled={pageNumber<=1||loading} onClick={()=>setPageNumber(v=>v-1)}>Sebelumnya</button><button type="button" disabled={pageNumber>=pagination.last_page||loading} onClick={()=>setPageNumber(v=>v+1)}>Berikutnya</button></div></div>}
   {canManage&&<form className="data-form" onSubmit={save}><h3>{editingId!==null?'Ubah':'Tambah'} {({customers:'pelanggan',customerGroups:'grup pelanggan',suppliers:'supplier',supplierGroups:'grup supplier',supplierProducts:'produk supplier',priceLists:'customer price list'} as const)[tab]}</h3>
    {['customerGroups','supplierGroups'].includes(tab)&&<><label>Kode<input required value={form.code??''} onChange={e=>set('code',e.target.value)}/></label><label>Nama<input required value={form.name??''} onChange={e=>set('name',e.target.value)}/></label></>}
    {tab==='customers'&&<><label>Kode pelanggan<input required value={form.code??''} onChange={e=>set('code',e.target.value)}/></label><label>Nama pelanggan<input required value={form.name??''} onChange={e=>set('name',e.target.value)}/></label><label>Grup pelanggan<select required value={form.customer_group_id??''} onChange={e=>set('customer_group_id',e.target.value)}><option value="">Pilih grup</option>{groups.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label><label>NPWP / Tax number<input value={form.tax_number??''} onChange={e=>set('tax_number',e.target.value)}/></label><label>Alamat tagihan<input value={form.billing_address??''} onChange={e=>set('billing_address',e.target.value)}/></label><label>Alamat pengiriman<input value={form.shipping_address??''} onChange={e=>set('shipping_address',e.target.value)}/></label><label>Email<input type="email" value={form.email??''} onChange={e=>set('email',e.target.value)}/></label><label>Telepon<input value={form.phone??''} onChange={e=>set('phone',e.target.value)}/></label><label>Limit kredit<input type="number" min="0" step="0.0001" value={form.credit_limit??'0'} onChange={e=>set('credit_limit',e.target.value)}/></label><label>Termin pembayaran (hari)<input value={form.payment_terms_days??'0'} onChange={e=>set('payment_terms_days',e.target.value)}/></label></>}
    {tab==='suppliers'&&<><label>Kode supplier<input required value={form.code??''} onChange={e=>set('code',e.target.value)}/></label><label>Nama supplier<input required value={form.name??''} onChange={e=>set('name',e.target.value)}/></label><label>Grup supplier<select required value={form.supplier_group_id??''} onChange={e=>set('supplier_group_id',e.target.value)}><option value="">Pilih grup</option>{groups.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label><label>NPWP / Tax number<input value={form.tax_number??''} onChange={e=>set('tax_number',e.target.value)}/></label><label>Alamat<textarea value={form.address??''} onChange={e=>set('address',e.target.value)}/></label><label>Email<input type="email" value={form.email??''} onChange={e=>set('email',e.target.value)}/></label><label>Telepon<input value={form.phone??''} onChange={e=>set('phone',e.target.value)}/></label><label>Termin pembayaran (hari)<input value={form.payment_terms_days??'0'} onChange={e=>set('payment_terms_days',e.target.value)}/></label></>}
    {tab==='supplierProducts'&&<>{editingId===null&&<><label>Supplier<select required value={form.supplier_id??''} onChange={e=>set('supplier_id',e.target.value)}><option value="">Pilih supplier</option>{suppliers.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label><label>Produk<select required value={form.product_id??''} onChange={e=>set('product_id',e.target.value)}><option value="">Pilih produk</option>{products.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label></>}<label>SKU supplier<input required value={form.supplier_sku??''} onChange={e=>set('supplier_sku',e.target.value)}/></label><label>Harga terakhir<input required type="number" min="0" step="0.0001" value={form.last_price??'0'} onChange={e=>set('last_price',e.target.value)}/></label><label>Lead time (hari)<input required type="number" min="0" value={form.lead_time_days??'0'} onChange={e=>set('lead_time_days',e.target.value)}/></label><label>Minimum order quantity<input required type="number" min="0" step="0.000001" value={form.min_order_qty??'0'} onChange={e=>set('min_order_qty',e.target.value)}/></label><label className="remember-option"><input type="checkbox" checked={form.is_preferred==='true'} onChange={e=>set('is_preferred',String(e.target.checked))}/> Supplier utama untuk produk</label></>}
    {tab==='priceLists'&&<><label>Kode price list<input required value={form.code??''} onChange={e=>set('code',e.target.value)}/></label><label>Nama price list<input required value={form.name??''} onChange={e=>set('name',e.target.value)}/></label><label>Mata uang<select required value={form.currency_id??''} onChange={e=>set('currency_id',e.target.value)}><option value="">Pilih mata uang</option>{currencies.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label><label>Berlaku mulai<input type="date" required value={form.valid_from??''} onChange={e=>set('valid_from',e.target.value)}/></label><label>Berlaku sampai<input type="date" required value={form.valid_until??''} onChange={e=>set('valid_until',e.target.value)}/></label></>}
    {['customerGroups','customers','supplierGroups','suppliers','priceLists'].includes(tab)&&<label>Status<select value={form.is_active??'1'} onChange={e=>set('is_active',e.target.value)}><option value="1">Aktif</option><option value="0">Nonaktif</option></select></label>}
    <button className="primary-button" disabled={busy}>{busy?'Menyimpan...':editingId!==null?'Simpan perubahan':'Simpan data'}</button>{editingId!==null&&<button className="secondary-button" type="button" onClick={cancelEdit}>Batal</button>}
   </form>}
  </>}
  {loading&&<p className="loading-note">Memuat data...</p>}
 </section>
}

type IdentityRole = {id:number;code:string;name:string;is_system:boolean;is_super_admin:boolean;permissions:IdentityPermission[];users_count?:number}
type IdentityPermission = {id:number;code:string;name:string;module:string}
type IdentityUser = {id:number;name:string;email:string;is_active:boolean;roles:IdentityRole[];branches:Row[];warehouses:Row[]}
function IdentityWorkspace({user}:{user:ApiUser}){
  const [tab,setTab]=useState<'users'|'roles'>('users')
  const [users,setUsers]=useState<IdentityUser[]>([])
  const [roles,setRoles]=useState<IdentityRole[]>([])
  const [permissions,setPermissions]=useState<IdentityPermission[]>([])
  const [branches,setBranches]=useState<Row[]>([])
  const [warehouses,setWarehouses]=useState<Row[]>([])
  const [editing,setEditing]=useState<number|null>(null)
  const [editingRole,setEditingRole]=useState<number|null>(null)
  const [name,setName]=useState('');const [email,setEmail]=useState('');const [password,setPassword]=useState('')
  const [roleIds,setRoleIds]=useState<number[]>([]);const [branchIds,setBranchIds]=useState<number[]>([]);const [warehouseIds,setWarehouseIds]=useState<number[]>([])
  const [roleCode,setRoleCode]=useState('');const [roleName,setRoleName]=useState('');const [description,setDescription]=useState('');const [permissionIds,setPermissionIds]=useState<number[]>([])
  const [active,setActive]=useState(true);const [busy,setBusy]=useState(false);const [loading,setLoading]=useState(false);const [error,setError]=useState('');const [notice,setNotice]=useState('')
  const canViewUsers=user.is_super_admin||user.permissions.includes('identity.users.view')
  const canManageUsers=user.is_super_admin||user.permissions.includes('identity.users.manage')
  const canViewRoles=user.is_super_admin||user.permissions.includes('identity.roles.view')
  const canManageRoles=user.is_super_admin||user.permissions.includes('identity.roles.manage')
  const load=useCallback(async()=>{
    setLoading(true);setError('')
    try{
      const tasks:Promise<void>[]=[]
      if(canViewUsers)tasks.push(api('/api/v1/identity/users').then(r=>setUsers((r.data as IdentityUser[])??[])))
      if(canViewRoles)tasks.push(Promise.all([api('/api/v1/identity/roles'),api('/api/v1/identity/permissions')]).then(([a,b])=>{setRoles(((a.data as {roles:IdentityRole[]}).roles)??[]);setPermissions(((b.data as {permissions:IdentityPermission[]}).permissions)??[])}))
      if(canManageUsers)tasks.push(api('/api/v1/identity/scopes').then(r=>{const d=r.data as {branches:Row[];warehouses:Row[]};setBranches(d.branches??[]);setWarehouses(d.warehouses??[])}))
      await Promise.all(tasks)
    }catch(e){setError(e instanceof Error?e.message:'Gagal memuat administrasi akses.')}
    finally{setLoading(false)}
  },[canViewUsers,canViewRoles,canManageUsers])
  useEffect(()=>{void load()},[load])
  function resetUser(){setEditing(null);setName('');setEmail('');setPassword('');setRoleIds([]);setBranchIds([]);setWarehouseIds([]);setActive(true)}
  function editUser(row:IdentityUser){setEditing(row.id);setName(row.name);setEmail(row.email);setPassword('');setRoleIds(row.roles.map(x=>x.id));setBranchIds(row.branches.map(x=>Number(x.id)));setWarehouseIds(row.warehouses.map(x=>Number(x.id)));setActive(row.is_active)}
  function editRole(row:IdentityRole){setEditingRole(row.id);setRoleCode(row.code);setRoleName(row.name);setDescription('');setPermissionIds(row.permissions.map(x=>x.id))}
  async function saveUser(e:FormEvent){e.preventDefault();setBusy(true);setError('');setNotice('');try{const payload={name,email,...(password?{password}:{}),is_active:active,role_ids:roleIds,branch_ids:branchIds,warehouse_ids:warehouseIds};await api(editing?'/api/v1/identity/users/'+editing:'/api/v1/identity/users',{method:editing?'PATCH':'POST',body:JSON.stringify(payload)});resetUser();setNotice('Data pengguna berhasil disimpan.');await load()}catch(x){setError(x instanceof Error?x.message:'Gagal menyimpan pengguna.')}finally{setBusy(false)}}
  async function saveRole(e:FormEvent){e.preventDefault();setBusy(true);setError('');setNotice('');try{const payload={code:roleCode,name:roleName,description,permission_ids:permissionIds};await api(editingRole?'/api/v1/identity/roles/'+editingRole:'/api/v1/identity/roles',{method:editingRole?'PATCH':'POST',body:JSON.stringify(payload)});setEditingRole(null);setRoleCode('');setRoleName('');setDescription('');setPermissionIds([]);setNotice('Role berhasil disimpan.');await load()}catch(x){setError(x instanceof Error?x.message:'Gagal menyimpan role.')}finally{setBusy(false)}}
  const toggle=(values:number[],id:number,set:(v:number[])=>void)=>set(values.includes(id)?values.filter(x=>x!==id):[...values,id])
  const delegableRoles=roles.filter(role=>user.is_super_admin||( !role.is_super_admin && role.permissions.every(permission=>user.permissions.includes(permission.code))))
  const delegablePermissions=permissions.filter(permission=>user.is_super_admin||user.permissions.includes(permission.code))
  return <section className="workspace-card">
    <div className="workspace-tabs"><button type="button" className={tab==='users'?'workspace-tab selected':'workspace-tab'} onClick={()=>setTab('users')} disabled={!canViewUsers}>Pengguna</button><button type="button" className={tab==='roles'?'workspace-tab selected':'workspace-tab'} onClick={()=>setTab('roles')} disabled={!canViewRoles}>Role & Permission</button></div>
    <div className="workspace-toolbar"><div><h2>{tab==='users'?'Administrasi pengguna':'Role & permission'}</h2><p>Pengelolaan identitas, hak akses, cabang, dan gudang.</p></div><button className="secondary-button" type="button" onClick={()=>void load()}>Muat ulang</button></div>
    {error&&<div className="form-error" role="alert">{error}</div>}{notice&&<div className="form-notice" role="status">{notice}</div>}
    {tab==='users'&&<>
      <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Nama</th><th>Email</th><th>Role</th><th>Cabang</th><th>Status</th>{canManageUsers&&<th>Aksi</th>}</tr></thead><tbody>{users.map(row=><tr key={row.id}><td>{row.name}</td><td>{row.email}</td><td>{row.roles.map(x=>x.name).join(', ')||'—'}</td><td>{row.branches.map(x=>String(x.code)).join(', ')||'—'}</td><td>{row.is_active?'Aktif':'Nonaktif'}</td>{canManageUsers&&<td><button className="table-action" type="button" onClick={()=>editUser(row)}>Ubah</button></td>}</tr>)}</tbody></table>{!loading&&users.length===0&&<p className="empty-table">Belum ada pengguna.</p>}</div>
      {canManageUsers&&<form className="data-form" onSubmit={saveUser}><h3>{editing?'Ubah pengguna':'Tambah pengguna'}</h3><label>Nama<input required value={name} onChange={e=>setName(e.target.value)}/></label><label>Email<input type="email" required value={email} onChange={e=>setEmail(e.target.value)}/></label><label>{editing?'Kata sandi baru (opsional)':'Kata sandi (minimal 12 karakter)'}<input type="password" minLength={12} required={!editing} value={password} onChange={e=>setPassword(e.target.value)}/></label><label>Status<select value={active?'1':'0'} onChange={e=>setActive(e.target.value==='1')}><option value="1">Aktif</option><option value="0">Nonaktif</option></select></label><fieldset className="identity-checks"><legend>Role</legend>{delegableRoles.map(x=><label key={x.id}><input type="checkbox" checked={roleIds.includes(x.id)} onChange={()=>toggle(roleIds,x.id,setRoleIds)}/>{x.name}</label>)}</fieldset><fieldset className="identity-checks"><legend>Akses cabang</legend>{branches.map(x=><label key={String(x.id)}><input type="checkbox" checked={branchIds.includes(Number(x.id))} onChange={()=>toggle(branchIds,Number(x.id),setBranchIds)}/>{String(x.code)} — {String(x.name)}</label>)}</fieldset><fieldset className="identity-checks"><legend>Akses gudang</legend>{warehouses.map(x=><label key={String(x.id)}><input type="checkbox" checked={warehouseIds.includes(Number(x.id))} onChange={()=>toggle(warehouseIds,Number(x.id),setWarehouseIds)}/>{String(x.code)} — {String(x.name)}</label>)}</fieldset><button className="primary-button" disabled={busy}>{busy?'Menyimpan...':'Simpan pengguna'}</button>{editing!==null&&<button className="secondary-button" type="button" onClick={resetUser}>Batal</button>}</form>}
    </>}
    {tab==='roles'&&<>
      <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Role</th><th>Kode</th><th>Jenis</th><th>Permission</th>{canManageRoles&&<th>Aksi</th>}</tr></thead><tbody>{roles.map(row=><tr key={row.id}><td>{row.name}</td><td>{row.code}</td><td>{row.is_super_admin?'Super admin':row.is_system?'Sistem':'Kustom'}</td><td>{row.permissions.length}</td>{canManageRoles&&<td>{!row.is_system&&!row.is_super_admin&&<button className="table-action" type="button" onClick={()=>editRole(row)}>Ubah</button>}</td>}</tr>)}</tbody></table></div>
      {canManageRoles&&<form className="data-form" onSubmit={saveRole}><h3>{editingRole?'Ubah role':'Tambah role'}</h3><label>Kode role<input required value={roleCode} onChange={e=>setRoleCode(e.target.value)}/></label><label>Nama role<input required value={roleName} onChange={e=>setRoleName(e.target.value)}/></label><label>Deskripsi<textarea value={description} onChange={e=>setDescription(e.target.value)}/></label><fieldset className="identity-checks"><legend>Permission</legend>{delegablePermissions.map(x=><label key={x.id}><input type="checkbox" checked={permissionIds.includes(x.id)} onChange={()=>toggle(permissionIds,x.id,setPermissionIds)}/><span><strong>{x.name}</strong><small>{x.code}</small></span></label>)}</fieldset><button className="primary-button" disabled={busy}>{busy?'Menyimpan...':'Simpan role'}</button>{editingRole!==null&&<button className="secondary-button" type="button" onClick={()=>setEditingRole(null)}>Batal</button>}</form>}
    </>}
    {loading&&<p className="loading-note">Memuat data...</p>}
  </section>
}


type OrderLine = { product_id:string; variant_id:string; qty_ordered:string; unit_id:string; unit_price:string; discount_rate:string }
function SalesPurchasingWorkspace({user,page}:{user:ApiUser;page:'Penjualan'|'Pembelian'}){
 const sales=page==='Penjualan'
 const permission=sales?'sales.orders':'purchasing.orders'
 const canView=user.is_super_admin||user.permissions.includes(permission+'.view')
 const canManage=user.is_super_admin||user.permissions.includes(permission+'.manage')
 const canSubmitApproval=user.is_super_admin||user.permissions.includes('workflow.requests.submit')
 const endpoint=sales?'/api/v1/sales/orders':'/api/v1/purchasing/orders'
 const [rows,setRows]=useState<Row[]>([]),[branches,setBranches]=useState<Row[]>([]),[partners,setPartners]=useState<Row[]>([]),[products,setProducts]=useState<Row[]>([]),[variants,setVariants]=useState<Row[]>([]),[units,setUnits]=useState<Row[]>([]),[currencies,setCurrencies]=useState<Row[]>([])
 const [form,setForm]=useState({branch_id:'',partner_id:'',order_date:new Date().toISOString().slice(0,10),expected_date:new Date().toISOString().slice(0,10),currency_id:'',exchange_rate:'1'})
 const emptyLine=():OrderLine=>({product_id:'',variant_id:'',qty_ordered:'1',unit_id:'',unit_price:'0',discount_rate:'0'})
 const [items,setItems]=useState<OrderLine[]>([emptyLine()])
 const pendingIdempotency=useRef<{signature:string;key:string}|null>(null)
 const pendingApprovalKeys=useRef<Record<string,{signature:string;key:string}>>({})
 const [loading,setLoading]=useState(false),[busy,setBusy]=useState(false),[error,setError]=useState(''),[notice,setNotice]=useState(''),[variantsUnavailable,setVariantsUnavailable]=useState(false)
 const load=useCallback(async()=>{
  if(!canView)return
  setLoading(true);setError('')
  try{
   setVariantsUnavailable(false)
   const variantRequest=sales?api('/api/v1/master-data/variants').catch(()=>{setVariantsUnavailable(true);return {data:[] as Row[]}}):Promise.resolve({data:[] as Row[]})
   const [orders,b,c,p,v,u,cur]=await Promise.all([api(endpoint),api('/api/v1/organization/branches'),api(sales?'/api/v1/master-data/customers':'/api/v1/master-data/suppliers'),api('/api/v1/master-data/products'),variantRequest,api('/api/v1/master-data/units'),api('/api/v1/organization/currencies')])
   setRows(Array.isArray(orders.data)?orders.data as Row[]:[])
   setBranches((Array.isArray(b.data)?b.data as Row[]:[]).filter(x=>x.is_active))
   setPartners((Array.isArray(c.data)?c.data as Row[]:[]).filter(x=>x.is_active))
   setProducts((Array.isArray(p.data)?p.data as Row[]:[]).filter(x=>x.is_active&&(sales?x.is_sellable:x.is_purchasable)))
   setVariants(Array.isArray(v.data)?v.data as Row[]:[])
   setUnits((Array.isArray(u.data)?u.data as Row[]:[]).filter(x=>x.is_active))
   setCurrencies((Array.isArray(cur.data)?cur.data as Row[]:[]).filter(x=>x.is_active))
  }catch(e){setError(e instanceof Error?e.message:'Gagal memuat transaksi dan referensi.')}
  finally{setLoading(false)}
 },[endpoint,sales,canView])
 useEffect(()=>{void load()},[load])
 const updateLine=(index:number,key:keyof OrderLine,value:string)=>setItems(v=>v.map((line,i)=>i===index?{...line,[key]:value}:line))
 const estimate=items.reduce((sum,line)=>sum+(Number(line.qty_ordered||0)*Number(line.unit_price||0)*(1-Number(line.discount_rate||0)/100)),0)
 async function save(e:FormEvent){
  e.preventDefault();setBusy(true);setError('');setNotice('')
  try{
   const payload:Record<string,unknown>={branch_id:Number(form.branch_id),[sales?'customer_id':'supplier_id']:Number(form.partner_id),order_date:form.order_date,currency_id:Number(form.currency_id),exchange_rate:form.exchange_rate,items:items.map(line=>({product_id:Number(line.product_id),...(sales&&line.variant_id?{variant_id:Number(line.variant_id)}:{}),qty_ordered:line.qty_ordered,unit_id:Number(line.unit_id),unit_price:line.unit_price,discount_rate:line.discount_rate}))}
   if(!sales)payload.expected_date=form.expected_date
   const body=JSON.stringify(payload)
   if(!pendingIdempotency.current||pendingIdempotency.current.signature!==body){
    pendingIdempotency.current={signature:body,key:crypto.randomUUID()}
   }
   await api(endpoint,{method:'POST',body,headers:{'Idempotency-Key':pendingIdempotency.current.key}})
   pendingIdempotency.current=null
   setItems([emptyLine()]);setNotice('Draft berhasil disimpan. Total akhir dikonfirmasi oleh server.');await load()
  }catch(e){setError(e instanceof Error?e.message:'Gagal menyimpan draft.')}
  finally{setBusy(false)}
 }
 async function submitApproval(row:Row){
  const id=String(row.id??'');if(!id)return
  const payload={document_type:sales?'sales_order':'purchase_order',document_id:id,branch_id:Number(row.branch_id),amount:String(row.grand_total??'0'),currency_id:Number(row.currency_id)}
  const body=JSON.stringify(payload);const previous=pendingApprovalKeys.current[id]
  if(!previous||previous.signature!==body)pendingApprovalKeys.current[id]={signature:body,key:crypto.randomUUID()}
  setBusy(true);setError('');setNotice('')
  try{await api('/api/v1/workflow/approval-requests',{method:'POST',body,headers:{'Idempotency-Key':pendingApprovalKeys.current[id].key}});delete pendingApprovalKeys.current[id];setNotice(`Dokumen ${String(row.document_no??id)} berhasil diajukan untuk approval.`);await load()}
  catch(cause){setError(cause instanceof Error?cause.message:'Gagal mengajukan approval.')}
  finally{setBusy(false)}
 }
 const money=(v:unknown)=>Number(v??0).toLocaleString('id-ID',{minimumFractionDigits:2,maximumFractionDigits:4})
 return <section className="workspace-card">
  <div className="workspace-toolbar"><div><h2>{sales?'Sales Order':'Purchase Order'}</h2><p>Dokumen draft dengan satu header dan beberapa baris item. Perhitungan final dilakukan oleh server.</p></div><button className="secondary-button" type="button" onClick={()=>void load()}>Muat ulang</button></div>
  {error&&<div className="form-error" role="alert">{error}</div>}{notice&&<div className="form-notice" role="status">{notice}</div>}
  {variantsUnavailable&&sales&&<div className="form-notice" role="status">Daftar varian tidak dapat dimuat. Pastikan akun memiliki permission master-data.products.view; transaksi tetap dapat dibuat tanpa memilih varian.</div>}
  {!canView?<div className="empty-table">Akun tidak memiliki izin melihat transaksi ini.</div>:<>
   <div className="data-table-wrap"><table className="data-table"><thead><tr><th>Nomor draft</th><th>Tanggal</th><th>{sales?'Pelanggan':'Supplier'}</th><th>Cabang</th><th>Baris</th><th>Total</th><th>Status</th>{canSubmitApproval&&<th>Aksi</th>}</tr></thead><tbody>{rows.map((r,i)=><tr key={String(r.id??i)}><td>{String(r.document_no??'—')}</td><td>{String(r.order_date??'—')}</td><td>{String(((sales?r.customer:r.supplier) as Row|undefined)?.name??'—')}</td><td>{String((r.branch as Row|undefined)?.name??'—')}</td><td>{Array.isArray(r.items)?r.items.length:0}</td><td>{money(r.grand_total)}</td><td>{String(r.status??'—')}</td>{canSubmitApproval&&<td>{r.status==='draft'?<button className="table-action" type="button" disabled={busy} onClick={()=>void submitApproval(r)}>Ajukan approval</button>:'—'}</td>}</tr>)}</tbody></table>{!loading&&rows.length===0&&<p className="empty-table">Belum ada dokumen.</p>}</div>
   {canManage&&<form className="order-form" onSubmit={save}>
    <h3>Buat {sales?'Sales Order':'Purchase Order'} draft</h3>
    <label>Cabang<select required value={form.branch_id} onChange={e=>setForm(v=>({...v,branch_id:e.target.value}))}><option value="">Pilih cabang</option>{branches.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label>
    <label>{sales?'Pelanggan':'Supplier'}<select required value={form.partner_id} onChange={e=>setForm(v=>({...v,partner_id:e.target.value}))}><option value="">Pilih {sales?'pelanggan':'supplier'}</option>{partners.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label>
    <label>Tanggal order<input type="date" required value={form.order_date} onChange={e=>setForm(v=>({...v,order_date:e.target.value}))}/></label>
    {!sales&&<label>Perkiraan penerimaan<input type="date" min={form.order_date} required value={form.expected_date} onChange={e=>setForm(v=>({...v,expected_date:e.target.value}))}/></label>}
    <label>Mata uang<select required value={form.currency_id} onChange={e=>setForm(v=>({...v,currency_id:e.target.value}))}><option value="">Pilih mata uang</option>{currencies.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label>
    <label>Kurs<input type="number" min="0.00000001" step="0.00000001" required value={form.exchange_rate} onChange={e=>setForm(v=>({...v,exchange_rate:e.target.value}))}/></label>
    <div className="order-lines"><div className="order-lines-heading"><h4>Item transaksi</h4><button className="secondary-button" type="button" onClick={()=>setItems(v=>[...v,emptyLine()])}>Tambah baris</button></div>
     {items.map((line,index)=><div className="order-line" key={index}>
      <label>Produk<select required value={line.product_id} onChange={e=>{const product=products.find(x=>String(x.id)===e.target.value);updateLine(index,'product_id',e.target.value);updateLine(index,'unit_id',String(product?.base_unit_id??''));}}><option value="">Pilih produk</option>{products.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label>
      {sales&&<label>Varian<select value={line.variant_id} onChange={e=>updateLine(index,'variant_id',e.target.value)}><option value="">Tanpa varian</option>{variants.filter(x=>Number(x.product_id)===Number(line.product_id)&&x.is_active).map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.sku)} — {String(x.variant_name)}</option>)}</select></label>}
      <label>Qty<input type="number" min="0.000001" step="0.000001" required value={line.qty_ordered} onChange={e=>updateLine(index,'qty_ordered',e.target.value)}/></label>
      <label>Satuan<select required value={line.unit_id} onChange={e=>updateLine(index,'unit_id',e.target.value)}><option value="">Pilih satuan</option>{units.map(x=><option key={String(x.id)} value={String(x.id)}>{String(x.code)} — {String(x.name)}</option>)}</select></label>
      <label>Harga satuan<input type="number" min="0" step="0.0001" required value={line.unit_price} onChange={e=>updateLine(index,'unit_price',e.target.value)}/></label>
      <label>Diskon (%)<input type="number" min="0" max="100" step="0.0001" value={line.discount_rate} onChange={e=>updateLine(index,'discount_rate',e.target.value)}/></label>
      <button className="table-action" type="button" disabled={items.length===1} onClick={()=>setItems(v=>v.filter((_,i)=>i!==index))}>Hapus baris</button>
     </div>)}
    </div>
    <div className="order-summary"><span>Estimasi subtotal</span><strong>{money(estimate)}</strong><small>Pajak belum dihitung sampai keputusan DEC-003 ditetapkan. Nilai final berasal dari respons server.</small></div>
    <button className="primary-button" disabled={busy}>{busy?'Menyimpan...':'Simpan draft'}</button>
   </form>}
  </>}
  {loading&&<p className="loading-note">Memuat data...</p>}
 </section>
}

function ApprovalWorkspace({user}:{user:ApiUser}){
 const canInbox=user.is_super_admin||user.permissions.includes('workflow.requests.inbox')
 const canViewDefinitions=user.is_super_admin||user.permissions.includes('workflow.definitions.view')
 const canManageDefinitions=user.is_super_admin||user.permissions.includes('workflow.definitions.manage')
 const canSeeRoles=user.is_super_admin||user.permissions.includes('identity.roles.view')
 const [tab,setTab]=useState<'inbox'|'definitions'>('inbox')
 const [tasks,setTasks]=useState<Row[]>([]),[definitions,setDefinitions]=useState<Row[]>([]),[roles,setRoles]=useState<Row[]>([])
 const [comments,setComments]=useState<Record<string,string>>({})
 const [loading,setLoading]=useState(false),[busy,setBusy]=useState(false),[error,setError]=useState(''),[notice,setNotice]=useState('')
 const [versionFor,setVersionFor]=useState<number|null>(null)
 const [form,setForm]=useState({code:'',name:'',document_type:'sales_order',role_id:'',branch_id:'',approval_mode:'serial',prevent_self_approval:true})
 const load=useCallback(async()=>{
  setLoading(true);setError('');
  try{
   const requests:Promise<ApiResult>[]=[]
   if(canInbox)requests.push(api('/api/v1/workflow/approval-inbox'))
   if(canViewDefinitions)requests.push(api('/api/v1/workflow/definitions'))
   if(canManageDefinitions&&canSeeRoles)requests.push(api('/api/v1/identity/roles'))
   const results=await Promise.all(requests);let index=0
   if(canInbox){const result=results[index++];const page=result.data as {data?:Row[]}|undefined;setTasks(Array.isArray(page?.data)?page.data:[])}else setTasks([])
   if(canViewDefinitions){const result=results[index++];const page=result.data as {data?:Row[]}|undefined;setDefinitions(Array.isArray(page?.data)?page.data:[])}else setDefinitions([])
   if(canManageDefinitions&&canSeeRoles){const result=results[index++];const data=result.data as {roles?:Row[]}|undefined;setRoles(Array.isArray(data?.roles)?data.roles:[])}else setRoles([])
  }catch(cause){setError(cause instanceof Error?cause.message:'Gagal memuat data approval.')}
  finally{setLoading(false)}
 },[canInbox,canViewDefinitions,canManageDefinitions,canSeeRoles])
 useEffect(()=>{void load()},[load])
 async function decide(task:Row,action:'approve'|'reject'|'request-changes'){
  const request=task.approval_request as Row|undefined;const id=Number(request?.id);if(!id)return
  const comment=comments[String(task.id)]??''
  if(action!=='approve'&&!comment.trim()){setError('Komentar wajib diisi untuk menolak atau meminta revisi.');return}
  const actionLabel=action==='approve'?'menyetujui':action==='reject'?'menolak':'meminta revisi atas'
  if(!window.confirm(`Anda akan ${actionLabel} dokumen ${String(request?.document_type??'')} #${String(request?.document_id??'')}. Lanjutkan?`))return
  setBusy(true);setError('');setNotice('')
  try{await api(`/api/v1/workflow/approval-requests/${id}/${action}`,{method:'POST',body:JSON.stringify({comment})});setNotice('Keputusan approval berhasil dicatat.');await load()}
  catch(cause){setError(cause instanceof Error?cause.message:'Gagal mencatat keputusan approval.')}
  finally{setBusy(false)}
 }
 async function publishVersion(versionId:number){
  if(!window.confirm('Publikasikan versi workflow ini? Versi yang dipublikasikan tidak dapat diubah; perubahan berikutnya harus melalui versi baru.'))return
  setBusy(true);setError('');setNotice('')
  try{await api(`/api/v1/workflow/versions/${versionId}/publish`,{method:'POST'});setNotice('Workflow berhasil dipublikasikan.');await load()}
  catch(cause){setError(cause instanceof Error?cause.message:'Gagal mempublikasikan workflow.')}
  finally{setBusy(false)}
 }
 function resetForm(){setVersionFor(null);setForm({code:'',name:'',document_type:'sales_order',role_id:'',branch_id:'',approval_mode:'serial',prevent_self_approval:true})}
 async function saveDefinition(event:FormEvent){
  event.preventDefault();setBusy(true);setError('');setNotice('')
  try{
   const creatingVersion=versionFor!==null
   const step={step_no:1,name:'Persetujuan',approval_mode:form.approval_mode,approver_type:'role',approver_role_id:Number(form.role_id),...(form.branch_id?{branch_id:Number(form.branch_id)}:{}),is_required:true}
   const payload=versionFor===null?{code:form.code,name:form.name,document_type:form.document_type,prevent_self_approval:form.prevent_self_approval,steps:[step]}:{prevent_self_approval:form.prevent_self_approval,steps:[step]}
   const endpoint=versionFor===null?'/api/v1/workflow/definitions':`/api/v1/workflow/definitions/${versionFor}/versions`
   await api(endpoint,{method:'POST',body:JSON.stringify(payload),headers:{'Idempotency-Key':crypto.randomUUID()}})
   resetForm();setNotice(creatingVersion?'Versi workflow baru berhasil dibuat sebagai draft.':'Workflow berhasil dibuat sebagai draft.');await load()
  }catch(cause){setError(cause instanceof Error?cause.message:'Gagal menyimpan konfigurasi workflow.')}
  finally{setBusy(false)}
 }
 const money=(value:unknown)=>Number(value??0).toLocaleString('id-ID',{minimumFractionDigits:2,maximumFractionDigits:4})
 return <section className="workspace-card">
  <div className="workspace-tabs" role="tablist">
   <button type="button" className={tab==='inbox'?'workspace-tab selected':'workspace-tab'} onClick={()=>setTab('inbox')}>Kotak Approval</button>
   <button type="button" className={tab==='definitions'?'workspace-tab selected':'workspace-tab'} onClick={()=>setTab('definitions')}>Konfigurasi Workflow</button>
  </div>
  <div className="workspace-toolbar"><div><h2>{tab==='inbox'?'Tugas approval saya':'Workflow approval'}</h2><p>{tab==='inbox'?'Dokumen yang menunggu keputusan Anda.':'Definisi dan versi workflow yang berlaku untuk jenis dokumen.'}</p></div><button className="secondary-button" type="button" onClick={()=>void load()} disabled={loading}>Muat ulang</button></div>
  {error&&<div className="form-error" role="alert">{error}</div>}{notice&&<div className="form-notice" role="status">{notice}</div>}
  {tab==='inbox'&&(!canInbox?<div className="empty-table">Akun tidak memiliki izin melihat kotak approval.</div>:<div className="approval-task-list">
   {tasks.map(task=>{const request=task.approvalRequest as Row|undefined;const id=String(task.id);return <article className="approval-task" key={id}>
    <div className="approval-task-heading"><div><span className="approval-kicker">{String(request?.document_type??'Dokumen')}</span><h3>{String(request?.document_id??'—')}</h3></div><span className="status-pill waiting">Menunggu keputusan</span></div>
    <div className="approval-task-meta"><span>Level {String(task.step_no??'—')} · {String(task.step_name??'Persetujuan')}</span><strong>{money(request?.amount)} · Currency ID {String(request?.currency_id??'—')}</strong><span>Diajukan oleh ID pengguna {String(request?.submitted_by??'—')}</span><span>Waktu pengajuan: {request?.submitted_at?new Date(String(request.submitted_at)).toLocaleString('id-ID'):'—'}</span></div>
    <label className="approval-comment">Komentar keputusan<textarea rows={2} value={comments[id]??''} onChange={event=>setComments(value=>({...value,[id]:event.target.value}))} placeholder="Tambahkan catatan untuk keputusan ini..."/></label>
    <div className="approval-actions"><button className="primary-button" type="button" disabled={busy} onClick={()=>void decide(task,'approve')}>Setujui</button><button className="secondary-button" type="button" disabled={busy} onClick={()=>void decide(task,'request-changes')}>Minta revisi</button><button className="danger-button" type="button" disabled={busy} onClick={()=>void decide(task,'reject')}>Tolak</button></div>
   </article>})}
   {!loading&&tasks.length===0&&<p className="empty-table">Tidak ada tugas approval yang menunggu keputusan.</p>}
  </div>)}
  {tab==='definitions'&&(!canViewDefinitions?<div className="empty-table">Akun tidak memiliki izin melihat konfigurasi workflow.</div>:<><div className="data-table-wrap"><table className="data-table"><thead><tr><th>Kode</th><th>Nama workflow</th><th>Jenis dokumen</th><th>Versi</th><th>Status</th>{canManageDefinitions&&<th>Aksi</th>}</tr></thead><tbody>{definitions.map(definition=>{const versions=Array.isArray(definition.versions)?definition.versions as Row[]:[];const latest=[...versions].sort((a,b)=>Number(b.version_no)-Number(a.version_no))[0];return <tr key={String(definition.id)}><td>{String(definition.code??'—')}</td><td>{String(definition.name??'—')}</td><td>{String(definition.document_type??'—')}</td><td>{latest?`v${String(latest.version_no)}`:'—'}</td><td>{String(latest?.status??'Belum dibuat')}</td>{canManageDefinitions&&<td>{latest?.status==='draft'&&<button className="table-action" type="button" disabled={busy} onClick={()=>void publishVersion(Number(latest.id))}>Publikasikan</button>}{latest?.status==='published'&&<button className="table-action" type="button" onClick={()=>{setVersionFor(Number(definition.id));setForm(value=>({...value,code:String(definition.code??''),name:String(definition.name??''),document_type:String(definition.document_type??'sales_order')}));setError('');setNotice('')}}>Buat versi baru</button>}</td>}</tr>})}</tbody></table>{!loading&&definitions.length===0&&<p className="empty-table">Belum ada definisi workflow.</p>}</div>
   {canManageDefinitions&&<form className="data-form workflow-form" onSubmit={saveDefinition}><h3>{versionFor===null?'Buat workflow baru':'Buat versi workflow baru'}</h3>
    {versionFor===null&&<><label>Kode workflow<input required maxLength={80} value={form.code} onChange={e=>setForm(v=>({...v,code:e.target.value}))}/></label><label>Nama workflow<input required maxLength={150} value={form.name} onChange={e=>setForm(v=>({...v,name:e.target.value}))}/></label><label>Jenis dokumen<select value={form.document_type} onChange={e=>setForm(v=>({...v,document_type:e.target.value}))}><option value="sales_order">Sales Order</option><option value="purchase_order">Purchase Order</option></select></label></>}
    <label>Role approver<select required value={form.role_id} onChange={e=>setForm(v=>({...v,role_id:e.target.value}))}><option value="">Pilih role</option>{roles.filter(role=>!role.is_super_admin).map(role=><option key={String(role.id)} value={String(role.id)}>{String(role.code)} — {String(role.name)}</option>)}</select></label>
    <label>Cabang khusus (opsional)<input type="number" min="1" value={form.branch_id} onChange={e=>setForm(v=>({...v,branch_id:e.target.value}))}/></label>
    <label>Mode approval<select value={form.approval_mode} onChange={e=>setForm(v=>({...v,approval_mode:e.target.value}))}><option value="serial">Serial</option><option value="parallel">Parallel</option></select></label>
    <label className="approval-self-option"><input type="checkbox" checked={form.prevent_self_approval} onChange={e=>setForm(v=>({...v,prevent_self_approval:e.target.checked}))}/> Cegah pembuat dokumen menyetujui dokumennya sendiri</label>
    <div className="workflow-form-actions"><button className="primary-button" disabled={busy||!canSeeRoles||roles.length===0}>{busy?'Menyimpan...':versionFor===null?'Buat draft workflow':'Buat draft versi'}</button>{versionFor!==null&&<button className="secondary-button" type="button" onClick={resetForm}>Batal</button>}</div>
    {!canSeeRoles&&<p className="field-hint">Untuk memilih approver, akun juga memerlukan permission identity.roles.view.</p>}
   </form>}
  </>)}
  {loading&&<p className="loading-note">Memuat data approval...</p>}
 </section>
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
      {page==='Master Data'?<><MasterDataWorkspace user={user}/><CommercialMasterDataWorkspace user={user}/></>:page==='Penjualan'||page==='Pembelian'?<SalesPurchasingWorkspace user={user} page={page}/>:page==='Approval'?<ApprovalWorkspace user={user}/>:isOrg?<OrganizationWorkspace key={page} page={page} user={user}/>:page==='Pengguna & Akses'?<IdentityWorkspace user={user}/>:page==='Ringkasan'?<><section className="welcome-panel"><div className="welcome-copy"><span className="welcome-kicker">SELAMAT DATANG</span><h2>Fondasi ERP sedang disiapkan.</h2><p>Konfigurasi organisasi dan master data kini dapat dikelola melalui menu terkait. Modul transaksi akan diaktifkan mengikuti dependensi bisnis.</p></div><div className="welcome-art" aria-hidden="true"><div className="art-square square-one"/><div className="art-square square-two"/><div className="art-square square-three"/><div className="art-core">E</div></div></section><div className="section-title"><div><h2>Area kerja</h2><p>Pilih modul untuk melanjutkan konfigurasi.</p></div></div><section className="module-grid">{nav.slice(1).map(item=><button className="module-card" key={item.label} onClick={()=>setPage(item.label)}><span className="module-icon">{item.icon}</span><span className="module-name">{item.label}</span><span className="module-status">{['Organisasi','Master Data','Keuangan'].includes(item.label)?'Konfigurasi tersedia':'Belum diimplementasikan'}</span><span className="module-arrow">↗</span></button>)}</section></>:<section className="empty-module"><span className="empty-icon">◫</span><h2>{page} belum tersedia</h2><p>Modul ini belum memiliki proses bisnis atau data produksi. Implementasi mengikuti urutan dependensi pada Development Registry.</p><button className="back-button" onClick={()=>setPage('Ringkasan')}>Kembali ke ringkasan</button></section>}
      <footer className="page-footer"><span>ERP Single Company</span><span>Platform internal · {new Date().getFullYear()}</span></footer>
    </div></main></div>
}
export default App
