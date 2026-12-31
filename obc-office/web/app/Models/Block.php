<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/** Block / mandal under a district. */
class Block extends Model
{
    public $timestamps = false;

    protected $fillable = ['district_id', 'name', 'lgd_code'];

    /**
     * Validate block_id against the chosen district and keep the legacy text column in step
     * (exports, search and older app versions read "mandal").
     */
    public static function applyTo(array $data, string $textField = 'mandal'): array
    {
        if (! array_key_exists('block_id', $data)) {
            return $data;
        }
        if (empty($data['block_id'])) {
            $data['block_id'] = null;
            if ($textField === 'mandal') {
                $data['mandal'] = null;
            }

            return $data;
        }
        $block = static::find($data['block_id']);
        if (! $block || (int) $block->district_id !== (int) ($data['district_id'] ?? 0)) {
            throw ValidationException::withMessages(['block_id' => 'Block does not belong to the selected district.']);
        }
        if ($textField === 'mandal') {
            $data['mandal'] = $block->name;
        }

        return $data;
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }
}
