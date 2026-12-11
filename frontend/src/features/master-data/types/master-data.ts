export type ApiUser = { id:number; name:string; email:string; roles:string[]; permissions:string[]; branch_ids:number[]; warehouse_ids:number[]; is_super_admin:boolean }
export type Row = Record<string, unknown> & { id?: number }
