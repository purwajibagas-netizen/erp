<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\CustomerPriceList;
use App\Models\CustomerPriceListItem;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierGroup;
use App\Models\SupplierProduct;
use App\Models\Unit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CommercialMasterDataController extends Controller
{
    public function customerGroups(): JsonResponse { Gate::authorize('master-data.customers.view'); return $this->success(CustomerGroup::query()->orderBy('code')->paginate(50)); }
    public function storeCustomerGroup(Request $r): JsonResponse { Gate::authorize('master-data.customers.manage'); $d=$r->validate(['code'=>['required','string','max:50','alpha_dash','unique:customer_groups,code'],'name'=>['required','string','max:190'],'is_active'=>['sometimes','boolean']]); return $this->success(['group'=>CustomerGroup::query()->create($d)],201); }
    public function updateCustomerGroup(Request $r, CustomerGroup $group): JsonResponse { Gate::authorize('master-data.customers.manage'); $d=$r->validate(['code'=>['sometimes','required','string','max:50','alpha_dash',Rule::unique('customer_groups','code')->ignore($group->id)],'name'=>['sometimes','required','string','max:190'],'is_active'=>['sometimes','boolean']]); $group->update($d); return $this->success(['group'=>$group->refresh()]); }

    public function customers(): JsonResponse { Gate::authorize('master-data.customers.view'); return $this->success(Customer::query()->with('group:id,code,name')->orderBy('code')->paginate(50)); }
    public function storeCustomer(Request $r): JsonResponse { Gate::authorize('master-data.customers.manage'); $d=$r->validate(['code'=>['required','string','max:50','alpha_dash','unique:customers,code'],'name'=>['required','string','max:190'],'customer_group_id'=>['required','integer','exists:customer_groups,id'],'tax_number'=>['nullable','string','max:100'],'billing_address'=>['nullable','string','max:190'],'shipping_address'=>['nullable','string','max:190'],'email'=>['nullable','email:rfc','max:190','unique:customers,email'],'phone'=>['nullable','string','max:40'],'credit_limit'=>['sometimes','numeric','min:0','decimal:0,4'],'payment_terms_days'=>['sometimes','string','max:190'],'is_active'=>['sometimes','boolean']]); return $this->success(['customer'=>Customer::query()->create($d)],201); }
    public function updateCustomer(Request $r, Customer $customer): JsonResponse { Gate::authorize('master-data.customers.manage'); $d=$r->validate(['code'=>['sometimes','required','string','max:50','alpha_dash',Rule::unique('customers','code')->ignore($customer->id)],'name'=>['sometimes','required','string','max:190'],'customer_group_id'=>['sometimes','required','integer','exists:customer_groups,id'],'tax_number'=>['sometimes','nullable','string','max:100'],'billing_address'=>['sometimes','nullable','string','max:190'],'shipping_address'=>['sometimes','nullable','string','max:190'],'email'=>['sometimes','nullable','email:rfc','max:190',Rule::unique('customers','email')->ignore($customer->id)],'phone'=>['sometimes','nullable','string','max:40'],'credit_limit'=>['sometimes','numeric','min:0','decimal:0,4'],'payment_terms_days'=>['sometimes','string','max:190'],'is_active'=>['sometimes','boolean']]); $customer->update($d); return $this->success(['customer'=>$customer->refresh()]); }

    public function supplierGroups(): JsonResponse { Gate::authorize('master-data.suppliers.view'); return $this->success(SupplierGroup::query()->orderBy('code')->paginate(50)); }
    public function storeSupplierGroup(Request $r): JsonResponse { Gate::authorize('master-data.suppliers.manage'); $d=$r->validate(['code'=>['required','string','max:50','alpha_dash','unique:supplier_groups,code'],'name'=>['required','string','max:190'],'is_active'=>['sometimes','boolean']]); return $this->success(['group'=>SupplierGroup::query()->create($d)],201); }
    public function updateSupplierGroup(Request $r, SupplierGroup $group): JsonResponse { Gate::authorize('master-data.suppliers.manage'); $d=$r->validate(['code'=>['sometimes','required','string','max:50','alpha_dash',Rule::unique('supplier_groups','code')->ignore($group->id)],'name'=>['sometimes','required','string','max:190'],'is_active'=>['sometimes','boolean']]); $group->update($d); return $this->success(['group'=>$group->refresh()]); }

    public function suppliers(): JsonResponse { Gate::authorize('master-data.suppliers.view'); return $this->success(Supplier::query()->with('group:id,code,name')->orderBy('code')->paginate(50)); }
    public function storeSupplier(Request $r): JsonResponse { Gate::authorize('master-data.suppliers.manage'); $d=$r->validate(['code'=>['required','string','max:50','alpha_dash','unique:suppliers,code'],'name'=>['required','string','max:190'],'supplier_group_id'=>['required','integer','exists:supplier_groups,id'],'tax_number'=>['nullable','string','max:100'],'address'=>['nullable','string'],'email'=>['nullable','email:rfc','max:190','unique:suppliers,email'],'phone'=>['nullable','string','max:40'],'payment_terms_days'=>['sometimes','string','max:190'],'is_active'=>['sometimes','boolean']]); return $this->success(['supplier'=>Supplier::query()->create($d)],201); }
    public function updateSupplier(Request $r, Supplier $supplier): JsonResponse { Gate::authorize('master-data.suppliers.manage'); $d=$r->validate(['code'=>['sometimes','required','string','max:50','alpha_dash',Rule::unique('suppliers','code')->ignore($supplier->id)],'name'=>['sometimes','required','string','max:190'],'supplier_group_id'=>['sometimes','required','integer','exists:supplier_groups,id'],'tax_number'=>['sometimes','nullable','string','max:100'],'address'=>['sometimes','nullable','string'],'email'=>['sometimes','nullable','email:rfc','max:190',Rule::unique('suppliers','email')->ignore($supplier->id)],'phone'=>['sometimes','nullable','string','max:40'],'payment_terms_days'=>['sometimes','string','max:190'],'is_active'=>['sometimes','boolean']]); $supplier->update($d); return $this->success(['supplier'=>$supplier->refresh()]); }

    public function supplierProducts(): JsonResponse { Gate::authorize('master-data.suppliers.view'); return $this->success(SupplierProduct::query()->with(['supplier:id,code,name','product:id,code,name'])->orderBy('supplier_id')->paginate(50)); }
    public function storeSupplierProduct(Request $r): JsonResponse { Gate::authorize('master-data.suppliers.manage'); $d=$r->validate(['supplier_id'=>['required','integer','exists:suppliers,id'],'product_id'=>['required','integer','exists:products,id'],'supplier_sku'=>['required','string','max:190'],'last_price'=>['required','numeric','min:0','decimal:0,4'],'lead_time_days'=>['required','integer','min:0'],'min_order_qty'=>['required','numeric','min:0','decimal:0,6'],'is_preferred'=>['sometimes','boolean']]); $link=DB::transaction(function() use($d): SupplierProduct { $product=Product::query()->lockForUpdate()->findOrFail($d['product_id']); if(!empty($d['is_preferred'])) SupplierProduct::query()->where('product_id',$product->id)->update(['is_preferred'=>false]); return SupplierProduct::query()->create($d); }); return $this->success(['supplier_product'=>$link],201); }

    public function updateSupplierProduct(Request $r, SupplierProduct $supplierProduct): JsonResponse
    {
        Gate::authorize('master-data.suppliers.manage');
        $d=$r->validate([
            'supplier_sku'=>['sometimes','required','string','max:190'],
            'last_price'=>['sometimes','required','numeric','min:0','decimal:0,4'],
            'lead_time_days'=>['sometimes','required','integer','min:0'],
            'min_order_qty'=>['sometimes','required','numeric','min:0','decimal:0,6'],
            'is_preferred'=>['sometimes','boolean'],
        ]);
        $updated=DB::transaction(function() use($supplierProduct,$d): SupplierProduct {
            Product::query()->lockForUpdate()->findOrFail($supplierProduct->product_id);
            $link=SupplierProduct::query()->lockForUpdate()->findOrFail($supplierProduct->id);
            if(!empty($d['is_preferred'])) {
                SupplierProduct::query()->where('product_id',$link->product_id)->where('id','!=',$link->id)->update(['is_preferred'=>false]);
            }
            $link->update($d);
            return $link->refresh()->load(['supplier:id,code,name','product:id,code,name']);
        });
        return $this->success(['supplier_product'=>$updated]);
    }

    public function priceLists(): JsonResponse { Gate::authorize('master-data.customers.view'); return $this->success(CustomerPriceList::query()->with('currency:id,code,name')->withCount('items')->orderBy('code')->paginate(50)); }
    public function storePriceList(Request $r): JsonResponse { Gate::authorize('master-data.customers.manage'); $d=$r->validate(['code'=>['required','string','max:50','alpha_dash','unique:customer_price_lists,code'],'name'=>['required','string','max:190'],'currency_id'=>['required','integer','exists:currencies,id'],'valid_from'=>['required','date'],'valid_until'=>['required','date','after_or_equal:valid_from'],'is_active'=>['sometimes','boolean']]); return $this->success(['price_list'=>CustomerPriceList::query()->create($d)],201); }
    public function updatePriceList(Request $r, CustomerPriceList $priceList): JsonResponse
    {
        Gate::authorize('master-data.customers.manage');
        $d=$r->validate([
            'code'=>['sometimes','required','string','max:50','alpha_dash',Rule::unique('customer_price_lists','code')->ignore($priceList->id)],
            'name'=>['sometimes','required','string','max:190'],
            'currency_id'=>['sometimes','required','integer','exists:currencies,id'],
            'valid_from'=>['sometimes','required','date'],
            'valid_until'=>['sometimes','required','date'],
            'is_active'=>['sometimes','boolean'],
        ]);
        $validFrom=$d['valid_from']??$priceList->valid_from;
        $validUntil=$d['valid_until']??$priceList->valid_until;
        if(strtotime((string)$validUntil)<strtotime((string)$validFrom)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'valid_until'=>['Tanggal akhir harus sama dengan atau setelah tanggal mulai.'],
            ]);
        }
        $priceList->update($d);
        return $this->success(['price_list'=>$priceList->refresh()->load('currency:id,code,name')]);
    }

    public function priceListItems(CustomerPriceList $priceList): JsonResponse { Gate::authorize('master-data.customers.view'); return $this->success($priceList->items()->with(['product:id,code,name','variant:id,product_id,sku,variant_name','unit:id,code,name'])->orderBy('product_id')->orderBy('min_qty')->paginate(50)); }

    public function storePriceListItem(Request $r, CustomerPriceList $priceList): JsonResponse { Gate::authorize('master-data.customers.manage'); $d=$r->validate(['product_id'=>['required','integer','exists:products,id'],'variant_id'=>['nullable','integer',Rule::exists('product_variants','id')->where('product_id',$r->integer('product_id'))],'unit_id'=>['required','integer','exists:units,id'],'min_qty'=>['nullable','numeric','min:0','decimal:0,6'],'unit_price'=>['nullable','numeric','min:0','decimal:0,6'],'discount_rate'=>['nullable','numeric','between:0,1','decimal:0,6']]); $product=Product::query()->findOrFail($d['product_id']); $unit=Unit::query()->findOrFail($d['unit_id']); abort_if($unit->unit_type!==$product->baseUnit()->value('unit_type'),422,'Satuan harga harus memiliki jenis yang sama dengan satuan dasar produk.'); return $this->success(['item'=>$priceList->items()->create($d)],201); }

    public function updatePriceListItem(Request $r, CustomerPriceList $priceList, CustomerPriceListItem $item): JsonResponse
    {
        Gate::authorize('master-data.customers.manage');
        abort_unless($priceList->items()->whereKey($item->id)->exists(), 404);
        $productId = $r->input('product_id', $item->product_id);
        $d = $r->validate([
            'product_id'=>['sometimes','required','integer','exists:products,id'],
            'variant_id'=>['sometimes','nullable','integer',Rule::exists('product_variants','id')->where('product_id',$productId)],
            'unit_id'=>['sometimes','required','integer','exists:units,id'],
            'min_qty'=>['sometimes','nullable','numeric','min:0','decimal:0,6'],
            'unit_price'=>['sometimes','nullable','numeric','min:0','decimal:0,6'],
            'discount_rate'=>['sometimes','nullable','numeric','between:0,1','decimal:0,6'],
        ]);
        $effectiveProductId = $d['product_id'] ?? $item->product_id;
        $effectiveUnitId = $d['unit_id'] ?? $item->unit_id;
        $product = Product::query()->findOrFail($effectiveProductId);
        $unit = Unit::query()->findOrFail($effectiveUnitId);
        abort_if($unit->unit_type !== $product->baseUnit()->value('unit_type'), 422, 'Satuan harga harus memiliki jenis yang sama dengan satuan dasar produk.');
        $item->update($d);
        return $this->success(['item'=>$item->refresh()->load(['product:id,code,name','variant:id,product_id,sku,variant_name','unit:id,code,name'])]);
    }

    private function success(mixed $data,int $status=200): JsonResponse { $meta=['timestamp'=>now()->toISOString()]; if($data instanceof LengthAwarePaginator){$meta['pagination']=['current_page'=>$data->currentPage(),'per_page'=>$data->perPage(),'last_page'=>$data->lastPage(),'total'=>$data->total()];$data=$data->items();} return response()->json(['success'=>true,'data'=>$data,'meta'=>$meta],$status); }
}
