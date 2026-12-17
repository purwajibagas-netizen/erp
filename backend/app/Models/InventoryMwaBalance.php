<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryMwaBalance extends Model
{
    protected $fillable = ['warehouse_id', 'product_id', 'quantity_on_hand', 'inventory_value_base', 'average_unit_cost_base'];

    protected function casts(): array
    {
        return ['warehouse_id' => 'integer', 'product_id' => 'integer', 'quantity_on_hand' => 'decimal:6', 'inventory_value_base' => 'decimal:4', 'average_unit_cost_base' => 'decimal:8'];
    }
}
