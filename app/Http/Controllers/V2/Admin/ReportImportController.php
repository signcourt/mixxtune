<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ImportRevenueReportJob;
use App\Models\Reports\ReportImport;
use App\Services\V2\PermissionService;
use App\Services\V2\ReportImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ReportImportController extends Controller
{
    public function index(
        Request $request,
        PermissionService $permissions
    ): Response {
        $role = $permissions->role(
            $request->user()
        );

        abort_unless(
            in_array(
                $role,
                [
                    'admin',
                    'super_admin',
                ],
                true
            ),
            403,
            'Admin access required.'
        );

        return Inertia::render(
            'V2/Admin/Reports/Imports',
            [
                'role' => $role,

                /*
                 * MIXXTUNE_REPORT_IMPORTS_V2 (W47): only the columns the list
                 * needs (was every column incl. the big column map / error
                 * text), the review -> publish step, and the REAL upload
                 * limit (Master Settings value capped by the server's PHP
                 * upload_max_filesize / post_max_size - a bigger file was
                 * cut off by PHP with a blank "413" page).
                 */
                'imports' =>
                    ReportImport::query()
                        ->select(array_values(array_filter([
                            'id', 'original_filename', 'reporting_month', 'status', 'total_rows', 'imported_rows',
                            'duplicate_rows', 'failed_rows', 'created_at', 'completed_at', 'uploaded_by',
                            \Illuminate\Support\Facades\Schema::hasColumn('report_imports', 'financial_status') ? 'financial_status' : null,
                            \Illuminate\Support\Facades\Schema::hasColumn('report_imports', 'publish_at') ? 'publish_at' : null,
                            \Illuminate\Support\Facades\Schema::hasColumn('report_imports', 'published_at') ? 'published_at' : null,
                            \Illuminate\Support\Facades\Schema::hasColumn('report_imports', 'review_earnings') ? 'review_earnings' : null,
                            \Illuminate\Support\Facades\Schema::hasColumn('report_imports', 'expected_rows') ? 'expected_rows' : null,
                        ])))
                        ->selectRaw('SUBSTR(error_message, 1, 300) as error_short')
                        ->withCount([
                            'rows as unmapped_rows_count' => function ($query) {
                                $query
                                    ->whereNull('label_id')
                                    ->whereNotNull('isrc')
                                    ->where('isrc', '!=', '');
                            },
                        ])
                        ->orderByDesc('id')
                        ->paginate(25),

                'uploadLimitMb' => $this->uploadLimitMb(),
                'settingLimitMb' => \App\Services\V2\PlatformRules::reportMaxMb(),

                /* W138: months already uploaded (blocked in the picker) + the next month to suggest */
                'monthMeta' => $this->monthMeta(),
            ]
        );
    }

    /* W138 MIXXTUNE_REPORT_MONTH_PICKER: which months are done + which to suggest next */
    private function monthMeta(): array
    {
        $used = ReportImport::query()
            ->where('status', '!=', 'failed')
            ->whereNotNull('reporting_month')
            ->distinct()
            ->pluck('reporting_month')
            ->map(fn ($m) => substr((string) $m, 0, 7))
            ->filter(fn ($m) => (bool) preg_match('/^\d{4}-\d{2}$/', $m))
            ->unique()
            ->values()
            ->all();

        $usedSet = array_flip($used);
        $suggested = now()->startOfMonth();

        if (! empty($used)) {
            $max = max($used); // 'YYYY-MM' sorts chronologically
            $suggested = \Illuminate\Support\Carbon::createFromFormat('Y-m', $max)
                ->startOfMonth()
                ->addMonth();
        }

        // never suggest a month that is already done
        $guard = 0;
        while (isset($usedSet[$suggested->format('Y-m')]) && $guard++ < 240) {
            $suggested->addMonth();
        }

        return [
            'used' => $used,
            'suggested' => $suggested->format('Y-m'),
        ];
    }


    /* MIXXTUNE_REPORT_IMPORTS_V2: the biggest file that can really be uploaded */
    private function uploadLimitMb(): int
    {
        $toMb = function ($v) {
            $v = trim((string) $v);
            if ($v === '' || $v === '0' || $v === '-1') {
                return PHP_INT_MAX;
            }
            $n = (float) $v;
            $u = strtolower(substr($v, -1));

            return (int) floor(match ($u) {
                'g' => $n * 1024,
                'm' => $n,
                'k' => $n / 1024,
                default => $n / 1048576,
            });
        };

        return max(1, min(
            \App\Services\V2\PlatformRules::reportMaxMb(),
            $toMb(ini_get('upload_max_filesize')),
            $toMb(ini_get('post_max_size'))
        ));
    }

    public function store(
        Request $request,
        PermissionService $permissions,
        ReportImportService $importer
    ): RedirectResponse|JsonResponse {
        $role = $permissions->role(
            $request->user()
        );

        abort_unless(
            in_array(
                $role,
                [
                    'admin',
                    'super_admin',
                ],
                true
            ),
            403,
            'Admin access required.'
        );

        $validated = validator(
            $request->all(),
            [
                'reporting_month' => [
                    'required',
                    'date_format:Y-m',
                ],

                'report_file' => [
                    'required',
                    'file',
                    /* W138: accept CSV and Excel (.xlsx/.xls); checked by real file extension */
                    'extensions:csv,txt,xlsx,xls',
                    /* MIXXTUNE_SETTINGS_WIRED_V1: Master Settings > Upload Rules > Report Maximum MB */
                    'max:'.($this->uploadLimitMb() * 1024),
                ],
            ],
            [
                'report_file.max' => 'The file is bigger than '.$this->uploadLimitMb().' MB, the most this server accepts. Split the report into smaller CSV or Excel files (same reporting month) and upload each.',
                'report_file.extensions' => 'Upload the report as a .csv or Excel (.xlsx / .xls) file.',
            ]
        )->validate();

        /*
         * W141: a very large Excel cannot be parsed safely - PhpSpreadsheet loads
         * the whole workbook (shared strings included) into memory and can reach
         * 6+ GB, OOM-killing the worker and, on a small server, the whole site.
         * CSV streams row-by-row at constant memory, so CSV stays uncapped here;
         * only an oversized Excel is blocked, with a clear pointer to CSV.
         */
        $excelMaxMb = 10;
        $uploaded = $validated['report_file'];

        if (
            in_array(strtolower($uploaded->getClientOriginalExtension()), ['xlsx', 'xls'], true)
            && $uploaded->getSize() > $excelMaxMb * 1024 * 1024
        ) {
            return back()->withErrors([
                'report_file' => "This Excel file is larger than {$excelMaxMb} MB. A large Excel report can't be processed yet - please save it as CSV (in Excel: File -> Save As -> CSV) and upload the CSV instead.",
            ]);
        }

        /*
         * Store file + audit record only.
         * Heavy CSV processing runs in the queue so the
         * browser request never waits for the full report.
         */
        $import = $importer->queueImport(
            $validated['report_file'],
            $request->user(),
            $validated['reporting_month']
        );

        try {
            ImportRevenueReportJob::dispatch(
                $import->id
            );
        } catch (\Throwable $exception) {
            $import->update([
                'status' =>
                    'failed',

                'completed_at' =>
                    now(),

                'error_message' =>
                    mb_substr(
                        $exception->getMessage(),
                        0,
                        65000
                    ),
            ]);

            throw $exception;
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' =>
                    true,

                'message' =>
                    'Report uploaded and queued for import.',

                'import_id' =>
                    $import->id,

                'status' =>
                    $import->status,
            ], 202);
        }

        return back()->with(
            'success',
            'Report uploaded successfully and queued for background import.'
        );
    }

    public function show(
        Request $request,
        ReportImport $reportImport,
        PermissionService $permissions
    ): Response {
        $role = $permissions->role(
            $request->user()
        );

        abort_unless(
            in_array(
                $role,
                ['admin', 'super_admin'],
                true
            ),
            403,
            'Admin access required.'
        );

        /* W145: per-column filters (shared with the CSV export below). */
        $filters = $this->rowFilters($request);

        $rowsQuery = $reportImport
            ->rows()
            ->select([
                'id',
                'report_import_id',
                'reporting_month',
                'track_artist',
                'album_title',
                'album_artist',
                'label_name',
                'track_title',
                'isrc',
                'upc',
                'platform',
                'currency',
                'country_code',
                'cms',
                'sale_type',
                'sale_date',
                'sale_month',
                'streams',
                'sale_units',
                'label_rate',
                'collected_revenue',
                'earnings',
                'mapping_status',
                'revenue_owner_type',
                'revenue_owner_id',
                'mapped_at',
            ]);

        $this->applyRowFilters($rowsQuery, $filters);

        $rows = $rowsQuery
            ->orderBy('id')
            ->paginate(50)
            ->withQueryString();

        $summary = DB::table('report_rows')
            ->where(
                'report_import_id',
                $reportImport->id
            )
            ->selectRaw(
                'COUNT(*) as row_count,
                 COALESCE(SUM(collected_revenue), 0) as collected_revenue,
                 COALESCE(SUM(earnings), 0) as earnings,
                 COALESCE(SUM(streams), 0) as streams,
                 COALESCE(SUM(sale_units), 0) as sale_units'
            )
            ->first();

        $financialBase = DB::table('report_rows')
            ->where(
                'report_import_id',
                $reportImport->id
            );

        $reviewRowCount =
            (clone $financialBase)->count();

        $reviewMappedRows = (clone $financialBase)
            ->where(
                'mapping_status',
                'mapped'
            )
            ->count();

        $reviewUnmappedRows = (clone $financialBase)
            ->where(function ($query) {
                $query
                    ->whereNull('mapping_status')
                    ->orWhere(
                        'mapping_status',
                        '!=',
                        'mapped'
                    );
            })
            ->count();

        $reviewUnmappedRevenue = round(
            (float) (clone $financialBase)
                ->where(function ($query) {
                    $query
                        ->whereNull('mapping_status')
                        ->orWhere(
                            'mapping_status',
                            '!=',
                            'mapped'
                        );
                })
                ->sum('collected_revenue'),
            8
        );

        $reviewMissingRateRows =
            (clone $financialBase)
                ->where(
                    'mapping_status',
                    'mapped'
                )
                ->where(
                    'collected_revenue',
                    '>',
                    0
                )
                ->where(function ($query) {
                    $query
                        ->whereNull('label_rate')
                        ->orWhere(
                            'label_rate',
                            '<=',
                            0
                        );
                })
                ->count();

        $reviewMissingRateRevenue = round(
            (float) (clone $financialBase)
                ->where(
                    'mapping_status',
                    'mapped'
                )
                ->where(
                    'collected_revenue',
                    '>',
                    0
                )
                ->where(function ($query) {
                    $query
                        ->whereNull('label_rate')
                        ->orWhere(
                            'label_rate',
                            '<=',
                            0
                        );
                })
                ->sum('collected_revenue'),
            8
        );

        $reviewInvalidEarningsRows =
            (clone $financialBase)
                ->where(
                    'mapping_status',
                    'mapped'
                )
                ->where(
                    'collected_revenue',
                    '>',
                    0
                )
                ->whereNull('earnings')
                ->count();

        $reviewCollectedRevenue = round(
            (float) (clone $financialBase)
                ->sum('collected_revenue'),
            8
        );

        $reviewEarnings = round(
            (float) (clone $financialBase)
                ->where(
                    'mapping_status',
                    'mapped'
                )
                ->sum('earnings'),
            8
        );

        $reviewReady =
            $reviewRowCount > 0
            && $reviewUnmappedRows === 0
            && $reviewMissingRateRows === 0
            && $reviewInvalidEarningsRows === 0
            && in_array(
                (string) $reportImport->status,
                [
                    'completed',
                    'completed_with_errors',
                ],
                true
            );

        $mappingCounts = DB::table('report_rows')
            ->where(
                'report_import_id',
                $reportImport->id
            )
            ->select(
                'mapping_status',
                DB::raw('COUNT(*) as total')
            )
            ->groupBy('mapping_status')
            ->orderBy('mapping_status')
            ->get();

        /*
         * FF383-C:
         * Actionable commercial-rate blockers for the
         * Super Admin final financial review.
         *
         * Collected Revenue remains the source amount.
         * This query does not recalculate or mutate rows.
         */
        $missingRateLabels = DB::table(
            'report_rows as rr'
        )
            ->join(
                'labels as l',
                function ($join) {
                    $join
                        ->on(
                            'l.id',
                            '=',
                            'rr.revenue_owner_id'
                        )
                        ->where(
                            'rr.revenue_owner_type',
                            '=',
                            'label'
                        );
                }
            )
            ->leftJoin(
                'users as u',
                'u.id',
                '=',
                'l.user_id'
            )
            ->where(
                'rr.report_import_id',
                $reportImport->id
            )
            ->where(
                'rr.mapping_status',
                'mapped'
            )
            ->where(
                'rr.collected_revenue',
                '>',
                0
            )
            ->whereNotNull(
                'rr.revenue_owner_id'
            )
            ->where(
                function ($query) {
                    $query
                        ->whereNull(
                            'rr.label_rate'
                        )
                        ->orWhere(
                            'rr.label_rate',
                            '<=',
                            0
                        );
                }
            )
            ->groupBy(
                'l.id',
                'l.name',
                'l.user_id',
                'l.revenue_share_percentage',
                'u.name',
                'u.email'
            )
            ->selectRaw(
                '
                    l.id AS label_id,
                    l.name AS label_name,
                    l.user_id,
                    u.name AS user_name,
                    u.email,
                    l.revenue_share_percentage AS current_rate,
                    COUNT(*) AS affected_rows,
                    ROUND(
                        SUM(rr.collected_revenue),
                        8
                    ) AS collected_revenue
                '
            )
            ->orderByDesc(
                DB::raw(
                    'SUM(rr.collected_revenue)'
                )
            )
            ->get()
            ->map(
                function ($item) {
                    return [
                        'label_id' =>
                            (int) $item->label_id,

                        'label_name' =>
                            $item->label_name,

                        'user_id' =>
                            $item->user_id
                                ? (int) $item->user_id
                                : null,

                        'user_name' =>
                            $item->user_name,

                        'email' =>
                            $item->email,

                        'current_rate' =>
                            $item->current_rate !== null
                                ? (float) $item->current_rate
                                : null,

                        'affected_rows' =>
                            (int) $item->affected_rows,

                        'collected_revenue' =>
                            (float) $item->collected_revenue,
                    ];
                }
            )
            ->values();

        /*
         * W145: small distinct value lists for the dropdown filters
         * (platform / country / currency / sales month). Free-text columns
         * (track, artist, label, ISRC, UPC) stay as "contains" text inputs
         * because their distinct counts are unbounded.
         */
        $facetColumn = function (string $column) use ($reportImport) {
            return DB::table('report_rows')
                ->where('report_import_id', $reportImport->id)
                ->whereNotNull($column)
                ->where($column, '!=', '')
                ->distinct()
                ->orderBy($column)
                ->pluck($column)
                ->values();
        };

        $facets = [
            'platform' => $facetColumn('platform'),
            'country_code' => $facetColumn('country_code'),
            'currency' => $facetColumn('currency'),
            'sale_month' => $facetColumn('sale_month'),
        ];

        return Inertia::render(
            'V2/Admin/Reports/ImportShow',
            [
                'role' => $role,

                'reportImport' => [
                    'id' => $reportImport->id,
                    'public_id' => $reportImport->public_id,
                    'original_filename' =>
                        $reportImport->original_filename,
                    'reporting_month' =>
                        $reportImport->reporting_month,
                    'status' => $reportImport->status,
                    'total_rows' =>
                        $reportImport->total_rows,
                    'imported_rows' =>
                        $reportImport->imported_rows,
                    'duplicate_rows' =>
                        $reportImport->duplicate_rows,
                    'failed_rows' =>
                        $reportImport->failed_rows,
                    'created_at' =>
                        $reportImport->created_at,
                    'completed_at' =>
                        $reportImport->completed_at,
                ],

                'rows' => $rows,

                'summary' => [
                    'row_count' =>
                        (int) ($summary->row_count ?? 0),
                    'collected_revenue' =>
                        (string) ($summary->collected_revenue ?? '0'),
                    'earnings' =>
                        (string) ($summary->earnings ?? '0'),
                    'streams' =>
                        (string) ($summary->streams ?? '0'),
                    'sale_units' =>
                        (string) ($summary->sale_units ?? '0'),
                ],

                'mappingCounts' =>
                    $mappingCounts,

                'missingRateLabels' =>
                $missingRateLabels,

            'financialReview' => [
                    'financial_status' =>
                        $reportImport->financial_status
                        ?? 'review_pending',

                    'publish_at' =>
                        $reportImport->publish_at,

                    'reviewed_at' =>
                        $reportImport->reviewed_at,

                    'approved_at' =>
                        $reportImport->approved_at,

                    'published_at' =>
                        $reportImport->published_at,

                    'review_note' =>
                        $reportImport->review_note,

                    'row_count' =>
                        $reviewRowCount,

                    'mapped_rows' =>
                        $reviewMappedRows,

                    'unmapped_rows' =>
                        $reviewUnmappedRows,

                    'unmapped_revenue' =>
                        (string) $reviewUnmappedRevenue,

                    'missing_rate_rows' =>
                        $reviewMissingRateRows,

                    'missing_rate_revenue' =>
                        (string) $reviewMissingRateRevenue,

                    'invalid_earnings_rows' =>
                        $reviewInvalidEarningsRows,

                    'collected_revenue' =>
                        (string) $reviewCollectedRevenue,

                    'earnings' =>
                        (string) $reviewEarnings,

                    'ready' =>
                        $reviewReady,
                ],

                'filters' => (object) $filters,

                'facets' => $facets,
            ]
        );
    }

    /*
     * W145: read + validate the Report-Rows filters from the query string.
     * Shared by show() (the paginated table) and exportRows() (the CSV), so
     * the download always matches exactly what the admin is looking at.
     */
    private function rowFilters(Request $request): array
    {
        $validated = validator(
            $request->query(),
            [
                'search' => ['nullable', 'string', 'max:191'],
                'track_title' => ['nullable', 'string', 'max:191'],
                'track_artist' => ['nullable', 'string', 'max:191'],
                'album_title' => ['nullable', 'string', 'max:191'],
                'album_artist' => ['nullable', 'string', 'max:191'],
                'label_name' => ['nullable', 'string', 'max:191'],
                'isrc' => ['nullable', 'string', 'max:191'],
                'upc' => ['nullable', 'string', 'max:191'],
                'platform' => ['nullable', 'string', 'max:191'],
                'country_code' => ['nullable', 'string', 'max:191'],
                'currency' => ['nullable', 'string', 'max:191'],
                'sale_month' => ['nullable', 'string', 'max:191'],
                'mapping_status' => ['nullable', 'string', 'max:50'],
            ]
        )->validate();

        $out = [];

        foreach ($validated as $key => $value) {
            $value = trim((string) ($value ?? ''));

            if ($value !== '') {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /*
     * W145: apply the Report-Rows filters to a report_rows query.
     * - "search" is a cross-column contains match (unchanged behaviour).
     * - track / artist / album / label / ISRC / UPC are per-column contains.
     * - platform / country / currency / sales month / mapping status are
     *   exact matches (they come from dropdowns of real values).
     */
    private function applyRowFilters($query, array $filters): void
    {
        if (isset($filters['search'])) {
            $like = '%'.$filters['search'].'%';

            $query->where(function ($inner) use ($like): void {
                $inner
                    ->where('track_title', 'like', $like)
                    ->orWhere('track_artist', 'like', $like)
                    ->orWhere('album_title', 'like', $like)
                    ->orWhere('album_artist', 'like', $like)
                    ->orWhere('label_name', 'like', $like)
                    ->orWhere('isrc', 'like', $like)
                    ->orWhere('upc', 'like', $like)
                    ->orWhere('platform', 'like', $like)
                    ->orWhere('country_code', 'like', $like);
            });
        }

        foreach (
            ['track_title', 'track_artist', 'album_title', 'album_artist', 'label_name', 'isrc', 'upc']
            as $column
        ) {
            if (isset($filters[$column])) {
                $query->where($column, 'like', '%'.$filters[$column].'%');
            }
        }

        foreach (
            ['platform', 'country_code', 'currency', 'sale_month', 'mapping_status']
            as $column
        ) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }
    }

    /*
     * W145: stream the currently-filtered report rows as a CSV so an admin
     * can re-check a slice (e.g. one label) outside the panel. Uses the same
     * filters as the table and chunks the query, so it stays memory-safe even
     * for a very large import.
     */
    public function exportRows(
        Request $request,
        ReportImport $reportImport,
        PermissionService $permissions
    ) {
        $role = $permissions->role($request->user());

        abort_unless(
            in_array($role, ['admin', 'super_admin'], true),
            403,
            'Admin access required.'
        );

        $filters = $this->rowFilters($request);

        /*
         * W146/W147: the admin can pick which columns land in the CSV and in
         * which order (?columns=track_title,label_name,isrc,...). Unknown keys
         * are ignored, duplicates are collapsed, and the admin's order is kept
         * exactly as given. With nothing valid selected we fall back to every
         * column in the canonical order, so a broken/empty request never yields
         * an empty file.
         */
        $allColumns = [
            'reporting_month' => 'Reporting Month',
            'track_title' => 'Track',
            'track_artist' => 'Artist',
            'album_title' => 'Album',
            'album_artist' => 'Album Artist',
            'label_name' => 'Label',
            'isrc' => 'ISRC',
            'upc' => 'UPC',
            'platform' => 'Platform',
            'country_code' => 'Country',
            'currency' => 'Currency',
            'cms' => 'CMS',
            'sale_type' => 'Sale Type',
            'sale_date' => 'Sale Date',
            'sale_month' => 'Sales Month',
            'streams' => 'Streams',
            'sale_units' => 'Units',
            'label_rate' => 'Applied Rate',
            'collected_revenue' => 'Collected Revenue',
            'earnings' => 'Earnings',
            'mapping_status' => 'Mapping',
        ];

        $requested = $request->query('columns');

        if (is_string($requested)) {
            $requested = array_filter(array_map('trim', explode(',', $requested)));
        }

        $requested = is_array($requested) ? $requested : [];

        /*
         * W148: an optional "layout" (JSON array of {f: field, h: header})
         * carries both the column order and a custom header per column, so the
         * admin builds the file slot by slot. When it is absent we fall back to
         * the W146/W147 "columns" list (ordered field keys, default headers),
         * and finally to every column.
         */
        $slots = [];

        $layoutRaw = $request->query('layout');

        if (is_string($layoutRaw) && $layoutRaw !== '') {
            $decoded = json_decode($layoutRaw, true);

            if (is_array($decoded)) {
                foreach ($decoded as $item) {
                    $field = is_array($item) ? ($item['f'] ?? null) : null;

                    if (is_string($field) && isset($allColumns[$field])) {
                        $header = is_array($item) && isset($item['h'])
                            ? trim((string) $item['h'])
                            : '';

                        if ($header === '') {
                            $header = $allColumns[$field];
                        }

                        $slots[] = [
                            'f' => $field,
                            'h' => mb_substr($header, 0, 100),
                        ];
                    }
                }
            }
        }

        if (empty($slots)) {
            /* Keep the admin's order; drop unknown keys and duplicates. */
            $columns = [];

            foreach ($requested as $key) {
                $key = is_string($key) ? trim($key) : '';

                if (isset($allColumns[$key]) && ! in_array($key, $columns, true)) {
                    $columns[] = $key;
                }
            }

            if (empty($columns)) {
                $columns = array_keys($allColumns);
            }

            foreach ($columns as $key) {
                $slots[] = ['f' => $key, 'h' => $allColumns[$key]];
            }
        }

        /*
         * W268 MIXXTUNE_REPORT_CSV_STANDARD (layout)
         * The file is always the standard report layout (owner, 5 Dec 2026) - the same 16 columns, order
         * and headings as the report a user downloads. The older column chooser only applies when the
         * request says ?custom=1.
         */
        if (! $request->boolean('custom')) {
            $slots = [
                ['f' => 'reporting_month', 'h' => 'Reporting Month'],
                ['f' => 'sale_month', 'h' => 'Sale Month'],
                ['f' => 'track_title', 'h' => 'Track title'],
                ['f' => 'track_artist', 'h' => 'Track Artist'],
                ['f' => 'isrc', 'h' => 'ISRC'],
                ['f' => 'upc', 'h' => 'UPC'],
                ['f' => 'label_name', 'h' => 'Label'],
                ['f' => 'platform', 'h' => 'Platform'],
                ['f' => 'cms', 'h' => 'Sale Source'],
                ['f' => 'sale_type', 'h' => 'Sale Type'],
                ['f' => 'country_code', 'h' => 'Country Name'],
                ['f' => 'currency', 'h' => 'Currency'],
                ['f' => 'streams', 'h' => 'Stream'],
                ['f' => 'collected_revenue', 'h' => 'Collected Revenue'],
                ['f' => 'label_rate', 'h' => 'Label Rate'],
                ['f' => 'earnings', 'h' => 'Earning'],
            ];
        }

        /* distinct underlying fields to select; headers + slots drive the CSV */
        $fields = array_values(array_unique(array_map(
            fn ($slot) => $slot['f'],
            $slots
        )));

        $headers = array_map(fn ($slot) => $slot['h'], $slots);

        /* W264 MIXXTUNE_REPORT_DOWNLOAD_FILL: isrc / upc / label_id are needed to look the missing details up */
        $query = $reportImport->rows()->select(array_values(array_unique(array_merge(['id', 'isrc', 'upc', 'label_id', 'raw_data', 'report_import_id', 'track_title', 'track_artist'], $fields)))); /* W270: raw_data carries the file's "sale source" */
        $this->applyRowFilters($query, $filters);
        $query->orderBy('id');

        /* W269 MIXXTUNE_REPORT_FILE_NAME: <report code>_<client id>_<month first day>_<month last day> */
        $filename = \App\Support\ReportFileName::make(
            $reportImport->id,
            \App\Support\ReportFileName::clientOfLabelName($filters['label_name'] ?? ''),
            $reportImport->reporting_month,
            $reportImport->reporting_month,
            'csv'
        );

        return response()->streamDownload(
            function () use ($query, $slots, $headers): void {
                $out = fopen('php://output', 'w');

                /*
                 * W268 MIXXTUNE_REPORT_CSV_STANDARD (semicolons)
                 * One record per line, values separated by ";" (as in the reports we receive). The
                 * UTF-8 mark at the start makes Excel read Hindi and accented names correctly.
                 * "34895.0000" is written as "34895" and "0.90000000" as "0.9" - same number, easier to read.
                 */
                fwrite($out, "\xEF\xBB\xBF");
                $w268Tidy = static function ($value) {
                    if (is_string($value) && preg_match('/^-?\d+\.\d*0$/', $value)) {
                        $value = rtrim(rtrim($value, '0'), '.');
                    }

                    return $value;
                };

                fputcsv($out, $headers, ';');

                $w264Filler = app(\App\Services\V2\ReportRowFiller::class);

                $query->chunk(1000, function ($rows) use ($out, $slots, $w264Filler, $w268Tidy): void {
                    try {
                        $w264Filler->fill($rows);
                    } catch (\Throwable $e) {
                        \Log::warning('W264 report fill skipped: '.$e->getMessage());
                    }

                    foreach ($rows as $row) {
                        $line = [];

                        foreach ($slots as $slot) {
                            /* W265 MIXXTUNE_COUNTRY_FULL_NAME */
                            $line[] = $slot['f'] === 'country_code'
                                ? \App\Support\CountryName::of($row->{$slot['f']})
                                : $row->{$slot['f']};
                        }

                        fputcsv($out, array_map($w268Tidy, $line), ';');
                    }
                });

                fclose($out);
            },
            $filename,
            [
                'Content-Type' => 'text/csv',
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ]
        );
    }


    /**
     * Final financial approval gate.
     *
     * This action DOES NOT publish revenue and DOES NOT
     * post wallet transactions. It only freezes the current
     * review totals and schedules the batch for publishing.
     */

    /**
     * MIXXTUNE_BULK_MISSING_REVENUE_RATE_V1
     *
     * Save explicitly-entered commercial rates for label owners
     * blocking a review_pending revenue import.
     *
     * No default/guessed rates are applied.
     */
    public function saveMissingRevenueRates(
        Request $request,
        ReportImport $reportImport,
        PermissionService $permissions,
        \App\Services\V2\ReportEarningsRecalculationService $recalculator
    ): RedirectResponse {
        $role = $permissions->role($request->user());

        abort_unless(
            $role === 'super_admin',
            403,
            'Super Admin access required.'
        );

        if (
            (string) $reportImport->financial_status
            !== 'review_pending'
        ) {
            return back()->withErrors([
                'rates' =>
                    'Revenue rates can only be changed while the import is under financial review.',
            ]);
        }

        $validated = validator(
            $request->all(),
            [
                'rates' => [
                    'required',
                    'array',
                    'min:1',
                ],
                'rates.*' => [
                    'nullable',
                    'numeric',
                    'gt:0',
                    'lte:100',
                ],
            ]
        )->validate();

        $submitted = collect($validated['rates'] ?? [])
            ->filter(
                fn ($rate) =>
                    $rate !== null
                    && $rate !== ''
            );

        if ($submitted->isEmpty()) {
            return back()->withErrors([
                'rates' =>
                    'Enter at least one Revenue Rate.',
            ]);
        }

        $allowedLabelIds = DB::table('report_rows')
            ->where(
                'report_import_id',
                $reportImport->id
            )
            ->where(
                'mapping_status',
                'mapped'
            )
            ->where(
                'revenue_owner_type',
                'label'
            )
            ->where(
                'collected_revenue',
                '>',
                0
            )
            ->where(function ($query) {
                $query
                    ->whereNull('label_rate')
                    ->orWhere(
                        'label_rate',
                        '<=',
                        0
                    );
            })
            ->whereNotNull('revenue_owner_id')
            ->distinct()
            ->pluck('revenue_owner_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $allowed = array_fill_keys(
            $allowedLabelIds,
            true
        );

        $saved = 0;

        DB::transaction(
            function () use (
                $submitted,
                $allowed,
                $recalculator,
                &$saved
            ): void {
                foreach ($submitted as $labelId => $rate) {
                    $labelId = (int) $labelId;

                    abort_unless(
                        isset($allowed[$labelId]),
                        422,
                        'Submitted label is not an unresolved rate blocker for this import.'
                    );

                    $label = \App\Models\Core\Label::query()
                        ->whereKey($labelId)
                        ->lockForUpdate()
                        ->first();

                    abort_if(
                        !$label,
                        422,
                        'Revenue label was not found.'
                    );

                    $label->revenue_share_percentage =
                        round((float) $rate, 4);

                    $label->save();

                    /*
                     * Authoritative recalculation service only mutates
                     * review_pending report imports.
                     */
                    $recalculator->recalculateForLabel(
                        $label
                    );

                    $saved++;
                }
            }
        );

        return back()->with(
            'success',
            $saved.' Revenue Rate'.
            ($saved === 1 ? '' : 's').
            ' saved and pending financial rows recalculated.'
        );
    }


    /*
     * MIXXTUNE_REPORT_IMPORT_REDETECT_UNMAPPED_V1
     *
     * Re-runs canonical catalogue ISRC detection for only
     * currently unmapped rows of one review_pending import.
     *
     * No wallet posting.
     * No publication.
     * Approved/published snapshots are immutable.
     */
    public function reDetectUnmapped(
        \Illuminate\Http\Request $request,
        \App\Models\Reports\ReportImport $reportImport,
        \App\Services\V2\CatalogueOwnershipService $ownership,
        \App\Services\V2\ReportEarningsRecalculationService $earnings
    ) {
        abort_unless(
            $request->user()?->role === 'super_admin',
            403
        );

        abort_unless(
            $reportImport->financial_status === 'review_pending',
            422,
            'Only review_pending imports can be refreshed.'
        );

        abort_unless(
            in_array(
                $reportImport->status,
                [
                    'completed',
                    'completed_with_errors',
                ],
                true
            ),
            422,
            'Import processing must be completed before refresh.'
        );

        $before = \Illuminate\Support\Facades\DB::table(
            'report_rows'
        )
            ->where(
                'report_import_id',
                $reportImport->id
            )
            ->where(function ($query) {
                $query
                    ->whereNull('mapping_status')
                    ->orWhere(
                        'mapping_status',
                        'unmapped'
                    );
            })
            ->count();

        $result = $ownership->remapReports(
            true,
            null,
            (int) $reportImport->id
        );

        /*
         * Mapping changes ownership first.
         * Recalculate commercial earnings only for owners
         * touched by this import. The recalculation service
         * itself is protected by review_pending snapshot lock.
         */
        $owners = \Illuminate\Support\Facades\DB::table(
            'report_rows'
        )
            ->where(
                'report_import_id',
                $reportImport->id
            )
            ->where(
                'mapping_status',
                'mapped'
            )
            ->whereNotNull('revenue_owner_id')
            ->select(
                'revenue_owner_type',
                'revenue_owner_id'
            )
            ->distinct()
            ->get();

        foreach ($owners as $owner) {
            if (
                $owner->revenue_owner_type === 'label'
            ) {
                $label =
                    \App\Models\Core\Label::query()
                        ->find(
                            (int) $owner->revenue_owner_id
                        );

                if ($label) {
                    $earnings->recalculateForLabelInImport(
                        $label,
                        (int) $reportImport->id
                    );
                }
            } elseif (
                $owner->revenue_owner_type === 'artist'
            ) {
                $artist =
                    \App\Models\Core\Artist::query()
                        ->find(
                            (int) $owner->revenue_owner_id
                        );

                if ($artist) {
                    $earnings->recalculateForArtistInImport(
                        $artist,
                        (int) $reportImport->id
                    );
                }
            }
        }

        $after = \Illuminate\Support\Facades\DB::table(
            'report_rows'
        )
            ->where(
                'report_import_id',
                $reportImport->id
            )
            ->where(function ($query) {
                $query
                    ->whereNull('mapping_status')
                    ->orWhere(
                        'mapping_status',
                        'unmapped'
                    );
            })
            ->count();

        $newlyMapped = max(
            0,
            $before - $after
        );

        return back()->with(
            'success',
            'Catalogue refresh complete: '.
                number_format($newlyMapped).
                ' row(s) newly mapped, '.
                number_format($after).
                ' row(s) still unmapped. '.
                'No wallet or publication posting was performed.'
        );
    }


    public function approveAndSchedule(
        Request $request,
        ReportImport $reportImport,
        PermissionService $permissions
    ): RedirectResponse {
        $role = $permissions->role(
            $request->user()
        );

        abort_unless(
            $role === 'super_admin',
            403,
            'Super Admin access required.'
        );

        $validated = validator(
            $request->all(),
            [
                'publish_at' => [
                    'required',
                    'date',
                    'after_or_equal:today',
                ],
                'review_note' => [
                    'nullable',
                    'string',
                    'max:2000',
                ],
            ]
        )->validate();

        if (
            !in_array(
                (string) $reportImport->status,
                [
                    'completed',
                    'completed_with_errors',
                ],
                true
            )
        ) {
            return back()->withErrors([
                'approval' =>
                    'Import processing must be complete before financial approval.',
            ]);
        }

        if (
            in_array(
                (string) $reportImport->financial_status,
                [
                    'approved_scheduled',
                    'published',
                ],
                true
            )
        ) {
            return back()->withErrors([
                'approval' =>
                    'This revenue import has already been approved.',
            ]);
        }

        $base = DB::table('report_rows')
            ->where(
                'report_import_id',
                $reportImport->id
            );

        $rowCount = (clone $base)->count();

        $mappedRows = (clone $base)
            ->where(
                'mapping_status',
                'mapped'
            )
            ->count();

        $unmappedRows = (clone $base)
            ->where(function ($query) {
                $query
                    ->whereNull('mapping_status')
                    ->orWhere(
                        'mapping_status',
                        '!=',
                        'mapped'
                    );
            })
            ->count();

        $unmappedRevenue = round(
            (float) (clone $base)
                ->where(function ($query) {
                    $query
                        ->whereNull('mapping_status')
                        ->orWhere(
                            'mapping_status',
                            '!=',
                            'mapped'
                        );
                })
                ->sum('collected_revenue'),
            8
        );

        $missingRateRows = (clone $base)
            ->where(
                'mapping_status',
                'mapped'
            )
            ->where(
                'collected_revenue',
                '>',
                0
            )
            ->where(function ($query) {
                $query
                    ->whereNull('label_rate')
                    ->orWhere(
                        'label_rate',
                        '<=',
                        0
                    );
            })
            ->count();

        $missingRateRevenue = round(
            (float) (clone $base)
                ->where(
                    'mapping_status',
                    'mapped'
                )
                ->where(
                    'collected_revenue',
                    '>',
                    0
                )
                ->where(function ($query) {
                    $query
                        ->whereNull('label_rate')
                        ->orWhere(
                            'label_rate',
                            '<=',
                            0
                        );
                })
                ->sum('collected_revenue'),
            8
        );

        $invalidEarningsRows = (clone $base)
            ->where(
                'mapping_status',
                'mapped'
            )
            ->where(
                'collected_revenue',
                '>',
                0
            )
            ->whereNull('earnings')
            ->count();

        /*
         * MIXXTUNE_CURRENCY_APPROVAL_GATE
         *
         * Every mapped financial row must have a
         * frozen currency before approval.
         */
        $missingCurrencyRows =
            DB::table('report_rows')
                ->where(
                    'report_import_id',
                    $reportImport->id
                )
                ->where(
                    'mapping_status',
                    'mapped'
                )
                ->where(function ($query) {
                    $query
                        ->whereNull('currency')
                        ->orWhere(
                            'currency',
                            ''
                        );
                })
                ->count();

        abort_if(
            $missingCurrencyRows > 0,
            422,
            'Approval blocked: '
            .$missingCurrencyRows
            .' mapped financial rows '
            .'do not have a resolved currency.'
        );


        /*
         * MIXXTUNE_FINANCIAL_OWNER_APPROVAL_GATE
         *
         * Every mapped revenue owner must resolve to a real,
         * active User before an import can enter the financial
         * publication lifecycle.
         */
        $invalidLabelOwnerRows =
            DB::table('report_rows as rr')
                ->leftJoin(
                    'labels as financial_label',
                    'financial_label.id',
                    '=',
                    'rr.revenue_owner_id'
                )
                ->leftJoin(
                    'users as financial_user',
                    'financial_user.id',
                    '=',
                    'financial_label.user_id'
                )
                ->where(
                    'rr.report_import_id',
                    $reportImport->id
                )
                ->where(
                    'rr.mapping_status',
                    'mapped'
                )
                ->where(
                    'rr.revenue_owner_type',
                    'label'
                )
                /*
                 * W151: a mapped label with NO owner user yet is allowed through
                 * - the publisher holds that revenue as unclaimed
                 * (owner_user_missing) and credits it once the owner account
                 * exists. We still block when the label record is missing, or a
                 * user IS linked but is missing / not active (the publisher
                 * cannot safely hold or credit those).
                 */
                ->where(function ($query) {
                    $query
                        ->whereNull('financial_label.id')
                        ->orWhere(function ($linked) {
                            $linked
                                ->whereNotNull('financial_label.user_id')
                                /* W263 MIXXTUNE_INACTIVE_OWNER_HOLD: a linked account that is not active
                                   (pending / suspended) no longer blocks approval - the publisher holds its
                                   revenue (owner_user_inactive) until the account is active. Only a linked
                                   user whose record is gone still blocks. */
                                ->whereNull('financial_user.id');
                        });
                })
                ->count();

        $invalidArtistOwnerRows =
            DB::table('report_rows as rr')
                ->leftJoin(
                    'artists as financial_artist',
                    'financial_artist.id',
                    '=',
                    'rr.revenue_owner_id'
                )
                ->leftJoin(
                    'users as financial_user',
                    'financial_user.id',
                    '=',
                    'financial_artist.user_id'
                )
                ->where(
                    'rr.report_import_id',
                    $reportImport->id
                )
                ->where(
                    'rr.mapping_status',
                    'mapped'
                )
                ->where(
                    'rr.revenue_owner_type',
                    'artist'
                )
                /* W151: same unclaimed-hold allowance as labels above. */
                ->where(function ($query) {
                    $query
                        ->whereNull('financial_artist.id')
                        ->orWhere(function ($linked) {
                            $linked
                                ->whereNotNull('financial_artist.user_id')
                                /* W263 MIXXTUNE_INACTIVE_OWNER_HOLD: a linked account that is not active
                                   (pending / suspended) no longer blocks approval - the publisher holds its
                                   revenue (owner_user_inactive) until the account is active. Only a linked
                                   user whose record is gone still blocks. */
                                ->whereNull('financial_user.id');
                        });
                })
                ->count();

        $unsupportedOwnerRows =
            DB::table('report_rows')
                ->where(
                    'report_import_id',
                    $reportImport->id
                )
                ->where(
                    'mapping_status',
                    'mapped'
                )
                ->where(function ($query) {
                    $query
                        ->whereNull('revenue_owner_type')
                        ->orWhereNull('revenue_owner_id')
                        ->orWhereNotIn(
                            'revenue_owner_type',
                            ['label', 'artist']
                        );
                })
                ->count();

        $invalidFinancialOwnerRows =
            $invalidLabelOwnerRows
            + $invalidArtistOwnerRows
            + $unsupportedOwnerRows;

        if ($invalidFinancialOwnerRows > 0) {
            return back()->withErrors([
                'approval' =>
                    'Approval blocked: '
                    .number_format(
                        $invalidFinancialOwnerRows
                    )
                    .' mapped rows do not resolve to a valid '
                    .'financial-owner user. Label rows: '
                    .number_format(
                        $invalidLabelOwnerRows
                    )
                    .'; Artist rows: '
                    .number_format(
                        $invalidArtistOwnerRows
                    )
                    .'; Unsupported owner rows: '
                    .number_format(
                        $unsupportedOwnerRows
                    )
                    .'.',
            ]);
        }

        if ($rowCount <= 0) {
            return back()->withErrors([
                'approval' =>
                    'This import has no stored revenue rows.',
            ]);
        }

        if ($unmappedRows > 0) {
            return back()->withErrors([
                'approval' =>
                    'Approval blocked: '.
                    number_format($unmappedRows).
                    ' rows are not mapped. Unmapped Collected Revenue: '.
                    number_format($unmappedRevenue, 8, '.', '').
                    '.',
            ]);
        }

        if ($missingRateRows > 0) {
            return back()->withErrors([
                'approval' =>
                    'Approval blocked: '.
                    number_format($missingRateRows).
                    ' positive-revenue mapped rows have a missing or zero commercial rate. Collected Revenue affected: '.
                    number_format($missingRateRevenue, 8, '.', '').
                    '.',
            ]);
        }

        if ($invalidEarningsRows > 0) {
            return back()->withErrors([
                'approval' =>
                    'Approval blocked: '.
                    number_format($invalidEarningsRows).
                    ' mapped positive-revenue rows do not have calculated earnings.',
            ]);
        }

        $collectedRevenue = round(
            (float) (clone $base)
                ->sum('collected_revenue'),
            8
        );

        $earnings = round(
            (float) (clone $base)
                ->where(
                    'mapping_status',
                    'mapped'
                )
                ->sum('earnings'),
            8
        );

        /* MIXXTUNE_TWO_STEP_ACTIONS_V1: e-mailed code before a report is approved for payout. */
        app(\App\Services\V2\ActionOtpGuard::class)->require(
            $request->user(),
            'report.approve:'.$reportImport->id,
            'approve revenue report #'.$reportImport->id.' for payout'
        );

        DB::transaction(
            function () use (
                $reportImport,
                $request,
                $validated,
                $rowCount,
                $mappedRows,
                $unmappedRows,
                $collectedRevenue,
                $earnings
            ): void {
                $locked = ReportImport::query()
                    ->whereKey($reportImport->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (
                    in_array(
                        (string) $locked->financial_status,
                        [
                            'approved_scheduled',
                            'published',
                        ],
                        true
                    )
                ) {
                    throw new \RuntimeException(
                        'Revenue import was already approved.'
                    );
                }

                $locked->update([
                    'financial_status' =>
                        'approved_scheduled',

                    'publish_at' =>
                        $validated['publish_at'],

                    'reviewed_at' =>
                        now(),

                    'reviewed_by' =>
                        $request->user()->id,

                    'approved_at' =>
                        now(),

                    'approved_by' =>
                        $request->user()->id,

                    'review_row_count' =>
                        $rowCount,

                    'review_mapped_rows' =>
                        $mappedRows,

                    'review_unmapped_rows' =>
                        $unmappedRows,

                    'review_collected_revenue' =>
                        $collectedRevenue,

                    'review_earnings' =>
                        $earnings,

                    'review_note' =>
                        $validated['review_note']
                        ?? null,
                ]);
            }
        );

        /* MIXXTUNE_FINANCE_SAFETY_V1 */
        \App\Services\V2\FinanceAudit::log(
            'finance.report_approved',
            'Revenue report #'.$reportImport->id.' approved; publication scheduled for '.$validated['publish_at'].'.',
            [
                'report_import_id' => $reportImport->id,
                'publish_at' => $validated['publish_at'],
                'rows' => $rowCount,
                'mapped_rows' => $mappedRows,
                'unmapped_rows' => $unmappedRows,
                'collected_revenue' => $collectedRevenue,
                'earnings' => $earnings,
                'review_note' => $validated['review_note'] ?? null,
            ],
            $reportImport
        );

        return back()->with(
            'success',
            'Financial review approved. Revenue is scheduled for publication on the selected date.'
        );
    }

    /**
     * W142 (Wave B): edit one imported row's ISRC / names, then re-map + recalc.
     * Allowed only before the report is approved or published.
     */
    public function updateRow(
        Request $request,
        ReportImport $reportImport,
        \App\Models\Reports\ReportRow $row,
        PermissionService $permissions,
        ReportImportService $importer
    ): RedirectResponse {
        $role = $permissions->role($request->user());

        abort_unless(
            in_array($role, ['admin', 'super_admin'], true),
            403,
            'Admin access required.'
        );

        abort_unless(
            (int) $row->report_import_id === (int) $reportImport->id,
            404
        );

        $status = $reportImport->financial_status ?? 'review_pending';

        if (in_array($status, ['approved_scheduled', 'published'], true)) {
            return back()->withErrors([
                'row' => 'This report is already approved or published - its rows can no longer be edited.',
            ]);
        }

        $request->validate([
            'isrc' => ['nullable', 'string', 'max:64'],
            'track_title' => ['nullable', 'string', 'max:255'],
            'track_artist' => ['nullable', 'string', 'max:255'],
            'album_title' => ['nullable', 'string', 'max:255'],
            'album_artist' => ['nullable', 'string', 'max:255'],
            'label_name' => ['nullable', 'string', 'max:255'],
            'upc' => ['nullable', 'string', 'max:64'],
        ]);

        /* update only the fields the editor actually sent */
        foreach (['isrc', 'track_title', 'track_artist', 'album_title', 'album_artist', 'label_name', 'upc'] as $field) {
            if ($request->has($field)) {
                $value = $request->input($field);
                $row->{$field} = is_string($value) ? trim($value) : $value;
            }
        }

        $row->save();

        /* re-run the exact same ownership + earnings resolution the import uses */
        $importer->remapRow($row);

        return back()->with('success', 'Row updated and re-mapped.');
    }

    public function update(
        Request $request,
        ReportImport $reportImport,
        PermissionService $permissions
    ): RedirectResponse {

        /*
         * MIXXTUNE_APPROVED_IMPORT_IMMUTABILITY_UPDATE
         *
         * Once Final Financial Review is approved, the import
         * becomes an immutable financial snapshot.
         *
         * Mapping/rates/calculations must not be changed or the
         * batch deleted after approval.
         */
        if (
            in_array(
                (string) $reportImport->financial_status,
                [
                    'approved_scheduled',
                    'published',
                ],
                true
            )
        ) {
            return back()->withErrors([
                'financial_status' =>
                    'Approved or published revenue imports are locked and cannot be modified.',
            ]);
        }

        $role = $permissions->role(
            $request->user()
        );

        abort_unless(
            in_array(
                $role,
                ['admin', 'super_admin'],
                true
            ),
            403,
            'Admin access required.'
        );

        $validated = validator(
            $request->all(),
            [
                'reporting_month' => [
                    'required',
                    'date_format:Y-m',
                ],
            ]
        )->validate();

        DB::transaction(
            function () use ($reportImport, $validated): void {
                $reportImport->update([
                    'reporting_month' =>
                        $validated['reporting_month'],
                ]);

                DB::table('report_rows')
                    ->where(
                        'report_import_id',
                        $reportImport->id
                    )
                    ->update([
                        'reporting_month' =>
                            $validated['reporting_month'],
                        'updated_at' => now(),
                    ]);
            }
        );

        return back()->with(
            'success',
            'Reporting month updated successfully.'
        );
    }

    /**
     * W162: change a report's reporting month EVERYWHERE it shows (card,
     * statements, wallets, analytics) without changing any amount. Works for a
     * published report too (re-points its allocations/postings to the new-month
     * statement and recomputes both). Major operation -> e-mail OTP first.
     */
    public function changeMonth(
        Request $request,
        ReportImport $reportImport,
        PermissionService $permissions,
        \App\Services\V2\ReportMonthChangeService $mover
    ): RedirectResponse {
        $role = $permissions->role($request->user());

        abort_unless(
            in_array($role, ['admin', 'super_admin'], true),
            403,
            'Admin access required.'
        );

        $validated = validator(
            $request->all(),
            [
                'reporting_month' => ['required', 'date_format:Y-m'],
            ]
        )->validate();

        $newMonth = $validated['reporting_month'];
        $oldMonth = (string) $reportImport->reporting_month;

        if ($newMonth === $oldMonth) {
            return back()->with('success', 'Reporting month is already '.$newMonth.'.');
        }

        // Major operation: confirm with an e-mailed code before anything is saved.
        app(\App\Services\V2\ActionOtpGuard::class)->require(
            $request->user(),
            'report.change_month:'.$reportImport->id,
            'change report month from '.$oldMonth.' to '.$newMonth
        );

        try {
            $result = $mover->move($reportImport, $newMonth, (int) optional($request->user())->id);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['reporting_month' => $e->getMessage()]);
        }

        return back()->with(
            'success',
            'Reporting month changed from '.$oldMonth.' to '.$newMonth
                .($result['published'] ? ' (published report moved; wallet balances unchanged).' : '.')
        );
    }

    public function destroy(
        Request $request,
        ReportImport $reportImport,
        PermissionService $permissions
    ): RedirectResponse {

        /*
         * MIXXTUNE_APPROVED_IMPORT_IMMUTABILITY_DESTROY
         *
         * Once Final Financial Review is approved, the import
         * becomes an immutable financial snapshot.
         *
         * Mapping/rates/calculations must not be changed or the
         * batch deleted after approval.
         */
        if (
            in_array(
                (string) $reportImport->financial_status,
                [
                    'approved_scheduled',
                    'published',
                ],
                true
            )
        ) {
            return back()->withErrors([
                'financial_status' =>
                    'Approved or published revenue imports are locked and cannot be modified.',
            ]);
        }

        $role = $permissions->role(
            $request->user()
        );

        abort_unless(
            in_array(
                $role,
                ['admin', 'super_admin'],
                true
            ),
            403,
            'Admin access required.'
        );

        $hasRoyaltyAllocations =
            DB::table('royalty_allocations')
                ->join(
                    'report_rows',
                    'report_rows.id',
                    '=',
                    'royalty_allocations.report_row_id'
                )
                ->where(
                    'report_rows.report_import_id',
                    $reportImport->id
                )
                ->exists();

        if ($hasRoyaltyAllocations) {
            return back()->withErrors([
                'delete' =>
                    'This report cannot be deleted because royalty allocations already exist.',
            ]);
        }

        $storedPath = $reportImport->stored_path;
        $errorPath = $reportImport->error_file_path;

        /* MIXXTUNE_FINANCE_SAFETY_V1 */
        \App\Services\V2\FinanceAudit::log(
            'finance.report_deleted',
            'Revenue report #'.$reportImport->id.' deleted.',
            [],
            $reportImport,
            \App\Services\V2\FinanceAudit::pick($reportImport, ['id', 'original_filename', 'reporting_month', 'financial_status', 'status', 'row_count'])
        );

        DB::transaction(
            function () use ($reportImport): void {
                $reportImport->delete();
            }
        );

        if ($storedPath) {
            Storage::disk('local')->delete($storedPath);
        }

        if ($errorPath) {
            Storage::disk('local')->delete($errorPath);
        }

        return back()->with(
            'success',
            'Report deleted successfully.'
        );
    }


    public function download(
        Request $request,
        ReportImport $reportImport,
        PermissionService $permissions
    ) {
        $role = $permissions->role(
            $request->user()
        );

        abort_unless(
            in_array(
                $role,
                [
                    'admin',
                    'super_admin',
                ],
                true
            ),
            403,
            'Admin access required.'
        );

        abort_if(
            empty($reportImport->stored_path),
            404,
            'Report file not found.'
        );

        abort_unless(
            Storage::disk('local')->exists(
                $reportImport->stored_path
            ),
            404,
            'Report file not found.'
        );

        $extension = pathinfo(
            $reportImport->stored_path,
            PATHINFO_EXTENSION
        );

        $downloadName =
            trim(
                (string) $reportImport->original_filename
            );

        if ($downloadName === '') {
            $downloadName =
                'report-'.$reportImport->id.
                ($extension ? '.'.$extension : '');
        }

        return Storage::disk('local')->download(
            $reportImport->stored_path,
            $downloadName
        );
    }

}
