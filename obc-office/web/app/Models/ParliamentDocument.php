<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParliamentDocument extends Model
{
    protected $fillable = ['question_id', 'path', 'original_name', 'mime', 'size', 'uploaded_by'];

    public function question(): BelongsTo
    {
        return $this->belongsTo(ParliamentQuestion::class, 'question_id');
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }

    public function sizeLabel(): string
    {
        return $this->size >= 1048576 ? round($this->size / 1048576, 1).' MB' : max(1, round($this->size / 1024)).' KB';
    }
}
