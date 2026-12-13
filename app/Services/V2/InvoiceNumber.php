<?php

namespace App\Services\V2;

use Illuminate\Support\Facades\DB;

/*
 * MIXXTUNE_INVOICES_V2 (W42)
 * One place that picks the next free invoice number "PREFIX-PERIOD-000001".
 * Before: statement invoices used (highest invoice id + 1) and payout
 * documents used (count of this year's invoices + 1) - numbers jumped and
 * two invoices made at the same moment could get the same number (unique
 * key error). Now: highest number already used this year for this prefix,
 * plus one, skipping any number that exists.
 */
class InvoiceNumber
{
    /*
     * MIXXTUNE_LABEL_INVOICE_PREFIX_V1 (W180)
     * Each label raises its own invoice series, so the number carries a prefix
     * made from the label's name: "Sanatan Records" -> "SR", "Zee Music" ->
     * "ZM". Single-word names take their first two letters ("Believe" -> "BE").
     * Anything non-alphanumeric is dropped; the result is 2-12 upper-case
     * letters/digits, falling back to the global prefix when a name gives
     * nothing usable. The running serial is still per-prefix (see next()), so
     * every label gets its own independent sequence.
     */
    public static function labelPrefix(?string $labelName, ?string $fallback = null): string
    {
        $words = preg_split('/\s+/', trim((string) $labelName)) ?: [];
        $initials = '';
        foreach ($words as $w) {
            $w = preg_replace('/[^A-Za-z0-9]/', '', $w);
            if ($w !== '') {
                $initials .= strtoupper($w[0]);
            }
        }

        if (strlen($initials) < 2) {
            // single usable word (or none): take its first two letters
            $flat = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $labelName));
            $initials = substr($flat, 0, 2);
        }

        $initials = substr($initials, 0, 12);

        if (strlen($initials) < 2) {
            return $fallback ?: PlatformRules::invoicePrefix();
        }

        return $initials;
    }

    /*
     * W287 MIXXTUNE_OWNER_INVOICE_SERIES
     * Every owner (the label / artist who raises the bill) has its own series per financial year:
     *   <2-3 letters of the name><owner number>-<FY as 2627>-<001...>   e.g. MR185-2627-001
     * The owner number keeps two labels with the same initials apart; the result stays within 16 characters.
     * The prefix an owner already bills under is kept, even if the name changes later.
     */
    public static function fy(?\DateTimeInterface $date = null): string
    {
        $d = $date ? \Illuminate\Support\Carbon::instance($date) : now();
        $start = $d->month >= 4 ? $d->year : $d->year - 1;

        return sprintf('%02d%02d', $start % 100, ($start + 1) % 100);
    }

    public static function isOwnerNumber(string $number, int $userId): bool
    {
        return (bool) preg_match('/^[A-Z0-9]{2,3}'.$userId.'-\d{4}-\d{3,}$/', $number);
    }

    public static function ownerPrefix(int $userId, ?string $nameHint = null): string
    {
        foreach (DB::table('invoices')->where('user_id', $userId)->orderByDesc('id')->limit(200)->pluck('invoice_number') as $n) {
            if (preg_match('/^([A-Z0-9]{2,3}'.$userId.')-\d{4}-\d{3,}$/', (string) $n, $m)) {
                return $m[1];
            }
        }
        $name = trim((string) $nameHint) !== '' ? $nameHint : null;
        try {
            // the label's own name first (the bill is the label's), then the bank account holder, then the login name
            $name = $name ?: DB::table('labels')->where('user_id', $userId)->orderBy('id')->value('name')
                ?: (DB::table('payout_profiles')->where('user_id', $userId)->value('account_holder_name')
                ?: DB::table('users')->where('id', $userId)->value('name'));
        } catch (\Throwable $e) {
            $name = $name ?: DB::table('users')->where('id', $userId)->value('name');
        }

        return substr(self::labelPrefix($name, 'MT'), 0, 3).$userId;
    }

    public static function highestFor(int $userId, string $fy): int
    {
        $max = 0;
        foreach (DB::table('invoices')->where('user_id', $userId)->where('invoice_number', 'like', '%-'.$fy.'-%')->pluck('invoice_number') as $n) {
            if (preg_match('/^[A-Z0-9]{2,3}'.$userId.'-'.$fy.'-(\d{3,})$/', (string) $n, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return $max;
    }

    public static function forOwner(int $userId, ?\DateTimeInterface $date = null, ?string $nameHint = null): string
    {
        $fy = self::fy($date);
        $prefix = self::ownerPrefix($userId, $nameHint);
        $n = self::highestFor($userId, $fy) + 1;
        while (DB::table('invoices')->where('invoice_number', sprintf('%s-%s-%03d', $prefix, $fy, $n))->exists()) {
            $n++;
        }

        return sprintf('%s-%s-%03d', $prefix, $fy, $n);
    }

    public static function next(string $period, ?string $prefix = null): string
    {
        $prefix = $prefix ?: PlatformRules::invoicePrefix();
        $head = $prefix.'-'.$period.'-';
        $year = substr($period, 0, 4);

        /*
         * One running number per year for every invoice of this prefix
         * (statement invoices PREFIX-YYYY-n and payout documents
         * PREFIX-YYYYMM-n share it, as before), so numbers never repeat.
         */
        $used = DB::table('invoices')
            ->where('invoice_number', 'like', str_replace(['%', '_'], ['\%', '\_'], $prefix.'-'.$year).'%')
            ->pluck('invoice_number');

        $pattern = '/^'.preg_quote($prefix.'-'.$year, '/').'\d{0,2}-(\d+)$/';
        $max = 0;
        foreach ($used as $number) {
            if (preg_match($pattern, (string) $number, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        $n = $max + 1;
        while (DB::table('invoices')->where('invoice_number', sprintf('%s%06d', $head, $n))->exists()) {
            $n++;
        }

        return sprintf('%s%06d', $head, $n);
    }
}
