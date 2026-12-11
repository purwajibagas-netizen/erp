<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\PurchaseOrder;
use App\Models\OutboxMessage;
use App\Models\Unit;
use App\Support\DecimalAmount;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SalesPurchasingOrderController extends Controller
{
    public function salesOrders(Request $request): JsonResponse
    {
        Gate::authorize('sales.orders.view');
        $query = SalesOrder::query()->with(['customer:id,code,name', 'branch:id,code,name', 'currency:id,code', 'items.product:id,code,name', 'items.variant:id,sku,variant_name', 'items.unit:id,code,name']);
        if (!$request->user()->isSuperAdmin()) {
            $ids = $request->user()->branchAccess()->select('branches.id')->pluck('branches.id');
            $query->whereIn('branch_id', $ids);
        }
        return $this->success($query->latest('id')->paginate(50));
    }


    public function showSalesOrder(Request $request, SalesOrder $salesOrder): JsonResponse
    {
        Gate::authorize('sales.orders.view');
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $salesOrder->branch_id), 403);

        return $this->success([
            'sales_order' => $salesOrder->load([
                'customer:id,code,name',
                'branch:id,code,name',
                'currency:id,code',
                'items.product:id,code,name',
                'items.variant:id,sku,variant_name',
                'items.unit:id,code,name',
            ]),
        ]);
    }

    public function showPurchaseOrder(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        Gate::authorize('purchasing.orders.view');
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $purchaseOrder->branch_id), 403);

        return $this->success([
            'purchase_order' => $purchaseOrder->load([
                'supplier:id,code,name',
                'branch:id,code,name',
                'currency:id,code',
                'items.product:id,code,name',
                'items.unit:id,code,name',
            ]),
        ]);
    }

    public function storeSalesOrder(Request $request): JsonResponse
    {
        Gate::authorize('sales.orders.manage');
        $data = $request->validate([
            'document_no' => ['sometimes','nullable','string','max:60','unique:sales_orders,document_no'],
            'branch_id' => ['required','integer','exists:branches,id'],
            'customer_id' => ['required','integer','exists:customers,id'],
            'order_date' => ['required','date'],
            'currency_id' => ['required','integer','exists:currencies,id'],
            'exchange_rate' => ['sometimes','numeric','gt:0','decimal:0,8'],
            'items' => ['required','array','min:1','max:500'],
            'items.*.product_id' => ['required','integer','exists:products,id'],
            'items.*.variant_id' => ['nullable','integer','exists:product_variants,id'],
            'items.*.qty_ordered' => ['required','string','numeric','gt:0','decimal:0,6'],
            'items.*.unit_id' => ['required','integer','exists:units,id'],
            'items.*.unit_price' => ['required','string','numeric','min:0','decimal:0,4'],
            'items.*.discount_rate' => ['sometimes','string','numeric','between:0,100','decimal:0,4'],
        ]);
        abort_unless($request->user()->canAccessBranch((int) $data['branch_id']), 403);
        $order = DB::transaction(function () use ($data, $request): SalesOrder {
            $branch = Branch::query()->lockForUpdate()->findOrFail($data['branch_id']);
            $customer = \App\Models\Customer::query()->findOrFail($data['customer_id']);
            abort_if(!$branch->is_active || !$customer->is_active, 422, 'Cabang dan pelanggan harus aktif.');
            $lines = $this->validatedLines($data['items'], false);
            $subtotal = '0.0000';
            foreach ($lines as $line) {
                $subtotal = DecimalAmount::add($subtotal, $line['line_total']);
            }
            $header = SalesOrder::query()->create([
                'document_no' => ($data['document_no'] ?? null) ?: 'SO-DRAFT-'.Str::uuid(),
                'branch_id' => $branch->id, 'customer_id' => $customer->id,
                'order_date' => $data['order_date'], 'currency_id' => $data['currency_id'],
                'exchange_rate' => $data['exchange_rate'] ?? 1, 'status' => 'draft',
                'subtotal' => $subtotal, 'tax_total' => 0, 'grand_total' => $subtotal,
                'created_by' => $request->user()->id,
            ]);
            foreach ($lines as $index => $line) {
                $header->items()->create($line + ['line_no' => $index + 1]);
            }
            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(),
                'event_type' => 'SalesOrderDraftCreated',
                'aggregate_type' => 'sales_order',
                'aggregate_id' => (string) $header->id,
                'payload' => [
                    'sales_order_id' => $header->id,
                    'document_no' => $header->document_no,
                    'branch_id' => $header->branch_id,
                    'created_by' => $request->user()->id,
                ],
                'occurred_at' => now(),
                'available_at' => now(),
            ]);
            return $header->load(['items.product:id,code,name','items.variant:id,sku,variant_name','items.unit:id,code,name','customer:id,code,name','branch:id,code,name','currency:id,code']);
        }, 3);
        return $this->success(['sales_order' => $order], 201);
    }

    public function purchaseOrders(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.orders.view');
        $query = PurchaseOrder::query()->with(['supplier:id,code,name', 'branch:id,code,name', 'currency:id,code', 'items.product:id,code,name', 'items.unit:id,code,name']);
        if (!$request->user()->isSuperAdmin()) {
            $ids = $request->user()->branchAccess()->select('branches.id')->pluck('branches.id');
            $query->whereIn('branch_id', $ids);
        }
        return $this->success($query->latest('id')->paginate(50));
    }

    public function storePurchaseOrder(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.orders.manage');
        $data = $request->validate([
            'document_no' => ['sometimes','nullable','string','max:60','unique:purchase_orders,document_no'],
            'branch_id' => ['required','integer','exists:branches,id'],
            'supplier_id' => ['required','integer','exists:suppliers,id'],
            'order_date' => ['required','date'],
            'expected_date' => ['required','date','after_or_equal:order_date'],
            'currency_id' => ['required','integer','exists:currencies,id'],
            'exchange_rate' => ['sometimes','numeric','gt:0','decimal:0,8'],
            'items' => ['required','array','min:1','max:500'],
            'items.*.product_id' => ['required','integer','exists:products,id'],
            'items.*.qty_ordered' => ['required','string','numeric','gt:0','decimal:0,6'],
            'items.*.unit_id' => ['required','integer','exists:units,id'],
            'items.*.unit_price' => ['required','string','numeric','min:0','decimal:0,4'],
            'items.*.discount_rate' => ['sometimes','string','numeric','between:0,100','decimal:0,4'],
        ]);
        abort_unless($request->user()->canAccessBranch((int) $data['branch_id']), 403);
        $order = DB::transaction(function () use ($data, $request): PurchaseOrder {
            $branch = Branch::query()->lockForUpdate()->findOrFail($data['branch_id']);
            $supplier = \App\Models\Supplier::query()->findOrFail($data['supplier_id']);
            abort_if(!$branch->is_active || !$supplier->is_active, 422, 'Cabang dan supplier harus aktif.');
            $lines = $this->validatedLines($data['items'], true);
            $subtotal = '0.0000';
            foreach ($lines as $line) {
                $subtotal = DecimalAmount::add($subtotal, $line['line_total']);
            }
            $header = PurchaseOrder::query()->create([
                'document_no' => ($data['document_no'] ?? null) ?: 'PO-DRAFT-'.Str::uuid(),
                'branch_id' => $branch->id, 'supplier_id' => $supplier->id,
                'order_date' => $data['order_date'], 'expected_date' => $data['expected_date'],
                'currency_id' => $data['currency_id'], 'exchange_rate' => $data['exchange_rate'] ?? 1,
                'status' => 'draft', 'subtotal' => $subtotal, 'tax_total' => 0,
                'grand_total' => $subtotal, 'created_by' => $request->user()->id,
            ]);
            foreach ($lines as $index => $line) {
                $header->items()->create($line + ['line_no' => $index + 1]);
            }
            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(),
                'event_type' => 'PurchaseOrderDraftCreated',
                'aggregate_type' => 'purchase_order',
                'aggregate_id' => (string) $header->id,
                'payload' => [
                    'purchase_order_id' => $header->id,
                    'document_no' => $header->document_no,
                    'branch_id' => $header->branch_id,
                    'created_by' => $request->user()->id,
                ],
                'occurred_at' => now(),
                'available_at' => now(),
            ]);
            return $header->load(['items.product:id,code,name','items.unit:id,code,name','supplier:id,code,name','branch:id,code,name','currency:id,code']);
        }, 3);
        return $this->success(['purchase_order' => $order], 201);
    }

    private function validatedLines(array $items, bool $purchasing): array
    {
        $lines = [];
        foreach ($items as $index => $item) {
            $product = Product::query()->with('baseUnit:id,unit_type')->findOrFail($item['product_id']);
            abort_if(!$product->is_active, 422, 'Produk nonaktif tidak dapat ditambahkan.');
            abort_if($purchasing ? !$product->is_purchasable : !$product->is_sellable, 422, 'Produk tidak diizinkan untuk transaksi ini.');
            $unit = Unit::query()->findOrFail($item['unit_id']);
            abort_if(!$unit->is_active || $unit->unit_type !== $product->baseUnit->unit_type, 422, 'Satuan item harus aktif dan memiliki jenis yang sama dengan satuan dasar produk.');
            if (!$purchasing && !empty($item['variant_id'])) {
                $variant = \App\Models\ProductVariant::query()->findOrFail($item['variant_id']);
                abort_if($variant->product_id !== $product->id || !$variant->is_active, 422, 'Varian tidak sesuai dengan produk.');
            }
            $discount = (string) ($item['discount_rate'] ?? '0');
            $total = DecimalAmount::lineTotal($item['qty_ordered'], $item['unit_price'], $discount);
            $lines[] = [
                'product_id' => $product->id,
                'variant_id' => $purchasing ? null : ($item['variant_id'] ?? null),
                'qty_ordered' => $item['qty_ordered'],
                'unit_id' => $unit->id,
                'unit_price' => $item['unit_price'],
                'discount_rate' => $discount,
                'line_total' => $total,
            ];
        }
        return $lines;
    }
    
    private function success(mixed $data, int $status = 200): JsonResponse
    {
        $meta = ['timestamp' => now()->toISOString()];
        if ($data instanceof LengthAwarePaginator) {
            $meta['pagination'] = [
                'current_page' => $data->currentPage(),
                'per_page' => $data->perPage(),
                'last_page' => $data->lastPage(),
                'total' => $data->total(),
            ];
            $data = $data->items();
        }

        return response()->json(['success' => true, 'data' => $data, 'meta' => $meta], $status);
    }
}
