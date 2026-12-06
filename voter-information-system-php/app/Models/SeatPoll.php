<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Valid / rejected / tendered votes of one seat from the return of election. */
class SeatPoll extends Model
{
    protected $table = 'seat_polls';
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = ['assembly_no' => 'integer', 'valid_votes' => 'integer', 'rejected_votes' => 'integer', 'tendered_votes' => 'integer'];
}
