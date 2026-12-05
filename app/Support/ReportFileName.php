<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * W269 MIXXTUNE_REPORT_FILE_NAME
 *
 * The name of every downloaded report file (owner, 5 Dec 2026):
 *   <report code> _ <client id> _ <year><month>01 _ <year><month><last day of the month> . <ext>
 *   e.g. 15_MT000123_20261001_20261031.csv
 * The client id is the account's own unique number (users.client_id). When the file is not for one
 * client (the whole report, or a label that has no account yet) that part is left out.
 */
class ReportFileName
{
    public static function make($code, $clientId, $fromMonth, $toMonth, string $extension): string
    {
        $from = self::month($fromMonth);
        $to = self::month($toMonth ?: $fromMonth);

        $parts = [
            preg_replace('/[^A-Za-z0-9]/', '', (string) $code) ?: '0',
        ];

        $client = preg_replace('/[^A-Za-z0-9-]/', '', (string) $clientId);

        if ($client !== '') {
            $parts[] = $client;
        }

        $parts[] = $from->format('Ym').'01';
        $parts[] = $to->format('Ym').$to->format('t');

        return implode('_', $parts).'.'.ltrim($extension, '.');
    }

    /** The account number of the client a label belongs to (empty when the label has no account). */
    public static function clientOfLabelName($labelName): string
    {
        $name = trim((string) $labelName);

        if ($name === '') {
            return '';
        }

        $labels = DB::table('labels')
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])
            ->whereNull('deleted_at')
            ->limit(2)
            ->get(['id', 'user_id']);

        if ($labels->count() !== 1 || ! $labels->first()->user_id) {
            return '';
        }

        return (string) DB::table('users')->where('id', $labels->first()->user_id)->value('client_id');
    }

    /** The imported report a period belongs to, when it is exactly one; otherwise the fallback code. */
    public static function reportCodeForPeriod($fromMonth, $toMonth, $fallback)
    {
        try {
            $ids = DB::table('report_imports')
                ->whereBetween('reporting_month', [self::month($fromMonth)->format('Y-m'), self::month($toMonth ?: $fromMonth)->format('Y-m')])
                ->where('financial_status', 'published')
                ->limit(2)
                ->pluck('id');

            return $ids->count() === 1 ? (int) $ids->first() : $fallback;
        } catch (\Throwable $e) {
            return $fallback;
        }
    }

    private static function month($value): \Carbon\Carbon
    {
        if (preg_match('/(\d{4})\D?(\d{2})/', (string) $value, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            return \Carbon\Carbon::create((int) $m[1], (int) $m[2], 1, 0, 0, 0);
        }

        return now('Asia/Kolkata')->startOfMonth();
    }
}
