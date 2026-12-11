<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ExchangeRate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ExchangeRateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('organization.exchange-rates.view');

        $rates = ExchangeRate::query()
            ->with(['fromCurrency:id,code,name', 'toCurrency:id,code,name'])
            ->when($request->integer('from_currency_id'), fn ($query, $id) => $query->where('from_currency_id', $id))
            ->when($request->integer('to_currency_id'), fn ($query, $id) => $query->where('to_currency_id', $id))
            ->when($request->date('effective_date'), fn ($query, $date) => $query->whereDate('effective_date', $date))
            ->orderByDesc('effective_date')
            ->paginate(50);

        return response()->json([
            'success' => true,
            'data' => $rates->items(),
            'meta' => [
                'pagination' => [
                    'current_page' => $rates->currentPage(),
                    'per_page' => $rates->perPage(),
                    'last_page' => $rates->lastPage(),
                    'total' => $rates->total(),
                ],
                'timestamp' => now()->toISOString(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('organization.exchange-rates.manage');

        $validated = $request->validate([
            'from_currency_id' => ['required', 'integer', 'exists:currencies,id', 'different:to_currency_id'],
            'to_currency_id' => ['required', 'integer', 'exists:currencies,id'],
            'effective_date' => ['required', 'date_format:Y-m-d'],
            'rate' => ['required', 'numeric', 'gt:0', 'decimal:0,8'],
            'source' => ['nullable', 'string', 'max:100'],
        ]);

        if ((int) $validated['from_currency_id'] === (int) $validated['to_currency_id']) {
            throw ValidationException::withMessages([
                'to_currency_id' => ['Mata uang asal dan tujuan harus berbeda.'],
            ]);
        }

        $rate = ExchangeRate::query()->create($validated)
            ->load(['fromCurrency:id,code,name', 'toCurrency:id,code,name']);

        return response()->json([
            'success' => true,
            'data' => ['exchange_rate' => $rate],
            'meta' => ['timestamp' => now()->toISOString()],
        ], 201);
    }
}
