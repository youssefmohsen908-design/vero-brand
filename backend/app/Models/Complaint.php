<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Complaint extends Model
{
    public const STATUSES = ['open', 'in_progress', 'resolved'];

    protected $fillable = ['user_id', 'subject', 'message', 'status', 'admin_reply', 'replied_at', 'replied_by'];

    protected $casts = ['replied_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function repliedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'replied_by');
    }
}
