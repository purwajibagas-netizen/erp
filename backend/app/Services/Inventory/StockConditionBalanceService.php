<?php

namespace App\Services\Inventory;

use App\Models\StockBalance;
use App\Models\StockConditionBalance;
use App\Models\StockConditionMovement;
use App\Support\DecimalAmount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StockConditionBalanceService
{
    public const AVAILABLE = 'available';
    public const QUARANTINE = 'quarantine';
    public const DAMAGED = 'damaged';

    private const CONDITIONS = [self::AVAILABLE, self::QUARANTINE, self::DAMAGED];


    public function increaseOnHand(
        int $stockDimensionId,
        string $quantity,
        string $condition,
        string $sourceType,
        ?int $sourceId,
        ?int $sourceLineId,
        int $actorId,
        array $metadata = [],
    ): StockConditionMovement {
        $this->assertCondition($condition);
        $this->assertPositiveQuantity($quantity);

        return DB::transaction(function () use ($stockDimensionId, $quantity, $condition, $sourceType, $sourceId, $sourceLineId, $actorId, $metadata): StockConditionMovement {
            $balance = StockBalance::query()->where('stock_dimension_id', $stockDimensionId)->lockForUpdate()->firstOrFail();
            $this->ensureRows($balance);
            $rows = StockConditionBalance::query()->where('stock_dimension_id', $stockDimensionId)->orderBy('condition_code')->lockForUpdate()->get()->keyBy('condition_code');
            $this->assertConsistency($balance, $rows);

            $target = $rows->get($condition);
            $target->update(['quantity' => DecimalAmount::addQuantities((string) $target->quantity, $quantity)]);
            $balance->increment('on_hand', $quantity);
            $balance->refresh();
            $this->syncLegacyMirrors($balance, $rows);

            return $this->recordMovement($stockDimensionId, null, $condition, $quantity, $sourceType, $sourceId, $sourceLineId, $actorId, $metadata);
        }, 3);
    }

    public function decreaseOnHand(
        int $stockDimensionId,
        string $quantity,
        string $condition,
        string $sourceType,
        ?int $sourceId,
        ?int $sourceLineId,
        int $actorId,
        array $metadata = [],
        bool $respectReservations = false,
    ): StockConditionMovement {
        $this->assertCondition($condition);
        $this->assertPositiveQuantity($quantity);

        return DB::transaction(function () use ($stockDimensionId, $quantity, $condition, $sourceType, $sourceId, $sourceLineId, $actorId, $metadata, $respectReservations): StockConditionMovement {
            $balance = StockBalance::query()->where('stock_dimension_id', $stockDimensionId)->lockForUpdate()->firstOrFail();
            $this->ensureRows($balance);
            $rows = StockConditionBalance::query()->where('stock_dimension_id', $stockDimensionId)->orderBy('condition_code')->lockForUpdate()->get()->keyBy('condition_code');
            $this->assertConsistency($balance, $rows);

            $source = $rows->get($condition);
            $availableAfterReservations = $condition === self::AVAILABLE
                ? DecimalAmount::subtractQuantities((string) $source->quantity, (string) ($balance->reserved_quantity ?? '0'))
                : (string) $source->quantity;
            if (DecimalAmount::compareQuantities((string) $source->quantity, $quantity) < 0
                || ($respectReservations && DecimalAmount::compareQuantities($availableAfterReservations, $quantity) < 0)
                || DecimalAmount::compareQuantities((string) $balance->on_hand, $quantity) < 0) {
                throw ValidationException::withMessages(['quantity' => 'Saldo kondisi dan physical on-hand tidak mencukupi.']);
            }

            $source->update(['quantity' => DecimalAmount::subtractQuantities((string) $source->quantity, $quantity)]);
            $balance->decrement('on_hand', $quantity);
            $balance->refresh();
            $this->syncLegacyMirrors($balance, $rows);

            return $this->recordMovement($stockDimensionId, $condition, null, $quantity, $sourceType, $sourceId, $sourceLineId, $actorId, $metadata);
        }, 3);
    }

    public function reclassify(
        int $stockDimensionId,
        string $from,
        string $to,
        string $quantity,
        string $sourceType,
        ?int $sourceId,
        ?int $sourceLineId,
        int $actorId,
        array $metadata = [],
    ): StockConditionMovement {
        $this->assertCondition($from);
        $this->assertCondition($to);
        if ($from === $to) {
            throw ValidationException::withMessages(['condition' => 'Kondisi asal dan tujuan harus berbeda.']);
        }
        if (DecimalAmount::compareQuantities($quantity, '0') <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Kuantitas perpindahan kondisi harus lebih besar dari nol.']);
        }

        return DB::transaction(function () use ($stockDimensionId, $from, $to, $quantity, $sourceType, $sourceId, $sourceLineId, $actorId, $metadata): StockConditionMovement {
            $balance = StockBalance::query()->where('stock_dimension_id', $stockDimensionId)->lockForUpdate()->firstOrFail();
            $this->ensureRows($balance);
            $rows = StockConditionBalance::query()->where('stock_dimension_id', $stockDimensionId)
                ->orderBy('condition_code')->lockForUpdate()->get()->keyBy('condition_code');
            $this->assertConsistency($balance, $rows);
            $source = $rows->get($from);
            $target = $rows->get($to);

            if (DecimalAmount::compareQuantities((string) $source->quantity, $quantity) < 0) {
                throw ValidationException::withMessages(['quantity' => 'Saldo kondisi asal tidak mencukupi.']);
            }

            $source->update(['quantity' => DecimalAmount::subtractQuantities((string) $source->quantity, $quantity)]);
            $target->update(['quantity' => DecimalAmount::addQuantities((string) $target->quantity, $quantity)]);
            $this->syncLegacyMirrors($balance, $rows);

            return StockConditionMovement::query()->create([
                'event_id' => (string) Str::uuid(),
                'stock_dimension_id' => $stockDimensionId,
                'from_condition' => $from,
                'to_condition' => $to,
                'quantity' => $quantity,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'source_line_id' => $sourceLineId,
                'created_by' => $actorId,
                'metadata' => $metadata ?: null,
                'occurred_at' => now(),
            ]);
        }, 3);
    }

    public function quantities(int $stockDimensionId): array
    {
        $balance = StockBalance::query()->where('stock_dimension_id', $stockDimensionId)->firstOrFail();
        $this->ensureRows($balance);
        $rows = StockConditionBalance::query()->where('stock_dimension_id', $stockDimensionId)->get()->keyBy('condition_code');
        $this->assertConsistency($balance, $rows);

        return $rows->mapWithKeys(fn ($row) => [$row->condition_code => (string) $row->quantity])->all();
    }

    private function ensureRows(StockBalance $balance): void
    {
        $existing = StockConditionBalance::query()->where('stock_dimension_id', $balance->stock_dimension_id)->count();
        if ($existing === count(self::CONDITIONS)) {
            return;
        }
        if ($existing !== 0) {
            throw new \LogicException('Stock condition balance has an incomplete condition set.');
        }

        if (DecimalAmount::compareQuantities(
            DecimalAmount::addQuantities((string) ($balance->qty_quarantine ?? '0'), (string) ($balance->qty_damaged ?? '0')),
            (string) $balance->on_hand
        ) > 0) {
            throw ValidationException::withMessages(['stock_condition' => 'Legacy quarantine/damaged quantity exceeds physical on-hand.']);
        }

        $available = DecimalAmount::subtractQuantities(
            DecimalAmount::subtractQuantities((string) $balance->on_hand, (string) ($balance->qty_quarantine ?? '0')),
            (string) ($balance->qty_damaged ?? '0')
        );
        $now = now();
        StockConditionBalance::query()->insert([
            ['stock_dimension_id' => $balance->stock_dimension_id, 'condition_code' => self::AVAILABLE, 'quantity' => $available, 'created_at' => $now, 'updated_at' => $now],
            ['stock_dimension_id' => $balance->stock_dimension_id, 'condition_code' => self::QUARANTINE, 'quantity' => $balance->qty_quarantine ?? '0.000000', 'created_at' => $now, 'updated_at' => $now],
            ['stock_dimension_id' => $balance->stock_dimension_id, 'condition_code' => self::DAMAGED, 'quantity' => $balance->qty_damaged ?? '0.000000', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    private function assertConsistency(StockBalance $balance, $rows): void
    {
        $available = $rows->get(self::AVAILABLE);
        $quarantine = $rows->get(self::QUARANTINE);
        $damaged = $rows->get(self::DAMAGED);
        if (!$available || !$quarantine || !$damaged) {
            throw new \LogicException('Stock condition balance is missing a required condition row.');
        }

        $conditionTotal = DecimalAmount::addQuantities(
            DecimalAmount::addQuantities((string) $available->quantity, (string) $quarantine->quantity),
            (string) $damaged->quantity
        );
        if (DecimalAmount::compareQuantities($conditionTotal, (string) $balance->on_hand) !== 0
            || DecimalAmount::compareQuantities((string) $quarantine->quantity, (string) ($balance->qty_quarantine ?? '0')) !== 0
            || DecimalAmount::compareQuantities((string) $damaged->quantity, (string) ($balance->qty_damaged ?? '0')) !== 0) {
            throw new \LogicException('Stock condition subledger diverges from physical on-hand or transitional legacy mirrors; posting is blocked.');
        }
    }

    private function syncLegacyMirrors(StockBalance $balance, $rows): void
    {
        $balance->update([
            'qty_quarantine' => (string) $rows->get(self::QUARANTINE)->quantity,
            'qty_damaged' => (string) $rows->get(self::DAMAGED)->quantity,
        ]);
    }


    private function recordMovement(
        int $stockDimensionId,
        ?string $from,
        ?string $to,
        string $quantity,
        string $sourceType,
        ?int $sourceId,
        ?int $sourceLineId,
        int $actorId,
        array $metadata,
    ): StockConditionMovement {
        return StockConditionMovement::query()->create([
            'event_id' => (string) Str::uuid(),
            'stock_dimension_id' => $stockDimensionId,
            'from_condition' => $from,
            'to_condition' => $to,
            'quantity' => $quantity,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'source_line_id' => $sourceLineId,
            'created_by' => $actorId,
            'metadata' => $metadata ?: null,
            'occurred_at' => now(),
        ]);
    }

    private function assertPositiveQuantity(string $quantity): void
    {
        if (DecimalAmount::compareQuantities($quantity, '0') <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Kuantitas perpindahan kondisi harus lebih besar dari nol.']);
        }
    }

    private function assertCondition(string $condition): void
    {
        if (!in_array($condition, self::CONDITIONS, true)) {
            throw ValidationException::withMessages(['condition' => 'Kondisi stok tidak dikenal.']);
        }
    }
}
