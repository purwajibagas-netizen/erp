<?php

namespace App\\Http\\Controllers\\Api\\V1;

use App\\Http\\Controllers\\Controller;
use App\\Models\\FinancialYear;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Gate;
use Illuminate\\Validation\\ValidationException;

class FinancialYearController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('organization.financial-periods.view');

        $years = FinancialYear::query()->withCount('periods')->orderByDesc('start_date')->paginate(25);

        return response()->json([
            'success' => true,
            'data' => $years->items(),
            'meta' => [
                'pagination' => [
                    'current_page' => $years->currentPage(),
                    'per_page' => $years->perPage(),
                    'last_page' => $years->lastPage(),
                    'total' => $years->total(),
                ],
                'timestamp' => now()->toISOString(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('organization.financial-periods.manage');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:64', 'unique:financial_years,name'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        $year = DB::transaction(function () use ($validated): FinancialYear {
            // A persistent mutex row serializes all year-range writes, including the empty-table case.
            DB::table('organization_date_range_locks')
                ->where('lock_key', 'financial_years')
                ->lockForUpdate()
                ->first();

            $overlap = FinancialYear::query()
                ->whereDate('start_date', '<=', $validated['end_date'])
                ->whereDate('end_date', '>=', $validated['start_date'])
                ->exists();

            if ($overlap) {
                throw ValidationException::withMessages([
                    'start_date' => ['Rentang tahun buku bertumpang tindih dengan tahun buku yang sudah terdaftar.'],
                ]);
            }

            return FinancialYear::query()->create($validated);
        });

        return response()->json([
            'success' => true,
            'data' => ['financial_year' => $year],
            'meta' => ['timestamp' => now()->toISOString()],
        ], 201);
    }

    public function periods(FinancialYear $financialYear): JsonResponse
    {
        Gate::authorize('organization.financial-periods.view');

        $periods = $financialYear->periods()->orderBy('start_date')->get();

        return response()->json([
            'success' => true,
            'data' => ['financial_year' => $financialYear, 'periods' => $periods],
            'meta' => ['timestamp' => now()->toISOString()],
        ]);
    }

    public function storePeriod(Request $request, FinancialYear $financialYear): JsonResponse
    {
        Gate::authorize('organization.financial-periods.manage');

        $validated = $request->validate([
            'period_code' => ['required', 'string', 'max:32', 'alpha_dash'],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$financialYear->start_date->format('Y-m-d')],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before_or_equal:'.$financialYear->end_date->format('Y-m-d')],
        ]);

        $period = DB::transaction(function () use ($financialYear, $validated) {
            // Lock the parent year so concurrent period inserts for this year serialize.
            $lockedYear = FinancialYear::query()->whereKey($financialYear->getKey())->lockForUpdate()->firstOrFail();

            $periodExists = $lockedYear->periods()
                ->where('period_code', $validated['period_code'])
                ->exists();

            if ($periodExists) {
                throw ValidationException::withMessages([
                    'period_code' => ['Kode periode sudah digunakan pada tahun buku ini.'],
                ]);
            }

            $overlap = $lockedYear->periods()
                ->whereDate('start_date', '<=', $validated['end_date'])
                ->whereDate('end_date', '>=', $validated['start_date'])
                ->exists();

            if ($overlap) {
                throw ValidationException::withMessages([
                    'start_date' => ['Rentang periode bertumpang tindih dengan periode lain dalam tahun buku ini.'],
                ]);
            }

            return $lockedYear->periods()->create($validated);
        });

        return response()->json([
            'success' => true,
            'data' => ['financial_period' => $period],
            'meta' => ['timestamp' => now()->toISOString()],
        ], 201);
    }
}
