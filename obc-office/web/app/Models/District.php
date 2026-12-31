<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class District extends Model
{
    public $timestamps = false;

    protected $fillable = ['state_id', 'name', 'lgd_code'];

    public function blocks(): HasMany
    {
        return $this->hasMany(Block::class)->orderBy('name');
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }
}
