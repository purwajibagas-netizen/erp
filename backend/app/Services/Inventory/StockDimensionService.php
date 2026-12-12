<?php

namespace App\Services\Inventory;

use App\Models\StockDimension;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockDimensionService
{
    public function getOrCreate(
        Warehouse $warehouse,
        int $productId,
        ?int $variantId,
        int $actorId,
        ?int $locationId = null,
        ?int $batchId = null,
        ?int $serialId = null,
    ): StockDimension {
        if ($locationId !== null && !DB::table('warehouse_locations')
            ->where('id', $locationId)->where('warehouse_id', $warehouse->id)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['location_id' => 'Lokasi harus aktif dan berada pada gudang yang dipilih.']);
        }

        if ($batchId !== null && !DB::table('batches')
            ->where('id', $batchId)->where('product_id', $productId)->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['batch_id' => 'Batch tidak aktif atau bukan milik produk yang dipilih.']);
        }

        if ($serialId !== null && !DB::table('serial_numbers')
            ->where('id', $serialId)->where('product_id', $productId)->whereIn('status', ['available', 'in_stock'])->exists()) {
            throw ValidationException::withMessages(['serial_id' => 'Serial number tidak tersedia atau bukan milik produk yang dipilih.']);
        }

        $dimensions = [
            'branch_id' => (int) $warehouse->branch_id,
            'warehouse_id' => (int) $warehouse->id,
            'product_id' => $productId,
            'variant_id' => $variantId,
            'location_id' => $locationId,
            'batch_id' => $batchId,
            'serial_id' => $serialId,
        ];
        $canonical = [];
        foreach ($dimensions as $key => $value) {
            $canonical[$key] = $value === null ? '__NULL__' : (int) $value;
        }
        $canonicalKey = hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));
        $now = now();

        DB::table('stock_dimensions')->insertOrIgnore([
            ...$dimensions,
            'canonical_key' => $canonicalKey,
            'created_by' => $actorId,
            'updated_by' => $actorId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return StockDimension::query()
            ->where('canonical_key', $canonicalKey)
            ->lockForUpdate()
            ->firstOrFail();
    }
}