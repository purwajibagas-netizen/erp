<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Unit extends Model { protected $fillable=['code','name','unit_type','decimal_places','is_active']; protected function casts(): array { return ['decimal_places'=>'integer','is_active'=>'boolean']; } }