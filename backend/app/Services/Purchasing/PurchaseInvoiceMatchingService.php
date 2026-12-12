<?php

namespace App\Services\Purchasing;

use App\Models\GoodsReceiptItem;
use App\Models\MatchDispute;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use App\Models\PurchaseOrderItem;
use App\Models\ThreeWayMatchAllocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseInvoiceMatchingService
{
    public function allocate(
        int $invoiceItemId,
        int $purchaseOrderItemId,
        int $goodsReceiptItemId,
        string $quantity,
        string $amount,
    ): ThreeWayMatchAllocation {
        return DB::transaction(function () use ($invoiceItemId, $purchaseOrderItemId, $goodsReceiptItemId, $quantity, $amount): ThreeWayMatchAllocation {
            $invoiceItem = PurchaseInvoiceItem::query()->lockForUpdate()->findOrFail($invoiceItemId);
            $invoice = $invoiceItem->invoice()->lockForUpdate()->firstOrFail();
            $poItem = PurchaseOrderItem::query()->lockForUpdate()->findOrFail($purchaseOrderItemId);
            $purchaseOrder = $poItem->purchaseOrder()->lockForUpdate()->firstOrFail();
            $grItem = GoodsReceiptItem::query()->lockForUpdate()->findOrFail($goodsReceiptItemId);
            $goodsReceipt = $grItem->goodsReceipt()->lockForUpdate()->firstOrFail();

            $this->assertPositiveDecimal($quantity, 'quantity', 6);
            $this->assertNonNegativeDecimal($amount, 'amount', 4);

            if ($invoice->status !== 'draft') {
                throw ValidationException::withMessages(['invoice' => 'Matching allocations can only be changed while the Purchase Invoice is draft.']);
            }
            if ($goodsReceipt->status !== 'posted') {
                throw ValidationException::withMessages(['goods_receipt' => 'Only a posted Goods Receipt can be matched.']);
            }
            if ((int) $grItem->purchase_order_item_id !== (int) $poItem->id
                || (int) $goodsReceipt->purchase_order_id !== (int) $purchaseOrder->id) {
                throw ValidationException::withMessages(['source' => 'Goods Receipt item must belong to the selected Purchase Order item.']);
            }
            if ((int) $invoice->branch_id !== (int) $purchaseOrder->branch_id
                || (int) $invoice->supplier_id !== (int) $purchaseOrder->supplier_id
                || (int) $invoice->currency_id !== (int) $purchaseOrder->currency_id
                || (int) $goodsReceipt->branch_id !== (int) $purchaseOrder->branch_id) {
                throw ValidationException::withMessages(['source' => 'Purchase Invoice, Purchase Order, and Goods Receipt must belong to the same supplier, branch, and transaction currency.']);
            }
            if ((int) $invoiceItem->product_id !== (int) $poItem->product_id
                || (int) $invoiceItem->unit_id !== (int) $poItem->unit_id
                || (int) $invoiceItem->product_id !== (int) $grItem->product_id
                || (int) $invoiceItem->unit_id !== (int) $grItem->unit_id) {
                throw ValidationException::withMessages(['source' => 'Invoice, Purchase Order, and Goods Receipt product and unit must match.']);
            }

            $this->assertWithinRemaining(
                (string) $invoiceItem->qty,
                $this->sumAllocatedQuantity($invoiceItem->matchAllocations()->pluck('matched_qty')->all()),
                $quantity,
                'Purchase Invoice line',
            );
            $this->assertWithinRemaining(
                (string) $poItem->qty_ordered,
                $this->allocatedAgainstPurchaseOrder($poItem->id),
                $quantity,
                'Purchase Order line',
            );
            $this->assertWithinRemaining(
                (string) $grItem->qty_received,
                $this->sumAllocatedQuantity(ThreeWayMatchAllocation::query()->where('goods_receipt_item_id', $grItem->id)->pluck('matched_qty')->all()),
                $quantity,
                'Goods Receipt line',
            );

            // Variance tolerance is a business decision and is intentionally not inferred.
            // This record is provisional until the configured matching policy is approved.
            return ThreeWayMatchAllocation::query()->create([
                'purchase_invoice_item_id' => $invoiceItem->id,
                'purchase_order_item_id' => $poItem->id,
                'goods_receipt_item_id' => $grItem->id,
                'matched_qty' => $quantity,
                'matched_amount' => $amount,
                'variance_qty' => '0',
                'variance_amount' => '0',
                'result_status' => 'pending_tolerance_review',
            ]);
        }, 3);
    }

    public function openDispute(
        int $purchaseInvoiceId,
        ?int $allocationId,
        string $reasonCode,
        ?array $varianceDetail = null,
    ): MatchDispute {
        return DB::transaction(function () use ($purchaseInvoiceId, $allocationId, $reasonCode, $varianceDetail): MatchDispute {
            $invoice = PurchaseInvoice::query()->lockForUpdate()->findOrFail($purchaseInvoiceId);
            if ($invoice->status !== 'draft') {
                throw ValidationException::withMessages(['invoice' => 'Disputes can only be opened while the Purchase Invoice is draft.']);
            }
            if ($allocationId !== null) {
                $allocation = ThreeWayMatchAllocation::query()->lockForUpdate()->findOrFail($allocationId);
                if ((int) $allocation->invoiceItem->purchase_invoice_id !== (int) $invoice->id) {
                    throw ValidationException::withMessages(['allocation' => 'The matching allocation does not belong to this Purchase Invoice.']);
                }
            }
            if (trim($reasonCode) === '') {
                throw ValidationException::withMessages(['reason_code' => 'A dispute reason code is required.']);
            }

            return MatchDispute::query()->create([
                'purchase_invoice_id' => $invoice->id,
                'match_allocation_id' => $allocationId,
                'reason_code' => $reasonCode,
                'variance_detail' => $varianceDetail,
                'status' => 'open',
            ]);
        }, 3);
    }

    private function allocatedAgainstPurchaseOrder(int $purchaseOrderItemId): string
    {
        return $this->sumAllocatedQuantity(
            ThreeWayMatchAllocation::query()
                ->where('purchase_order_item_id', $purchaseOrderItemId)
                ->pluck('matched_qty')
                ->all()
        );
    }

    /**
     * Aggregate DECIMAL values as strings. SQL SUM on SQLite can coerce DECIMAL
     * values to binary floating point; BCMath avoids introducing another
     * rounding error in application-side remaining-quantity checks.
     */
    private function sumAllocatedQuantity(array $values): string
    {
        $this->assertBcmathAvailable();
        $total = '0.000000';

        foreach ($values as $value) {
            $total = bcadd($total, (string) $value, 6);
        }

        return $total;
    }

    private function assertBcmathAvailable(): void
    {
        if (! extension_loaded('bcmath')) {
            throw new \RuntimeException('The BCMath PHP extension is required for exact ERP decimal matching.');
        }
    }

    private function assertWithinRemaining(string $sourceQuantity, string $allocatedQuantity, string $requestedQuantity, string $sourceName): void
    {
        $remaining = $this->decimalSubtract($sourceQuantity, $allocatedQuantity, 6);
        if ($this->decimalCompare($requestedQuantity, $remaining, 6) === 1) {
            throw ValidationException::withMessages(['quantity' => "Matching quantity exceeds the remaining {$sourceName} quantity."]);
        }
    }

    private function assertPositiveDecimal(string $value, string $field, int $scale): void
    {
        $this->assertDecimalFormat($value, $field, $scale);
        if ($this->decimalCompare($value, '0', $scale) !== 1) {
            throw ValidationException::withMessages([$field => 'The value must be greater than zero.']);
        }
    }

    private function assertNonNegativeDecimal(string $value, string $field, int $scale): void
    {
        $this->assertDecimalFormat($value, $field, $scale);
        if ($this->decimalCompare($value, '0', $scale) === -1) {
            throw ValidationException::withMessages([$field => 'The value must not be negative.']);
        }
    }

    private function assertDecimalFormat(string $value, string $field, int $scale): void
    {
        $integerDigits = 20 - $scale;
        $pattern = '/^\d{1,' . $integerDigits . '}(?:\.\d{1,' . $scale . '})?$/';
        if (! preg_match($pattern, $value)) {
            throw ValidationException::withMessages([$field => 'The value has an invalid decimal format or precision.']);
        }
    }

    private function decimalCompare(string $left, string $right, int $scale): int
    {
        $this->assertBcmathAvailable();

        return bccomp($left, $right, $scale);
    }

    private function decimalSubtract(string $left, string $right, int $scale): string
    {
        $this->assertBcmathAvailable();

        return bcsub($left, $right, $scale);
    }
}
