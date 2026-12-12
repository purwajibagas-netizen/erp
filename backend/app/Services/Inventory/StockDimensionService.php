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
        $product = DB::table('products')->select('tracking_type')->where('id', $productId)->first();
        if (!$product) {
            throw ValidationException::withMessages(['product_id' => 'Produk tidak ditemukan.']);
        }

        if (!in_array($product->tracking_type, ['none', 'batch', 'serial'], true)) {
            throw ValidationException::withMessages(['product_id' => 'Jenis pelacakan produk belum didukung.']);
        }

        if ($variantId !== null && !DB::table('product_variants')
            ->where('id', $variantId)->where('product_id', $productId)->exists()) {
            throw ValidationException::withMessages(['variant_id' => 'Varian bukan milik produk yang dipilih.']);
        }

        if ($locationId !== null && !DB::table('warehouse_locations')
            ->where('id', $locationId)->where('warehouse_id', $warehouse->id)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['location_id' => 'Lokasi harus aktif dan berada pada gudang yang dipilih.']);
        }

        $batchConfig = DB::table('product_batch_configs')->where('product_id', $productId)->first();
        $requiresBatch = $batchConfig === null ? true : (bool) $batchConfig->require_batch;

        if ($product->tracking_type === 'none' && ($batchId !== null || $serialId !== null)) {
            throw ValidationException::withMessages(['batch_id' => 'Produk tanpa tracking tidak boleh menggunakan batch atau serial number.']);
        }
        if ($product->tracking_type === 'batch' && (($requiresBatch && $batchId === null) || $serialId !== null)) {
            throw ValidationException::withMessages(['batch_id' => 'Produk batch-tracked wajib mengikuti konfigurasi batch dan tidak menggunakan serial number.']);
        }
        if ($product->tracking_type === 'serial' && $serialId === null) {
            throw ValidationException::withMessages(['serial_id' => 'Produk serial-tracked wajib memiliki serial number.']);
        }

        if ($batchId !== null && !DB::table('batches')
            ->where('id', $batchId)->where('product_id', $productId)->exists()) {
            throw ValidationException::withMessages(['batch_id' => 'Batch bukan milik produk yang dipilih.']);
        }

        if ($serialId !== null) {
            $serial = DB::table('serial_numbers')
                ->where('id', $serialId)
                ->where('product_id', $productId)
                ->first();
            if (!$serial) {
                throw ValidationException::withMessages(['serial_id' => 'Serial number tidak ditemukan atau bukan milik produk yang dipilih.']);
            }
            if ($serial->batch_id !== null) {
                if ($batchId !== null && (int) $batchId !== (int) $serial->batch_id) {
                    throw ValidationException::withMessages(['batch_id' => 'Batch yang dipilih tidak sesuai dengan serial number.']);
                }
                $batchId = (int) $serial->batch_id;
            } elseif ($batchId !== null) {
                throw ValidationException::withMessages(['batch_id' => 'Serial number belum ditautkan ke batch yang dipilih.']);
            }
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