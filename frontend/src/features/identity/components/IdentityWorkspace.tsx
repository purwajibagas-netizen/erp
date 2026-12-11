import { useCallback, useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { api } from '../../../lib/api/client'

type ApiUser = { id:number; name:string; email:string; roles:string[]; permissions:string[]; branch_ids:number[]; warehouse_ids:number[]; is_super_admin:boolean }
type Row = Record<string, unknown> & { id?: number }

type IdentityRole = {id:number;code:string;name:string;is_system:boolean;is_super_admin:boolean;permissions:IdentityPermission[];users_count?:number}
type IdentityPermission = {id:number;code:string;name:string;module:string}
type IdentityUser = {id:number;name:string;email:string;is_active:boolean;roles:IdentityRole[];branches:Row[];warehouses:Row[]}
export function IdentityWorkspace({user}:{user:ApiUser}){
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
