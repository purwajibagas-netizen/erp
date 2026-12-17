<?php

namespace App\Services\Inventory;

use App\Models\CompanyProfile;
use App\Models\GoodsReceiptItem;
use App\Models\InventoryCostLayer;
use App\Models\InventoryCostLayerMovement;
use App\Models\InventoryReceiptCostResolution;
use App\Models\StockLedger;
use App\Models\PurchaseInvoice;
use App\Models\ThreeWayMatchAllocation;
use App\Support\DecimalAmount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ReceiptCostResolver
{
    /** Resolve the supported, posted FIFO receipt allocations. Unsupported lines remain pending. */
    public function resolvePostedInvoice(int $invoiceId, int $actorId): array
    {
        return DB::transaction(function () use ($invoiceId, $actorId): array {
            $invoice = PurchaseInvoice::query()->lockForUpdate()->findOrFail($invoiceId);
            if ($invoice->status !== 'posted' || $invoice->matching_status !== 'matched') {
                throw ValidationException::withMessages(['invoice' => 'Resolusi biaya hanya dapat dilakukan untuk Purchase Invoice posted dengan matching berstatus matched.']);
            }
            $company = CompanyProfile::query()->first();
            if (!$company || !$company->base_currency_id) {
                throw ValidationException::withMessages(['invoice' => 'Mata uang dasar perusahaan harus dikonfigurasi sebelum resolusi biaya.']);
            }
            if (!function_exists('bccomp') || bccomp((string) $invoice->exchange_rate, '0', 8) <= 0) {
                throw ValidationException::withMessages(['invoice' => 'Snapshot kurs invoice tidak valid.']);
            }

            if (DecimalAmount::compareAmounts((string) $invoice->tax_total, '0') !== 0) {
                throw ValidationException::withMessages(['invoice' => 'Resolusi otomatis ditahan karena komponen pajak invoice belum didukung oleh konfigurasi pajak tervalidasi.']);
            }
            $allocations = ThreeWayMatchAllocation::query()
                ->whereHas('invoiceItem', fn ($q) => $q->where('purchase_invoice_id', $invoice->id))
                ->with('serialAllocations.receiptSerial.stockDimension')
                ->orderBy('id')->lockForUpdate()->get();
            if ($allocations->isEmpty() || $allocations->contains(fn ($row) => $row->result_status !== 'matched')) {
                throw ValidationException::withMessages(['invoice' => 'Seluruh alokasi three-way match harus berstatus matched.']);
            }

            $resolved = 0;
            $pending = [];
            foreach ($allocations as $allocation) {
                $invoiceItem = $allocation->invoiceItem()->lockForUpdate()->firstOrFail();
                $receiptItem = GoodsReceiptItem::query()->lockForUpdate()->with(['goodsReceipt', 'product', 'stockDimension', 'serialLinks'])->findOrFail($allocation->goods_receipt_item_id);
                $receipt = $receiptItem->goodsReceipt;
                if (!$receipt || $receipt->status !== 'posted' || (int) $receipt->branch_id !== (int) $invoice->branch_id) {
                    throw ValidationException::withMessages(['invoice' => 'Goods Receipt harus posted dan berada pada cabang yang sama dengan invoice.']);
                }
                if ((int) $invoiceItem->product_id !== (int) $receiptItem->product_id) {
                    throw ValidationException::withMessages(['invoice' => 'Produk invoice tidak cocok dengan Goods Receipt item.']);
                }
                if (!in_array($receiptItem->product->valuation_method, ['fifo', 'mwa'], true)) {
                    $pending[] = ['allocation_id' => $allocation->id, 'reason' => 'unsupported_valuation_method'];
                    continue;
                }
                $fifoSerialTracked = $receiptItem->product->valuation_method === 'fifo'
                    && ($receiptItem->serialLinks->isNotEmpty() || $receiptItem->serial_id !== null || $receiptItem->stockDimension?->serial_id !== null);
                if ($fifoSerialTracked && $allocation->serialAllocations->isEmpty()) {
                    $pending[] = ['allocation_id' => $allocation->id, 'reason' => 'fifo_serial_selection_required'];
                    continue;
                }
                if ($fifoSerialTracked && DecimalAmount::compareQuantities((string) $allocation->matched_qty, (string) $allocation->serialAllocations->count()) !== 0) {
                    throw ValidationException::withMessages(['invoice' => 'Jumlah serial terpilih tidak sama dengan kuantitas matching FIFO.']);
                }
                if ($receiptItem->product->valuation_method === 'fifo' && !$fifoSerialTracked && (!$receiptItem->stockDimension
                    || (int) $receiptItem->stockDimension->product_id !== (int) $receiptItem->product_id
                    || (int) $receiptItem->stockDimension->branch_id !== (int) $receipt->branch_id
                    || (int) $receiptItem->stockDimension->warehouse_id !== (int) $receipt->warehouse_id)) {
                    throw ValidationException::withMessages(['invoice' => 'Dimensi stok Goods Receipt tidak konsisten dengan sumber penerimaan.']);
                }

                $existing = InventoryReceiptCostResolution::query()
                    ->where('goods_receipt_item_id', $receiptItem->id)
                    ->where('purchase_invoice_item_id', $invoiceItem->id)->exists();
                if ($existing) {
                    $resolved++;
                    continue;
                }
                $quantity = (string) $allocation->matched_qty;
                if (DecimalAmount::compareQuantities($quantity, '0') <= 0) {
                    throw ValidationException::withMessages(['invoice' => 'Kuantitas alokasi biaya harus lebih besar dari nol.']);
                }
                $newResolvedQty = DecimalAmount::addQuantities((string) $receiptItem->valuation_resolved_qty, $quantity);
                if (DecimalAmount::compareQuantities($newResolvedQty, (string) $receiptItem->qty_received) > 0) {
                    throw ValidationException::withMessages(['invoice' => 'Kuantitas yang dinilai melebihi kuantitas Goods Receipt.']);
                }

                // matched_amount is calculated from invoice unit price × matched quantity by the matching workflow.
                $sourceAmount = (string) $allocation->matched_amount;
                $baseAmount = DecimalAmount::convertAmount($sourceAmount, (string) $invoice->exchange_rate);
                if (!function_exists('bcdiv')) { throw ValidationException::withMessages(['invoice' => 'Ekstensi decimal presisi tinggi diperlukan untuk menghitung biaya unit FIFO.']); }
                $unitCost = bcdiv($baseAmount, $quantity, 8);
                $resolution = InventoryReceiptCostResolution::query()->create([
                    'goods_receipt_item_id' => $receiptItem->id,
                    'purchase_invoice_item_id' => $invoiceItem->id,
                    'currency_id' => $invoice->currency_id,
                    'exchange_rate_snapshot' => $invoice->exchange_rate,
                    'resolved_quantity' => $quantity,
                    'source_goods_amount' => $sourceAmount,
                    'source_discount_amount' => '0.0000', 'source_tax_amount' => '0.0000',
                    'source_recoverable_tax_amount' => '0.0000', 'source_nonrecoverable_tax_amount' => '0.0000',
                    'source_landed_cost_amount' => '0.0000',
                    'base_goods_amount' => $baseAmount, 'base_discount_amount' => '0.0000',
                    'base_recoverable_tax_amount' => '0.0000', 'base_nonrecoverable_tax_amount' => '0.0000',
                    'base_landed_cost_amount' => '0.0000', 'base_total_cost' => $baseAmount,
                    'allocation_basis' => 'matched_quantity',
                    'allocation_evidence' => ['invoice_id' => $invoice->id, 'allocation_id' => $allocation->id, 'goods_receipt_id' => $receipt->id, 'purchase_order_item_id' => $allocation->purchase_order_item_id],
                    'resolver_version' => 1, 'resolved_by' => $actorId, 'resolved_at' => now(),
                ]);
                $dimension = $receiptItem->stockDimension;
                if ($receiptItem->product->valuation_method === 'mwa') {
                    app(MwaValuationService::class)->receive(
                        (int) $receipt->warehouse_id,
                        (int) $receiptItem->product_id,
                        $quantity,
                        $baseAmount,
                        $actorId,
                        'purchase_invoice',
                        (int) $invoice->id,
                        (int) $invoiceItem->id,
                        (int) $resolution->id,
                    );
                    $receiptItem->update([
                        'valuation_resolved_qty' => $newResolvedQty,
                        'valuation_status' => DecimalAmount::compareQuantities($newResolvedQty, (string) $receiptItem->qty_received) === 0 ? 'resolved' : 'partial',
                    ]);
                    $resolved++;
                    continue;
                }
                if ($fifoSerialTracked) {
                    $perSerialCost = bcdiv($baseAmount, (string) $allocation->serialAllocations->count(), 4);
                    $allocatedSerialCost = '0.0000';
                    foreach ($allocation->serialAllocations as $index => $serialAllocation) {
                        $receiptSerial = $serialAllocation->receiptSerial;
                        $serialDimension = $receiptSerial?->stockDimension;
                        if (!$receiptSerial || !$serialDimension || (int) $serialDimension->warehouse_id !== (int) $receipt->warehouse_id
                            || (int) $serialDimension->product_id !== (int) $receiptItem->product_id
                            || (int) $serialDimension->serial_id !== (int) $receiptSerial->serial_id) {
                            throw ValidationException::withMessages(['invoice' => 'Dimensi serial FIFO tidak konsisten dengan Goods Receipt.']);
                        }
                        $serialCost = $index === $allocation->serialAllocations->count() - 1
                            ? DecimalAmount::subtractAmounts($baseAmount, $allocatedSerialCost)
                            : $perSerialCost;
                        $allocatedSerialCost = DecimalAmount::add($allocatedSerialCost, $serialCost);
                        $ledger = StockLedger::query()->where('source_type', 'goods_receipt')
                            ->where('source_id', $receipt->id)->where('source_line_id', $receiptItem->id)
                            ->where('stock_dimension_id', $serialDimension->id)->lockForUpdate()->first();
                        if (!$ledger) {
                            throw ValidationException::withMessages(['invoice' => 'Stock Ledger penerimaan untuk serial FIFO tidak ditemukan.']);
                        }
                        $serialLayer = InventoryCostLayer::query()->create([
                            'receipt_cost_resolution_id' => $resolution->id,
                            'goods_receipt_item_id' => $receiptItem->id,
                            'stock_dimension_id' => $serialDimension->id,
                            'product_id' => $receiptItem->product_id,
                            'branch_id' => $receipt->branch_id,
                            'warehouse_id' => $receipt->warehouse_id,
                            'layer_date' => $receipt->received_at,
                            'received_quantity' => '1.000000',
                            'remaining_quantity' => '1.000000',
                            'unit_cost_base' => $unitCost,
                            'original_total_cost_base' => $serialCost,
                            'status' => 'open',
                        ]);
                        InventoryCostLayerMovement::query()->create([
                            'event_id' => (string) Str::uuid(), 'cost_layer_id' => $serialLayer->id,
                            'stock_ledger_id' => $ledger->id,
                            'movement_type' => 'receipt', 'quantity_in' => '1.000000', 'quantity_out' => '0.000000',
                            'unit_cost_base' => $unitCost, 'total_cost_base' => $serialCost,
                            'source_type' => 'purchase_invoice', 'source_id' => $invoice->id,
                            'source_line_id' => $invoiceItem->id, 'created_by' => $actorId, 'occurred_at' => now(),
                        ]);
                    }
                } else {
                    $ledger = StockLedger::query()->where('source_type', 'goods_receipt')
                        ->where('source_id', $receipt->id)->where('source_line_id', $receiptItem->id)
                        ->where('stock_dimension_id', $dimension->id)->lockForUpdate()->first();
                    $layer = InventoryCostLayer::query()->create([
                        'receipt_cost_resolution_id' => $resolution->id,
                        'goods_receipt_item_id' => $receiptItem->id,
                        'stock_dimension_id' => $dimension->id,
                        'product_id' => $receiptItem->product_id,
                        'branch_id' => $receipt->branch_id,
                        'warehouse_id' => $receipt->warehouse_id,
                        'layer_date' => $receipt->received_at,
                        'received_quantity' => $quantity,
                        'remaining_quantity' => $quantity,
                        'unit_cost_base' => $unitCost,
                        'original_total_cost_base' => $baseAmount,
                        'status' => 'open',
                    ]);
                    InventoryCostLayerMovement::query()->create([
                        'event_id' => (string) Str::uuid(), 'cost_layer_id' => $layer->id,
                        'stock_ledger_id' => $ledger?->id,
                        'movement_type' => 'receipt', 'quantity_in' => $quantity, 'quantity_out' => '0.000000',
                        'unit_cost_base' => $unitCost, 'total_cost_base' => $baseAmount,
                        'source_type' => 'purchase_invoice', 'source_id' => $invoice->id,
                        'source_line_id' => $invoiceItem->id, 'created_by' => $actorId, 'occurred_at' => now(),
                    ]);
                }
                $receiptItem->update([
                    'valuation_resolved_qty' => $newResolvedQty,
                    'valuation_status' => DecimalAmount::compareQuantities($newResolvedQty, (string) $receiptItem->qty_received) === 0 ? 'resolved' : 'partial',
                ]);
                $resolved++;
            }

            return ['invoice_id' => $invoice->id, 'resolved_allocations' => $resolved, 'pending_allocations' => $pending];
        }, 3);
    }
}
