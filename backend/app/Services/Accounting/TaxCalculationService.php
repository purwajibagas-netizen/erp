<?php

namespace App\Services\Accounting;

use App\Models\TaxCode;
use App\Models\TaxRate;
use App\Support\DecimalAmount;
use Illuminate\Validation\ValidationException;

class TaxCalculationService
{
    /**
     * Resolve exactly one effective rate for a tax code and transaction date.
     * A missing or inactive rule is an error; tax must never silently default to zero.
     */
    public function resolveRate(TaxCode $taxCode, string $transactionDate): TaxRate
    {
        if (! $taxCode->is_active
            || $transactionDate < $taxCode->effective_from->toDateString()
            || ($taxCode->effective_to && $transactionDate > $taxCode->effective_to->toDateString())) {
            throw ValidationException::withMessages(['tax_code_id' => 'Tax Code tidak aktif atau tidak berlaku pada tanggal transaksi.']);
        }

        $rate = $taxCode->rates()
            ->whereDate('effective_from', '<=', $transactionDate)
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $transactionDate))
            ->first();

        if (! $rate) {
            throw ValidationException::withMessages(['tax_code_id' => 'Tarif pajak yang berlaku pada tanggal transaksi belum dikonfigurasi.']);
        }

        return $rate;
    }

    /**
     * Calculate one percentage tax. Input amount is the line amount before tax for
     * exclusive pricing and the gross line amount for inclusive pricing.
     */
    public function calculate(string $amount, string $rate, string $priceMode): array
    {
        if (! in_array($priceMode, ['exclusive', 'inclusive'], true)) {
            throw ValidationException::withMessages(['price_mode' => 'Mode harga pajak tidak didukung.']);
        }

        if ($priceMode === 'exclusive') {
            $taxableBase = $amount;
            $taxAmount = DecimalAmount::percentageAmount($taxableBase, $rate);
            $grossAmount = DecimalAmount::add($taxableBase, $taxAmount);
        } else {
            $taxAmount = DecimalAmount::inclusiveTaxAmount($amount, $rate);
            $taxableBase = DecimalAmount::subtractAmounts($amount, $taxAmount);
            $grossAmount = $amount;
        }

        return [
            'taxable_base' => $taxableBase,
            'tax_amount' => $taxAmount,
            'gross_amount' => $grossAmount,
            'price_mode' => $priceMode,
            'rounding_mode' => 'half_up',
            'amount_scale' => 4,
            'rate_scale' => 6,
        ];
    }
}
