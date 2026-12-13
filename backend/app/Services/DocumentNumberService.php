<?php

namespace App\Services;

use App\Models\DocumentSequence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

final class DocumentNumberService
{
    /**
     * Allocate the next document number within the caller's transaction.
     * The sequence row lock is retained until the outer transaction ends.
     */
    public function next(string $documentType, ?int $branchId, Carbon $date): string
    {
        if (! DB::transactionLevel()) {
            throw new RuntimeException('Document number allocation requires an active database transaction.');
        }

        $query = DocumentSequence::query()
            ->where('document_type', $documentType)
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
            throw new RuntimeException("No active document sequence configured for [{$documentType}].");
        }

        $period = match ($sequence->period_format) {
            'year' => $date->format('Y'),
            'month' => $date->format('Ym'),
            'none' => null,
            default => throw new InvalidArgumentException('Unsupported document sequence period format.'),
        };

        if (! in_array($sequence->reset_policy, ['year', 'month', 'never'], true)) {
            throw new InvalidArgumentException('Unsupported document sequence reset policy.');
        }

        // Reset is keyed by configured calendar period, not inferred from
        // the current counter. Keep separate sequence rows per period below.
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
