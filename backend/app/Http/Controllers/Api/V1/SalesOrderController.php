<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Unit;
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

use App\Models\SalesOrder;

class SalesOrderController extends Controller
{
    public function salesOrders(Request $request): JsonResponse
    {
        Gate::authorize('sales.orders.view');
        $query = SalesOrder::query()->with(['customer:id,code,name', 'branch:id,code,name', 'currency:id,code', 'items.product:id,code,name,tracking_type', 'items.variant:id,sku,variant_name', 'items.unit:id,code,name']);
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
                'items.product:id,code,name,tracking_type',
                'items.variant:id,sku,variant_name',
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
            $lines = $this->validatedLines($data['items']);
            $subtotal = '0.0000';
            foreach ($lines as $line) {
                $subtotal = DecimalAmount::add($subtotal, $line['line_total']);
            }
            $header = SalesOrder::query()->create([
                'document_no' => ($data['document_no'] ?? null) ?: $this->allocateDocumentNumber($branch->id, $data['order_date']),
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
            return $header->load(['items.product:id,code,name,tracking_type','items.variant:id,sku,variant_name','items.unit:id,code,name','customer:id,code,name','branch:id,code,name','currency:id,code']);
        }, 3);
        return $this->success(['sales_order' => $order], 201);
    }

    public function updateSalesOrder(Request $request, SalesOrder $salesOrder): JsonResponse
    {
        Gate::authorize('sales.orders.manage');
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $salesOrder->branch_id), 403);

        $data = $request->validate([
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

        $order = DB::transaction(function () use ($data, $request, $salesOrder): SalesOrder {
            $order = SalesOrder::query()->lockForUpdate()->findOrFail($salesOrder->id);
            abort_unless($order->status === 'draft', 409, 'Hanya Sales Order berstatus draft yang dapat diubah.');
            $branch = Branch::query()->lockForUpdate()->findOrFail($data['branch_id']);
            $customer = \App\Models\Customer::query()->findOrFail($data['customer_id']);
            abort_if(!$branch->is_active || !$customer->is_active, 422, 'Cabang dan pelanggan harus aktif.');

            $lines = $this->validatedLines($data['items']);
            $subtotal = '0.0000';
            foreach ($lines as $line) {
                $subtotal = DecimalAmount::add($subtotal, $line['line_total']);
            }

            $order->update([
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'order_date' => $data['order_date'],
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
                'event_type' => 'SalesOrderDraftUpdated',
                'aggregate_type' => 'sales_order',
                'aggregate_id' => (string) $order->id,
                'payload' => [
                    'sales_order_id' => $order->id,
                    'document_no' => $order->document_no,
                    'branch_id' => $order->branch_id,
                    'updated_by' => $request->user()->id,
                ],
                'occurred_at' => now(),
                'available_at' => now(),
            ]);

            return $order->load(['items.product:id,code,name,tracking_type','items.variant:id,sku,variant_name','items.unit:id,code,name','customer:id,code,name','branch:id,code,name','currency:id,code']);
        }, 3);

        return $this->success(['sales_order' => $order]);
    }

    /**
     * Allocate the final sales order number inside the caller's transaction.
     * When no sequence/financial year is configured yet, fall back to the
     * legacy draft identifier so order creation never fails on numbering.
     */
    private function allocateDocumentNumber(int $branchId, string $orderDate): string
    {
        try {
            return app(DocumentNumberService::class)->next('sales_order', $branchId, Carbon::parse($orderDate));
        } catch (\RuntimeException | \InvalidArgumentException $e) {
            Log::warning('Sales order document number allocation failed; using draft fallback.', [
                'branch_id' => $branchId,
                'order_date' => $orderDate,
                'reason' => $e->getMessage(),
            ]);

            return 'SO-DRAFT-'.Str::uuid();
        }
    }

    private function validatedLines(array $items): array
    {
        $lines = [];
        foreach ($items as $index => $item) {
            $product = Product::query()->with('baseUnit:id,unit_type')->findOrFail($item['product_id']);
            abort_if(!$product->is_active, 422, 'Produk nonaktif tidak dapat ditambahkan.');
            abort_if(!$product->is_sellable, 422, 'Produk tidak diizinkan untuk transaksi ini.');
            $unit = Unit::query()->findOrFail($item['unit_id']);
            abort_if(!$unit->is_active || $unit->unit_type !== $product->baseUnit->unit_type, 422, 'Satuan item harus aktif dan memiliki jenis yang sama dengan satuan dasar produk.');
            if (!empty($item['variant_id'])) {
                $variant = \App\Models\ProductVariant::query()->findOrFail($item['variant_id']);
                abort_if($variant->product_id !== $product->id || !$variant->is_active, 422, 'Varian tidak sesuai dengan produk.');
            }
            $discount = (string) ($item['discount_rate'] ?? '0');
            $total = DecimalAmount::lineTotal($item['qty_ordered'], $item['unit_price'], $discount);
            $lines[] = [
                'product_id' => $product->id,
                'variant_id' => $item['variant_id'] ?? null,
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
