<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransferCommunication extends Model
{
    protected $fillable = ['transfer_id', 'department_id', 'direction', 'comm_date', 'letter_no', 'mode', 'subject', 'body', 'reply_due_on', 'in_reply_to'];

    protected $casts = ['comm_date' => 'date', 'reply_due_on' => 'date', 'replied_at' => 'datetime'];

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(TransferRequest::class, 'transfer_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(GovDepartment::class, 'department_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(TransferDocument::class, 'communication_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isOutgoing(): bool
    {
        return $this->direction === 'outgoing';
    }

    public function isOverdue(): bool
    {
        return $this->isOutgoing() && ! $this->replied_at && $this->reply_due_on && $this->reply_due_on->lt(today());
    }
}
