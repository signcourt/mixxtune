<?php

namespace App\Http\Controllers\V2;

use App\Http\Controllers\Controller;
use App\Services\V2\PermissionService;
use App\Services\V2\ReportAnalyticsService;
use App\Services\V2\MasterRevenueVisibilityService;
use App\Services\V2\FinancialAnalyticsService;
use App\Models\Core\Label;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsController extends Controller
{
    private function filters(Request $request): array
    {
        return [
            'month' => trim(
                (string) $request->input('month', '')
            ),

            'from_month' => trim(
                (string) $request->input('from_month', '')
            ),

            'to_month' => trim(
                (string) $request->input('to_month', '')
            ),

            'platform' => trim(
                (string) $request->input('platform', '')
            ),

            'sale_type' => trim(
                (string) $request->input('sale_type', '')
            ),

            'currency' => trim(
                (string) $request->input('currency', '')
            ),

            'country' => trim(
                (string) $request->input('country', '')
            ),

            'cms' => trim(
                (string) $request->input('cms', '')
            ),

            'isrc' => trim(
                (string) $request->input('isrc', '')
            ),

            'upc' => trim(
                (string) $request->input('upc', '')
            ),

            'master_label_id' =>
                $request->filled(
                    'master_label_id'
                )
                    ? (int) $request->input(
                        'master_label_id'
                    )
                    : null,

            'level_id' =>
                $request->filled(
                    'level_id'
                )
                    ? (int) $request->input(
                        'level_id'
                    )
                    : null,

            'artist_id' =>
                $request->filled(
                    'artist_id'
                )
                    ? (int) $request->input(
                        'artist_id'
                    )
                    : null,
        ];
    }

    private function selectedStatementMonths(
        array $filters
    ): array {
        if (!empty($filters['month'])) {
            return [
                $filters['month'],
            ];
        }

        /*
         * Revenue visibility must follow months that
         * actually exist in imported report data.
         *
         * Do not pull standalone/future royalty
         * statements into Analytics when there is no
         * matching report month, otherwise values from
         * different periods can be combined.
         */
        $query = DB::table(
            'report_rows'
        )
            ->whereNotNull(
                'reporting_month'
            )
            ->where(
                'reporting_month',
                '!=',
                ''
            );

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

        return $query
            ->distinct()
            ->orderBy(
                'reporting_month'
            )
            ->pluck(
                'reporting_month'
            )
            ->values()
            ->all();
    }

    private function emptyRevenueVisibility(): array
    {
        return [
            'available' => false,
            'is_master' => false,
            'managed_revenue' => 0.0,
            'allocated_revenue' => 0.0,
            'retained_revenue' => 0.0,
            'payable_revenue' => 0.0,
            'gross_statement_revenue' => 0.0,
            'share_percent' => null,
            'share_visible' => false,
            'children' => [],
        ];
    }

    private function mergeRevenueSummaries(
        array $summaries
    ): array {
        if (empty($summaries)) {
            return $this
                ->emptyRevenueVisibility();
        }

        $result =
            $this->emptyRevenueVisibility();

        $result['available'] = true;

        $children = [];

        foreach ($summaries as $summary) {
            $result['is_master'] =
                (bool)
                    ($summary['is_master']
                        ?? false);

            foreach (
                [
                    'managed_revenue',
                    'allocated_revenue',
                    'retained_revenue',
                    'payable_revenue',
                    'gross_statement_revenue',
                ] as $key
            ) {
                $result[$key] +=
                    (float)
                        ($summary[$key]
                            ?? 0);
            }

            if (
                $result['share_percent']
                    === null
                && array_key_exists(
                    'share_percent',
                    $summary
                )
            ) {
                $result['share_percent'] =
                    $summary[
                        'share_percent'
                    ];
            }

            $result['share_visible'] =
                $result['share_visible']
                || (bool)
                    ($summary[
                        'share_visible'
                    ] ?? false);

            foreach (
                $summary['children'] ?? []
                as $child
            ) {
                $key =
                    ($child['type'] ?? '')
                    .':'
                    .($child['id'] ?? '');

                if (!isset($children[$key])) {
                    $children[$key] = [
                        'id' =>
                            $child['id']
                                ?? null,

                        'type' =>
                            $child['type']
                                ?? null,

                        'name' =>
                            $child['name']
                                ?? 'Unknown',

                        'allocated_revenue' =>
                            0.0,

                        'managed_revenue' =>
                            0.0,

                        'master_retained' =>
                            0.0,

                        'share_percent' =>
                            $child[
                                'share_percent'
                            ] ?? null,

                        'share_visible' =>
                            (bool)
                                ($child[
                                    'share_visible'
                                ] ?? false),
                    ];
                }

                foreach (
                    [
                        'allocated_revenue',
                        'managed_revenue',
                        'master_retained',
                    ] as $amountKey
                ) {
                    $children[$key][
                        $amountKey
                    ] +=
                        (float)
                            ($child[
                                $amountKey
                            ] ?? 0);
                }
            }
        }

        foreach (
            [
                'managed_revenue',
                'allocated_revenue',
                'retained_revenue',
                'payable_revenue',
                'gross_statement_revenue',
            ] as $key
        ) {
            $result[$key] =
                round(
                    $result[$key],
                    8
                );
        }

        foreach ($children as &$child) {
            foreach (
                [
                    'allocated_revenue',
                    'managed_revenue',
                    'master_retained',
                ] as $key
            ) {
                $child[$key] =
                    round(
                        $child[$key],
                        8
                    );
            }
        }

        unset($child);

        $result['children'] =
            array_values(
                $children
            );

        return $result;
    }

    private function revenueVisibility(
        Request $request,
        PermissionService $permissions,
        MasterRevenueVisibilityService $visibility,
        array $filters
    ): array {
        $user = $request->user();

        $role =
            $permissions->role(
                $user
            );

        /*
         * Super Admin and Admin dashboards contain
         * multiple independent accounts.
         *
         * Do not collapse those accounts into a
         * fake master-label revenue relationship.
         */
        if (
            in_array(
                $role,
                [
                    'super_admin',
                    'admin',
                ],
                true
            )
        ) {
            return $this
                ->emptyRevenueVisibility();
        }

        $months =
            $this->selectedStatementMonths(
                $filters
            );

        /*
         * No statement month means there is no
         * canonical payable revenue to expose yet.
         */
        if (empty($months)) {
            return $this
                ->emptyRevenueVisibility();
        }

        $summaries = [];

        if ($role === 'label') {
            $label = Label::query()
                ->where(
                    'user_id',
                    $user->id
                )
                ->whereNull(
                    'deleted_at'
                )
                ->first();

            if (!$label) {
                return $this
                    ->emptyRevenueVisibility();
            }

            foreach ($months as $month) {
                $summaries[] =
                    $visibility->summary(
                        $label,
                        $month
                    );
            }

            return $this
                ->mergeRevenueSummaries(
                    $summaries
                );
        }

        if ($role === 'artist') {
            $artistId =
                DB::table('artists')
                    ->where(
                        'user_id',
                        $user->id
                    )
                    ->whereNull(
                        'deleted_at'
                    )
                    ->value('id');

            if (!$artistId) {
                return $this
                    ->emptyRevenueVisibility();
            }

            foreach ($months as $month) {
                $summaries[] =
                    $visibility
                        ->artistSummary(
                            (int) $artistId,
                            $month
                        );
            }

            return $this
                ->mergeRevenueSummaries(
                    $summaries
                );
        }

        return $this
            ->emptyRevenueVisibility();
    }

    /**
     * W273 MIXXTUNE_ANALYTICS_DRILL
     * The page behind a click in Analytics: an artist's or a label's songs, or a song's stores.
     * Same scope (the viewer's own circle), same filters and the same money as the Analytics page.
     */
    public function detail(
        Request $request,
        PermissionService $permissions,
        ReportAnalyticsService $analytics
    ): Response {
        $user = $request->user();

        $permissions->authorize($user, 'reports.view');

        $role = $permissions->role($user);
        $owner = in_array($role, ['label', 'artist'], true);
        \App\Services\V2\ReportAnalyticsService::$ownerMoney = $owner;

        $by = (string) $request->input('by', '');
        abort_unless(in_array($by, ['artist', 'label', 'track'], true), 404);

        $name = mb_substr(trim((string) $request->input('d_name', '')), 0, 255);
        $artist = mb_substr(trim((string) $request->input('d_artist', '')), 0, 255);
        $isrc = mb_substr(trim((string) $request->input('d_isrc', '')), 0, 40);
        abort_if($name === '' && $isrc === '', 404);

        $filters = $this->filters($request);
        $preview = in_array($role, ['admin', 'super_admin'], true) && $request->boolean('preview');

        $base = $analytics->scopedQuery($user, $permissions, $preview);

        /* like the Analytics page: without a chosen period, the newest reporting month */
        if (empty($filters['month']) && empty($filters['from_month']) && empty($filters['to_month'])) {
            $latest = (clone $base)->whereNotNull('reporting_month')->where('reporting_month', '!=', '')->max('reporting_month');

            if ($latest) {
                $filters['month'] = (string) $latest;
            }
        }

        $slice = $analytics->drill($analytics->applyFilters(clone $base, $filters), $by, $name, $isrc);

        /* through the same service as the lists, so a sub-label's figures are scaled exactly like on the Analytics page */
        $totals = $analytics->summary(clone $slice);
        $currency = (clone $slice)->whereNotNull('currency')->where('currency', '!=', '')->max('currency');

        return Inertia::render('V2/Analytics/Detail', [
            'role' => $role,
            'by' => $by,
            'name' => $name !== '' ? $name : $isrc,
            'artist' => $artist,
            'isrc' => $isrc,
            'filters' => $filters,
            'preview' => $preview,
            'moneyLabel' => $owner ? 'Your earnings' : 'Gross Revenue',
            'currency' => (string) ($currency ?: 'INR'),
            'total' => (float) ($owner ? ($totals['earnings'] ?? 0) : ($totals['collected_revenue'] ?? 0)),
            'streams' => (float) ($totals['streams'] ?? 0),
            'tracks' => $by === 'track' ? [] : $analytics->topTracks(clone $slice, 1000),
            'stores' => $analytics->allPlatforms(clone $slice), /* W274: every store by its own name */
            'countries' => $by === 'track' ? $analytics->topCountries(clone $slice, 300) : [],
        ]);
    }

    public function index(
        Request $request,
        PermissionService $permissions,
        ReportAnalyticsService $analytics,
        MasterRevenueVisibilityService $revenueVisibility,
        FinancialAnalyticsService $financialAnalytics
    ): Response {
        $user = $request->user();

        $permissions->authorize(
            $user,
            'reports.view'
        );

        $role = $permissions->role($user);
        /* W213: labels / artists see their own earning everywhere on this page */
        \App\Services\V2\ReportAnalyticsService::$ownerMoney = in_array($role, ['label', 'artist'], true);

        $filters = $this->filters($request);

        /* MIXXTUNE_ANALYTICS_V2 (W48): staff preview of reports not yet published */
        $preview = in_array($role, ['admin', 'super_admin'], true) && $request->boolean('preview');

        /*
         * MIXXTUNE_ANALYTICS_V3 (W50): when NOTHING is published yet, staff
         * see the preview by themselves (with the "Preview" banner) instead
         * of a page full of zeros. "Show published only" (preview=0) still
         * works. Owners never get preview.
         */
        $autoPreview = false;
        if (
            in_array($role, ['admin', 'super_admin'], true)
            && ! $request->has('preview')
            && \Illuminate\Support\Facades\Schema::hasColumn('report_imports', 'financial_status')
            && ! DB::table('report_imports')->where('financial_status', 'published')->exists()
            && DB::table('report_imports')->whereIn('financial_status', ['review_pending', 'approved_scheduled'])->whereIn('status', ['completed', 'completed_with_errors'])->exists()
        ) {
            $preview = true;
            $autoPreview = true;
        }

        $base = $analytics->scopedQuery(
            $user,
            $permissions,
            $preview
        );

        $months = $this->w236Pluck((clone $base)
            ->whereNotNull('reporting_month')
            ->where('reporting_month', '!=', '')
            ->distinct()
            ->orderByDesc('reporting_month'), 'reporting_month') /* W236 */
            ->values();

        /*
         * MIXX TUNE REPORTING PERIOD DEFAULT
         * ==================================
         *
         * Analytics opens on the latest available
         * Reporting Month.
         *
         * Sale Month remains optional and defaults
         * to All.
         */
        if (
            empty($filters['month'])
            && empty($filters['from_month'])
            && empty($filters['to_month'])
            && $months->isNotEmpty()
        ) {
            $filters['month'] =
                (string) $months->first();
        }

        $platforms = $this->w236Pluck((clone $base)
            ->whereNotNull('platform')
            ->where('platform', '!=', '')
            ->distinct()
            ->orderBy('platform'), 'platform') /* W236 */
            ->values();

        $saleTypeOptions = $this->w236Pluck((clone $base)
            ->whereNotNull('sale_type')
            ->where('sale_type', '!=', '')
            ->distinct()
            ->orderBy('sale_type'), 'sale_type') /* W236 */
            ->values();

        $countries = $this->w236Pluck((clone $base)
            ->whereNotNull('country_code')
            ->where('country_code', '!=', '')
            ->distinct()
            ->orderBy('country_code'), 'country_code') /* W236 */
            ->values();

        $cmsOptions = $this->w236Pluck((clone $base)
            ->whereNotNull('cms')
            ->where('cms', '!=', '')
            ->distinct()
            ->orderBy('cms'), 'cms') /* W236 */
            ->values();

        $filtered = $analytics->applyFilters(
            clone $base,
            $filters
        );


        /*
         * MIXX_TUNE_ANALYTICS_HIERARCHY_OPTIONS
         *
         * Options come only from rows already visible
         * through scopedQuery(). This prevents the
         * hierarchy selectors from exposing accounts
         * outside the authenticated security scope.
         */
        $visibleLabelIds = $this->w236Pluck((clone $base)
            ->whereNotNull('label_id')
            ->distinct(), 'label_id') /* W236 */
            ->map(
                fn ($id) => (int) $id
            )
            ->values();

        $visibleArtistIds = $this->w236Pluck((clone $base)
            ->whereNotNull('artist_id')
            ->distinct(), 'artist_id') /* W236 */
            ->map(
                fn ($id) => (int) $id
            )
            ->values();

        $visibleLabels =
            $visibleLabelIds->isEmpty()
                ? collect()
                : DB::table('labels')
                    ->whereIn(
                        'id',
                        $visibleLabelIds
                    )
                    ->whereNull('deleted_at')
                    ->get([
                        'id',
                        'name',
                        'parent_label_id',
                    ]);

        $hierarchy = app(
            \App\Services\V2\LabelHierarchyService::class
        );

        $levelOptions = $visibleLabels
            ->map(
                function ($label) use (
                    $hierarchy
                ) {
                    $path = [];

                    $currentId =
                        (int) $label->id;

                    $visited = [];

                    while (
                        $currentId
                        && !isset(
                            $visited[$currentId]
                        )
                    ) {
                        $visited[$currentId] =
                            true;

                        $current =
                            DB::table('labels')
                                ->where(
                                    'id',
                                    $currentId
                                )
                                ->whereNull(
                                    'deleted_at'
                                )
                                ->first([
                                    'id',
                                    'name',
                                    'parent_label_id',
                                ]);

                        if (!$current) {
                            break;
                        }

                        array_unshift(
                            $path,
                            $current->name
                        );

                        $currentId =
                            $current
                                ->parent_label_id
                                    ? (int)
                                        $current
                                            ->parent_label_id
                                    : 0;
                    }

                    return [
                        'id' =>
                            (int) $label->id,

                        'name' =>
                            $label->name,

                        'parent_label_id' =>
                            $label
                                ->parent_label_id
                                    ? (int)
                                        $label
                                            ->parent_label_id
                                    : null,

                        'root_id' =>
                            (int)
                            $hierarchy
                                ->rootLabelId(
                                    (int)
                                    $label->id
                                ),

                        'path' =>
                            implode(
                                ' › ',
                                $path
                            ),
                    ];
                }
            )
            ->sortBy('path')
            ->values();

        $masterIds = $levelOptions
            ->pluck('root_id')
            ->unique()
            ->values();

        $masterOptions =
            $masterIds->isEmpty()
                ? collect()
                : DB::table('labels')
                    ->whereIn(
                        'id',
                        $masterIds
                    )
                    ->whereNull('deleted_at')
                    ->orderBy('name')
                    ->get([
                        'id',
                        'name',
                    ])
                    ->map(
                        fn ($label) => [
                            'id' =>
                                (int) $label->id,

                            'name' =>
                                $label->name,
                        ]
                    )
                    ->values();

        $artistOptions =
            $visibleArtistIds->isEmpty()
                ? collect()
                : DB::table('artists')
                    ->whereIn(
                        'id',
                        $visibleArtistIds
                    )
                    ->whereNull('deleted_at')
                    ->orderBy('stage_name')
                    ->get([
                        'id',
                        'stage_name',
                        'label_id',
                    ])
                    ->map(
                        fn ($artist) => [
                            'id' =>
                                (int) $artist->id,

                            'name' =>
                                $artist->stage_name,

                            'label_id' =>
                                $artist->label_id
                                    ? (int)
                                        $artist
                                            ->label_id
                                    : null,
                        ]
                    )
                    ->values();

        $hierarchyOptions = [
            'masters' =>
                $masterOptions,

            'levels' =>
                $levelOptions,

            'artists' =>
                $artistOptions,
        ];

        /*
         * Label / Artist Analytics fast path.
         * Their visible imported-revenue analytics only require
         * platform and country breakdowns for the selected
         * reporting_month period.
         */
        $isCompactAnalyticsRole =
            in_array(
                $role,
                ['label', 'artist'],
                true
            );

        /*
         * Historical trend ignores all month selectors.
         * Store and region filters remain active.
         */
        $monthlyTrend = [];
        $growth = [];

        if (!$isCompactAnalyticsRole) {
            $trendFilters = $filters;
            $trendFilters['month'] = '';
            $trendFilters['from_month'] = '';
            $trendFilters['to_month'] = '';

            $trendQuery = $analytics->applyFilters(
                clone $base,
                $trendFilters
            );

            /* MIXXTUNE_ANALYTICS_V5 (W52): by reporting month, like the month boxes */
            $monthlyTrend = $analytics->monthlyTrend(
                clone $trendQuery,
                24,
                true
            );

            $growthMonth =
                $filters['month']
                ?: (
                    $filters['to_month']
                    ?: null
                );

            $growth = $analytics->growthSummary(
                $monthlyTrend,
                $growthMonth
            );
        }

        /*
         * Imported historical revenue analytics.
         * Read-only report_rows data; no wallet/statement posting.
         */
        $importedRevenueAnalytics = [
            'monthly' =>
                $isCompactAnalyticsRole
                    ? []
                    : $analytics->monthlyTrend(
                        clone $filtered,
                        24,
                        true
                    ),

            'platforms' =>
                $analytics->topPlatforms(
                    clone $filtered,
                    50
                ),

            'countries' =>
                $analytics->topCountries(
                    clone $filtered,
                    50
                ),
        ];

        /*
         * Canonical payable financial analytics.
         *
         * Raw DSP analytics above remains sourced from
         * report_rows through ReportAnalyticsService.
         * Payable financial values originate only from
         * royalty statements and allocations.
         */
        $financialStatements =
            $financialAnalytics->scopedStatements(
                $user,
                $permissions
            );

        $financialStatements =
            $financialAnalytics->applyMonthFilters(
                $financialStatements,
                $filters
            );

        $financialStatements =
            $financialAnalytics->applyHierarchyFilters(
                $financialStatements,
                $filters
            );

        $financialStatements =
            $financialAnalytics->applyDimensionFilters(
                $financialStatements,
                $filters
            );

        /* W236: the payable figures (7 heavy questions, ~4.5 s for a Super Admin) are remembered until statements or report data change */
        $w236Financial = fn () =>
            $isCompactAnalyticsRole
                ? [
                    'summary' => [],
                    'monthly' => [],
                    'platforms' => [],
                    'countries' => [],
                    'saleTypes' => [],
                    'currencies' => [],
                    'cms' => [],
                ]
                : [
                    'summary' =>
                        $financialAnalytics->summary(
                            clone $financialStatements,
                            $filters
                        ),

                    'monthly' =>
                        $financialAnalytics->monthly(
                            clone $financialStatements,
                            $filters
                        ),

                    'platforms' =>
                        $financialAnalytics->platformBreakdown(
                            clone $financialStatements,
                            $filters
                        ),

                    'countries' =>
                        $financialAnalytics->countryBreakdown(
                            clone $financialStatements,
                            $filters
                        ),

                    'saleTypes' =>
                        $financialAnalytics->saleTypeBreakdown(
                            clone $financialStatements,
                            $filters
                        ),

                    'currencies' =>
                        $role === 'super_admin'
                            ? $financialAnalytics->currencyBreakdown(
                                clone $financialStatements,
                                $filters
                            )
                            : [],

                    'cms' =>
                        $role === 'super_admin'
                            ? $financialAnalytics->cmsBreakdown(
                                clone $financialStatements,
                                $filters
                            )
                            : [],
                ];

        if ($isCompactAnalyticsRole) {
            $financialData = $w236Financial();
        } else {
            try {
                $w236Key = 'an-fin:'.sha1(json_encode([
                    $role,
                    $financialStatements->toSql(),
                    $financialStatements->getBindings(),
                    $filters,
                    \App\Support\ReportDataStamp::value(),
                    $this->w236RoyaltyStamp(),
                ], JSON_PARTIAL_OUTPUT_ON_ERROR));
            } catch (\Throwable $e) {
                report($e);
                $w236Key = null;
            }
            $financialData = $w236Key
                ? \App\Support\ReportDataStamp::remember($w236Key, 21600 /* W240 */, $w236Financial)
                : $w236Financial();
        }

        return Inertia::render(
            'V2/Analytics/Index',
            [
                'role' => $role,

                'filters' => $filters,

                'preview' => $preview,

                'autoPreview' => $autoPreview,

                'unpublished' => in_array($role, ['admin', 'super_admin'], true) ? $this->unpublishedImports() : [],

                'financialAnalytics' =>
                    $financialData,

                'importedRevenueAnalytics' =>
                    $importedRevenueAnalytics,

                'hierarchyOptions' =>
                    $hierarchyOptions,

                'filterOptions' => [
                    'months' => $months,
                    'platforms' => $platforms,
                    'countries' => $countries,
                    'saleTypes' => $saleTypeOptions,
                    'cms' => $cmsOptions,
                ],

                'summary' =>
                    $isCompactAnalyticsRole
                        ? []
                        : $analytics->summary(
                            clone $filtered
                        ),

                'growth' => $growth,

                'monthlyTrend' => $monthlyTrend,

                'topPlatforms' =>
                    $isCompactAnalyticsRole
                        ? []
                        : $analytics->topPlatforms(
                            clone $filtered,
                            10
                        ),

                'topCountries' =>
                    $isCompactAnalyticsRole
                        ? []
                        : $analytics->topCountries(
                            clone $filtered,
                            10
                        ),

                'moneyLabel' => in_array($role, ['label', 'artist'], true) ? 'Your earnings' : 'Gross Revenue',
                'topTracks' =>
                    // MIXXTUNE_COMPACT_TOP_TRACKS_V1: label/artist also get their own (scoped) top tracks;
                    // \$filtered is already limited to the viewer's catalogue.
                    $analytics->topTracks(
                            clone $filtered,
                            null
                        ),

                'topArtists' => /* W214: labels / artists see their own too */ $analytics->topArtists(
                            clone $filtered
                        ),

                'topAlbums' =>
                    $role === 'super_admin'
                        ? $analytics->topAlbums(
                            clone $filtered
                        )
                        : [],

                'topLabels' => /* W214: labels / artists see their own too */ $analytics->topLabels(
                            clone $filtered
                        ),

                'saleTypes' =>
                    $role === 'super_admin'
                        ? $analytics->saleTypeSummary(
                            clone $filtered
                        )
                        : [],

                'currencySummary' =>
                    $role === 'super_admin'
                        ? $analytics->currencySummary(
                            clone $filtered
                        )
                        : [],

                'cmsSummary' =>
                    $role === 'super_admin'
                        ? $analytics->cmsSummary(
                            clone $filtered
                        )
                        : [],

                'revenueVisibility' =>
                    $this->revenueVisibility(
                        $request,
                        $permissions,
                        $revenueVisibility,
                        $filters
                    ),
            ]
        );
    }


    /* MIXXTUNE_ANALYTICS_V2: reports that are read but not yet published */
    /* W236: a filter list (months, platforms, countries...) - the same until report data changes; key = the exact scoped query */
    private function w236Pluck($query, string $column): \Illuminate\Support\Collection
    {
        try {
            $key = 'an-opt:'.sha1(json_encode([$column, $query->toSql(), $query->getBindings(), \App\Support\ReportDataStamp::value()], JSON_PARTIAL_OUTPUT_ON_ERROR));
        } catch (\Throwable $e) {
            report($e);

            return $query->pluck($column);
        }

        return collect(\App\Support\ReportDataStamp::remember($key, 21600 /* W240 opt */, fn () => $query->pluck($column)->all()));
    }

    /* W236: fingerprint of the royalty statements - the payable figures change only when this changes */
    private function w236RoyaltyStamp(): string
    {
        try {
            return (string) \Illuminate\Support\Facades\Cache::remember('w236:royalty-stamp', 20, function () {
                $st = DB::table('royalty_statements')->selectRaw('COUNT(*) c, COALESCE(MAX(id), 0) m, MAX(updated_at) u')->first();
                $al = DB::table('royalty_allocations')->selectRaw('COUNT(*) c, COALESCE(MAX(id), 0) m')->first();

                return substr(sha1(json_encode([$st, $al])), 0, 16);
            });
        } catch (\Throwable $e) {
            report($e);

            return 'x'.microtime(true); /* no remembering rather than a wrong number */
        }
    }

    private function unpublishedImports(): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasColumn('report_imports', 'financial_status')) {
            return [];
        }

        return DB::table('report_imports')
            ->whereIn('status', ['completed', 'completed_with_errors'])
            ->whereIn('financial_status', ['review_pending', 'approved_scheduled'])
            ->orderByDesc('id')
            ->limit(10)
            ->get(['id', 'original_filename', 'reporting_month', 'financial_status', 'imported_rows'])
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'file' => $r->original_filename,
                'month' => $r->reporting_month ? substr((string) $r->reporting_month, 0, 7) : null,
                'step' => $r->financial_status === 'approved_scheduled' ? 'Approved, not published yet' : 'Waiting for review',
                'rows' => (int) $r->imported_rows,
            ])
            ->values()
            ->all();
    }

    public function export(
        Request $request,
        PermissionService $permissions,
        ReportAnalyticsService $analytics
    ): StreamedResponse {
        $user = $request->user();

        $permissions->authorize(
            $user,
            'reports.view'
        );

        /*
         * IMPORTANT:
         * Export uses the exact same role/account security
         * boundary as the Analytics dashboard.
         */
        $query = $analytics->scopedQuery(
            $user,
            $permissions,
            in_array($permissions->role($user), ['admin', 'super_admin'], true) && $request->boolean('preview')
        );

        $query = $analytics->applyFilters(
            $query,
            $this->filters($request)
        );

        $filename =
            'mixx-tune-analytics-' .
            now()->format('Ymd-His') .
            '.csv';

        return response()->streamDownload(
            function () use (
                $query,
                $user,
                $permissions
            ) {
                $handle = fopen(
                    'php://output',
                    'w'
                );

                /*
                 * UTF-8 BOM for clean Excel display.
                 */
                fwrite(
                    $handle,
                    "\xEF\xBB\xBF"
                );

                $role =
                    $permissions->role(
                        $user
                    );

                /*
                 * FINANCIAL SNAPSHOT POLICY
                 * =========================
                 *
                 * Historical exports must use the exact
                 * values stored when the report was imported:
                 *
                 * collected_revenue = source revenue
                 * label_rate        = applied rate snapshot
                 * earnings          = final account earning
                 *
                 * Never reapply the account's current rate.
                 */

                /*
                 * MIXXTUNE_FINANCE_CLEANUP_V1: owners (label / artist) get
                 * their own earning only, like their Analytics cards; the
                 * store's gross amount and the applied rate stay internal.
                 */
                $ownerView = in_array($role, ['label', 'artist'], true);

                $header = [
                        'Sale Month',
                        'Sale Date',
                        'Track',
                        'Track Artist',
                        'Album',
                        'Album Artist',
                        'Label',
                        'ISRC',
                        'UPC',
                        'Store',
                        'Country',
                        'CMS',
                        'Sale Type',
                        'Currency',
                        'Streams',
                        'Units',
                        'Collected Revenue',
                        'Applied Rate',
                        'Earning',
                ];

                if ($ownerView) {
                    $header = array_values(array_diff($header, ['Collected Revenue', 'Applied Rate']));
                }

                fputcsv(
                    $handle,
                    $header
                );

                $query
                    ->orderBy('id')
                    ->chunkById(
                        1000,
                        function ($rows) use (
                            $handle,
                            $ownerView
                        ) {
                            foreach ($rows as $row) {
                                $collected =
                                    round(
                                        (float) (
                                            $row->collected_revenue
                                            ?? 0
                                        ),
                                        8
                                    );

                                $appliedRate =
                                    round(
                                        (float) (
                                            $row->label_rate
                                            ?? 0
                                        ),
                                        8
                                    );

                                $earning =
                                    round(
                                        (float) (
                                            $row->earnings
                                            ?? 0
                                        ),
                                        8
                                    );

                                $line = [
                                        $row->sale_month,
                                        optional(
                                            $row->sale_date
                                        )->format('Y-m-d'),
                                        $row->track_title,
                                        $row->track_artist,
                                        $row->album_title,
                                        $row->album_artist,
                                        $row->label_name,
                                        $row->isrc,
                                        $row->upc,
                                        $row->platform,
                                        \App\Support\CountryName::of($row->country_code), /* W265 MIXXTUNE_COUNTRY_FULL_NAME */
                                        $row->cms,
                                        $row->sale_type,
                                        $row->currency,
                                        $row->streams,
                                        $row->sale_units,
                                        $collected,
                                        $appliedRate,
                                        $earning,
                                ];

                                if ($ownerView) {
                                    /* drop Collected Revenue + Applied Rate (2nd and 3rd from the end) */
                                    array_splice($line, -3, 2);
                                }

                                fputcsv(
                                    $handle,
                                    $line
                                );
                            }
                        }
                    );

                fclose($handle);
            },
            $filename,
            [
                'Content-Type' =>
                    'text/csv; charset=UTF-8',
            ]
        );
    }
}
