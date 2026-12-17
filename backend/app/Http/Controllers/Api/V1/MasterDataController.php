<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductBarcode;
use App\Models\ProductVariant;
use App\Models\ProductUomConversion;
use App\Models\Unit;
use App\Models\UnitConversion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class MasterDataController extends Controller
{
    public function variants(): JsonResponse
    {
        Gate::authorize('master-data.products.view');
        return $this->success(ProductVariant::query()->with('product:id,code,name')->orderBy('sku')->paginate(50));
    }

    public function barcodes(): JsonResponse
    {
        Gate::authorize('master-data.products.view');
        return $this->success(ProductBarcode::query()->with(['product:id,code,name', 'unit:id,code,name'])->orderBy('barcode')->paginate(50));
    }

    public function batchConfigs(): JsonResponse
    {
        Gate::authorize('master-data.products.view');
        return $this->success(\App\Models\ProductBatchConfig::query()->with('product:id,code,name')->orderBy('product_id')->paginate(50));
    }

    public function categories(): JsonResponse
    {
        Gate::authorize('master-data.catalog.view');
        return $this->success(ProductCategory::query()->with('parent:id,code,name')->orderBy('code')->paginate(50));
    }

    public function storeCategory(Request $request): JsonResponse
    {
        Gate::authorize('master-data.catalog.manage');
        $data = $request->validate([
            'parent_id' => ['nullable', 'integer', 'exists:product_categories,id'],
            'code' => ['required', 'string', 'max:64', 'alpha_dash', 'unique:product_categories,code'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        return $this->success(['category' => ProductCategory::query()->create($data)], 201);
    }

    public function updateCategory(Request $request, ProductCategory $category): JsonResponse
    {
        Gate::authorize('master-data.catalog.manage');
        $data = $request->validate([
            'parent_id' => ['sometimes', 'nullable', 'integer', 'exists:product_categories,id', Rule::notIn([$category->id])],
            'code' => ['sometimes', 'required', 'string', 'max:64', 'alpha_dash', Rule::unique('product_categories', 'code')->ignore($category->id)],
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('parent_id', $data) && $data['parent_id'] !== null) {
            $descendantIds = $category->children()->pluck('id')->all();
            abort_if(in_array($data['parent_id'], $descendantIds, true), 422, 'Kategori tidak dapat menjadi anak dari turunannya sendiri.');
        }
        $category->update($data);
        return $this->success(['category' => $category->refresh()]);
    }

    public function brands(): JsonResponse
    {
        Gate::authorize('master-data.catalog.view');
        return $this->success(Brand::query()->orderBy('code')->paginate(50));
    }

    public function storeBrand(Request $request): JsonResponse
    {
        Gate::authorize('master-data.catalog.manage');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64', 'alpha_dash', 'unique:brands,code'],
            'name' => ['required', 'string', 'max:150'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        return $this->success(['brand' => Brand::query()->create($data)], 201);
    }

    public function updateBrand(Request $request, Brand $brand): JsonResponse
    {
        Gate::authorize('master-data.catalog.manage');
        $data = $request->validate([
            'code' => ['sometimes', 'required', 'string', 'max:64', 'alpha_dash', Rule::unique('brands', 'code')->ignore($brand->id)],
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $brand->update($data);
        return $this->success(['brand' => $brand->refresh()]);
    }

    public function units(): JsonResponse
    {
        Gate::authorize('master-data.units.view');
        return $this->success(Unit::query()->orderBy('code')->paginate(50));
    }

    public function storeUnit(Request $request): JsonResponse
    {
        Gate::authorize('master-data.units.manage');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:24', 'alpha_dash', 'unique:units,code'],
            'name' => ['required', 'string', 'max:100'],
            'unit_type' => ['required', 'string', 'max:40'],
            'decimal_places' => ['sometimes', 'integer', 'between:0,6'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        return $this->success(['unit' => Unit::query()->create($data)], 201);
    }

    public function updateUnit(Request $request, Unit $unit): JsonResponse
    {
        Gate::authorize('master-data.units.manage');
        $data = $request->validate([
            'code' => ['sometimes', 'required', 'string', 'max:24', 'alpha_dash', Rule::unique('units', 'code')->ignore($unit->id)],
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'unit_type' => ['sometimes', 'required', 'string', 'max:40'],
            'decimal_places' => ['sometimes', 'integer', 'between:0,6'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $unit->update($data);
        return $this->success(['unit' => $unit->refresh()]);
    }

    public function conversions(): JsonResponse
    {
        Gate::authorize('master-data.units.view');
        $rows = UnitConversion::query()->with(['fromUnit:id,code,name', 'toUnit:id,code,name'])->orderByDesc('effective_from')->paginate(50);
        return $this->success($rows);
    }

    public function storeConversion(Request $request): JsonResponse
    {
        Gate::authorize('master-data.units.manage');
        $data = $request->validate([
            'from_unit_id' => ['required', 'integer', 'exists:units,id', 'different:to_unit_id'],
            'to_unit_id' => ['required', 'integer', 'exists:units,id'],
            'factor' => ['required', 'numeric', 'gt:0', 'decimal:0,10'],
            'effective_from' => ['required', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);
        $from = Unit::query()->findOrFail($data['from_unit_id']);
        $to = Unit::query()->findOrFail($data['to_unit_id']);
        abort_if($from->unit_type !== $to->unit_type, 422, 'Konversi hanya dapat dilakukan antar satuan dengan jenis yang sama.');
        return $this->success(['conversion' => UnitConversion::query()->create($data)], 201);
    }

    public function products(): JsonResponse
    {
        Gate::authorize('master-data.products.view');
        $rows = Product::query()->with(['category:id,code,name', 'brand:id,code,name', 'baseUnit:id,code,name'])->orderBy('code')->paginate(50);
        return $this->success($rows);
    }

    public function storeProduct(Request $request): JsonResponse
    {
        Gate::authorize('master-data.products.manage');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64', 'alpha_dash', 'unique:products,code'],
            'name' => ['required', 'string', 'max:200'],
            'category_id' => ['required', 'integer', 'exists:product_categories,id'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'product_type' => ['required', Rule::in(['stock', 'service', 'non_stock'])],
            'base_unit_id' => ['required', 'integer', 'exists:units,id'],
            'tracking_type' => ['sometimes', Rule::in(['none', 'batch', 'serial'])],
            'valuation_method' => ['sometimes', Rule::in(['fifo'])],
            'is_stock_item' => ['sometimes', 'boolean'],
            'is_purchasable' => ['sometimes', 'boolean'],
            'is_sellable' => ['sometimes', 'boolean'],
            'is_manufactured' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'variants' => ['sometimes', 'array'],
            'variants.*.sku' => ['required', 'string', 'max:100', 'distinct', 'unique:product_variants,sku'],
            'variants.*.variant_name' => ['required', 'string', 'max:150'],
            'variants.*.attributes' => ['nullable', 'array'],
            'variants.*.is_active' => ['sometimes', 'boolean'],
        ]);
        $variants = $data['variants'] ?? [];
        unset($data['variants']);
        if (($data['product_type'] ?? null) !== 'stock') {
            abort_if(count($variants) > 0, 422, 'Varian hanya tersedia untuk produk stok.');
            $data['is_stock_item'] = false;
            $data['tracking_type'] = 'none';
        }
        $data['public_id'] = (string) Str::uuid();
        $result = DB::transaction(function () use ($data, $variants): array {
            $product = Product::query()->create($data);
            foreach ($variants as $variant) {
                $product->variants()->create($variant);
            }
            return ['product' => $product->load('variants')];
        });
        return $this->success($result, 201);
    }

    public function updateProduct(Request $request, Product $product): JsonResponse
    {
        Gate::authorize('master-data.products.manage');
        $data = $request->validate([
            'code' => ['sometimes', 'required', 'string', 'max:64', 'alpha_dash', Rule::unique('products', 'code')->ignore($product->id)],
            'name' => ['sometimes', 'required', 'string', 'max:200'],
            'category_id' => ['sometimes', 'required', 'integer', 'exists:product_categories,id'],
            'brand_id' => ['sometimes', 'nullable', 'integer', 'exists:brands,id'],
            'product_type' => ['sometimes', 'required', Rule::in(['stock', 'service', 'non_stock'])],
            'base_unit_id' => ['sometimes', 'required', 'integer', 'exists:units,id'],
            'tracking_type' => ['sometimes', Rule::in(['none', 'batch', 'serial'])],
            'valuation_method' => ['sometimes', Rule::in(['fifo'])],
            'is_stock_item' => ['sometimes', 'boolean'],
            'is_purchasable' => ['sometimes', 'boolean'],
            'is_sellable' => ['sometimes', 'boolean'],
            'is_manufactured' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (($data['product_type'] ?? $product->product_type) !== 'stock') {
            $data['is_stock_item'] = false;
            $data['tracking_type'] = 'none';
        }
        $product->update($data);
        return $this->success(['product' => $product->refresh()]);
    }

    public function storeVariant(Request $request, Product $product): JsonResponse
    {
        Gate::authorize('master-data.products.manage');
        abort_unless($product->product_type === 'stock', 422, 'Varian hanya tersedia untuk produk stok.');
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:100', 'unique:product_variants,sku'],
            'variant_name' => ['required', 'string', 'max:150'],
            'attributes' => ['nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        return $this->success(['variant' => $product->variants()->create($data)], 201);
    }

    public function storeProductBarcode(Request $request, Product $product): JsonResponse
    {
        Gate::authorize('master-data.products.manage');
        $data = $request->validate([
            'variant_id' => ['nullable', 'integer', Rule::exists('product_variants', 'id')->where('product_id', $product->id)],
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'barcode' => ['required', 'string', 'max:128', 'unique:product_barcodes,barcode'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);
        $unit = Unit::query()->findOrFail($data['unit_id']);
        abort_if($unit->unit_type !== $product->baseUnit()->value('unit_type'), 422, 'Satuan barcode harus memiliki jenis yang sama dengan satuan dasar produk.');

        $barcode = DB::transaction(function () use ($product, $data): ProductBarcode {
            $lockedProduct = Product::query()->lockForUpdate()->findOrFail($product->id);
            if (! empty($data['is_primary'])) {
                ProductBarcode::query()->where('product_id', $lockedProduct->id)->update(['is_primary' => false]);
            }
            return ProductBarcode::query()->create($data + ['product_id' => $lockedProduct->id]);
        });
        return $this->success(['barcode' => $barcode], 201);
    }

    public function storeProductConversion(Request $request, Product $product): JsonResponse
    {
        Gate::authorize('master-data.products.manage');
        $data = $request->validate([
            'from_unit_id' => ['required', 'integer', 'exists:units,id', 'different:to_unit_id'],
            'to_unit_id' => ['required', 'integer', 'exists:units,id'],
            'factor' => ['required', 'numeric', 'gt:0', 'decimal:0,10'],
            'effective_from' => ['required', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);
        $from = Unit::query()->findOrFail($data['from_unit_id']);
        $to = Unit::query()->findOrFail($data['to_unit_id']);
        abort_if($from->unit_type !== $to->unit_type, 422, 'Konversi hanya dapat dilakukan antar satuan dengan jenis yang sama.');
        abort_if(! in_array($product->base_unit_id, [$from->id, $to->id], true), 422, 'Salah satu satuan konversi harus merupakan satuan dasar produk.');

        $conversion = DB::transaction(function () use ($product, $data, $from, $to): ProductUomConversion {
            $lockedProduct = Product::query()->lockForUpdate()->findOrFail($product->id);
            $overlap = $lockedProduct->uomConversions()
                ->where('from_unit_id', $from->id)->where('to_unit_id', $to->id)
                ->whereDate('effective_from', '<=', $data['effective_until'] ?? '9999-12-31')
                ->where(function ($query) use ($data): void {
                    $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $data['effective_from']);
                })->exists();
            abort_if($overlap, 422, 'Periode konversi bertumpang tindih.');
            return $lockedProduct->uomConversions()->create($data);
        });
        return $this->success(['conversion' => $conversion], 201);
    }

    public function updateBatchConfig(Request $request, Product $product): JsonResponse
    {
        Gate::authorize('master-data.products.manage');
        abort_unless($product->tracking_type === 'batch', 422, 'Konfigurasi batch hanya berlaku untuk produk dengan pelacakan batch.');
        $data = $request->validate([
            'require_batch' => ['sometimes', 'boolean'],
            'expiry_required' => ['sometimes', 'boolean'],
            'batch_policy' => ['sometimes', 'nullable', 'string', 'max:40'],
        ]);
        $config = $product->batchConfig()->updateOrCreate(['product_id' => $product->id], $data);
        return $this->success(['batch_config' => $config]);
    }

    private function success(mixed $data, int $status = 200): JsonResponse
    {
        $meta = ['timestamp' => now()->toISOString()];
        if ($data instanceof LengthAwarePaginator) {
            $meta['pagination'] = ['current_page' => $data->currentPage(), 'per_page' => $data->perPage(), 'last_page' => $data->lastPage(), 'total' => $data->total()];
            $data = $data->items();
        }
        return response()->json(['success' => true, 'data' => $data, 'meta' => $meta], $status);
    }
}
