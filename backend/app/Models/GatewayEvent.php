<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GatewayEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['event_key', 'order_id', 'type', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];
}
