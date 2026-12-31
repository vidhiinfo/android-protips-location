<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ParliamentQuestion extends Model
{
    use SoftDeletes;

    protected $fillable = ['house', 'q_type', 'session_name', 'raised_on', 'question_no', 'ministry', 'subject', 'question_text',
        'answer_text', 'answered_on', 'status', 'keywords', 'state_id', 'district_id', 'block_id', 'video_url', 'notes'];

    protected $casts = ['raised_on' => 'date', 'answered_on' => 'date'];

    protected static function booted(): void
    {
        static::created(function (ParliamentQuestion $q) {
            $q->reference_no = sprintf('%s-%s-%05d', setting('parliament_prefix', 'PQ'), now()->format('Y'), $q->id);
            $q->saveQuietly();
        });
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ParliamentDocument::class, 'question_id');
    }

    /** Every word must appear somewhere (subject, text, answer, keywords, number, ministry name, session). Hindi or English. */
    public function scopeSearch(Builder $q, ?string $term): Builder
    {
        $words = array_filter(preg_split('/\s+/u', trim((string) $term)), fn ($w) => mb_strlen($w) >= 2);
        if (! $words) {
            return $q;
        }
        // Ministry is stored as a code; match the label as well.
        $ministries = Lookup::options('parl_ministry', true);
        $sessions = Lookup::options('parl_session', true);
        foreach ($words as $w) {
            $codes = array_keys(array_filter($ministries, fn ($label) => mb_stripos($label, $w) !== false));
            $sessionCodes = array_keys(array_filter($sessions, fn ($label) => mb_stripos($label, $w) !== false));
            $q->where(function ($x) use ($w, $codes, $sessionCodes) {
                foreach (['subject', 'question_text', 'answer_text', 'keywords', 'question_no', 'reference_no', 'session_name', 'notes'] as $col) {
                    $x->orWhere($col, 'like', '%'.$w.'%');
                }
                if ($codes) {
                    $x->orWhereIn('ministry', $codes);
                }
                if ($sessionCodes) {
                    $x->orWhereIn('session_name', $sessionCodes);
                }
            });
        }

        return $q;
    }

    public static function searchWords(?string $term): array
    {
        return array_values(array_filter(preg_split('/\s+/u', trim((string) $term)), fn ($w) => mb_strlen($w) >= 2));
    }
}
