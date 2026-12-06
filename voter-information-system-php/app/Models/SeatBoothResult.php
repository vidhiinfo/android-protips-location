<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Official booth-wise votes of one candidate (result sheet, e.g. Form 17); kind booth, postal or combined. */
class SeatBoothResult extends Model
{
    protected $table = 'seat_booth_results';
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = ['votes' => 'integer', 'assembly_no' => 'integer', 'seq' => 'integer'];
}
