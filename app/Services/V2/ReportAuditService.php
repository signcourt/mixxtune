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

    private function mysql(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    /** One store = its name without regard to letter case and outer spaces. */
    private function storeKey(): string
    {
        $e = "LOWER(TRIM(COALESCE(rr.platform, '')))";

        return $this->mysql() ? 'MD5('.$e.')' : $e;
    }

    /** One song = its ISRC without dashes, spaces and letter case. */
    private function isrcKey(): string
    {
        return "UPPER(REPLACE(REPLACE(TRIM(COALESCE(rr.isrc, '')), '-', ''), ' ', ''))";
    }

    private function rows()
    {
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
        return ReportDataStamp::remember('w275:months:'.ReportDataStamp::value(), 3600, fn () => $this->rows()
            ->distinct()
            ->orderByDesc('rr.reporting_month')
            ->pluck('rr.reporting_month')
            ->map(fn ($m) => (string) $m)
            ->all());
    }

    public function audit(?string $month = null, ?string $compare = null, int $drop = self::DEFAULT_DROP, float $min = self::DEFAULT_MIN): array
    {
        $months = $this->months();

        if ($months === []) {
            return ['empty' => true, 'months' => []];
        }

        $month = in_array($month, $months, true) ? $month : $months[0];
        $older = array_values(array_filter($months, fn ($m) => $m < $month));
        $compare = in_array($compare, $older, true) ? $compare : ($older[0] ?? null);
        $drop = max(10, min(95, $drop));
        $min = max(0, $min);

        $key = 'w275:audit:'.ReportDataStamp::value().':'.sha1(json_encode([$month, $compare, $drop, $min]));

        return ReportDataStamp::remember($key, 3600, fn () => $this->build($months, $month, $compare, $older, $drop, $min));
    }

    private function build(array $months, string $month, ?string $compare, array $older, int $drop, float $min): array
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
            $stores[$k]['name'] = $stores[$k]['name'] ?? ((string) ($r->name ?: 'Unknown'));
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

            $storeList[] = [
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
            'missing' => $missing,
            'rate_drops' => $rateDrops,
            'song_drops' => $songDrops,
            'song_jumps' => $songJumps,
            'counts' => array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $counts),
        ];
    }
}
