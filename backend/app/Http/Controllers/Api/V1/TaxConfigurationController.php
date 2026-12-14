<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TaxCode;
use App\Models\TaxRate;
use App\Models\TaxType;
use App\Services\Accounting\TaxCalculationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TaxConfigurationController extends Controller
{
    public function types(): JsonResponse
    {
        Gate::authorize('accounting.taxes.view');

        return $this->success(TaxType::query()->withCount('taxCodes')->orderBy('code')->get());
    }

    public function storeType(Request $request): JsonResponse
    {
        Gate::authorize('accounting.taxes.manage');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', 'unique:tax_types,code'],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(['VAT', 'WITHHOLDING', 'OTHER'])],
            'is_withholding' => ['required', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (($data['category'] === 'WITHHOLDING') !== $data['is_withholding']) {
            throw ValidationException::withMessages(['is_withholding' => 'Kategori WITHHOLDING harus konsisten dengan flag pemotongan/pemungutan.']);
        }

        $type = TaxType::query()->create($data);
        return $this->success($type, status: 201);
    }

    public function codes(Request $request): JsonResponse
    {
        Gate::authorize('accounting.taxes.view');
        $query = TaxCode::query()->with(['taxType:id,code,name,category,is_withholding', 'rates']);
        if ($request->filled('tax_type_id')) {
            $query->where('tax_type_id', $request->integer('tax_type_id'));
        }
        if ($request->filled('active')) {
            $query->where('is_active', $request->boolean('active'));
        }

        return $this->success($query->orderBy('code')->paginate(min(max($request->integer('per_page', 30), 1), 100)));
    }

    public function storeCode(Request $request): JsonResponse
    {
        Gate::authorize('accounting.taxes.manage');
        $data = $request->validate([
            'tax_type_id' => ['required', 'integer', 'exists:tax_types,id'],
            'code' => ['required', 'string', 'max:48', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', 'unique:tax_codes,code'],
            'name' => ['required', 'string', 'max:160'],
            'calculation_method' => ['required', Rule::in(['percentage'])],
            'application_scope' => ['required', Rule::in(['purchase_line', 'purchase_document', 'payment'])],
            'price_mode' => ['required', Rule::in(['exclusive', 'inclusive'])],
            'recoverability' => ['required', Rule::in(['recoverable', 'non_recoverable', 'not_applicable'])],
            'is_active' => ['sometimes', 'boolean'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);

        $type = TaxType::query()->findOrFail($data['tax_type_id']);
        abort_unless($type->is_active, 422, 'Jenis pajak harus aktif.');
        if ($type->is_withholding && $data['recoverability'] !== 'not_applicable') {
            throw ValidationException::withMessages(['recoverability' => 'Pajak withholding tidak menggunakan atribut recoverability PPN masukan.']);
        }
        if (! $type->is_withholding && $data['application_scope'] === 'payment') {
            throw ValidationException::withMessages(['application_scope' => 'Scope payment hanya tersedia untuk pajak withholding.']);
        }

        $code = TaxCode::query()->create($data);
        return $this->success($code->load('taxType'), status: 201);
    }

    public function rates(Request $request, TaxCode $taxCode): JsonResponse
    {
        Gate::authorize('accounting.taxes.view');

        return $this->success($taxCode->rates()->orderByDesc('effective_from')->paginate(min(max($request->integer('per_page', 30), 1), 100)));
    }

    public function storeRate(Request $request, TaxCode $taxCode): JsonResponse
    {
        Gate::authorize('accounting.taxes.manage');
        $data = $request->validate([
            'rate' => ['required', 'numeric', 'gte:0', 'lte:100', 'decimal:0,6'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'source_reference' => ['nullable', 'string', 'max:500'],
        ]);

        $rate = DB::transaction(function () use ($taxCode, $data): TaxRate {
            // Lock the parent row so concurrent inserts for the same code are serialized.
            $lockedCode = TaxCode::query()->lockForUpdate()->findOrFail($taxCode->id);
            abort_unless($lockedCode->is_active, 422, 'Tax Code harus aktif.');
            abort_if($data['effective_from'] < $lockedCode->effective_from->toDateString(), 422, 'Tanggal tarif mendahului masa berlaku Tax Code.');
            abort_if($lockedCode->effective_to && $data['effective_from'] > $lockedCode->effective_to->toDateString(), 422, 'Tanggal tarif berada di luar masa berlaku Tax Code.');
            abort_if($lockedCode->effective_to && (($data['effective_to'] ?? null) === null || $data['effective_to'] > $lockedCode->effective_to->toDateString()), 422, 'Akhir masa berlaku tarif harus berada di dalam masa berlaku Tax Code.');

            $overlap = TaxRate::query()->where('tax_code_id', $lockedCode->id)
                ->whereDate('effective_from', '<=', $data['effective_to'] ?? '9999-12-31')
                ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $data['effective_from']))
                ->exists();

            if ($overlap) {
                throw ValidationException::withMessages(['effective_from' => 'Rentang tanggal tarif bertumpang tindih dengan tarif yang sudah ada.']);
            }

            return $lockedCode->rates()->create($data);
        }, 3);

        return $this->success($rate, status: 201);
    }

    public function preview(Request $request, TaxCode $taxCode, TaxCalculationService $calculator): JsonResponse
    {
        Gate::authorize('accounting.taxes.view');
        $data = $request->validate([
            'transaction_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'gte:0', 'decimal:0,4'],
        ]);

        abort_unless($taxCode->application_scope === 'purchase_line', 422, 'Preview ini hanya mendukung tax code dengan scope purchase_line.');
        abort_unless(! $taxCode->taxType()->value('is_withholding'), 422, 'Withholding tax tidak dihitung melalui preview PPN/pajak masukan pada invoice line.');
        abort_unless($taxCode->calculation_method === 'percentage', 422, 'Metode kalkulasi tax code belum didukung.');
        $rate = $calculator->resolveRate($taxCode, $data['transaction_date']);
        $calculation = $calculator->calculate((string) $data['amount'], (string) $rate->rate, $taxCode->price_mode);

        return $this->success([
            'tax_code' => ['id' => $taxCode->id, 'code' => $taxCode->code, 'name' => $taxCode->name],
            'tax_rate' => ['id' => $rate->id, 'rate' => $rate->rate, 'effective_from' => $rate->effective_from->toDateString(), 'effective_to' => $rate->effective_to?->toDateString()],
            'calculation' => $calculation,
        ]);
    }

    private function success(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $data,
            'meta' => ['timestamp' => now()->toISOString()],
        ], $status);
    }
}
