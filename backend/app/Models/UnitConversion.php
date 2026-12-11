<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class UnitConversion extends Model { protected $fillable=['from_unit_id','to_unit_id','factor','effective_from','effective_until']; }