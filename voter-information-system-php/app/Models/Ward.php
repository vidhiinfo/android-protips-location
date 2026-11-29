<?php

namespace App\Models;

use App\Support\Lang;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** A municipal ward: the roll gives only its number, the name comes from Masters > Wards. */
class Ward extends Model
{
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = ['active' => 'boolean', 'created_at' => 'datetime'];

    private static ?array $names = null;

    public static function flush(): void { self::$names = null; }

    /** [ward_no => name in the screen language] (once per request). */
    public static function names(): array
    {
        if (self::$names !== null) return self::$names;
        try {
            if (!Schema::hasTable('wards')) return self::$names = [];
            $local = Lang::current() !== 'en';
            return self::$names = self::query()->get(['ward_no', 'name', 'name_local'])
                ->mapWithKeys(fn ($w) => [(int) $w->ward_no => ($local && $w->name_local) ? $w->name_local : $w->name])->all();
        } catch (\Throwable) {
            return self::$names = [];
        }
    }

    /** "90 - Sudershan Park", or just "90" when the ward has no name yet. */
    public static function label($no): string
    {
        if ($no === null || $no === '') return '';
        $n = self::names()[(int) $no] ?? null;
        return $n ? $no . ' - ' . $n : (string) $no;
    }
}
