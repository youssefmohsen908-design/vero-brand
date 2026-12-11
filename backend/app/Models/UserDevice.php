<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserDevice extends Model
{
    protected $fillable = ['user_id', 'device_hash', 'description', 'ip', 'last_seen_at'];

    protected $casts = ['last_seen_at' => 'datetime'];
}
