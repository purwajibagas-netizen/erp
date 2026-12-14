export type ApiUser = { id:number; name:string; email:string; roles:string[]; permissions:string[]; branch_ids:number[]; default_branch_id?:number|null; warehouse_ids:number[]; is_super_admin:boolean }
export type Row = Record<string, unknown> & { id?: number }
export type OrderLine = { product_id:string; variant_id:string; qty_ordered:string; unit_id:string; unit_price:string; discount_rate:string }
