<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['mailer', 'recipient', 'mailable', 'status', 'error', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];
}
