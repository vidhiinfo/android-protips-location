<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class MpladsWork extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'financial_year', 'title', 'description', 'category', 'state_id', 'district_id', 'block_id', 'location', 'requested_by',
        'requester_mobile', 'department_id', 'estimated_cost', 'sanctioned_amount', 'released_amount', 'status',
        'recommended_on', 'sanctioned_on', 'completed_on', 'remarks',
    ];

    protected $casts = [
        'estimated_cost' => 'decimal:2', 'sanctioned_amount' => 'decimal:2', 'released_amount' => 'decimal:2',
        'recommended_on' => 'date', 'sanctioned_on' => 'date', 'completed_on' => 'date', 'extra' => 'array',
    ];

    protected static function booted(): void
    {
        static::created(function (MpladsWork $w) {
            $w->reference_no = sprintf('%s-%s-%05d', setting('mplads_prefix', 'MPL'), now()->format('Y'), $w->id);
            $w->saveQuietly();
        });
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(GovDepartment::class, 'department_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function communications(): HasMany
    {
        return $this->hasMany(MpladsCommunication::class, 'work_id')->orderBy('comm_date')->orderBy('id');
    }

    public function area(): string
    {
        return collect([$this->location, $this->district?->name, $this->state?->name])->filter()->implode(', ');
    }

    /** Outgoing letters still waiting for a reply after their due date. */
    public function overdueCount(): int
    {
        return $this->communications->filter(fn ($c) => $c->isOverdue())->count();
    }

    /** Financial year (April–March) for a date, e.g. "2026-27". */
    public static function fyFor(?\DateTimeInterface $date = null): string
    {
        $d = $date ? Carbon::instance($date) : now();
        $start = $d->month >= 4 ? $d->year : $d->year - 1;

        return sprintf('%d-%02d', $start, ($start + 1) % 100);
    }

    /** Recent financial years for dropdowns (newest first). */
    public static function fyOptions(int $back = 6): array
    {
        $current = (int) substr(static::fyFor(), 0, 4);
        $years = [];
        for ($y = $current + 1; $y >= $current - $back; $y--) {
            $fy = sprintf('%d-%02d', $y, ($y + 1) % 100);
            $years[$fy] = $fy;
        }

        return $years;
    }

    public function block(): BelongsTo
    {
        return $this->belongsTo(Block::class);
    }
}
