<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Files stored in the database (table app_files, base64), e.g. the letterhead for birthday letters uploaded in
 * Admin > Settings. A copy is written to storage/app/files/<sha1>.<ext> when a PDF needs a real file to read.
 */
class AppFiles
{
    public const MAX_BYTES = 8 * 1024 * 1024;

    public static function available(): bool
    {
        static $on = null;
        try { return $on ??= Schema::hasTable('app_files'); } catch (\Throwable) { return false; }
    }

    public static function put(string $name, string $bytes, string $fileName, string $mime, ?string $by): string
    {
        $sha = sha1($bytes);
        DB::table('app_files')->updateOrInsert(['name' => $name], ['file_name' => mb_substr($fileName, 0, 200), 'mime' => $mime, 'size' => strlen($bytes),
            'sha1' => $sha, 'data' => base64_encode($bytes), 'updated_by' => $by, 'updated_at' => now()]);
        return $sha;
    }

    /** ['file_name', 'mime', 'size', 'sha1', 'updated_by', 'updated_at'] without the data, or null. */
    public static function info(string $name): ?object
    {
        if (!self::available()) return null;
        return DB::table('app_files')->where('name', $name)->first(['file_name', 'mime', 'size', 'sha1', 'updated_by', 'updated_at']);
    }

    public static function forget(string $name): void
    {
        if (self::available()) DB::table('app_files')->where('name', $name)->delete();
    }

    /** Local path of the stored file (written from the database once per version), or null. */
    public static function path(string $name): ?string
    {
        $i = self::info($name);
        if (!$i) return null;
        $ext = ['application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg'][$i->mime] ?? 'bin';
        $dir = storage_path('app/files');
        $p = "$dir/{$i->sha1}.$ext";
        if (is_file($p)) return $p;
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $data = base64_decode((string) DB::table('app_files')->where('name', $name)->value('data'), true);
        if ($data === false || sha1($data) !== $i->sha1 || @file_put_contents($p, $data) === false) return null;
        return $p;
    }
}
