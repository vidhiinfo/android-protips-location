<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TransferRequest extends Model
{
    use SoftDeletes;

    protected $fillable = ['received_on', 'received_via', 'requested_by', 'requester_mobile', 'recommended_by', 'employee_name', 'employee_code',
        'employee_post', 'employee_mobile', 'service_type', 'department_id', 'state_id', 'current_state_id', 'current_block_id', 'desired_state_id', 'desired_block_id', 'current_posting', 'current_district_id',
        'desired_posting', 'desired_district_id', 'reason', 'reason_details', 'priority', 'status', 'outcome_on', 'outcome_notes'];

    protected $casts = ['received_on' => 'date', 'outcome_on' => 'date', 'extra' => 'array'];

    protected static function booted(): void
    {
        static::created(function (TransferRequest $r) {
            $r->reference_no = sprintf('%s-%s-%05d', setting('transfer_prefix', 'TR'), now()->format('Y'), $r->id);
            $r->saveQuietly();
        });
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(GovDepartment::class, 'department_id');
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function currentDistrict(): BelongsTo
    {
        return $this->belongsTo(District::class, 'current_district_id');
    }

    public function desiredDistrict(): BelongsTo
    {
        return $this->belongsTo(District::class, 'desired_district_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function communications(): HasMany
    {
        return $this->hasMany(TransferCommunication::class, 'transfer_id')->orderBy('comm_date')->orderBy('id');
    }

    /** Files attached directly to the request (the application), not to a letter. */
    public function applicationDocuments(): HasMany
    {
        return $this->hasMany(TransferDocument::class, 'transfer_id')->whereNull('communication_id');
    }

    public function currentBlock(): BelongsTo
    {
        return $this->belongsTo(Block::class, 'current_block_id');
    }

    public function desiredBlock(): BelongsTo
    {
        return $this->belongsTo(Block::class, 'desired_block_id');
    }

    public function currentState(): BelongsTo
    {
        return $this->belongsTo(State::class, 'current_state_id');
    }

    public function desiredState(): BelongsTo
    {
        return $this->belongsTo(State::class, 'desired_state_id');
    }

    public function currentPlace(): string
    {
        return collect([$this->current_posting, $this->currentBlock?->name, $this->currentDistrict?->name])->filter()->implode(', ');
    }

    public function desiredPlace(): string
    {
        return collect([$this->desired_posting, $this->desiredBlock?->name, $this->desiredDistrict?->name])->filter()->implode(', ');
    }
}
