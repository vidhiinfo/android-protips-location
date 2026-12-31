<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class RailwayEqRequest extends Model
{
    use SoftDeletes;

    protected $fillable = ['received_on', 'requested_by', 'requester_mobile', 'pnr', 'train_no', 'train_name', 'journey_date', 'from_station',
        'to_station', 'boarding_station', 'travel_class', 'current_status', 'passengers', 'reason', 'addressee', 'addressee_place', 'addressee_email', 'letter_no', 'status', 'notes'];

    protected $casts = ['received_on' => 'date', 'journey_date' => 'date', 'passengers' => 'array', 'emailed_at' => 'datetime', 'pnr_checked_at' => 'datetime'];

    protected static function booted(): void
    {
        static::created(function (RailwayEqRequest $r) {
            $r->reference_no = sprintf('%s-%s-%05d', setting('eq_prefix', 'EQ'), now()->format('Y'), $r->id);
            if (! $r->letter_no) {
                $r->letter_no = setting('eq_prefix', 'EQ').'/'.now()->format('Y').'/'.$r->id;
            }
            $r->saveQuietly();
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function route(): string
    {
        return collect([$this->from_station, $this->to_station])->filter()->implode(' → ');
    }

    public function isPast(): bool
    {
        return $this->journey_date->lt(today());
    }
}
