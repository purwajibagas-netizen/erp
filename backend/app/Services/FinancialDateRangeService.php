<?php

namespace App\\Services;

use App\\Models\\FinancialPeriod;
use App\\Models\\FinancialYear;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Validation\\ValidationException;

class FinancialDateRangeService
{
    public function createYear(array $attributes): FinancialYear
    {
        return DB::transaction(function () use ($attributes): FinancialYear {
            DB::table('organization_date_range_locks')
                ->where('lock_key', 'financial_years')
                ->lockForUpdate()
                ->first();

            $overlap = FinancialYear::query()
                ->whereDate('start_date', '<=', $attributes['end_date'])
                ->whereDate('end_date', '>=', $attributes['start_date'])
                ->exists();

            if ($overlap) {
                throw ValidationException::withMessages([
                    'start_date' => ['Rentang tahun buku bertumpang tindih dengan tahun buku yang sudah terdaftar.'],
                ]);
            }

            return FinancialYear::query()->create($attributes);
        });
    }

    public function createPeriod(FinancialYear $financialYear, array $attributes): FinancialPeriod
    {
        return DB::transaction(function () use ($financialYear, $attributes): FinancialPeriod {
            $lockedYear = FinancialYear::query()
                ->whereKey($financialYear->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $periodExists = $lockedYear->periods()
                ->where('period_code', $attributes['period_code'])
                ->exists();

            if ($periodExists) {
                throw ValidationException::withMessages([
                    'period_code' => ['Kode periode sudah digunakan pada tahun buku ini.'],
                ]);
            }

            $overlap = $lockedYear->periods()
                ->whereDate('start_date', '<=', $attributes['end_date'])
                ->whereDate('end_date', '>=', $attributes['start_date'])
                ->exists();

            if ($overlap) {
                throw ValidationException::withMessages([
                    'start_date' => ['Rentang periode bertumpang tindih dengan periode lain dalam tahun buku ini.'],
                ]);
            }

            return $lockedYear->periods()->create($attributes);
        });
    }
}
