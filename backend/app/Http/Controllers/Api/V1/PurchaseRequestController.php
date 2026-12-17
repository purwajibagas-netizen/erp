<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CompanyProfile;
use App\Models\Currency;
use App\Support\DecimalAmount;
use App\Models\Branch;
use App\Models\OutboxMessage;
use App\Models\Product;
use App\Models\PurchaseRequest;
use App\Models\Unit;
use App\Models\Warehouse;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class PurchaseRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.requests.view');
        $query = PurchaseRequest::query()->with([
            'branch:id,code,name', 'warehouse:id,branch_id,code,name', 'requester:id,name', 'currency:id,code,name,symbol',
            'items.product:id,code,name', 'items.unit:id,code,name',

        ]);
        if (! $request->user()->isSuperAdmin()) {
            $query->whereIn('branch_id', $request->user()->branchAccess()->select('branches.id'));
        }

        return $this->success($query->latest('id')->paginate(50));
    }

    public function show(Request $request, PurchaseRequest $purchaseRequest): JsonResponse
    {
        Gate::authorize('purchasing.requests.view');
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $purchaseRequest->branch_id), 403);

        return $this->success(['purchase_request' => $purchaseRequest->load([
            'branch:id,code,name', 'warehouse:id,branch_id,code,name', 'requester:id,name', 'currency:id,code,name,symbol',
            'items.product:id,code,name', 'items.unit:id,code,name',

        ])]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.requests.manage');
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'request_date' => ['required', 'date'],
            'required_date' => ['required', 'date', 'after_or_equal:request_date'],
            'justification' => ['required', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'numeric', 'gt:0', 'decimal:0,6'],
            'items.*.unit_id' => ['required', 'integer', 'exists:units,id'],
            'items.*.estimated_price' => ['required', 'numeric', 'gte:0', 'decimal:0,4'],
        ]);
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $data['branch_id']), 403);

        $purchaseRequest = DB::transaction(function () use ($data, $request): PurchaseRequest {
            $profile = CompanyProfile::query()->first();
            $baseCurrency = $profile
                ? Currency::query()->whereKey($profile->base_currency_id)->where('is_active', true)->first()
                : null;
            abort_unless($baseCurrency, 409, 'Base Currency perusahaan harus dikonfigurasi dan aktif sebelum membuat atau mengubah Purchase Request.');
            $branch = Branch::query()->lockForUpdate()->findOrFail($data['branch_id']);
            abort_if(! $branch->is_active, 422, 'Cabang harus aktif.');
            $warehouse = Warehouse::query()->findOrFail($data['warehouse_id']);
            abort_unless((int) $warehouse->branch_id === (int) $branch->id, 422, 'Warehouse harus berada pada cabang yang dipilih.');
            abort_if(! $warehouse->is_active, 422, 'Warehouse harus aktif.');
            abort_unless($request->user()->canAccessWarehouse((int) $warehouse->id), 403, 'Akses warehouse tidak diizinkan.');

            $documentNo = 'PR-' . now()->format('Ymd') . '-' . Str::upper(Str::random(8));
            $header = PurchaseRequest::query()->create([
                'document_no' => $documentNo,
                'branch_id' => $branch->id,
                'warehouse_id' => $warehouse->id,
                'requested_by' => $request->user()->id,
                'request_date' => $data['request_date'],
                'required_date' => $data['required_date'],
                'currency_id' => $baseCurrency->id,
                'estimated_total' => '0.0000',
                'status' => 'draft',
                'justification' => $data['justification'],
            ]);

            $estimatedTotal = '0.0000';
            foreach ($data['items'] as $index => $item) {
                $product = Product::query()->with('baseUnit:id,unit_type')->findOrFail($item['product_id']);
                abort_if(! $product->is_active || ! $product->is_purchasable, 422, 'Produk harus aktif dan dapat dibeli.');
                $unit = Unit::query()->findOrFail($item['unit_id']);
                abort_if(! $unit->is_active || $unit->unit_type !== $product->baseUnit->unit_type, 422, 'Satuan harus aktif dan sesuai jenis satuan produk.');

                $header->items()->create([
                    'line_no' => $index + 1,
                    'product_id' => $product->id,
                    'qty' => $item['qty'],
                    'unit_id' => $unit->id,
                    'estimated_price' => $item['estimated_price'],
                ]);
                $estimatedTotal = DecimalAmount::add($estimatedTotal, DecimalAmount::lineTotal((string) $item['qty'], (string) $item['estimated_price']));
            }
            $header->update(['estimated_total' => $estimatedTotal]);

            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(),
                'event_type' => 'PurchaseRequestDraftCreated',
                'aggregate_type' => 'purchase_request',
                'aggregate_id' => (string) $header->id,
                'payload' => ['purchase_request_id' => $header->id, 'document_no' => $header->document_no, 'branch_id' => $header->branch_id, 'created_by' => $request->user()->id],
                'occurred_at' => now(),
                'available_at' => now(),
            ]);

            return $header->load(['branch:id,code,name', 'warehouse:id,branch_id,code,name', 'requester:id,name', 'currency:id,code,name,symbol', 'items.product:id,code,name', 'items.unit:id,code,name']);
        }, 3);

        return $this->success(['purchase_request' => $purchaseRequest], 201);
    }

    public function update(Request $request, PurchaseRequest $purchaseRequest): JsonResponse
    {
        Gate::authorize('purchasing.requests.manage');
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $purchaseRequest->branch_id), 403);

        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'request_date' => ['required', 'date'],
            'required_date' => ['required', 'date', 'after_or_equal:request_date'],
            'justification' => ['required', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'numeric', 'gt:0', 'decimal:0,6'],
            'items.*.unit_id' => ['required', 'integer', 'exists:units,id'],
            'items.*.estimated_price' => ['required', 'numeric', 'gte:0', 'decimal:0,4'],
        ]);
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $data['branch_id']), 403);

        $updated = DB::transaction(function () use ($data, $request, $purchaseRequest): PurchaseRequest {
            $document = PurchaseRequest::query()->lockForUpdate()->findOrFail($purchaseRequest->id);
            abort_unless(in_array($document->status, ['draft', 'revision_required', 'approval_invalidated'], true), 409, 'Purchase Request hanya dapat diubah saat draft atau membutuhkan revisi.');
            $profile = CompanyProfile::query()->first();
            $baseCurrency = $profile
                ? Currency::query()->whereKey($profile->base_currency_id)->where('is_active', true)->first()
                : null;
            abort_unless($baseCurrency, 409, 'Base Currency perusahaan harus dikonfigurasi dan aktif sebelum membuat atau mengubah Purchase Request.');
            $branch = Branch::query()->lockForUpdate()->findOrFail($data['branch_id']);
            abort_if(! $branch->is_active, 422, 'Cabang harus aktif.');
            $warehouse = Warehouse::query()->findOrFail($data['warehouse_id']);
            abort_unless((int) $warehouse->branch_id === (int) $branch->id, 422, 'Warehouse harus berada pada cabang yang dipilih.');
            abort_if(! $warehouse->is_active, 422, 'Warehouse harus aktif.');
            abort_unless($request->user()->canAccessWarehouse((int) $warehouse->id), 403, 'Akses warehouse tidak diizinkan.');

            $validatedItems = [];
            $estimatedTotal = '0.0000';
            foreach ($data['items'] as $index => $item) {
                $product = Product::query()->with('baseUnit:id,unit_type')->findOrFail($item['product_id']);
                abort_if(! $product->is_active || ! $product->is_purchasable, 422, 'Produk harus aktif dan dapat dibeli.');
                $unit = Unit::query()->findOrFail($item['unit_id']);
                abort_if(! $unit->is_active || $unit->unit_type !== $product->baseUnit->unit_type, 422, 'Satuan harus aktif dan sesuai jenis satuan produk.');
                $validatedItems[] = [
                    'line_no' => $index + 1,
                    'product_id' => $product->id,
                    'qty' => $item['qty'],
                    'unit_id' => $unit->id,
                    'estimated_price' => $item['estimated_price'],
                ];
                $estimatedTotal = DecimalAmount::add($estimatedTotal, DecimalAmount::lineTotal((string) $item['qty'], (string) $item['estimated_price']));
            }

            $document->update([
                'branch_id' => $branch->id,
                'warehouse_id' => $warehouse->id,
                'request_date' => $data['request_date'],
                'required_date' => $data['required_date'],
                'justification' => $data['justification'],
                'currency_id' => $baseCurrency->id,
                'estimated_total' => $estimatedTotal,
            ]);
            $document->items()->delete();
            foreach ($validatedItems as $line) {
                $document->items()->create($line);
            }
            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(),
                'event_type' => 'PurchaseRequestDraftUpdated',
                'aggregate_type' => 'purchase_request',
                'aggregate_id' => (string) $document->id,
                'payload' => [
                    'purchase_request_id' => $document->id,
                    'document_no' => $document->document_no,
                    'branch_id' => $document->branch_id,
                    'updated_by' => $request->user()->id,
                ],
                'occurred_at' => now(),
                'available_at' => now(),
            ]);

            return $document->load([
                'branch:id,code,name', 'warehouse:id,branch_id,code,name', 'requester:id,name', 'currency:id,code,name,symbol',
                'items.product:id,code,name', 'items.unit:id,code,name',

            ]);
        }, 3);

        return $this->success(['purchase_request' => $updated]);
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
