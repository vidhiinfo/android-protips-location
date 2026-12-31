<?php

namespace App\Services;

use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Outside services, configured from Settings → Integrations (no .env editing):
 *  - Outgoing email (SMTP) — used to email letters to railway / government offices
 *  - PNR status lookup through a provider the office subscribes to
 * Secrets (SMTP password, API key) are stored encrypted with the app key.
 */
class Integrations
{
    public static function secret(string $key): ?string
    {
        $v = setting($key);
        if (! $v) {
            return null;
        }
        try {
            return Crypt::decryptString($v);
        } catch (\Throwable) {
            return null;
        }
    }

    public static function putSecret(string $key, ?string $plain): void
    {
        Setting::put($key, $plain === null || $plain === '' ? null : Crypt::encryptString($plain));
    }

    /** Point Laravel's mailer at the SMTP server saved in Settings (called on every request). */
    public static function applyMail(): void
    {
        try {
            if (! Schema::hasTable('settings') || ! filled(setting('mail_host'))) {
                return;
            }
        } catch (\Throwable) {
            return;
        }
        $enc = setting('mail_encryption', 'tls');
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.scheme' => $enc === 'ssl' ? 'smtps' : 'smtp',
            'mail.mailers.smtp.host' => setting('mail_host'),
            'mail.mailers.smtp.port' => (int) setting('mail_port', $enc === 'ssl' ? 465 : 587),
            'mail.mailers.smtp.username' => setting('mail_username'),
            'mail.mailers.smtp.password' => self::secret('mail_password_enc'),
            'mail.from.address' => setting('mail_from_address') ?: setting('mail_username'),
            'mail.from.name' => setting('mail_from_name') ?: setting('leader_name', config('app.name')),
        ]);
    }

    public static function mailConfigured(): bool
    {
        return filled(setting('mail_host')) && filled(setting('mail_from_address') ?: setting('mail_username'));
    }

    public static function pnrConfigured(): bool
    {
        return (bool) setting('pnr_enabled') && Str::contains((string) setting('pnr_url'), '{pnr}');
    }

    /**
     * Look up a PNR with the configured provider and map the answer to our fields.
     * Providers answer in different shapes, so fields are found by their usual names anywhere in the JSON.
     *
     * @return array{train_no:?string,train_name:?string,journey_date:?string,from_station:?string,to_station:?string,boarding_station:?string,travel_class:?string,current_status:?string,passengers:array,chart_prepared:?bool}
     */
    public static function lookupPnr(string $pnr): array
    {
        $headers = [];
        foreach (preg_split('/\r?\n/', (string) self::secret('pnr_headers_enc')) as $line) {
            if (str_contains($line, ':')) {
                [$k, $v] = array_map('trim', explode(':', $line, 2));
                $headers[$k] = $v;
            }
        }
        $res = Http::withHeaders($headers)->acceptJson()->timeout(20)->get(str_replace('{pnr}', $pnr, (string) setting('pnr_url')));
        if (! $res->successful()) {
            throw new \RuntimeException('PNR service answered '.$res->status().'. Check the URL and key in Settings → Integrations.');
        }
        $json = $res->json();
        if (! is_array($json)) {
            throw new \RuntimeException('PNR service did not return JSON.');
        }

        return self::mapPnr($json);
    }

    public static function mapPnr(array $json): array
    {
        $flat = [];
        $lists = [];
        $walk = function ($node) use (&$walk, &$flat, &$lists) {
            foreach ($node as $k => $v) {
                if (is_array($v)) {
                    if (array_is_list($v) && $v && is_array($v[0])) {
                        $lists[] = $v;
                    }
                    $walk($v);
                } elseif (is_string($k)) {
                    $flat[strtolower(preg_replace('/[^a-z0-9]/i', '', $k))] ??= $v;
                }
            }
        };
        $walk($json);
        $pick = function (array $names) use ($flat) {
            foreach ($names as $n) {
                if (isset($flat[$n]) && $flat[$n] !== '') {
                    return is_scalar($flat[$n]) ? trim((string) $flat[$n]) : null;
                }
            }

            return null;
        };

        // Passenger list: the first list whose items carry a status field
        $pax = [];
        foreach ($lists as $list) {
            $keys = strtolower(implode(' ', array_keys(Arr::dot($list[0]))));
            if (! str_contains($keys, 'status')) {
                continue;
            }
            foreach ($list as $i => $p) {
                $f = collect(Arr::dot($p))->mapWithKeys(fn ($v, $k) => [strtolower(preg_replace('/[^a-z0-9]/i', '', $k)) => $v]);
                $get = fn (array $n) => collect($n)->map(fn ($x) => $f[$x] ?? null)->first(fn ($x) => filled($x));
                $pax[] = [
                    'name' => (string) ($get(['name', 'passengername']) ?? 'Passenger '.($i + 1)),
                    'age' => is_numeric($a = $get(['age', 'passengerage'])) ? (int) $a : null,
                    'gender' => ($g = strtoupper(substr((string) $get(['gender', 'passengergender', 'sex']), 0, 1))) && in_array($g, ['M', 'F', 'T'], true) ? $g : null,
                    'status' => (string) ($get(['currentstatus', 'currentstatusdetails', 'current', 'status', 'bookingstatus', 'bookingstatusdetails']) ?? ''),
                ];
            }
            break;
        }

        $date = $pick(['dateofjourney', 'doj', 'journeydate', 'traveldate', 'sourcedoj', 'date']);
        try {
            $date = $date ? (preg_match('/^\d{1,2}[-\/.]\d{1,2}[-\/.]\d{4}/', $date) ? Carbon::createFromFormat('d-m-Y', str_replace(['/', '.'], '-', substr($date, 0, 10))) : Carbon::parse($date))->toDateString() : null;
        } catch (\Throwable) {
            $date = null;
        }
        $class = strtolower((string) $pick(['journeyclass', 'class', 'travelclass', 'reservedclass', 'classcode']));
        $chart = $pick(['chartprepared', 'chartstatus']);

        return [
            'train_no' => $pick(['trainnumber', 'trainno', 'train']),
            'train_name' => $pick(['trainname']),
            'journey_date' => $date,
            'from_station' => $pick(['sourcestation', 'fromstation', 'from', 'source', 'fromstn', 'boardingfrom']),
            'to_station' => $pick(['destinationstation', 'tostation', 'to', 'destination', 'reservationupto', 'tostn']),
            'boarding_station' => $pick(['boardingpoint', 'boardingstation', 'boardingstn']),
            'travel_class' => $class !== '' ? $class : null,
            'current_status' => collect($pax)->pluck('status')->filter()->unique()->implode(', ') ?: null,
            'passengers' => $pax,
            'chart_prepared' => $chart === null ? null : filter_var($chart, FILTER_VALIDATE_BOOLEAN) || str_contains(strtolower($chart), 'prepared') && ! str_contains(strtolower($chart), 'not'),
        ];
    }
}
