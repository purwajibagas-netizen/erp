<?php

namespace App\\Services;

use App\\Models\\DocumentSequence;
use App\\Models\\FinancialYear;
use Illuminate\\Support\\Carbon;
use Illuminate\\Support\\Facades\\DB;
use InvalidArgumentException;
use RuntimeException;

final class DocumentNumberService
{
    /**
     * Allocate a number for the financial year containing the document date.
     * The caller owns the transaction so the sequence row lock is retained
     * until the complete business operation commits or rolls back.
     */
    public function next(string $documentType, ?int $branchId, Carbon $date): string
    {
        if (! DB::transactionLevel()) {
            throw new RuntimeException('Document number allocation requires an active database transaction.');
        }

        $documentDate = $date->toDateString();
        $financialYears = FinancialYear::query()
            ->whereDate('start_date', '<=', $documentDate)
            ->whereDate('end_date', '>=', $documentDate)
            ->get();

        if ($financialYears->count() !== 1) {
            throw new RuntimeException(
                "Document date [{$documentDate}] must belong to exactly one financial year."
            );
        }

        /** @var FinancialYear $financialYear */
        $financialYear = $financialYears->first();

        $query = DocumentSequence::query()
            ->where('document_type', $documentType)
            ->where('financial_year_id', $financialYear->id)
            ->where('is_active', true);

        if ($branchId === null) {
            $query->whereNull('branch_id');
        } else {
            $query->where(function ($scope) use ($branchId): void {
                $scope->where('branch_id', $branchId)->orWhereNull('branch_id');
            })->orderByRaw('branch_id IS NULL');
        }

        /** @var DocumentSequence|null $sequence */
        $sequence = $query->lockForUpdate()->first();

        if (! $sequence) {
            throw new RuntimeException(
                "No active document sequence configured for [{$documentType}] and financial year [{$financialYear->name}]."
            );
        }

        if ($sequence->reset_policy !== 'year') {
            throw new InvalidArgumentException(
                'Document numbering reset policy must be financial-year based.'
            );
        }

        $period = match ($sequence->period_format) {
            'year' => $financialYear->name,
            'month' => $date->format('Ym'),
            'none' => null,
            default => throw new InvalidArgumentException('Unsupported document sequence period format.'),
        };

        $number = $sequence->next_number;
        $sequence->next_number = $number + 1;
        $sequence->save();

        $counter = str_pad((string) $number, $sequence->padding, '0', STR_PAD_LEFT);
        $parts = array_filter(
            [$sequence->prefix, $period, $counter],
            static fn ($part) => $part !== null && $part !== ''
        );

        return implode('/', $parts);
    }
}
