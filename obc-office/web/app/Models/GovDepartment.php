<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GovDepartment extends Model
{
    protected $guarded = ['id', 'created_by'];

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    /** Name with officer, for dropdowns. */
    public function label(): string
    {
        return $this->name.($this->officer_designation ? ' — '.$this->officer_designation : '').($this->district?->name ? ', '.$this->district->name : '');
    }
}
