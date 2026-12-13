<?php

namespace App\Services\Sales;

use App\Models\DeliveryOrderItem;
use App\Models\InvoiceSourceAllocation;
use App\Models\SalesInvoiceItem;
use App\Models\SalesOrderItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesInvoiceSourceAllocationService
{
    public function allocateFromSalesOrder(
        int $invoiceItemId,
        int $salesOrderItemId,
        string $quantity,
        string $amount,
    ): InvoiceSourceAllocation {
        return DB::transaction(function () use ($invoiceItemId, $salesOrderItemId, $quantity, $amount): InvoiceSourceAllocation {
            $invoiceItem = SalesInvoiceItem::query()->lockForUpdate()->findOrFail($invoiceItemId);
            $source = SalesOrderItem::query()->lockForUpdate()->findOrFail($salesOrderItemId);
            $invoice = $invoiceItem->invoice()->lockForUpdate()->firstOrFail();
            $order = $source->salesOrder()->lockForUpdate()->firstOrFail();

            $this->assertPositiveDecimal($quantity, 'quantity', 6);
            $this->assertNonNegativeDecimal($amount, 'amount', 4);
            $this->assertDraftInvoice($invoice);
            $this->assertInvoiceLineRemaining($invoiceItem, $quantity);
            $this->assertSameInvoiceLine($invoiceItem, $source->product_id, $source->variant_id, $source->unit_id);

            if ((int) $invoice->branch_id !== (int) $order->branch_id
                || (int) $invoice->customer_id !== (int) $order->customer_id) {
                throw ValidationException::withMessages(['source' => 'Sales Order source must belong to the same branch and customer as the invoice.']);
            }

            $alreadyAllocated = InvoiceSourceAllocation::query()
                ->where('sales_order_item_id', $source->id)
                ->orWhereHas('deliveryOrderItem', fn ($query) => $query->where('sales_order_item_id', $source->id))
                ->sum('allocated_qty');
            $this->assertWithinRemaining((string) $source->qty_ordered, (string) $alreadyAllocated, $quantity, 'Sales Order');

            return InvoiceSourceAllocation::query()->create([
                'sales_invoice_item_id' => $invoiceItem->id,
                'sales_order_item_id' => $source->id,
                'delivery_order_item_id' => null,
                'allocated_qty' => $quantity,
                'allocated_amount' => $amount,
            ]);
        }, 3);
    }

    public function allocateFromDeliveryOrder(
        int $invoiceItemId,
        int $deliveryOrderItemId,
        string $quantity,
        string $amount,
    ): InvoiceSourceAllocation {
        return DB::transaction(function () use ($invoiceItemId, $deliveryOrderItemId, $quantity, $amount): InvoiceSourceAllocation {
            $invoiceItem = SalesInvoiceItem::query()->lockForUpdate()->findOrFail($invoiceItemId);
            $source = DeliveryOrderItem::query()->lockForUpdate()->findOrFail($deliveryOrderItemId);
            $delivery = $source->deliveryOrder()->lockForUpdate()->firstOrFail();
            $orderItem = $source->salesOrderItem()->lockForUpdate()->firstOrFail();
            $invoice = $invoiceItem->invoice()->lockForUpdate()->firstOrFail();
            $order = $orderItem->salesOrder()->lockForUpdate()->firstOrFail();

            $this->assertPositiveDecimal($quantity, 'quantity', 6);
            $this->assertNonNegativeDecimal($amount, 'amount', 4);
            $this->assertDraftInvoice($invoice);
            $this->assertInvoiceLineRemaining($invoiceItem, $quantity);

            if ($delivery->status !== 'posted') {
                throw ValidationException::withMessages(['source' => 'Only a posted Delivery Order can be invoiced.']);
            }

            $this->assertSameInvoiceLine($invoiceItem, $source->product_id, $source->variant_id, $source->unit_id);
            if ((int) $invoice->branch_id !== (int) $delivery->branch_id
                || (int) $invoice->customer_id !== (int) $delivery->customer_id
                || (int) $delivery->branch_id !== (int) $order->branch_id
                || (int) $delivery->customer_id !== (int) $order->customer_id) {
                throw ValidationException::withMessages(['source' => 'Delivery Order source must belong to the same branch and customer as its Sales Order and invoice.']);
            }

            $alreadyAllocatedForDelivery = InvoiceSourceAllocation::query()
                ->where('delivery_order_item_id', $source->id)
                ->sum('allocated_qty');
            $this->assertWithinRemaining((string) $source->qty, (string) $alreadyAllocatedForDelivery, $quantity, 'Delivery Order');

            // A Sales Order line may be invoiced directly or through Delivery Orders.
            // Locking the Sales Order item serializes both allocation paths.
            $alreadyAllocatedForOrder = InvoiceSourceAllocation::query()
                ->where('sales_order_item_id', $orderItem->id)
                ->orWhereHas('deliveryOrderItem', fn ($query) => $query->where('sales_order_item_id', $orderItem->id))
                ->sum('allocated_qty');
            $this->assertWithinRemaining((string) $orderItem->qty_ordered, (string) $alreadyAllocatedForOrder, $quantity, 'Sales Order');

            return InvoiceSourceAllocation::query()->create([
                'sales_invoice_item_id' => $invoiceItem->id,
                'sales_order_item_id' => null,
                'delivery_order_item_id' => $source->id,
                'allocated_qty' => $quantity,
                'allocated_amount' => $amount,
            ]);
        }, 3);
    }

    private function assertDraftInvoice(\App\Models\SalesInvoice $invoice): void
    {
        if ($invoice->status !== 'draft') {
            throw ValidationException::withMessages(['invoice' => 'Source allocations can only be changed while the invoice is draft.']);
        }
    }

    private function assertInvoiceLineRemaining(SalesInvoiceItem $invoiceItem, string $quantity): void
    {
        $allocated = $invoiceItem->sourceAllocations()->sum('allocated_qty');
        $this->assertWithinRemaining((string) $invoiceItem->qty, (string) $allocated, $quantity, 'Sales Invoice line');
    }

    private function assertSameInvoiceLine(
        SalesInvoiceItem $invoiceItem,
        int $productId,
        ?int $variantId,
        int $unitId,
    ): void {
        if ((int) $invoiceItem->product_id !== $productId
            || (int) $invoiceItem->variant_id !== (int) $variantId
            || (int) $invoiceItem->unit_id !== $unitId) {
            throw ValidationException::withMessages(['source' => 'Invoice line product, variant, and unit must match the source line.']);
        }
    }

    private function assertWithinRemaining(string $sourceQuantity, string $allocatedQuantity, string $requestedQuantity, string $sourceName): void
    {
        $remaining = $this->decimalSubtract($sourceQuantity, $allocatedQuantity, 6);
        if ($this->decimalCompare($requestedQuantity, $remaining, 6) === 1) {
            throw ValidationException::withMessages(['quantity' => "Allocation exceeds the remaining {$sourceName} quantity."]);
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
        $pattern = '/^\d{1,16}(?:\.\d{1,' . $scale . '})?$/';
        if (! preg_match($pattern, $value)) {
            throw ValidationException::withMessages([$field => 'The value has an invalid decimal format or precision.']);
        }
    }

    private function decimalCompare(string $left, string $right, int $scale): int
    {
        $sql = 'SELECT CASE WHEN CAST(? AS DECIMAL(20, ' . $scale . ')) > CAST(? AS DECIMAL(20, ' . $scale . ')) THEN 1 WHEN CAST(? AS DECIMAL(20, ' . $scale . ')) < CAST(? AS DECIMAL(20, ' . $scale . ')) THEN -1 ELSE 0 END AS comparison';
        $result = DB::selectOne($sql, [$left, $right, $left, $right]);

        return (int) $result->comparison;
    }

    private function decimalSubtract(string $left, string $right, int $scale): string
    {
        $sql = 'SELECT CAST(CAST(? AS DECIMAL(20, ' . $scale . ')) - CAST(? AS DECIMAL(20, ' . $scale . ')) AS DECIMAL(20, ' . $scale . ')) AS difference';
        $result = DB::selectOne($sql, [$left, $right]);

        return (string) $result->difference;
    }
}
