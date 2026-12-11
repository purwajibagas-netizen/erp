export type ApiUser = { id:number; name:string; email:string; roles:string[]; permissions:string[]; branch_ids:number[]; warehouse_ids:number[]; is_super_admin:boolean }
export type Row = Record<string, unknown> & { id?: number }
export type Profile = Row & { legal_name?: string; base_currency_id?: number | null }
export type Field = { key: string; label: string; type?: string; required?: boolean; options?: { value: string; label: string }[] }
export type ModuleConfig = { title: string; endpoint: string; permission: string; manage: string; fields: Field[]; columns: string[]; labels: Record<string,string>; editable: boolean }
