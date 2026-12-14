<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AccountPostingMappingVersion;
use App\Models\ChartOfAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountPostingMappingController extends Controller
{
    private const MODULES = ['sales', 'purchasing', 'inventory', 'manufacturing', 'payroll', 'fixed-assets', 'finance'];
    private const SIDES = ['DEBIT', 'CREDIT'];

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('accounting.mappings.view');
        $query = AccountPostingMappingVersion::query()
            ->with(['legs.account:id,account_code,account_name', 'creator:id,name', 'activator:id,name'])
            ->orderBy('mapping_code')->orderByDesc('version');
        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(fn ($q) => $q->where('mapping_code', 'like', "%{$search}%")
                ->orWhere('mapping_name', 'like', "%{$search}%")
                ->orWhere('source_event_key', 'like', "%{$search}%")
                ->orWhere('effect_key', 'like', "%{$search}%"));
        }
        if ($request->filled('status')) $query->where('status', $request->query('status'));
        if ($request->filled('source_module')) $query->where('source_module', $request->query('source_module'));
        $rows = $query->paginate(min(max($request->integer('per_page', 30), 1), 100));
        return $this->success($rows->items(), ['current_page' => $rows->currentPage(), 'per_page' => $rows->perPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()]);
    }

    public function options(): JsonResponse
    {
        Gate::authorize('accounting.mappings.view');
        return $this->success([
            'modules' => self::MODULES,
            'sides' => self::SIDES,
            'accounts' => ChartOfAccount::query()->where('is_active', true)->whereDoesntHave('children')
                ->orderBy('account_code')->get(['id', 'account_code', 'account_name', 'account_type']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('accounting.mappings.manage');
        $data = $request->validate([
            'mapping_code' => ['required', 'string', 'max:64', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/'],
            'mapping_name' => ['required', 'string', 'max:160'],
            'source_module' => ['required', Rule::in(self::MODULES)],
            'source_event_key' => ['required', 'string', 'max:120', 'regex:/^[a-z][a-z0-9_.-]*$/'],
            'event_schema_version' => ['required', 'string', 'max:24'],
            'effect_key' => ['required', 'string', 'max:120', 'regex:/^[a-z][a-z0-9_.-]*$/'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'legs' => ['required', 'array', 'min:2', 'max:50'],
            'legs.*.side' => ['required', Rule::in(self::SIDES)],
            'legs.*.account_id' => ['required', 'integer', 'exists:chart_of_accounts,id'],
            'legs.*.description' => ['nullable', 'string', 'max:500'],
        ]);

        $sides = collect($data['legs'])->pluck('side')->unique();
        if (! $sides->contains('DEBIT') || ! $sides->contains('CREDIT')) {
            throw ValidationException::withMessages(['legs' => 'Mapping minimal harus memiliki satu baris DEBIT dan satu baris CREDIT.']);
        }
        $accountIds = collect($data['legs'])->pluck('account_id')->unique();
        $validAccounts = ChartOfAccount::query()->whereIn('id', $accountIds)->where('is_active', true)->whereDoesntHave('children')->pluck('id');
        if ($validAccounts->count() !== $accountIds->count()) {
            throw ValidationException::withMessages(['legs' => 'Semua akun mapping harus merupakan COA aktif dan leaf account.']);
        }

        $mapping = DB::transaction(function () use ($data, $request): AccountPostingMappingVersion {
            $versions = AccountPostingMappingVersion::query()->where('mapping_code', $data['mapping_code'])->lockForUpdate();
            $nextVersion = ((int) $versions->max('version')) + 1;
            $mapping = AccountPostingMappingVersion::query()->create([
                'mapping_code' => $data['mapping_code'], 'mapping_name' => $data['mapping_name'],
                'source_module' => $data['source_module'], 'source_event_key' => $data['source_event_key'],
                'event_schema_version' => $data['event_schema_version'], 'effect_key' => $data['effect_key'],
                'effective_from' => $data['effective_from'], 'effective_to' => $data['effective_to'] ?? null,
                'version' => $nextVersion, 'status' => 'draft', 'created_by' => $request->user()?->id,
            ]);
            foreach ($data['legs'] as $index => $line) {
                $mapping->legs()->create([
                    'line_no' => $index + 1, 'side' => $line['side'],
                    'account_id' => $line['account_id'], 'description' => $line['description'] ?? null,
                ]);
            }
            return $mapping->load('legs.account:id,account_code,account_name');
        });

        return $this->success($mapping, status: 201);
    }

    public function activate(Request $request, AccountPostingMappingVersion $mapping): JsonResponse
    {
        Gate::authorize('accounting.mappings.manage');
        $activated = DB::transaction(function () use ($mapping, $request): AccountPostingMappingVersion {
            $locked = AccountPostingMappingVersion::query()->whereKey($mapping->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'Hanya mapping berstatus draft yang dapat diaktifkan.']);
            }
            $locked->load('legs.account');
            if ($locked->legs->count() < 2 || ! $locked->legs->contains('side', 'DEBIT') || ! $locked->legs->contains('side', 'CREDIT')) {
                throw ValidationException::withMessages(['legs' => 'Mapping harus memiliki minimal satu leg debit dan satu leg kredit.']);
            }
            foreach ($locked->legs as $leg) {
                if (! $leg->account || ! $leg->account->isPostable()) {
                    throw ValidationException::withMessages(['legs' => 'Mapping berisi akun COA yang tidak aktif atau bukan leaf account.']);
                }
            }
            $overlap = AccountPostingMappingVersion::query()->where('id', '<>', $locked->id)
                ->where('source_event_key', $locked->source_event_key)->where('effect_key', $locked->effect_key)
                ->where('status', 'active')
                ->whereDate('effective_from', '<=', $locked->effective_to?->toDateString() ?? '9999-12-31')
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $locked->effective_from->toDateString()))
                ->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['effective_from' => 'Sudah ada mapping aktif untuk event dan accounting effect pada rentang tanggal yang bertumpang tindih.']);
            }
            $locked->status = 'active';
            $locked->activated_by = $request->user()?->id;
            $locked->activated_at = now();
            $locked->save();
            return $locked->load('legs.account:id,account_code,account_name', 'creator:id,name', 'activator:id,name');
        });
        return $this->success($activated);
    }

    public function preview(Request $request): JsonResponse
    {
        Gate::authorize('accounting.mappings.view');
        $data = $request->validate([
            'source_event_key' => ['required', 'string', 'max:120'],
            'effect_key' => ['required', 'string', 'max:120'],
            'effective_date' => ['required', 'date'],
        ]);
        $matches = AccountPostingMappingVersion::query()->with('legs.account:id,account_code,account_name')
            ->where('source_event_key', $data['source_event_key'])->where('effect_key', $data['effect_key'])
            ->where('status', 'active')->whereDate('effective_from', '<=', $data['effective_date'])
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $data['effective_date']))
            ->get();
        if ($matches->count() === 0) {
            return $this->success(['matched' => false, 'reason' => 'Tidak ada mapping aktif pada tanggal tersebut.', 'legs' => []]);
        }
        if ($matches->count() > 1) {
            return $this->success(['matched' => false, 'reason' => 'Ditemukan lebih dari satu mapping aktif; hasil ambigu dan ditolak.', 'legs' => []]);
        }
        $mapping = $matches->first();
        return $this->success([
            'matched' => true,
            'mapping' => $mapping->only(['id', 'mapping_code', 'mapping_name', 'source_module', 'source_event_key', 'event_schema_version', 'effect_key', 'effective_from', 'effective_to', 'version']),
            'legs' => $mapping->legs->map(fn ($leg) => [
                'line_no' => $leg->line_no, 'side' => $leg->side,
                'account' => $leg->account ? ['id' => $leg->account->id, 'code' => $leg->account->account_code, 'name' => $leg->account->account_name] : null,
                'description' => $leg->description,
            ]),
            'notice' => 'Preview hanya menampilkan akun dan sisi jurnal. Nominal tidak dihitung karena kontrak amount resolver per source event belum disahkan; tidak ada jurnal yang dibuat atau diposting.',
        ]);
    }

    private function success(mixed $data, array $pagination = [], int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data, 'meta' => array_filter([
            'pagination' => $pagination ?: null, 'timestamp' => now()->toISOString(),
        ])], $status);
    }
}