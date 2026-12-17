<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use App\Models\ProductCategory;
use App\Models\ProductCategoryAccountMapping;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ProductCategoryAccountMappingController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('accounting.mappings.view');
        $rows = ProductCategoryAccountMapping::query()
            ->with(['category:id,code,name', 'inventoryAccount:id,account_code,account_name', 'expenseAccount:id,account_code,account_name', 'creator:id,name', 'activator:id,name'])
            ->orderBy('category_id')->orderByDesc('effective_from')->get();

        return $this->success($rows);
    }

    public function options(): JsonResponse
    {
        Gate::authorize('accounting.mappings.view');

        return $this->success([
            'categories' => ProductCategory::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'inventory_accounts' => ChartOfAccount::query()->where('is_active', true)->where('account_type', 'ASSET')->where('normal_balance', 'DEBIT')->whereDoesntHave('children')->orderBy('account_code')->get(['id', 'account_code', 'account_name']),
            'expense_accounts' => ChartOfAccount::query()->where('is_active', true)->whereIn('account_type', ['EXPENSE'])->where('normal_balance', 'DEBIT')->whereDoesntHave('children')->orderBy('account_code')->get(['id', 'account_code', 'account_name']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('accounting.mappings.manage');
        $data = $request->validate([
            'category_id' => ['required', 'integer', 'exists:product_categories,id'],
            'inventory_account_id' => ['nullable', 'integer', 'exists:chart_of_accounts,id', 'required_without:expense_account_id'],
            'expense_account_id' => ['nullable', 'integer', 'exists:chart_of_accounts,id', 'required_without:inventory_account_id'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);

        $category = ProductCategory::query()->findOrFail($data['category_id']);
        if (! $category->is_active) {
            throw ValidationException::withMessages(['category_id' => 'Kategori produk tidak aktif.']);
        }

        $accounts = ChartOfAccount::query()->whereIn('id', array_filter([$data['inventory_account_id'] ?? null, $data['expense_account_id'] ?? null]))
            ->where('is_active', true)->whereDoesntHave('children')->get()->keyBy('id');
        foreach (['inventory_account_id' => 'ASSET', 'expense_account_id' => 'EXPENSE'] as $field => $type) {
            if (! empty($data[$field])) {
                $account = $accounts->get((int) $data[$field]);
                $allowedTypes = $field === 'expense_account_id' ? ['EXPENSE'] : [$type];
                if (! $account || ! in_array($account->account_type, $allowedTypes, true) || $account->normal_balance !== 'DEBIT') {
                    throw ValidationException::withMessages([$field => 'Akun harus COA aktif, leaf account, bersaldo normal DEBIT, dan sesuai jenis mapping.']);
                }
            }
        }

        $mapping = ProductCategoryAccountMapping::query()->create([
            'category_id' => $category->id,
            'inventory_account_id' => $data['inventory_account_id'] ?? null,
            'expense_account_id' => $data['expense_account_id'] ?? null,
            'effective_from' => $data['effective_from'],
            'effective_to' => $data['effective_to'] ?? null,
            'status' => 'draft',
            'created_by' => $request->user()?->id,
        ]);

        return $this->success($mapping->load(['category:id,code,name', 'inventoryAccount:id,account_code,account_name', 'expenseAccount:id,account_code,account_name']), status: 201);
    }

    public function activate(Request $request, ProductCategoryAccountMapping $mapping): JsonResponse
    {
        Gate::authorize('accounting.mappings.manage');
        $activated = DB::transaction(function () use ($mapping, $request): ProductCategoryAccountMapping {
            $locked = ProductCategoryAccountMapping::query()->whereKey($mapping->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'Hanya mapping draft yang dapat diaktifkan.']);
            }
            $locked->load(['category', 'inventoryAccount', 'expenseAccount']);
            if (! $locked->category?->is_active || (! $locked->inventory_account_id && ! $locked->expense_account_id)) {
                throw ValidationException::withMessages(['category_id' => 'Kategori harus aktif dan minimal satu akun mapping harus tersedia.']);
            }
            foreach ([[$locked->inventoryAccount, ['ASSET']], [$locked->expenseAccount, ['EXPENSE']]] as [$account, $types]) {
                if ($account && (! $account->isPostable() || ! in_array($account->account_type, $types, true) || $account->normal_balance !== 'DEBIT')) {
                    throw ValidationException::withMessages(['status' => 'Mapping berisi akun yang tidak valid atau tidak dapat diposting.']);
                }
            }
            $overlap = ProductCategoryAccountMapping::query()->where('id', '<>', $locked->id)
                ->where('category_id', $locked->category_id)->where('status', 'active')
                ->whereDate('effective_from', '<=', $locked->effective_to?->toDateString() ?? '9999-12-31')
                ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $locked->effective_from->toDateString()))
                ->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['effective_from' => 'Sudah ada mapping aktif untuk kategori pada rentang tanggal yang bertumpang tindih.']);
            }
            $locked->update(['status' => 'active', 'activated_by' => $request->user()?->id, 'activated_at' => now()]);

            return $locked->load(['category:id,code,name', 'inventoryAccount:id,account_code,account_name', 'expenseAccount:id,account_code,account_name', 'creator:id,name', 'activator:id,name']);
        });

        return $this->success($activated);
    }

    private function success(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data, 'meta' => ['timestamp' => now()->toISOString()]], $status);
    }
}
