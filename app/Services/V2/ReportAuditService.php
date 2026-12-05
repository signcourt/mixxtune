<?php

namespace App\Services\V2;

use App\Support\ReportDataStamp;
use Illuminate\Support\Facades\DB;

/**
 * W275 MIXXTUNE_REPORT_CHECK
 *
 * Reads the imported store reports and points at what looks unnatural, so it can be taken up with the
 * company that sends us the reports:
 *   - which stores sent a report this month and which did not;
 *   - stores that fell or rose suddenly, or paid clearly less per stream than last month;
 *   - songs that earned at a store last month and have no line from that store this month;
 *   - songs whose pay per stream at a store fell sharply, and songs that fell or rose suddenly overall.
 *
 * Everything is the money the STORE paid (collected revenue), before any label rate.
 * Read only: nothing is written, no report line and no money figure is touched.
 * A flag is a place to look and to ask about - it is not proof by itself (stores report with delays,
 * songs go viral or fade, a release can be taken down).
 */
class ReportAuditService
{
    public const DEFAULT_DROP = 40;
    public const DEFAULT_MIN = 100;

    /* W277: "by company" - every store name that starts with a company's name is that company */
    private const FAMILIES = [
        'amazon' => 'Amazon', 'youtube' => 'YouTube', 'apple' => 'Apple', 'itunes' => 'Apple', 'spotify' => 'Spotify',
        'jiosaavn' => 'JioSaavn', 'jiosaavan' => 'JioSaavn', 'saavn' => 'JioSaavn', 'gaana' => 'Gaana', 'wynk' => 'Wynk Music',
        'tiktok' => 'TikTok', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'snap' => 'Snapchat', 'resso' => 'Resso',
        'hungama' => 'Hungama', 'deezer' => 'Deezer', 'tidal' => 'Tidal',
    ];

    private bool $byCompany = false;

    /* W278: null = the dashboard's reports; a name = the files uploaded for checking under that company */
    private ?string $company = null;

    private function mysql(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    /** One store = its name without regard to letter case and outer spaces. */
    private function storeKey(): string
    {
        $e = "LOWER(TRIM(COALESCE(rr.platform, '')))";

        if ($this->byCompany) {
            $flat = "LOWER(REPLACE(REPLACE(REPLACE(TRIM(COALESCE(rr.platform, '')), ' ', ''), '-', ''), '_', ''))";
            $case = 'CASE';
            foreach (self::FAMILIES as $prefix => $name) {
                $case .= ' WHEN '.$flat." LIKE '".$prefix."%' THEN '".strtolower($name)."'";
            }
            $e = $case.' ELSE '.$e.' END';
        }

        return $this->mysql() ? 'MD5('.$e.')' : $e;
    }

    /** The name a store is shown under (and under which its "should be" price is kept). */
    private function storeName(string $name): string
    {
        if ($this->byCompany) {
            $flat = strtolower(str_replace([' ', '-', '_'], '', trim($name)));
            foreach (self::FAMILIES as $prefix => $family) {
                if (str_starts_with($flat, $prefix)) {
                    return $family;
                }
            }
        }

        return $name;
    }

    public static function targetKey(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    /** @return array<string, float> the owner's own "should be" price per stream, by store */
    public function targets(): array
    {
        try {
            if (! \Illuminate\Support\Facades\Schema::hasTable('report_check_rates')) {
                return [];
            }

            return DB::table('report_check_rates')->whereNotNull('rate')->where('rate', '>', 0)->pluck('rate', 'store_key')->map(fn ($r) => (float) $r)->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function saveTarget(string $store, ?float $rate, ?int $userId): void
    {
        $key = self::targetKey($store);
        $values = ['store_name' => mb_substr(trim($store), 0, 191), 'rate' => $rate !== null && $rate > 0 ? $rate : null, 'updated_by' => $userId, 'updated_at' => now()];

        if (DB::table('report_check_rates')->where('store_key', $key)->exists()) {
            DB::table('report_check_rates')->where('store_key', $key)->update($values);
        } else {
            DB::table('report_check_rates')->insert($values + ['store_key' => $key, 'created_at' => now()]);
        }
    }

    /** One song = its ISRC without dashes, spaces and letter case. */
    private function isrcKey(): string
    {
        return "UPPER(REPLACE(REPLACE(TRIM(COALESCE(rr.isrc, '')), '-', ''), ' ', ''))";
    }

    private function rows()
    {
        if ($this->company !== null) {
            /* the check files, presented under the same column names as the dashboard's report lines */
            $lines = DB::table('report_check_lines as l')
                ->join('report_check_files as f', function ($j) {
                    $j->on('f.id', '=', 'l.file_id')->on('f.reading', '=', 'l.reading');
                })
                ->where('f.company', $this->company)
                ->where('f.status', 'ready')
                ->whereNull('f.removed_at')
                ->selectRaw('l.store as platform, l.isrc as isrc, l.amount as collected_revenue, l.streams as streams, f.month as reporting_month, l.sale_month as sale_month, l.title as track_title, l.artist as track_artist, l.label as label_name');

            return DB::query()->fromSub($lines, 'rr');
        }

        return DB::table('report_rows as rr')
            ->join('report_imports as ri', 'ri.id', '=', 'rr.report_import_id')
            ->whereIn('ri.status', ['completed', 'completed_with_errors'])
            ->where(function ($q) {
                $q->whereNull('ri.financial_status')->orWhereNotIn('ri.financial_status', ['rejected', 'cancelled', 'voided']);
            })
            ->whereNotNull('rr.reporting_month')
            ->where('rr.reporting_month', '!=', '');
    }

    /** @return array<int, string> newest first */
    public function months(): array
    {
        return ReportDataStamp::remember('w278:months:'.ReportDataStamp::value().':'.sha1((string) $this->company.'|'.ReportCheckFileService::stamp()), 3600, fn () => $this->rows()
            ->distinct()
            ->orderByDesc('rr.reporting_month')
            ->pluck('rr.reporting_month')
            ->map(fn ($m) => (string) $m)
            ->all());
    }

    /**
     * W278: one company's check file of a month against the dashboard's reports of the same reporting month -
     * store by store, and song by song (ISRC).
     */
    public function againstDashboard(string $company, string $month, bool $byCompany = false, float $min = self::DEFAULT_MIN): array
    {
        $this->byCompany = $byCompany;
        $key = 'w278:against:'.ReportDataStamp::value().':'.sha1(json_encode([$company, $month, $byCompany, $min, ReportCheckFileService::stamp()]));

        return ReportDataStamp::remember($key, 3600, function () use ($company, $month, $min) {
            $take = function (?string $source) use ($month) {
                $this->company = $source;
                $stores = $this->rows()->where('rr.reporting_month', $month)
                    ->selectRaw($this->storeKey()." as k, MIN(NULLIF(TRIM(rr.platform), '')) as name, COALESCE(SUM(rr.collected_revenue), 0) as amount, COALESCE(SUM(rr.streams), 0) as streams")
                    ->groupByRaw($this->storeKey())->get();
                $songs = $this->rows()->where('rr.reporting_month', $month)->whereRaw("TRIM(COALESCE(rr.isrc, '')) <> ''")
                    ->selectRaw($this->isrcKey()." as i, MIN(rr.isrc) as isrc, MAX(NULLIF(TRIM(rr.track_title), '')) as title, MAX(NULLIF(TRIM(rr.track_artist), '')) as artist, COALESCE(SUM(rr.collected_revenue), 0) as amount, COALESCE(SUM(rr.streams), 0) as streams")
                    ->groupByRaw($this->isrcKey())->get();

                return [$stores, $songs];
            };

            [$fStores, $fSongs] = $take($company);
            [$dStores, $dSongs] = $take(null);
            $this->company = null;

            $dash = [];
            foreach ($dStores as $r) {
                $dash[(string) $r->k] = $r;
            }
            $stores = [];
            $seen = [];
            foreach ($fStores as $r) {
                $d = $dash[(string) $r->k] ?? null;
                $seen[(string) $r->k] = true;
                $stores[] = ['name' => $this->storeName((string) ($r->name ?: 'Unknown')), 'file_amount' => round((float) $r->amount, 2), 'file_streams' => (float) $r->streams, 'dash_amount' => $d ? round((float) $d->amount, 2) : null, 'dash_streams' => $d ? (float) $d->streams : null, 'difference' => $d ? round((float) $r->amount - (float) $d->amount, 2) : null, 'status' => $d ? (abs((float) $r->amount - (float) $d->amount) < 0.5 ? 'same' : 'differs') : 'file_only'];
            }
            $dashOnly = 0;
            foreach ($dStores as $r) {
                if (! isset($seen[(string) $r->k])) {
                    $dashOnly++;
                }
            }
            usort($stores, fn ($a, $b) => ($a['status'] === 'same') <=> ($b['status'] === 'same') ?: $b['file_amount'] <=> $a['file_amount']);

            $dashSongs = [];
            foreach ($dSongs as $r) {
                $dashSongs[(string) $r->i] = [(float) $r->amount, (float) $r->streams];
            }
            $notIn = [];
            $differ = [];
            $notInAmount = 0.0;
            $same = 0;
            foreach ($fSongs as $r) {
                $d = $dashSongs[(string) $r->i] ?? null;
                $row = ['isrc' => (string) $r->isrc, 'title' => (string) ($r->title ?: 'Unknown song'), 'artist' => (string) ($r->artist ?? ''), 'label' => '', 'file_amount' => round((float) $r->amount, 2), 'file_streams' => (float) $r->streams];
                if ($d === null) {
                    $notInAmount += (float) $r->amount;
                    if ((float) $r->amount >= $min) {
                        $notIn[] = $row;
                    }
                } elseif (abs((float) $r->amount - $d[0]) >= max(1.0, 0.01 * abs((float) $r->amount)) && max(abs((float) $r->amount), abs($d[0])) >= $min) {
                    $differ[] = $row + ['dash_amount' => round($d[0], 2), 'dash_streams' => $d[1], 'difference' => round((float) $r->amount - $d[0], 2)];
                } else {
                    $same++;
                }
            }
            usort($notIn, fn ($a, $b) => $b['file_amount'] <=> $a['file_amount']);
            usort($differ, fn ($a, $b) => abs($b['difference']) <=> abs($a['difference']));

            return [
                'month' => $month,
                'file_total' => round((float) $fStores->sum('amount'), 2),
                'dash_total' => round((float) $dStores->sum('amount'), 2),
                'stores' => $stores,
                'dash_only_stores' => $dashOnly,
                'songs_in_file' => $fSongs->count(),
                'songs_same' => $same,
                'not_in_dashboard' => array_slice($notIn, 0, 2000),
                'not_in_dashboard_count' => count($notIn),
                'not_in_dashboard_amount' => round($notInAmount, 2),
                'differ' => array_slice($differ, 0, 2000),
                'differ_count' => count($differ),
                'has_dashboard' => $dStores->count() > 0,
            ];
        });
    }

    /** @return array<int, string> companies that have a ready check file */
    public function companies(): array
    {
        try {
            return DB::table('report_check_files')->where('status', 'ready')->whereNull('removed_at')->distinct()->orderBy('company')->pluck('company')->map(fn ($c) => (string) $c)->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function audit(?string $month = null, ?string $compare = null, int $drop = self::DEFAULT_DROP, float $min = self::DEFAULT_MIN, bool $byCompany = false, ?string $company = null): array
    {
        $this->byCompany = $byCompany;
        $this->company = $company !== null && trim($company) !== '' ? trim($company) : null;

        $months = $this->months();

        if ($months === []) {
            return ['empty' => true, 'months' => []];
        }

        $month = in_array($month, $months, true) ? $month : $months[0];
        $older = array_values(array_filter($months, fn ($m) => $m < $month));
        $compare = in_array($compare, $older, true) ? $compare : ($older[0] ?? null);
        $drop = max(10, min(95, $drop));
        $min = max(0, $min);

        $targets = $this->targets();
        $key = 'w277:audit:'.ReportDataStamp::value().':'.sha1(json_encode([$month, $compare, $drop, $min, $byCompany, $targets, $this->company, $this->company !== null ? ReportCheckFileService::stamp() : '']));

        return ReportDataStamp::remember($key, 3600, fn () => $this->build($months, $month, $compare, $older, $drop, $min, $targets));
    }

    private function build(array $months, string $month, ?string $compare, array $older, int $drop, float $min, array $targets = []): array
    {
        $dropF = $drop / 100;
        $history = array_slice($older, 0, 5);          /* up to five months before the chosen one */
        $window = array_merge([$month], $history);

        /* ---------- 1. stores, month by month ---------- */
        $storeRows = $this->rows()
            ->whereIn('rr.reporting_month', $window)
            ->selectRaw('rr.reporting_month as m, '.$this->storeKey()." as k, MIN(NULLIF(TRIM(rr.platform), '')) as name")
            ->selectRaw('COALESCE(SUM(rr.collected_revenue), 0) as amount, COALESCE(SUM(rr.streams), 0) as streams, COUNT(*) as lines_count')
            ->selectRaw("MIN(NULLIF(rr.sale_month, '')) as sale_from, MAX(NULLIF(rr.sale_month, '')) as sale_to")
            ->groupByRaw('rr.reporting_month, '.$this->storeKey())
            ->get();

        $stores = [];
        foreach ($storeRows as $r) {
            $k = (string) $r->k;
            $stores[$k]['name'] = $stores[$k]['name'] ?? $this->storeName((string) ($r->name ?: 'Unknown'));
            $stores[$k]['m'][(string) $r->m] = [
                'amount' => (float) $r->amount, 'streams' => (float) $r->streams, 'lines' => (int) $r->lines_count,
                'sale_from' => (string) $r->sale_from, 'sale_to' => (string) $r->sale_to,
            ];
        }

        $storeList = [];
        $storesNow = [];
        foreach ($stores as $k => $s) {
            $cur = $s['m'][$month] ?? null;
            $prev = $compare !== null ? ($s['m'][$compare] ?? null) : null;
            $before = array_values(array_filter(array_map(fn ($h) => $s['m'][$h]['amount'] ?? null, $history), fn ($v) => $v !== null));
            $avg = $before !== [] ? array_sum($before) / count($before) : null;

            $curAmt = (float) ($cur['amount'] ?? 0);
            $prevAmt = (float) ($prev['amount'] ?? 0);
            $curRate = $cur && $cur['streams'] > 0 ? $curAmt / $cur['streams'] : null;
            $prevRate = $prev && $prev['streams'] > 0 ? $prevAmt / $prev['streams'] : null;

            $flags = [];
            if ($cur === null) {
                $flags[] = $prev !== null ? 'missing' : 'missing_older';
            } else {
                $storesNow[$k] = true;
                if ($before === [] && $prev === null) {
                    $flags[] = 'new';
                }
                if ($prev !== null && $prevAmt >= $min && $curAmt < $prevAmt * (1 - $dropF)) {
                    $flags[] = 'drop';
                }
                if ($prev !== null && $prevAmt >= $min && $curAmt > $prevAmt * 2) {
                    $flags[] = 'jump';
                }
                if ($curRate !== null && $prevRate !== null && $prevRate > 0 && $prevAmt >= $min && $curRate < $prevRate * 0.7) {
                    $flags[] = 'rate';
                }
                if ($prev !== null && $prevAmt >= $min && $prev['streams'] > 0 && $cur['streams'] >= $prev['streams'] * 1.1 && $curAmt <= $prevAmt * 0.9) {
                    $flags[] = 'more_streams_less_money';
                }
            }

            /* W277 pay per stream: this month against the store's own usual price (all earlier months of the
               window together) and against the owner's "should be" price when one is set */
            $hAmount = 0.0;
            $hStreams = 0.0;
            foreach ($history as $h) {
                if (isset($s['m'][$h]) && $s['m'][$h]['streams'] > 0) {
                    $hAmount += $s['m'][$h]['amount'];
                    $hStreams += $s['m'][$h]['streams'];
                }
            }
            $usual = $hStreams > 0 ? $hAmount / $hStreams : null;
            $target = $targets[self::targetKey($s['name'])] ?? null;
            $basis = $target ?? $usual;
            $curStreamsAll = (float) ($cur['streams'] ?? 0);
            $expected = $basis !== null && $curStreamsAll > 0 ? $basis * $curStreamsAll : null;
            $short = $expected !== null ? $expected - $curAmt : null;

            /* against the "should be" price, month by month: how the loss adds up */
            $run = null;
            if ($target !== null) {
                $run = 0.0;
                foreach ($window as $w) {
                    if (isset($s['m'][$w]) && $s['m'][$w]['streams'] > 0) {
                        $run += max(0.0, $target * $s['m'][$w]['streams'] - $s['m'][$w]['amount']);
                    }
                }
            }

            $storeList[] = [
                'usual_rate' => $usual !== null ? round($usual, 6) : null,
                'target_rate' => $target,
                'basis' => $target !== null ? 'target' : ($usual !== null ? 'usual' : null),
                'expected' => $expected !== null ? round($expected, 2) : null,
                'short' => $short !== null ? round($short, 2) : null,
                'short_percent' => $expected !== null && $expected > 0 ? round(($curAmt - $expected) / $expected * 100, 1) : null,
                'short_running' => $run !== null ? round($run, 2) : null,
                'rates' => array_map(fn ($w) => isset($s['m'][$w]) && $s['m'][$w]['streams'] > 0 ? round($s['m'][$w]['amount'] / $s['m'][$w]['streams'], 6) : null, $window),
                'name' => $s['name'],
                'amount' => round($curAmt, 2),
                'streams' => (float) ($cur['streams'] ?? 0),
                'lines' => (int) ($cur['lines'] ?? 0),
                'sale_from' => $cur['sale_from'] ?? '',
                'sale_to' => $cur['sale_to'] ?? '',
                'prev_amount' => $prev !== null ? round($prevAmt, 2) : null,
                'prev_streams' => $prev !== null ? (float) $prev['streams'] : null,
                'avg_amount' => $avg !== null ? round($avg, 2) : null,
                'change' => $prev !== null && $prevAmt > 0 ? round(($curAmt - $prevAmt) / $prevAmt * 100, 1) : null,
                'rate' => $curRate !== null ? round($curRate, 6) : null,
                'prev_rate' => $prevRate !== null ? round($prevRate, 6) : null,
                'rate_change' => $curRate !== null && $prevRate !== null && $prevRate > 0 ? round(($curRate - $prevRate) / $prevRate * 100, 1) : null,
                'history' => array_map(fn ($h) => isset($s['m'][$h]) ? round($s['m'][$h]['amount'], 2) : null, $history),
                'flags' => $flags,
                'difference' => $prev !== null ? round($curAmt - $prevAmt, 2) : null,
            ];
        }

        usort($storeList, function ($a, $b) {
            $wa = $a['flags'] !== [] && $a['flags'] !== ['new'] ? 0 : 1;
            $wb = $b['flags'] !== [] && $b['flags'] !== ['new'] ? 0 : 1;

            return $wa <=> $wb ?: (max($b['amount'], (float) $b['prev_amount']) <=> max($a['amount'], (float) $a['prev_amount']));
        });

        /* ---------- 2. song by store, this month against the compared month ---------- */
        $missing = [];
        $rateDrops = [];
        $songDrops = [];
        $songJumps = [];
        $counts = ['missing' => 0, 'missing_amount' => 0.0, 'rate' => 0, 'rate_amount' => 0.0, 'song_drop' => 0, 'song_drop_amount' => 0.0, 'song_jump' => 0, 'store_gone_amount' => 0.0, 'store_gone_songs' => 0];

        if ($compare !== null) {
            $pairs = $this->rows()
                ->whereIn('rr.reporting_month', [$month, $compare])
                ->whereRaw("TRIM(COALESCE(rr.isrc, '')) <> ''")
                ->selectRaw('rr.reporting_month as m, '.$this->isrcKey().' as i, '.$this->storeKey().' as k')
                ->selectRaw("MIN(rr.isrc) as isrc, MAX(NULLIF(TRIM(rr.track_title), '')) as title, MAX(NULLIF(TRIM(rr.track_artist), '')) as artist, MAX(NULLIF(TRIM(rr.label_name), '')) as label")
                ->selectRaw('COALESCE(SUM(rr.collected_revenue), 0) as amount, COALESCE(SUM(rr.streams), 0) as streams')
                ->groupByRaw('rr.reporting_month, '.$this->isrcKey().', '.$this->storeKey())
                ->get();

            $now = [];
            $was = [];
            $info = [];
            foreach ($pairs as $p) {
                $i = (string) $p->i;
                $k = (string) $p->k;
                if ((string) $p->m === $month) {
                    $now[$i][$k] = [(float) $p->amount, (float) $p->streams];
                } else {
                    $was[$i][$k] = [(float) $p->amount, (float) $p->streams];
                }
                if (! isset($info[$i]) || (string) $p->m === $month) {
                    $info[$i] = ['isrc' => (string) $p->isrc, 'title' => (string) ($p->title ?? ''), 'artist' => (string) ($p->artist ?? ''), 'label' => (string) ($p->label ?? '')];
                }
            }
            unset($pairs);

            foreach ($was as $i => $byStore) {
                $prevTotal = 0.0;
                $curTotal = 0.0;
                $prevStreams = 0.0;
                $curStreams = 0.0;

                foreach ($byStore as $k => [$pAmt, $pStreams]) {
                    $prevTotal += $pAmt;
                    $prevStreams += $pStreams;
                    $c = $now[$i][$k] ?? null;

                    if ($c === null) {
                        if ($pAmt >= $min) {
                            if (isset($storesNow[$k])) {
                                /* the store did send a report this month - but this song is not in it */
                                $counts['missing']++;
                                $counts['missing_amount'] += $pAmt;
                                $missing[] = ['i' => $i, 'store' => $stores[$k]['name'] ?? 'Unknown', 'prev_amount' => round($pAmt, 2), 'prev_streams' => $pStreams];
                            } else {
                                $counts['store_gone_songs']++;
                                $counts['store_gone_amount'] += $pAmt;
                            }
                        }

                        continue;
                    }

                    [$cAmt, $cStreams] = $c;
                    if ($pAmt >= $min && $pStreams > 0 && $cStreams >= 100) {
                        $pRate = $pAmt / $pStreams;
                        $cRate = $cAmt / $cStreams;
                        if ($cRate < $pRate * (1 - $dropF)) {
                            $short = ($pRate - $cRate) * $cStreams;
                            $counts['rate']++;
                            $counts['rate_amount'] += $short;
                            $rateDrops[] = ['i' => $i, 'store' => $stores[$k]['name'] ?? 'Unknown', 'streams' => $cStreams, 'amount' => round($cAmt, 2), 'rate' => round($cRate, 6), 'prev_streams' => $pStreams, 'prev_amount' => round($pAmt, 2), 'prev_rate' => round($pRate, 6), 'rate_change' => round(($cRate - $pRate) / $pRate * 100, 1), 'short' => round($short, 2)];
                        }
                    }
                }

                foreach (($now[$i] ?? []) as [$cAmt, $cStreams]) {
                    $curTotal += $cAmt;
                    $curStreams += $cStreams;
                }

                if ($prevTotal >= $min && $curTotal < $prevTotal * (1 - $dropF)) {
                    $counts['song_drop']++;
                    $counts['song_drop_amount'] += $prevTotal - $curTotal;
                    $songDrops[] = ['i' => $i, 'amount' => round($curTotal, 2), 'streams' => $curStreams, 'prev_amount' => round($prevTotal, 2), 'prev_streams' => $prevStreams, 'change' => round(($curTotal - $prevTotal) / $prevTotal * 100, 1), 'difference' => round($curTotal - $prevTotal, 2), 'stores_now' => count($now[$i] ?? []), 'stores_before' => count($byStore)];
                } elseif ($prevTotal >= $min && $curTotal > $prevTotal * 3) {
                    $counts['song_jump']++;
                    $songJumps[] = ['i' => $i, 'amount' => round($curTotal, 2), 'streams' => $curStreams, 'prev_amount' => round($prevTotal, 2), 'prev_streams' => $prevStreams, 'change' => round(($curTotal - $prevTotal) / $prevTotal * 100, 1), 'difference' => round($curTotal - $prevTotal, 2), 'stores_now' => count($now[$i] ?? []), 'stores_before' => count($byStore)];
                }
            }

            usort($missing, fn ($a, $b) => $b['prev_amount'] <=> $a['prev_amount']);
            usort($rateDrops, fn ($a, $b) => $b['short'] <=> $a['short']);
            usort($songDrops, fn ($a, $b) => $a['difference'] <=> $b['difference']);
            usort($songJumps, fn ($a, $b) => $b['difference'] <=> $a['difference']);

            $missing = array_slice($missing, 0, 2000);
            $rateDrops = array_slice($rateDrops, 0, 2000);
            $songDrops = array_slice($songDrops, 0, 2000);
            $songJumps = array_slice($songJumps, 0, 500);

            /* names: the song as it stands in our catalogue wins, the report's own spelling otherwise */
            $need = [];
            foreach ([$missing, $rateDrops, $songDrops, $songJumps] as $list) {
                foreach ($list as $row) {
                    $need[$row['i']] = true;
                }
            }
            $catalogue = [];
            $spellings = [];
            foreach (array_keys($need) as $i) {
                $spellings[] = $info[$i]['isrc'] ?? $i;
                $spellings[] = $i;
            }
            foreach (array_chunk(array_values(array_unique($spellings)), 500) as $part) {
                foreach (DB::table('tracks')->whereIn('isrc', $part)->get(['isrc', 'title', 'primary_artist_name']) as $t) {
                    $catalogue[strtoupper(str_replace(['-', ' '], '', trim((string) $t->isrc)))] = $t;
                }
            }
            $name = function (array $row) use ($info, $catalogue) {
                $i = $row['i'];
                unset($row['i']);
                $c = $catalogue[$i] ?? null;

                return array_merge([
                    'isrc' => $info[$i]['isrc'] ?? $i,
                    'title' => trim((string) ($c->title ?? '')) ?: (($info[$i]['title'] ?? '') ?: 'Unknown song'),
                    'artist' => trim((string) ($c->primary_artist_name ?? '')) ?: ($info[$i]['artist'] ?? ''),
                    'label' => $info[$i]['label'] ?? '',
                ], $row);
            };
            $missing = array_map($name, $missing);
            $rateDrops = array_map($name, $rateDrops);
            $songDrops = array_map($name, $songDrops);
            $songJumps = array_map($name, $songJumps);
        }

        /* ---------- 3. the month as a whole ---------- */
        $total = fn (?string $m) => $m === null ? null : [
            'amount' => round(array_sum(array_map(fn ($s) => $s['m'][$m]['amount'] ?? 0, $stores)), 2),
            'streams' => array_sum(array_map(fn ($s) => $s['m'][$m]['streams'] ?? 0, $stores)),
            'lines' => array_sum(array_map(fn ($s) => $s['m'][$m]['lines'] ?? 0, $stores)),
            'stores' => count(array_filter($stores, fn ($s) => isset($s['m'][$m]))),
        ];

        $flagged = array_values(array_filter($storeList, fn ($s) => array_diff($s['flags'], ['new', 'missing_older']) !== []));

        return [
            'empty' => false,
            'months' => $months,
            'month' => $month,
            'compare' => $compare,
            'compare_options' => $older,
            'history' => $history,
            'drop' => $drop,
            'min' => $min,
            'now' => $total($month),
            'before' => $total($compare),
            'known_stores' => count($stores),
            'stores' => $storeList,
            'stores_flagged' => count($flagged),
            'stores_missing' => count(array_filter($storeList, fn ($s) => in_array('missing', $s['flags'], true))),
            'by_company' => $this->byCompany,
            'window' => $window,
            'short_total' => round(array_sum(array_map(fn ($s) => max(0.0, (float) ($s['short'] ?? 0)), $storeList)), 2),
            'short_running_total' => round(array_sum(array_map(fn ($s) => (float) ($s['short_running'] ?? 0), $storeList)), 2),
            'targets_set' => count($targets),
            'missing' => $missing,
            'rate_drops' => $rateDrops,
            'song_drops' => $songDrops,
            'song_jumps' => $songJumps,
            'counts' => array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $counts),
        ];
    }
}
