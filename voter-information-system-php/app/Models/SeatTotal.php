<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Official total of one candidate in one seat (return of election), used when no booth rows exist. */
class SeatTotal extends Model
{
    protected $table = 'seat_totals';
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = ['votes' => 'integer', 'assembly_no' => 'integer'];

    public function candidate() { return $this->belongsTo(Candidate::class); }
}
