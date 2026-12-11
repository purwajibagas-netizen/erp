<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CurrencyController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('organization.currencies.view');

        $currencies = Currency::query()->orderBy('code')->paginate(50);

        return $this->success($currencies->items(), [
            'current_page' => $currencies->currentPage(),
            'per_page' => $currencies->perPage(),
            'last_page' => $currencies->lastPage(),
            'total' => $currencies->total(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('organization.currencies.manage');

        $validated = $request->validate([
            'code' => ['required', 'string', 'size:3', 'alpha', 'uppercase', 'unique:currencies,code'],
            'name' => ['required', 'string', 'max:100'],
            'symbol' => ['nullable', 'string', 'max:12'],
            'decimal_places' => ['sometimes', 'integer', 'between:0,6'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return $this->success(Currency::query()->create($validated), status: 201);
    }

    public function update(Request $request, Currency $currency): JsonResponse
    {
        Gate::authorize('organization.currencies.manage');

        $validated = $request->validate([
            'code' => ['sometimes', 'required', 'string', 'size:3', 'alpha', 'uppercase', Rule::unique('currencies', 'code')->ignore($currency->id)],
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'symbol' => ['sometimes', 'nullable', 'string', 'max:12'],
            'decimal_places' => ['sometimes', 'integer', 'between:0,6'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $currency->update($validated);

        return $this->success($currency->refresh());
    }

    private function success(mixed $data, array $pagination = [], int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $data,
            'meta' => array_filter([
                'pagination' => $pagination ?: null,
                'timestamp' => now()->toISOString(),
            ]),
        ], $status);
    }
}
