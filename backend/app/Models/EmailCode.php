<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailCode extends Model
{
    protected $fillable = ['user_id', 'email', 'purpose', 'code_hash', 'attempts', 'expires_at', 'used_at', 'session_version'];

    protected $hidden = ['code_hash'];

    protected $casts = ['expires_at' => 'datetime', 'used_at' => 'datetime'];
}
