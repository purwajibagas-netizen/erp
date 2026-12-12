export type ApiUser = { id:number; name:string; email:string; roles:string[]; permissions:string[]; branch_ids:number[]; warehouse_ids:number[]; is_super_admin:boolean }
export type Row = Record<string, unknown> & { id?: number }
export type IdentityRole = {id:number;code:string;name:string;is_system:boolean;is_super_admin:boolean;permissions:IdentityPermission[];users_count?:number}
export type IdentityPermission = {id:number;code:string;name:string;module:string}
export type IdentityUser = {id:number;name:string;email:string;is_active:boolean;roles:IdentityRole[];branches:Row[];warehouses:Row[]}
