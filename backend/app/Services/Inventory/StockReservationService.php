<?php

namespace App\Services\Inventory;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\DeliveryOrderItem;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\StockBalance;
use App\Models\StockReservation;
use App\Models\Warehouse;
use App\Services\Inventory\StockDimensionService;
use App\Support\DecimalAmount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StockReservationService
{
    public function reserveSalesOrderLine(int $salesOrderId, int $salesOrderItemId, int $warehouseId, string $quantity, int $actorId, ?int $batchId = null, ?int $serialId = null, ?int $locationId = null): StockReservation
    {
        return DB::transaction(function () use ($salesOrderId, $salesOrderItemId, $warehouseId, $quantity, $actorId, $batchId, $serialId, $locationId): StockReservation {
            $warehouse = Warehouse::query()->lockForUpdate()->findOrFail($warehouseId);
            $order = SalesOrder::query()->lockForUpdate()->findOrFail($salesOrderId);
            $line = SalesOrderItem::query()->whereKey($salesOrderItemId)->where('sales_order_id', $order->id)->lockForUpdate()->firstOrFail();
            $product = Product::query()->lockForUpdate()->findOrFail($line->product_id);

            if (!$warehouse->is_active || !$warehouse->branch->is_active || (int) $warehouse->branch_id !== (int) $order->branch_id) {
                throw ValidationException::withMessages(['warehouse_id' => 'Gudang harus aktif dan berada pada cabang Sales Order.']);
            }
            if (!$product->is_active || !$product->is_stock_item || !$product->is_sellable) {
                throw ValidationException::withMessages(['product_id' => 'Produk harus aktif, dapat dijual dan merupakan item stok.']);
            }
            if ($product->tracking_type === 'serial' && ($serialId === null || DecimalAmount::compareQuantities($quantity, '1.000000') !== 0)) {
                throw ValidationException::withMessages(['serial_id' => 'Produk serial-tracked harus direservasi satu unit untuk setiap serial number.']);
            }
            if ($product->tracking_type !== 'serial' && $serialId !== null) {
                throw ValidationException::withMessages(['serial_id' => 'Serial number hanya dapat dipilih untuk produk serial-tracked.']);
            }

            $variantId = $line->variant_id;
            if ($variantId !== null && !ProductVariant::query()->whereKey($variantId)->where('product_id', $product->id)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['variant_id' => 'Varian tidak aktif atau bukan milik produk pada baris Sales Order.']);
            }

            if ($serialId !== null) {
                $serial = DB::table('serial_numbers')->where('id', $serialId)->where('product_id', $product->id)->lockForUpdate()->first();
                $serialDimension = $serial?->current_stock_dimension_id
                    ? DB::table('stock_dimensions')->where('id', $serial->current_stock_dimension_id)
                        ->where('warehouse_id', $warehouse->id)
                        ->where('product_id', $product->id)
                        ->where('serial_id', $serialId)
                        ->first()
                    : null;
                if (!$serialDimension || ($locationId !== null && (int) $serialDimension->location_id !== $locationId)) {
                    throw ValidationException::withMessages(['serial_id' => 'Serial number tidak berada pada gudang, lokasi dan produk yang dipilih.']);
                }
                $dimension = \App\Models\StockDimension::query()->findOrFail($serialDimension->id);
            } else {
                $dimension = app(StockDimensionService::class)->getOrCreate(
                    $warehouse,
                    $product->id,
                    $variantId,
                    $actorId,
                    locationId: $locationId,
                    batchId: $batchId,
                );
            }
            $balance = StockBalance::query()
                ->where('stock_dimension_id', $dimension->id)
                ->lockForUpdate()
                ->first();

            if (!$balance) {
                throw ValidationException::withMessages(['quantity' => 'Saldo stok belum tersedia pada gudang dan dimensi produk yang dipilih.']);
            }

            $remainingOrderQty = DecimalAmount::subtractQuantities(
                DecimalAmount::subtractQuantities((string) $line->qty_ordered, (string) $line->qty_delivered),
                (string) $line->qty_reserved
            );
            if (DecimalAmount::compareQuantities($quantity, $remainingOrderQty) > 0) {
                throw ValidationException::withMessages(['quantity' => 'Kuantitas melebihi sisa Sales Order yang belum dipenuhi atau direservasi.']);
            }

            $available = (string) $balance->available_quantity;
            if (DecimalAmount::compareQuantities($quantity, $available) > 0) {
                throw ValidationException::withMessages(['quantity' => 'Stok tersedia tidak mencukupi. Backorder tidak diizinkan.']);
            }

            $reservation = StockReservation::query()
                ->where('source_type', 'sales_order')
                ->where('source_id', $order->id)
                ->where('source_line_id', $line->id)
                ->where('warehouse_id', $warehouse->id)
                ->where('product_id', $product->id)
                ->where('stock_dimension_id', $dimension->id)
                ->lockForUpdate()
                ->first();

            if (!$reservation) {
                $reservation = StockReservation::query()->create([
                    'reservation_no' => 'RSV-'.Str::uuid(),
                    'branch_id' => $order->branch_id,
                    'warehouse_id' => $warehouse->id,
                    'source_type' => 'sales_order',
                    'source_id' => $order->id,
                    'source_line_id' => $line->id,
                    'stock_balance_id' => $balance->id,
                    'stock_dimension_id' => $balance->stock_dimension_id,
                    'product_id' => $product->id,
                    'variant_id' => $variantId,
                    'variant_key' => $variantId ?? 0,
                    'qty_reserved' => $quantity,
                    'qty_fulfilled' => '0.000000',
                    'qty_released' => '0.000000',
                    'status' => 'active',
                    'created_by' => $actorId,
                ]);
            } else {
                $reservation->qty_reserved = DecimalAmount::addQuantities((string) $reservation->qty_reserved, $quantity);
                $reservation->status = 'active';
                $reservation->save();
            }

            app(StockOpnameFreezeService::class)->assertDimensionMovable((int) $balance->stock_dimension_id);
            $balance->reserved_quantity = DecimalAmount::addQuantities((string) $balance->reserved_quantity, $quantity);
            $balance->save();

            $line->qty_reserved = DecimalAmount::addQuantities((string) $line->qty_reserved, $quantity);
            $line->save();

            return $reservation->fresh(['warehouse:id,branch_id,code,name', 'product:id,code,name', 'variant:id,sku,variant_name']);
        }, 3);
    }

    public function release(int $reservationId, ?string $quantity, int $actorId): StockReservation
    {
        $initial = StockReservation::query()->findOrFail($reservationId);

        return DB::transaction(function () use ($reservationId, $quantity, $actorId, $initial): StockReservation {
            $warehouse = Warehouse::query()->lockForUpdate()->findOrFail($initial->warehouse_id);
            $reservation = StockReservation::query()->whereKey($reservationId)->lockForUpdate()->firstOrFail();
            $balance = StockBalance::query()->whereKey($reservation->stock_balance_id)->lockForUpdate()->firstOrFail();
            $line = SalesOrderItem::query()->whereKey($reservation->source_line_id)
                ->where('sales_order_id', $reservation->source_id)->lockForUpdate()->firstOrFail();

            $outstanding = DecimalAmount::subtractQuantities(
                DecimalAmount::subtractQuantities((string) $reservation->qty_reserved, (string) $reservation->qty_fulfilled),
                (string) $reservation->qty_released
            );
            $releaseQty = $quantity ?? $outstanding;
            if ($reservation->status === 'released' || $reservation->status === 'fulfilled' || DecimalAmount::compareQuantities($outstanding, '0') <= 0) {
                throw ValidationException::withMessages(['reservation' => 'Reservation sudah tidak memiliki kuantitas aktif.']);
            }
            if (DecimalAmount::compareQuantities($releaseQty, '0') <= 0 || DecimalAmount::compareQuantities($releaseQty, $outstanding) > 0) {
                throw ValidationException::withMessages(['quantity' => 'Kuantitas release harus lebih dari nol dan tidak melebihi sisa reservation.']);
            }

            $draftDeliveryAllocation = DeliveryOrderItem::query()
                ->where(function ($query) use ($reservation): void {
                    $query->where('stock_reservation_id', $reservation->id)
                        ->orWhere(function ($legacy) use ($reservation): void {
                            $legacy->whereNull('stock_reservation_id')->where('sales_order_item_id', $reservation->source_line_id);
                        });
                })
                ->whereHas('deliveryOrder', fn ($query) => $query->where('warehouse_id', $warehouse->id)->where('status', 'draft'))
                ->sum('qty');
            $remainingAfterRelease = DecimalAmount::subtractQuantities($outstanding, $releaseQty);
            if (DecimalAmount::compareQuantities($remainingAfterRelease, (string) $draftDeliveryAllocation) < 0) {
                throw ValidationException::withMessages(['quantity' => 'Reservation tidak dapat dilepas karena sebagian kuantitas sudah dialokasikan ke Delivery Order draft.']);
            }

            app(StockOpnameFreezeService::class)->assertDimensionMovable((int) $balance->stock_dimension_id);
            $balance->reserved_quantity = DecimalAmount::subtractQuantities((string) $balance->reserved_quantity, $releaseQty);
            $balance->save();
            $line->qty_reserved = DecimalAmount::subtractQuantities((string) $line->qty_reserved, $releaseQty);
            $line->save();

            $reservation->qty_released = DecimalAmount::addQuantities((string) $reservation->qty_released, $releaseQty);
            $remaining = DecimalAmount::subtractQuantities($outstanding, $releaseQty);
            $reservation->status = DecimalAmount::compareQuantities($remaining, '0') === 0
                ? (DecimalAmount::compareQuantities((string) $reservation->qty_released, '0') > 0 ? 'released' : 'fulfilled')
                : 'active';
            $reservation->released_by = $actorId;
            $reservation->released_at = DecimalAmount::compareQuantities($remaining, '0') === 0 ? now() : null;
            $reservation->save();

            return $reservation->fresh(['warehouse:id,branch_id,code,name', 'product:id,code,name', 'variant:id,sku,variant_name']);
        }, 3);
    }
}
