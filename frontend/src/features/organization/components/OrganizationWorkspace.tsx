import { useState } from 'react'
import type { FormEvent } from 'react'
import type { ApiUser, Row, Profile, Field } from '../types/organization'
import { useOrganizationLoader } from '../hooks/useOrganizationLoader'
import { modules } from '../config/organizationModules'
import { updateOrganizationProfile, saveOrganizationResource, createFinancialPeriod, organizationProfileFromResponse } from '../api/organizationApi'


export function OrganizationWorkspace({ page, user, initialTab, showTabs=true }: { page: string; user: ApiUser; initialTab?: string; showTabs?: boolean }) {
  const [tab,setTab]=useState(initialTab ?? (page==='Organisasi'?'profile':'branches'))
  const [profile,setProfile]=useState<Profile>({})
  const [rows,setRows]=useState<Row[]>([])
  const [branches,setBranches]=useState<Row[]>([])
  const [currencies,setCurrencies]=useState<Row[]>([])
  const [financialYears,setFinancialYears]=useState<Row[]>([])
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
  const visiblePeriods=tab==='periods'&&selectedYear?periods:[]
  const canManage=config?allowed(config.manage):allowed('organization.profile.manage')
  const load=useOrganizationLoader({tab,pageNumber,config,setProfile,setRows,setPagination,setLoading,setError,setNotice,setBranches,setCurrencies,financialYears,setFinancialYears,selectedYear,setPeriods})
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
        const result=await updateOrganizationProfile(payload)
        setProfile(organizationProfileFromResponse(result.data))
      }else if(config){
        const payload:Record<string,unknown>={...form}
        for(const key of ['branch_id','financial_year_id','from_currency_id','to_currency_id','decimal_places','next_number','padding','is_active'])if(payload[key]!==undefined&&payload[key]!=='')payload[key]=Number(payload[key])
        const method=editing!==null?'PATCH':'POST'
        const endpoint=editing!==null?`${config.endpoint}/${editing}`:config.endpoint
        await saveOrganizationResource(endpoint,method,payload)
        cancelEdit()
      }else if(tab==='periods'&&selectedYear){
        await createFinancialPeriod(selectedYear,form)
        setForm({})
      }
      setNotice('Perubahan berhasil disimpan.')
      await load()
    }catch(cause){setError(cause instanceof Error?cause.message:'Gagal menyimpan data.')}
    finally{setBusy(false)}
  }
  const tabs=[['profile','Profil perusahaan'],['branches','Cabang'],['warehouses','Gudang'],['currencies','Mata uang'],['rates','Kurs'],['years','Tahun buku'],['periods','Periode buku'],['sequences','Nomor dokumen']] as const
  const visibleTabs=tabs.filter(([key])=>key==='profile'?allowed('organization.profile.view'):key==='periods'||key==='years'?allowed('organization.financial-periods.view'):allowed(modules[key]?.permission??''))
  const profileFields:Field[]=[{key:'legal_name',label:'Nama legal',required:true},{key:'trade_name',label:'Nama dagang'},{key:'tax_number',label:'NPWP'},{key:'address',label:'Alamat'},{key:'phone',label:'Telepon'},{key:'email',label:'Email',type:'email'},{key:'timezone',label:'Zona waktu',required:true},{key:'fiscal_year_start_month',label:'Bulan awal tahun buku',type:'number'}]
  const displayValue=(row:Row,key:string)=>{
    const value=row[key]
    if(key==='is_active')return value===true||value===1?'Aktif':value===false||value===0?'Nonaktif':'—'
    if(key==='period_format')return value==='year'?'Tahun':value==='month'?'Bulan':value==='none'?'Tanpa periode':'—'
    if(value&&typeof value==='object')return String((value as Row).name??(value as Row).code??'—')
    return value===null||value===undefined||value===''?'—':String(value)
  }
  const renderField=(field:Field)=>{
    const value=form[field.key]??''
    if(field.type==='branch'||field.type==='currency'||field.type==='financial_year'){
      const options=field.type==='branch'?branches:field.type==='currency'?currencies:financialYears
      const placeholder=field.type==='branch'?'cabang':field.type==='currency'?'mata uang':'tahun buku'
      return <select required={field.required} value={value} onChange={e=>setForm(v=>({...v,[field.key]:e.target.value}))}><option value="">Pilih {placeholder}</option>{options.map(option=><option key={String(option.id)} value={String(option.id)}>{field.type==='financial_year'?String(option.name):`${String(option.code)} — ${String(option.name)}`}</option>)}</select>
    }
    if(field.type==='select')return <select required={field.required} value={value} onChange={e=>setForm(v=>({...v,[field.key]:e.target.value}))}><option value="">Pilih {field.label}</option>{field.options?.map(option=><option key={option.value} value={option.value}>{option.label}</option>)}</select>
    return <input type={field.type??'text'} required={field.required} value={value} onChange={e=>setForm(v=>({...v,[field.key]:e.target.value}))}/>
  }
  return <section className="workspace-card">
    {showTabs&&<div className="workspace-tabs" role="tablist">{visibleTabs.map(([key,label])=><button key={key} className={tab===key?'workspace-tab selected':'workspace-tab'} onClick={()=>{setTab(key);setPageNumber(1);cancelEdit();setError('')}} type="button">{label}</button>)}</div>}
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
            <tbody>{visiblePeriods.map(period=><tr key={String(period.id)}><td>{displayValue(period,'period_code')}</td><td>{displayValue(period,'start_date')}</td><td>{displayValue(period,'end_date')}</td><td>{displayValue(period,'status')}</td></tr>)}</tbody>
          </table>{!loading&&visiblePeriods.length===0&&<p className="empty-table">Belum ada periode buku.</p>}</div>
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
