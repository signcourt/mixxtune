<?php

namespace App\Services\V2;

use Illuminate\Support\Collection;
use App\Services\V2\LabelAccess\LabelTeamAccessService;

use App\Models\Reports\ReportRow;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ReportAnalyticsService
{
    /* W216: artist name of a report row - text from the DSP, else the mapped track / release in our catalogue */
    private const W216_ARTIST = "COALESCE(NULLIF(track_artist, ''), NULLIF(album_artist, ''), (SELECT w216t.primary_artist_name FROM tracks w216t WHERE w216t.id = report_rows.track_id), (SELECT w216r.primary_artist_name FROM releases w216r WHERE w216r.id = report_rows.release_id), 'Unknown Artist')";

    /* W213: when true, every collected_revenue the page shows is the owner's earning (label / artist view) */
    public static bool $ownerMoney = false;

    public function __construct(
        private readonly AdminAssignmentService $assignments
    ) {
    }

    public function scopedQuery(
        User $user,
        PermissionService $permissions,
        bool $preview = false
    ): Builder {
        $role = $permissions->role(
            $user
        );

        /*
         * MIXXTUNE_FINANCIAL_VISIBILITY_GATE
         * ==================================
         *
         * Normal reports / analytics must only consume
         * financially published imports.
         *
         * review_pending      => hidden
         * approved_scheduled  => hidden
         * published           => visible
         *
         * Super Admin Import Review intentionally uses
         * separate admin queries and is not routed through
         * this user-facing financial scope.
         *
         * Inner EXISTS also excludes orphan report_import_id
         * rows from financial visibility.
         */
        $query =
            ReportRow::query()
                ->whereExists(
                    function ($publishedImport) use ($preview, $role) {
                        $publishedImport
                            ->selectRaw('1')
                            ->from('report_imports as financial_import')
                            ->whereColumn(
                                'financial_import.id',
                                'report_rows.report_import_id'
                            )
                            /*
                             * MIXXTUNE_ANALYTICS_V2 (W48): staff "preview"
                             * also reads reports still under review /
                             * approved, so a report can be checked before
                             * it is published. Owners never get preview.
                             */
                            ->whereIn(
                                'financial_import.financial_status',
                                $preview && in_array($role, ['admin', 'super_admin'], true)
                                    ? ['published', 'review_pending', 'approved_scheduled']
                                    : ['published']
                            );
                    }
                );

        if ($role === 'super_admin') {
            return $query;
        }

        if ($role === 'artist') {
            $artistIds = DB::table('artists')
                ->where(
                    'user_id',
                    $user->id
                )
                ->whereNull('deleted_at')
                ->pluck('id')
                ->map(
                    fn ($id) => (int) $id
                )
                ->unique()
                ->values();

            return $artistIds->isNotEmpty()
                ? $query->whereIn(
                    'artist_id',
                    $artistIds
                )
                : $query->whereRaw('1 = 0');
        }

        if ($role === 'label') {
            $teamAccess = app(LabelTeamAccessService::class);

            $labelIds = $teamAccess
                ->accessibleLabelIds($user);

            $artistIds = $teamAccess
                ->accessibleArtistIds($user);

            if (
                $labelIds->isEmpty()
                && $artistIds->isEmpty()
            ) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where(function ($builder) use (
                    $labelIds,
                    $artistIds
                ) {
                    if ($labelIds->isNotEmpty()) {
                        $builder->whereIn(
                            'label_id',
                            $labelIds
                        );

                        /*
                         * Legacy financial-only rows may
                         * have label_id = NULL while still
                         * carrying authoritative mapped
                         * ownership in revenue_owner_id.
                         *
                         * Include only authorized label
                         * owners so this can never broaden
                         * account visibility.
                         */
                        $builder->orWhere(
                            function ($legacy) use (
                                $labelIds
                            ) {
                                $legacy
                                    ->where(
                                        'mapping_status',
                                        'mapped'
                                    )
                                    ->where(
                                        'revenue_owner_type',
                                        'label'
                                    )
                                    ->whereIn(
                                        'revenue_owner_id',
                                        $labelIds
                                    );
                            }
                        );
                    }

                    if ($artistIds->isNotEmpty()) {
                        if ($labelIds->isNotEmpty()) {
                            $builder->orWhereIn(
                                'artist_id',
                                $artistIds
                            );
                        } else {
                            $builder->whereIn(
                                'artist_id',
                                $artistIds
                            );
                        }
                    }
                });
            }

            return $query;
        }

        if ($role === 'admin') {
            $artistIds =
                $this->assignments->artistIds($user);

            $labelIds =
                $this->assignments->labelIds($user);

            if (
                $artistIds->isEmpty()
                && $labelIds->isEmpty()
            ) {
                return $query->whereRaw('1 = 0');
            }

            return $query->where(
                function ($builder) use (
                    $artistIds,
                    $labelIds
                ) {
                    if ($artistIds->isNotEmpty()) {
                        $builder->whereIn(
                            'artist_id',
                            $artistIds
                        );
                    }

                    if ($labelIds->isNotEmpty()) {
                        if ($artistIds->isNotEmpty()) {
                            $builder->orWhereIn(
                                'label_id',
                                $labelIds
                            );
                        } else {
                            $builder->whereIn(
                                'label_id',
                                $labelIds
                            );
                        }

                        /*
                         * Legacy mapped rows can be
                         * financial-owner-only and have
                         * no catalogue label_id.
                         */
                        $builder->orWhere(
                            function ($legacy) use (
                                $labelIds
                            ) {
                                $legacy
                                    ->where(
                                        'mapping_status',
                                        'mapped'
                                    )
                                    ->where(
                                        'revenue_owner_type',
                                        'label'
                                    )
                                    ->whereIn(
                                        'revenue_owner_id',
                                        $labelIds
                                    );
                            }
                        );
                    }
                }
            );
        }

        return $query->whereRaw('1 = 0');
    }

    public function applyFilters(
        Builder $query,
        array $filters
    ): Builder {
        if (!empty($filters['month'])) {
            $query->where(
                'reporting_month',
                $filters['month']
            );
        } else {
            if (!empty($filters['from_month'])) {
                $query->where(
                    'reporting_month',
                    '>=',
                    $filters['from_month']
                );
            }

            if (!empty($filters['to_month'])) {
                $query->where(
                    'reporting_month',
                    '<=',
                    $filters['to_month']
                );
            }
        }

        if (!empty($filters['platform'])) {
            $query->where(
                'platform',
                $filters['platform']
            );
        }

        if (!empty($filters['sale_type'])) {
            $query->where(
                'sale_type',
                $filters['sale_type']
            );
        }

        if (!empty($filters['currency'])) {
            $query->where(
                'currency',
                $filters['currency']
            );
        }

        if (!empty($filters['country'])) {
            $query->where(
                'country_code',
                $filters['country']
            );
        }

        if (!empty($filters['cms'])) {
            $query->where(
                'cms',
                $filters['cms']
            );
        }

        if (!empty($filters['isrc'])) {
            $query->where(
                'isrc',
                'like',
                '%' . $filters['isrc'] . '%'
            );
        }

        if (!empty($filters['upc'])) {
            $query->where(
                'upc',
                'like',
                '%' . $filters['upc'] . '%'
            );
        }

        /*
         * MIXX_TUNE_HIERARCHY_REPORT_FILTERS
         *
         * master_label_id:
         *     complete hierarchy owned by that root.
         *
         * level_id:
         *     selected level + complete descendant subtree.
         *
         * artist_id:
         *     exact artist only.
         *
         * These filters operate on canonical report-row
         * ownership fields and never duplicate revenue.
         */
        if (!empty($filters['master_label_id'])) {
            $masterLabelId =
                (int) $filters['master_label_id'];

            $masterTreeIds = app(
                \App\Services\V2\LabelHierarchyService::class
            )->descendantIds(
                $masterLabelId,
                true
            );

            $query->where(
                function ($builder) use (
                    $masterTreeIds
                ) {
                    $builder->whereIn(
                        'label_id',
                        $masterTreeIds
                    );

                    /*
                     * Legacy financial-only mapped rows
                     * may not have catalogue label_id,
                     * but still have authoritative label
                     * ownership.
                     */
                    $builder->orWhere(
                        function ($legacy) use (
                            $masterTreeIds
                        ) {
                            $legacy
                                ->where(
                                    'mapping_status',
                                    'mapped'
                                )
                                ->where(
                                    'revenue_owner_type',
                                    'label'
                                )
                                ->whereIn(
                                    'revenue_owner_id',
                                    $masterTreeIds
                                );
                        }
                    );
                }
            );
        }

        if (!empty($filters['level_id'])) {
            $levelId =
                (int) $filters['level_id'];

            $levelTreeIds = app(
                \App\Services\V2\LabelHierarchyService::class
            )->descendantIds(
                $levelId,
                true
            );

            $query->where(
                function ($builder) use (
                    $levelTreeIds
                ) {
                    $builder->whereIn(
                        'label_id',
                        $levelTreeIds
                    );

                    /*
                     * Legacy financial-only mapped rows
                     * follow authoritative mapped owner
                     * when catalogue placement is absent.
                     */
                    $builder->orWhere(
                        function ($legacy) use (
                            $levelTreeIds
                        ) {
                            $legacy
                                ->where(
                                    'mapping_status',
                                    'mapped'
                                )
                                ->where(
                                    'revenue_owner_type',
                                    'label'
                                )
                                ->whereIn(
                                    'revenue_owner_id',
                                    $levelTreeIds
                                );
                        }
                    );
                }
            );
        }

        if (!empty($filters['artist_id'])) {
            $query->where(
                'artist_id',
                (int) $filters['artist_id']
            );
        }

        if (!empty($filters['search'])) {
            $search =
                $filters['search'];

            $query->where(
                function ($builder) use ($search) {
                    $builder
                        ->where(
                            'track_title',
                            'like',
                            "%{$search}%"
                        )
                        ->orWhere(
                            'track_artist',
                            'like',
                            "%{$search}%"
                        )
                        ->orWhere(
                            'album_title',
                            'like',
                            "%{$search}%"
                        )
                        ->orWhere(
                            'isrc',
                            'like',
                            "%{$search}%"
                        )
                        ->orWhere(
                            'upc',
                            'like',
                            "%{$search}%"
                        );
                }
            );
        }

        return $query;
    }

    /**
     * W273 MIXXTUNE_ANALYTICS_DRILL: narrows an (already scoped and filtered) query to one artist, one label or
     * one song - with the very same keys the Top Artists / Top Labels / Top Tracks lists group by.
     */
    public function drill(Builder $query, string $by, string $name, string $isrc = ''): Builder
    {
        $name = mb_strtolower(trim($name));

        if ($by === 'artist') {
            return $query->whereRaw('LOWER(TRIM('.self::W216_ARTIST.')) = ?', [$name]);
        }

        if ($by === 'label') {
            return $query->whereRaw("LOWER(TRIM(COALESCE((SELECT w273l.name FROM labels w273l WHERE w273l.id = report_rows.label_id), NULLIF(label_name, ''), 'Unknown Label'))) = ?", [$name]);
        }

        $isrc = mb_strtolower(trim($isrc));

        if ($isrc !== '') {
            return $query->whereRaw("LOWER(TRIM(COALESCE(isrc, ''))) = ?", [$isrc]);
        }

        /* a song without ISRC: its lines are the ones without ISRC that carry this title */
        return $query->whereRaw("TRIM(COALESCE(isrc, '')) = ''")->whereRaw("LOWER(TRIM(COALESCE(track_title, ''))) = ?", [$name]);
    }

    public function summary(
        Builder $query
    ): array {
        $result = (clone $query)
            ->selectRaw(
                'COALESCE(SUM(streams), 0) as streams'
            )
            ->selectRaw(
                'COALESCE(SUM(sale_units), 0) as sale_units'
            )
            ->selectRaw(
                'COALESCE(SUM(earnings), 0) as earnings'
            )
            ->selectRaw(
                'COALESCE(SUM(collected_revenue), 0) as collected_revenue'
            )
            ->selectRaw(
                'COUNT(*) as rows_count'
            )
            ->first();

        return [
            'streams' =>
                (float) $result->streams,

            'sale_units' =>
                (float) $result->sale_units,

            'earnings' =>
                (float) $result->earnings,

            /*
             * Imported DSP gross/reported revenue.
             * This is informational historical revenue
             * and MUST NOT be treated as payable royalty.
             */
            'collected_revenue' =>
                (float) $result->collected_revenue,

            'rows' =>
                (int) $result->rows_count,

            /* W52: "Jio Saavn" and "JioSaavn" are one store */
            'active_platforms' =>
                (int) (clone $query)
                    ->whereNotNull('platform')
                    ->where('platform', '!=', '')
                    ->toBase()
                    ->reorder()
                    ->select([])
                    ->selectRaw('COUNT(DISTINCT '.$this->storeKeySql().') as n')
                    ->value('n'),
        ];
    }

    public function monthlyTrend(
        Builder $query,
        int $limit = 12,
        bool $byReportingMonth = false
    ): array {
        /*
         * MIXXTUNE_ANALYTICS_V5 (W52): the Analytics page picks REPORTING
         * months, so its trend / growth must be grouped by reporting month
         * too (it used sale month: one July report holding a little July
         * sale data was compared with "June sales" -> "-93%").
         */
        $col = $byReportingMonth ? 'reporting_month' : 'sale_month';

        return (clone $query)
            ->whereNotNull($col)
            ->where($col, '!=', '')
            ->selectRaw($col.' as sale_month')
            ->selectRaw(
                'COALESCE(SUM(streams), 0) as streams'
            )
            ->selectRaw(
                'COALESCE(SUM(sale_units), 0) as sale_units'
            )
            ->selectRaw(
                'COALESCE(SUM(earnings), 0) as earnings'
            )
            ->selectRaw(
                'COALESCE(SUM(collected_revenue), 0) as collected_revenue'
            )
            ->groupBy($col)
            ->orderByDesc($col)
            ->limit($limit)
            ->get()
            ->reverse()
            ->values()
            ->map(fn ($row) => [
                'month' =>
                    $row->sale_month,

                'streams' =>
                    (float) $row->streams,

                'sale_units' =>
                    (float) $row->sale_units,

                'earnings' =>
                    (float) $row->earnings,

                'collected_revenue' => (float) (self::$ownerMoney ? $row->earnings : $row->collected_revenue),
            ])
            ->all();
    }


    public function growthSummary(
        array $monthlyTrend,
        ?string $selectedMonth = null
    ): array {
        if (empty($monthlyTrend)) {
            return [
                'current_month' => null,
                'previous_month' => null,
                'current_earnings' => 0.0,
                'previous_earnings' => 0.0,
                'earnings_change' => 0.0,
                'earnings_percent' => null,
                'current_streams' => 0.0,
                'previous_streams' => 0.0,
                'streams_change' => 0.0,
                'streams_percent' => null,
                'direction' => 'neutral',
                'has_previous' => false,
            ];
        }

        $rows = collect($monthlyTrend)
            ->sortBy('month')
            ->values();

        $currentIndex = null;

        if ($selectedMonth) {
            $currentIndex = $rows->search(
                fn ($row) =>
                    ($row['month'] ?? null)
                    === $selectedMonth
            );
        }

        if (
            $currentIndex === null
            || $currentIndex === false
        ) {
            $currentIndex =
                $rows->count() - 1;
        }

        $current =
            $rows->get($currentIndex);

        $previous =
            $currentIndex > 0
                ? $rows->get(
                    $currentIndex - 1
                )
                : null;

        $currentEarnings =
            (float) (
                $current['earnings']
                ?? 0
            );

        $currentStreams =
            (float) (
                $current['streams']
                ?? 0
            );

        if (!$previous) {
            return [
                'current_month' =>
                    $current['month']
                    ?? null,

                'previous_month' => null,

                'current_earnings' =>
                    $currentEarnings,

                'previous_earnings' => 0.0,

                'earnings_change' => 0.0,

                'earnings_percent' => null,

                'current_streams' =>
                    $currentStreams,

                'previous_streams' => 0.0,

                'streams_change' => 0.0,

                'streams_percent' => null,

                'direction' => 'neutral',

                'has_previous' => false,
            ];
        }

        $previousEarnings =
            (float) (
                $previous['earnings']
                ?? 0
            );

        $previousStreams =
            (float) (
                $previous['streams']
                ?? 0
            );

        $earningsChange =
            $currentEarnings
            - $previousEarnings;

        $streamsChange =
            $currentStreams
            - $previousStreams;

        $earningsPercent =
            $previousEarnings != 0.0
                ? round(
                    (
                        $earningsChange
                        / abs($previousEarnings)
                    ) * 100,
                    2
                )
                : (
                    $currentEarnings == 0.0
                        ? 0.0
                        : null
                );

        $streamsPercent =
            $previousStreams != 0.0
                ? round(
                    (
                        $streamsChange
                        / abs($previousStreams)
                    ) * 100,
                    2
                )
                : (
                    $currentStreams == 0.0
                        ? 0.0
                        : null
                );

        return [
            'current_month' =>
                $current['month']
                ?? null,

            'previous_month' =>
                $previous['month']
                ?? null,

            'current_earnings' =>
                $currentEarnings,

            'previous_earnings' =>
                $previousEarnings,

            'earnings_change' =>
                round(
                    $earningsChange,
                    8
                ),

            'earnings_percent' =>
                $earningsPercent,

            'current_streams' =>
                $currentStreams,

            'previous_streams' =>
                $previousStreams,

            'streams_change' =>
                round(
                    $streamsChange,
                    4
                ),

            'streams_percent' =>
                $streamsPercent,

            'direction' =>
                $earningsChange > 0
                    ? 'up'
                    : (
                        $earningsChange < 0
                            ? 'down'
                            : 'neutral'
                    ),

            'has_previous' => true,
        ];
    }


    public function topPlatforms(
        Builder $query,
        int $limit = 8
    ): array {
        return (clone $query)
            ->whereNotNull('platform')
            ->where('platform', '!=', '')
            ->selectRaw('MIN(platform) as platform')
            ->selectRaw($this->storeKeySql().' as store_key')
            ->selectRaw(
                'COALESCE(SUM(streams), 0) as streams'
            )
            ->selectRaw(
                'COALESCE(SUM(sale_units), 0) as sale_units'
            )
            ->selectRaw(
                'COALESCE(SUM(earnings), 0) as earnings'
            )
            ->selectRaw(
                'COALESCE(SUM(collected_revenue), 0) as collected_revenue'
            )
            ->groupByRaw($this->storeKeySql())
            ->orderByDesc(self::$ownerMoney ? 'earnings' : 'collected_revenue')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'name' =>
                    self::STORE_NAMES[$row->store_key] ?? $row->platform,

                'streams' =>
                    (float) $row->streams,

                'sale_units' =>
                    (float) $row->sale_units,

                'earnings' =>
                    (float) $row->earnings,

                'collected_revenue' => (float) (self::$ownerMoney ? $row->earnings : $row->collected_revenue),
            ])
            ->all();
    }

    /**
     * W274 MIXXTUNE_ALL_STORES: every store of the query, under the exact name the report gives it - no
     * company grouping and no limit. Lines without a store name are one line "Unknown", so the list adds up
     * to the total.
     */
    public function allPlatforms(Builder $query): array
    {
        return (clone $query)
            ->selectRaw("COALESCE(MIN(NULLIF(TRIM(platform), '')), 'Unknown') as platform")
            ->selectRaw('COALESCE(SUM(streams), 0) as streams')
            ->selectRaw('COALESCE(SUM(sale_units), 0) as sale_units')
            ->selectRaw('COALESCE(SUM(earnings), 0) as earnings')
            ->selectRaw('COALESCE(SUM(collected_revenue), 0) as collected_revenue')
            ->groupByRaw($this->groupKey(['platform']))
            ->orderByDesc(self::$ownerMoney ? 'earnings' : 'collected_revenue')
            ->get()
            ->map(fn ($row) => [
                'name' => $row->platform,
                'streams' => (float) $row->streams,
                'sale_units' => (float) $row->sale_units,
                'earnings' => (float) $row->earnings,
                'collected_revenue' => (float) (self::$ownerMoney ? $row->earnings : $row->collected_revenue),
            ])
            ->all();
    }

    public function topCountries(
        Builder $query,
        int $limit = 8
    ): array {
        return (clone $query)
            ->selectRaw('MIN(country_code) as country_code')
            ->selectRaw(
                'COALESCE(SUM(streams), 0) as streams'
            )
            ->selectRaw(
                'COALESCE(SUM(sale_units), 0) as sale_units'
            )
            ->selectRaw(
                'COALESCE(SUM(earnings), 0) as earnings'
            )
            ->selectRaw(
                'COALESCE(SUM(collected_revenue), 0) as collected_revenue'
            )
            ->groupByRaw($this->groupKey(['country_code']))
            ->orderByDesc(self::$ownerMoney ? 'earnings' : 'collected_revenue')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'name' => \App\Support\CountryName::of($row->country_code) ?: 'Unknown', /* W265 MIXXTUNE_COUNTRY_FULL_NAME */

                'streams' =>
                    (float) $row->streams,

                'sale_units' =>
                    (float) $row->sale_units,

                'earnings' =>
                    (float) $row->earnings,

                'collected_revenue' => (float) (self::$ownerMoney ? $row->earnings : $row->collected_revenue),
            ])
            ->all();
    }

    public function topTracks(
        Builder $query,
        ?int $limit = 10
    ): array {
        $tracks = (clone $query)
            ->where(
                function ($builder) {
                    $builder
                        ->whereNotNull('track_title')
                        ->orWhereNotNull('album_title')
                        /* W264 one song one line: a line that has only its ISRC belongs to its song too */
                        ->orWhere(function ($coded) {
                            $coded->whereNotNull('isrc')->where('isrc', '!=', '');
                        });
                }
            )
            ->selectRaw("MIN(track_id) as track_id, MAX(NULLIF(TRIM(track_title), '')) as track_title, MAX(NULLIF(TRIM(track_artist), '')) as track_artist, MAX(NULLIF(TRIM(album_title), '')) as album_title, MAX(NULLIF(TRIM(album_artist), '')) as album_artist, MAX(NULLIF(UPPER(TRIM(isrc)), '')) as isrc")
            ->selectRaw(
                'COALESCE(SUM(streams), 0) as streams'
            )
            ->selectRaw(
                'COALESCE(SUM(sale_units), 0) as sale_units'
            )
            ->selectRaw(
                'COALESCE(SUM(earnings), 0) as earnings'
            )
            ->selectRaw(
                'COALESCE(SUM(collected_revenue), 0) as collected_revenue'
            )
            /* W264 song key: every line of one ISRC is one song, whatever spelling or gaps the line has;
               only lines without an ISRC are still grouped by their names */
            ->groupByRaw("CASE WHEN TRIM(COALESCE(isrc, '')) <> '' THEN ".$this->groupKey(['isrc']).' ELSE '.$this->groupKey(['track_id', 'track_title', 'track_artist', 'album_title', 'album_artist', 'isrc']).' END')
            ->orderByDesc(self::$ownerMoney ? 'earnings' : 'collected_revenue');

        if ($limit !== null) {
            $tracks->limit($limit);
        }

        $w264Rows = $tracks->get();

        /* W264 catalogue name: one ISRC = one name. The song as it stands in the owner's catalogue wins;
           the report's own spelling is used only when the song is not in the catalogue. */
        $w264Names = [];

        foreach (array_chunk($w264Rows->pluck('isrc')->filter()->unique()->values()->all(), 500) as $w264Part) {
            foreach (\Illuminate\Support\Facades\DB::table('tracks')->whereIn('isrc', $w264Part)->get(['isrc', 'title', 'primary_artist_name']) as $w264Track) {
                $w264Names[strtoupper(trim((string) $w264Track->isrc))] = $w264Track;
            }
        }

        $w264Name = fn ($row, string $field): string => trim((string) (($w264Names[strtoupper(trim((string) $row->isrc))] ?? null)?->{$field} ?? ''));

        return $w264Rows
            ->map(fn ($row) => [
                'track_id' =>
                    $row->track_id,

                'title' =>
                    $w264Name($row, 'title')
                    ?: $row->track_title
                    ?: $row->album_title
                    ?: 'Unknown Track',

                'artist' =>
                    $w264Name($row, 'primary_artist_name')
                    ?: $row->track_artist
                    ?: $row->album_artist
                    ?: 'Unknown Artist',

                'isrc' =>
                    $row->isrc,

                'streams' =>
                    (float) $row->streams,

                'sale_units' =>
                    (float) $row->sale_units,

                'earnings' =>
                    (float) $row->earnings,

                'collected_revenue' => (float) (self::$ownerMoney ? $row->earnings : $row->collected_revenue),
            ])
            ->all();
    }

    public function topArtists(
        Builder $query,
        int $limit = 10
    ): array {
        return (clone $query)
            ->where(function ($builder) {
                /* W216: a row with no artist text but mapped to a track / release is named from the catalogue */
                $builder
                    ->whereNotNull('track_artist')
                    ->orWhereNotNull('album_artist')
                    ->orWhereNotNull('track_id')
                    ->orWhereNotNull('release_id');
            })
            ->selectRaw(
                "MIN(" . self::W216_ARTIST . ") as name"
            )
            ->selectRaw(
                'COALESCE(SUM(streams), 0) as streams'
            )
            ->selectRaw(
                'COALESCE(SUM(sale_units), 0) as sale_units'
            )
            ->selectRaw(
                'COALESCE(SUM(earnings), 0) as earnings'
            )
            ->selectRaw(
                'COALESCE(SUM(collected_revenue), 0) as collected_revenue'
            )
            ->groupByRaw($this->groupKey([self::W216_ARTIST], true)) /* W216 */
            ->orderByDesc(self::$ownerMoney ? 'earnings' : 'collected_revenue')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'streams' => (float) $row->streams,
                'sale_units' => (float) $row->sale_units,
                'earnings' => (float) $row->earnings,
                'collected_revenue' => (float) (self::$ownerMoney ? $row->earnings : $row->collected_revenue),
            ])
            ->all();
    }

    public function topAlbums(
        Builder $query,
        int $limit = 10
    ): array {
        return (clone $query)
            ->whereNotNull('album_title')
            ->where('album_title', '!=', '')
            ->selectRaw("MAX(NULLIF(TRIM(album_title), '')) as album_title, MAX(NULLIF(TRIM(album_artist), '')) as album_artist, MAX(NULLIF(TRIM(upc), '')) as upc") /* W264 album key */
            ->selectRaw(
                'COALESCE(SUM(streams), 0) as streams'
            )
            ->selectRaw(
                'COALESCE(SUM(sale_units), 0) as sale_units'
            )
            ->selectRaw(
                'COALESCE(SUM(earnings), 0) as earnings'
            )
            ->selectRaw(
                'COALESCE(SUM(collected_revenue), 0) as collected_revenue'
            )
            /* W264 one album one line: grouped by UPC when the line has one */
            ->groupByRaw("CASE WHEN TRIM(COALESCE(upc, '')) <> '' THEN ".$this->groupKey(['upc']).' ELSE '.$this->groupKey(['album_title', 'album_artist', 'upc']).' END')
            ->orderByDesc(self::$ownerMoney ? 'earnings' : 'collected_revenue')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'name' =>
                    $row->album_title
                    ?: 'Unknown Album',

                'artist' =>
                    $row->album_artist
                    ?: 'Unknown Artist',

                'upc' => $row->upc,

                'streams' =>
                    (float) $row->streams,

                'sale_units' =>
                    (float) $row->sale_units,

                'earnings' =>
                    (float) $row->earnings,

                'collected_revenue' => (float) (self::$ownerMoney ? $row->earnings : $row->collected_revenue),
            ])
            ->all();
    }

    public function topLabels(
        Builder $query,
        int $limit = 10
    ): array {
        return (clone $query)
            ->where(function ($builder) {
                /* W216: mapped rows group by label_id (name variants collapse); unmapped rows keep their text */
                $builder
                    ->whereNotNull('label_id')
                    ->orWhere(fn ($q) => $q->whereNotNull('label_name')->where('label_name', '!=', ''));
            })
            ->selectRaw("COALESCE(MIN((SELECT w216l.name FROM labels w216l WHERE w216l.id = report_rows.label_id)), MIN(NULLIF(label_name, '')), 'Unknown Label') as label_name")
            ->selectRaw(
                'COALESCE(SUM(streams), 0) as streams'
            )
            ->selectRaw(
                'COALESCE(SUM(sale_units), 0) as sale_units'
            )
            ->selectRaw(
                'COALESCE(SUM(earnings), 0) as earnings'
            )
            ->selectRaw(
                'COALESCE(SUM(collected_revenue), 0) as collected_revenue'
            )
            ->groupByRaw($this->groupKey(["COALESCE(CAST(label_id AS CHAR), label_name)"], true)) /* W216 */
            ->orderByDesc(self::$ownerMoney ? 'earnings' : 'collected_revenue')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->label_name,
                'streams' => (float) $row->streams,
                'sale_units' => (float) $row->sale_units,
                'earnings' => (float) $row->earnings,
                'collected_revenue' => (float) (self::$ownerMoney ? $row->earnings : $row->collected_revenue),
            ])
            ->all();
    }

    public function cmsSummary(
        Builder $query,
        int $limit = 20
    ): Collection {
        return $query
            ->select('cms')
            ->selectRaw(
                'SUM(streams) as streams'
            )
            ->selectRaw(
                'SUM(sale_units) as sale_units'
            )
            ->selectRaw(
                'SUM(earnings) as earnings'
            )
            ->whereNotNull('cms')
            ->where('cms', '!=', '')
            ->groupBy('cms')
            ->orderByDesc('earnings')
            ->limit($limit)
            ->get()
            ->map(
                fn ($row) => [
                    'name' =>
                        (string) $row->cms,

                    'streams' =>
                        (int) $row->streams,

                    'sale_units' =>
                        (int) $row->sale_units,

                    'earnings' =>
                        (float) $row->earnings,
                ]
            );
    }

    public function saleTypeSummary(
        Builder $query,
        int $limit = 10
    ): array {
        return (clone $query)
            ->whereNotNull('sale_type')
            ->where('sale_type', '!=', '')
            ->select('sale_type')
            ->selectRaw(
                'COALESCE(SUM(streams), 0) as streams'
            )
            ->selectRaw(
                'COALESCE(SUM(sale_units), 0) as sale_units'
            )
            ->selectRaw(
                'COALESCE(SUM(earnings), 0) as earnings'
            )
            ->groupBy('sale_type')
            ->orderByDesc('earnings')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->sale_type,
                'streams' => (float) $row->streams,
                'sale_units' => (float) $row->sale_units,
                'earnings' => (float) $row->earnings,
            ])
            ->all();
    }


    public function currencySummary(
        Builder $query
    ): array {
        return (clone $query)
            ->whereNotNull('currency')
            ->where('currency', '!=', '')
            ->select('currency')
            ->selectRaw(
                'COALESCE(SUM(earnings), 0) as earnings'
            )
            ->groupBy('currency')
            ->orderByDesc('earnings')
            ->get()
            ->map(fn ($row) => [
                'currency' =>
                    $row->currency,

                'earnings' =>
                    (float) $row->earnings,
            ])
            ->all();
    }



    /*
     * MIXXTUNE_ANALYTICS_V5 (W52): one store = one slice. Spaces, dashes
     * and case are ignored ("Jio Saavn" = "JioSaavn") and a few known DSP
     * misspellings are mapped ("Jio Saavan" -> JioSaavn). Only the store
     * NAME shown in analytics changes - report rows are not edited.
     */
    private const STORE_ALIASES = [
        'jiosaavan' => 'jiosaavn',
        'saavn' => 'jiosaavn',
        'gaana.com' => 'gaana',
        'wynkmusic' => 'wynk',
        'amazonmusicunlimited' => 'amazonmusic',
    ];

    private const STORE_FAMILIES = [
        'amazon' => 'amazon',
        'youtube' => 'youtube',
        'apple' => 'apple',
        'itunes' => 'apple',
        'spotify' => 'spotify',
        'jiosaavn' => 'jiosaavn',
        'jiosaavan' => 'jiosaavn',
        'saavn' => 'jiosaavn',
        'gaana' => 'gaana',
        'wynk' => 'wynk',
        'tiktok' => 'tiktok',
        'facebook' => 'facebook',
        'instagram' => 'instagram',
        'snap' => 'snapchat',
        'resso' => 'resso',
        'hungama' => 'hungama',
        'deezer' => 'deezer',
        'tidal' => 'tidal',
    ];

    public const STORE_NAMES = [
        'amazon' => 'Amazon',
        'apple' => 'Apple',
        'tiktok' => 'TikTok',
        'snapchat' => 'Snapchat',
        'resso' => 'Resso',
        'hungama' => 'Hungama',
        'deezer' => 'Deezer',
        'tidal' => 'Tidal',
        'jiosaavn' => 'JioSaavn',
        'spotify' => 'Spotify',
        'youtube' => 'YouTube',
        'applemusic' => 'Apple Music',
        'itunes' => 'iTunes',
        'amazonmusic' => 'Amazon Music',
        'gaana' => 'Gaana',
        'wynk' => 'Wynk Music',
        'instagram' => 'Instagram',
        'facebook' => 'Facebook',
    ];

    private function storeKeySql(): string
    {
        $base = "LOWER(REPLACE(REPLACE(REPLACE(TRIM(COALESCE(platform, '')), ' ', ''), '-', ''), '_', ''))";

        /* W272 MIXXTUNE_ONE_COMPANY_ONE_STORE: every store name that STARTS with a company's name is that company
           ("Amazon Prime Music", "Amazon Music", "Amazon ADS" -> Amazon). Checked first, then the known misspellings. */
        $case = 'CASE';
        foreach (self::STORE_FAMILIES as $prefix => $to) {
            $case .= ' WHEN '.$base." LIKE '".$prefix."%' THEN '".$to."'";
        }
        foreach (self::STORE_ALIASES as $from => $to) {
            $case .= ' WHEN '.$base." = '".$from."' THEN '".$to."'";
        }

        return $case.' ELSE '.$base.' END';
    }

    /*
     * MIXXTUNE_ANALYTICS_V4 (W51)
     * MySQL can fail with "1062 Duplicate entry ... for key <group_key>"
     * when it groups text that differs only in trailing spaces / letter
     * case (e.g. "VR Bros HD" and "VR Bros HD "): the 91k-row July report
     * made /analytics a 500 page. Every name grouping now uses one
     * normalized key (trimmed, lower case, MD5 on MySQL so no collation
     * can see two keys as equal) and shows one original spelling.
     */
    private function groupKey(array $columns, bool $raw = false): string
    {
        $mysql = in_array(\Illuminate\Support\Facades\DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
        $parts = array_map(
            fn ($c) => 'LOWER(TRIM(COALESCE('.($raw ? $c : $c).", '')))",
            array_map(fn ($c) => $raw ? $c : $c, $columns)
        );
        $joined = count($parts) === 1
            ? $parts[0]
            : ($mysql ? "CONCAT_WS('|', ".implode(', ', $parts).')' : implode(" || '|' || ", $parts));

        return $mysql ? 'MD5('.$joined.')' : $joined;
    }

}
