<?php

namespace App\Services\Inventory;

use App\Models\StockDimension;
use App\Models\StockOpnameItem;
use Illuminate\Validation\ValidationException;

class StockOpnameFreezeService
{
    /** Call inside the stock movement transaction after locking the warehouse row. */
    public function assertDimensionMovable(int $dimensionId): void
    {
        $frozen = StockOpnameItem::query()->where('stock_dimension_id', $dimensionId)
            ->whereHas('opname', fn ($q) => $q->whereIn('status', ['counting', 'recount', 'submitted', 'approved']))
            ->exists();
        if ($frozen) {
            throw ValidationException::withMessages(['stock_dimension_id' => 'Dimensi stok sedang dibekukan oleh Stock Opname aktif. Selesaikan atau batalkan opname terlebih dahulu.']);
        }
    }

    public function assertWarehouseDimensionsMovable(int $warehouseId): void
    {
        $frozen = StockDimension::query()->where('warehouse_id', $warehouseId)
            ->whereHas('opnameItems.opname', fn ($q) => $q->whereIn('status', ['counting', 'recount', 'submitted', 'approved']))
            ->exists();
        if ($frozen) {
            throw ValidationException::withMessages(['warehouse_id' => 'Gudang memiliki dimensi stok yang sedang dibekukan oleh Stock Opname.']);
        }
    }
}
