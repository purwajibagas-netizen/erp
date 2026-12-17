<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Models\OutboxMessage;
use App\Services\DocumentNumberService;
use App\Support\DecimalAmount;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

use App\Models\PurchaseOrder;

class PurchaseOrderController extends Controller
{
    public function purchaseOrders(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.orders.view');
        $query = PurchaseOrder::query()->with(['supplier:id,code,name', 'branch:id,code,name', 'warehouse:id,code,name,branch_id', 'currency:id,code', 'items.product:id,code,name,tracking_type', 'items.product.batchConfig', 'items.variant:id,sku,variant_name', 'items.unit:id,code,name']);
        if (!$request->user()->isSuperAdmin()) {
            $ids = $request->user()->branchAccess()->select('branches.id')->pluck('branches.id');
            $query->whereIn('branch_id', $ids);
        }
        return $this->success($query->latest('id')->paginate(50));
    }
    public function showPurchaseOrder(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        Gate::authorize('purchasing.orders.view');
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $purchaseOrder->branch_id), 403);

        return $this->success([
            'purchase_order' => $purchaseOrder->load([
                'supplier:id,code,name',
                'branch:id,code,name',
                'warehouse:id,code,name,branch_id',
                'currency:id,code',
                'items.product:id,code,name,tracking_type', 'items.product.batchConfig',
                'items.variant:id,sku,variant_name', 'items.unit:id,code,name',
            ]),
        ]);
    }
    public function storePurchaseOrder(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.orders.manage');
        $data = $request->validate([
            'document_no' => ['sometimes','nullable','string','max:60','unique:purchase_orders,document_no'],
            'branch_id' => ['required','integer','exists:branches,id'],
            'warehouse_id' => ['required','integer','exists:warehouses,id'],
            'supplier_id' => ['required','integer','exists:suppliers,id'],
            'order_date' => ['required','date'],
            'expected_date' => ['required','date','after_or_equal:order_date'],
            'currency_id' => ['required','integer','exists:currencies,id'],
            'exchange_rate' => ['sometimes','numeric','gt:0','decimal:0,8'],
            'items' => ['required','array','min:1','max:500'],
            'items.*.product_id' => ['required','integer','exists:products,id'],
            'items.*.variant_id' => ['sometimes','nullable','integer','exists:product_variants,id'],
            'items.*.qty_ordered' => ['required','string','numeric','gt:0','decimal:0,6'],
            'items.*.unit_id' => ['required','integer','exists:units,id'],
            'items.*.unit_price' => ['required','string','numeric','min:0','decimal:0,4'],
            'items.*.discount_rate' => ['sometimes','string','numeric','between:0,100','decimal:0,4'],
        ]);
        abort_unless($request->user()->canAccessBranch((int) $data['branch_id']), 403);
        $order = DB::transaction(function () use ($data, $request): PurchaseOrder {
            $branch = Branch::query()->lockForUpdate()->findOrFail($data['branch_id']);
            $warehouse = Warehouse::query()->whereKey($data['warehouse_id'])->where('branch_id', $branch->id)->where('is_active', true)->firstOrFail();
            abort_unless($request->user()->canAccessWarehouse((int) $warehouse->id), 403);
            $supplier = \App\Models\Supplier::query()->findOrFail($data['supplier_id']);
            abort_if(!$branch->is_active || !$supplier->is_active, 422, 'Cabang dan supplier harus aktif.');
            $lines = $this->validatedLines($data['items']);
            $subtotal = '0.0000';
            foreach ($lines as $line) {
                $subtotal = DecimalAmount::add($subtotal, $line['line_total']);
            }
            $header = PurchaseOrder::query()->create([
                'document_no' => ($data['document_no'] ?? null) ?: $this->allocateDocumentNumber($branch->id, $data['order_date']),
                'branch_id' => $branch->id, 'warehouse_id' => $warehouse->id, 'supplier_id' => $supplier->id,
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
            return $header->load(['items.product:id,code,name,tracking_type', 'items.product.batchConfig','items.variant:id,sku,variant_name','items.unit:id,code,name','supplier:id,code,name','branch:id,code,name','warehouse:id,code,name,branch_id','currency:id,code']);
        }, 3);
        return $this->success(['purchase_order' => $order], 201);
    }

    public function updatePurchaseOrder(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        Gate::authorize('purchasing.orders.manage');
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $purchaseOrder->branch_id), 403);

        $data = $request->validate([
            'branch_id' => ['required','integer','exists:branches,id'],
            'warehouse_id' => ['required','integer','exists:warehouses,id'],
            'supplier_id' => ['required','integer','exists:suppliers,id'],
            'order_date' => ['required','date'],
            'expected_date' => ['required','date','after_or_equal:order_date'],
            'currency_id' => ['required','integer','exists:currencies,id'],
            'exchange_rate' => ['sometimes','numeric','gt:0','decimal:0,8'],
            'items' => ['required','array','min:1','max:500'],
            'items.*.product_id' => ['required','integer','exists:products,id'],
            'items.*.variant_id' => ['sometimes','nullable','integer','exists:product_variants,id'],
            'items.*.qty_ordered' => ['required','string','numeric','gt:0','decimal:0,6'],
            'items.*.unit_id' => ['required','integer','exists:units,id'],
            'items.*.unit_price' => ['required','string','numeric','min:0','decimal:0,4'],
            'items.*.discount_rate' => ['sometimes','string','numeric','between:0,100','decimal:0,4'],
        ]);
        abort_unless($request->user()->canAccessBranch((int) $data['branch_id']), 403);

        $order = DB::transaction(function () use ($data, $request, $purchaseOrder): PurchaseOrder {
            $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->id);
            abort_unless(in_array($order->status, ['draft', 'revision_required', 'approval_invalidated'], true), 409, 'Purchase Order hanya dapat diubah saat draft atau membutuhkan revisi.');
            $branch = Branch::query()->lockForUpdate()->findOrFail($data['branch_id']);
            $warehouse = Warehouse::query()->whereKey($data['warehouse_id'])->where('branch_id', $branch->id)->where('is_active', true)->firstOrFail();
            abort_unless($request->user()->canAccessWarehouse((int) $warehouse->id), 403);
            $supplier = \App\Models\Supplier::query()->findOrFail($data['supplier_id']);
            abort_if(!$branch->is_active || !$supplier->is_active, 422, 'Cabang dan supplier harus aktif.');

            $lines = $this->validatedLines($data['items']);
            $subtotal = '0.0000';
            foreach ($lines as $line) {
                $subtotal = DecimalAmount::add($subtotal, $line['line_total']);
            }

            $order->update([
                'branch_id' => $branch->id,
                'warehouse_id' => $warehouse->id,
                'supplier_id' => $supplier->id,
                'order_date' => $data['order_date'],
                'expected_date' => $data['expected_date'],
                'currency_id' => $data['currency_id'],
                'exchange_rate' => $data['exchange_rate'] ?? $order->exchange_rate,
                'subtotal' => $subtotal,
                'tax_total' => 0,
                'grand_total' => $subtotal,
            ]);
            $order->items()->delete();
            foreach ($lines as $index => $line) {
                $order->items()->create($line + ['line_no' => $index + 1]);
            }
            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(),
                'event_type' => 'PurchaseOrderDraftUpdated',
                'aggregate_type' => 'purchase_order',
                'aggregate_id' => (string) $order->id,
                'payload' => [
                    'purchase_order_id' => $order->id,
                    'document_no' => $order->document_no,
                    'branch_id' => $order->branch_id,
                    'updated_by' => $request->user()->id,
                ],
                'occurred_at' => now(),
                'available_at' => now(),
            ]);

            return $order->load(['items.product:id,code,name,tracking_type', 'items.product.batchConfig','items.variant:id,sku,variant_name','items.unit:id,code,name','supplier:id,code,name','branch:id,code,name','warehouse:id,code,name,branch_id','currency:id,code']);
        }, 3);

        return $this->success(['purchase_order' => $order]);
    }

    /**
     * Allocate the final purchase order number inside the caller's
     * transaction. When no sequence/financial year is configured yet, fall
     * back to the legacy draft identifier so order creation never fails on
     * numbering.
     */
    private function allocateDocumentNumber(int $branchId, string $orderDate): string
    {
        try {
            return app(DocumentNumberService::class)->next('purchase_order', $branchId, Carbon::parse($orderDate));
        } catch (\RuntimeException | \InvalidArgumentException $e) {
            Log::warning('Purchase order document number allocation failed; using draft fallback.', [
                'branch_id' => $branchId,
                'order_date' => $orderDate,
                'reason' => $e->getMessage(),
            ]);

            return 'PO-DRAFT-'.Str::uuid();
        }
    }

    private function validatedLines(array $items): array
    {
        $lines = [];
        foreach ($items as $index => $item) {
            $product = Product::query()->with('baseUnit:id,unit_type')->findOrFail($item['product_id']);
            abort_if(!$product->is_active, 422, 'Produk nonaktif tidak dapat ditambahkan.');
            abort_if(!$product->is_purchasable, 422, 'Produk tidak diizinkan untuk transaksi ini.');
            $unit = Unit::query()->findOrFail($item['unit_id']);
            abort_if(!$unit->is_active || $unit->unit_type !== $product->baseUnit->unit_type, 422, 'Satuan item harus aktif dan memiliki jenis yang sama dengan satuan dasar produk.');
            $variantId = $item['variant_id'] ?? null;
            if ($variantId !== null) {
                $variant = \App\Models\ProductVariant::query()->findOrFail($variantId);
                abort_if((int) $variant->product_id !== (int) $product->id || ! $variant->is_active, 422, 'Varian tidak aktif atau tidak sesuai dengan produk.');
            }
            $discount = (string) ($item['discount_rate'] ?? '0');
            $total = DecimalAmount::lineTotal($item['qty_ordered'], $item['unit_price'], $discount);
            $lines[] = [
                'product_id' => $product->id,
                'variant_id' => $variantId,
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
