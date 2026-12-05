import {
    Head,
    router,
} from '@inertiajs/react';

import {
    ArrowLeft,
    ArrowRight,
    Download,
    Search,
} from 'lucide-react';

import {
    useEffect,
    useState,
} from 'react';

import PanelLayout from '@/V2/Shared/Layouts/PanelLayout';
import countryName from '@/V2/Shared/countryName';

const numberFormatter = new Intl.NumberFormat(
    'en-IN',
    {
        maximumFractionDigits: 4,
    }
);

function formatNumber(value) {
    const number = Number(value ?? 0);

    return Number.isFinite(number)
        ? numberFormatter.format(number)
        : '0';
}

function formatRate(value) {
    const number = Number(value);

    if (!Number.isFinite(number)) {
        return '—';
    }

    return `${formatNumber(number * 100)}%`;
}

/* W152: show the scheduled-publish date in plain words (e.g. "12 Nov 2026")
   instead of the raw ISO timestamp. Parsed from the YYYY-MM-DD part so the
   calendar date never shifts with the time zone. */
const PUBLISH_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

function formatPublishDate(value) {
    if (!value) {
        return '—';
    }

    const match = String(value).match(/^(\d{4})-(\d{2})-(\d{2})/);

    if (!match) {
        return String(value);
    }

    const [, year, month, day] = match;

    return `${parseInt(day, 10)} ${PUBLISH_MONTHS[parseInt(month, 10) - 1]} ${year}`;
}

function statusClass(status) {
    const value = String(status || '').toLowerCase();

    if (value === 'mapped') {
        return 'bg-emerald-50 text-emerald-700 ring-emerald-200';
    }

    if (
        value === 'unmapped' ||
        value === 'missing'
    ) {
        return 'bg-amber-50 text-amber-700 ring-amber-200';
    }

    if (
        value === 'conflict' ||
        value === 'failed'
    ) {
        return 'bg-red-50 text-red-700 ring-red-200';
    }

    return 'bg-slate-100 text-slate-600 ring-slate-200';
}

export default function ImportShow({
    role = 'admin',
    reportImport = {},
    rows = {},
    summary = {},
    mappingCounts = [],
    financialReview = {},
    missingRateLabels = [],
    filters = {},
    facets = {},
}) {
    /* W145: per-column filters for the Report Rows table + filtered CSV download. */
    const FILTER_KEYS = [
        'search',
        'track_title',
        'track_artist',
        'album_title',
        'album_artist',
        'label_name',
        'isrc',
        'upc',
        'platform',
        'country_code',
        'currency',
        'sale_month',
        'mapping_status',
    ];

    const emptyFilters = () =>
        FILTER_KEYS.reduce((acc, key) => ({ ...acc, [key]: '' }), {});

    const filtersFromProps = () =>
        FILTER_KEYS.reduce(
            (acc, key) => ({ ...acc, [key]: filters[key] || '' }),
            {}
        );

    const [filterForm, setFilterForm] = useState(filtersFromProps);

    const setFilterField = (key, value) =>
        setFilterForm((current) => ({ ...current, [key]: value }));

    /* W146/W147: choose which columns go into the downloaded CSV AND arrange
       their order. Both are remembered per browser, so they become the admin's
       default next time. */
    const EXPORT_COLUMNS = [
        ['reporting_month', 'Reporting Month'],
        ['track_title', 'Track'],
        ['track_artist', 'Artist'],
        ['album_title', 'Album'],
        ['album_artist', 'Album Artist'],
        ['label_name', 'Label'],
        ['isrc', 'ISRC'],
        ['upc', 'UPC'],
        ['platform', 'Platform'],
        ['country_code', 'Country'],
        ['currency', 'Currency'],
        ['cms', 'CMS'],
        ['sale_type', 'Sale Type'],
        ['sale_date', 'Sale Date'],
        ['sale_month', 'Sales Month'],
        ['streams', 'Streams'],
        ['sale_units', 'Units'],
        ['label_rate', 'Applied Rate'],
        ['collected_revenue', 'Collected Revenue'],
        ['earnings', 'Earnings'],
        ['mapping_status', 'Mapping'],
    ];
    const EXPORT_COLUMN_KEYS = EXPORT_COLUMNS.map(([key]) => key);
    const EXPORT_COLUMN_LABEL = Object.fromEntries(EXPORT_COLUMNS);
    const EXPORT_STORAGE_KEY = 'mixxtune.reportExportTemplate';

    /* W148: the download is built slot by slot. A slot = { f: field key, h:
       header text }. f === '' is an empty slot (skipped). The template (which
       field in each slot + its header) is remembered per browser. */
    const defaultSlots = () =>
        EXPORT_COLUMNS.map(([key, label]) => ({ f: key, h: label }));

    const loadExportSlots = () => {
        try {
            const raw = window.localStorage.getItem(EXPORT_STORAGE_KEY);
            if (raw) {
                const saved = JSON.parse(raw);
                if (Array.isArray(saved) && saved.length) {
                    return saved.map((s) => ({
                        f:
                            typeof s?.f === 'string' &&
                            EXPORT_COLUMN_KEYS.includes(s.f)
                                ? s.f
                                : '',
                        h:
                            typeof s?.h === 'string'
                                ? s.h.slice(0, 100)
                                : '',
                    }));
                }
            }
        } catch (e) {
            /* storage unavailable / corrupt - fall back to defaults */
        }

        return defaultSlots();
    };

    const [exportSlots, setExportSlots] = useState(loadExportSlots);
    const [showColumnPicker, setShowColumnPicker] = useState(false);

    useEffect(() => {
        try {
            window.localStorage.setItem(
                EXPORT_STORAGE_KEY,
                JSON.stringify(exportSlots)
            );
        } catch (e) {
            /* ignore storage failures */
        }
    }, [exportSlots]);

    /* slots that actually produce a CSV column (a field is chosen) */
    const activeSlots = exportSlots.filter((s) => s.f !== '');
    const exportColCount = activeSlots.length;

    const slotLabel = (index) =>
        index < 26 ? String.fromCharCode(65 + index) : String(index + 1);

    const setSlotField = (index, field) =>
        setExportSlots((cur) =>
            cur.map((s, i) => {
                if (i === index) {
                    /* auto-fill the header with the field's label while the
                       admin has not typed a custom one */
                    const prevDefault = s.f ? EXPORT_COLUMN_LABEL[s.f] : '';
                    const keepHeader = s.h !== '' && s.h !== prevDefault;

                    return {
                        f: field,
                        h: keepHeader
                            ? s.h
                            : field
                              ? EXPORT_COLUMN_LABEL[field]
                              : '',
                    };
                }

                /* W149: a field lives in only one slot - picking it here clears
                   it from whatever slot held it before (a move, not a copy) */
                if (field !== '' && s.f === field) {
                    return { f: '', h: '' };
                }

                return s;
            })
        );

    const setSlotHeader = (index, header) =>
        setExportSlots((cur) =>
            cur.map((s, i) =>
                i === index ? { ...s, h: header.slice(0, 100) } : s
            )
        );

    const removeSlot = (index) =>
        setExportSlots((cur) =>
            cur.length > 1 ? cur.filter((_, i) => i !== index) : cur
        );

    const addSlot = () =>
        setExportSlots((cur) => [...cur, { f: '', h: '' }]);

    const resetSlots = () => setExportSlots(defaultSlots());

    const [publishAt, setPublishAt] = useState(
        financialReview.publish_at
            ? String(financialReview.publish_at).slice(0, 10)
            : ''
    );

    /* W142 (Wave B): edit a row's ISRC / names, then re-map + recalc */
    const [editRow, setEditRow] = useState(null);
    const canEditRows = ![
        'approved_scheduled',
        'published',
    ].includes(financialReview.financial_status || 'review_pending');

    /* W144: jump straight to the mapping screen (super_admin only) */
    const canMap = role === 'super_admin';
    const unmappedRowCount = Number(
        financialReview.unmapped_rows || 0
    );

    const mapUrl = (isrc) =>
        `/super-admin/unmapped-revenue?report_import_id=${reportImport.id}` +
        (isrc ? `&search=${encodeURIComponent(isrc)}` : '');

    const rowNeedsMapping = (row) =>
        String(row.mapping_status || '').toLowerCase() !== 'mapped' &&
        Boolean(row.isrc);

    const [reviewNote, setReviewNote] = useState(
        financialReview.review_note || ''
    );

    const [approvalProcessing, setApprovalProcessing] =
        useState(false);

    const [approvalError, setApprovalError] =
        useState('');

    useEffect(() => {
        setFilterForm(filtersFromProps());
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [filters]);

    const queryFromForm = () => {
        const query = {};

        FILTER_KEYS.forEach((key) => {
            const value = String(filterForm[key] || '').trim();

            if (value !== '') {
                query[key] = value;
            }
        });

        return query;
    };

    const applyFilters = (event) => {
        if (event) {
            event.preventDefault();
        }

        router.get(
            `/admin/reports/imports/${reportImport.id}/view`,
            queryFromForm(),
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            }
        );
    };

    const clearFilters = () => {
        setFilterForm(emptyFilters());

        router.get(
            `/admin/reports/imports/${reportImport.id}/view`,
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            }
        );
    };

    /* Download matches the table that is actually on screen (the applied
       filters from props), not unsaved edits in the inputs. */
    const exportHref = () => {
        const query = {};

        FILTER_KEYS.forEach((key) => {
            const value = String(filters[key] || '').trim();

            if (value !== '') {
                query[key] = value;
            }
        });

        /* W148: send the full slot template (field + custom header, in order).
           The server writes the CSV exactly like this. Empty -> server falls
           back to all columns with default headers. */
        if (activeSlots.length > 0) {
            query.layout = JSON.stringify(
                activeSlots.map((s) => ({
                    f: s.f,
                    h: (s.h || EXPORT_COLUMN_LABEL[s.f] || '').slice(0, 100),
                }))
            );
        }

        const qs = new URLSearchParams(query).toString();

        return (
            `/admin/reports/imports/${reportImport.id}/rows/export` +
            (qs ? `?${qs}` : '')
        );
    };


    const activeFilterCount = Object.keys(
        (() => {
            const query = {};
            FILTER_KEYS.forEach((key) => {
                if (String(filters[key] || '').trim() !== '') {
                    query[key] = true;
                }
            });
            return query;
        })()
    ).length;

    const financialStatus = String(
        financialReview.financial_status ||
        'review_pending'
    );

    const alreadyApproved = [
        'approved_scheduled',
        'published',
    ].includes(financialStatus);

    const canApprove =
        role === 'super_admin' &&
        Boolean(financialReview.ready) &&
        !alreadyApproved;

    const [revenueRates, setRevenueRates] = useState({});
    const [rateSaving, setRateSaving] = useState(false);
    const [rateError, setRateError] = useState('');

    const saveRevenueRates = (event) => {
        event.preventDefault();

        const rates = Object.fromEntries(
            Object.entries(revenueRates).filter(
                ([, value]) =>
                    value !== ''
                    && value !== null
                    && value !== undefined
            )
        );

        if (Object.keys(rates).length === 0) {
            setRateError(
                'Enter at least one Revenue Rate.'
            );
            return;
        }

        setRateSaving(true);
        setRateError('');

        router.post(
            `/admin/reports/imports/${reportImport.id}/missing-revenue-rates`,
            { rates },
            {
                preserveScroll: true,

                onSuccess: () => {
                    setRevenueRates({});
                    setRateError('');
                },

                onError: (errors) => {
                    setRateError(
                        errors.rates ||
                        'Unable to save Revenue Rates.'
                    );
                },

                onFinish: () => {
                    setRateSaving(false);
                },
            }
        );
    };

    const submitApproval = (event) => {
        event.preventDefault();

        if (!canApprove || approvalProcessing) {
            return;
        }

        if (!publishAt) {
            setApprovalError(
                'Select a publish date before approval.'
            );
            return;
        }

        setApprovalError('');
        setApprovalProcessing(true);

        router.post(
            `/admin/reports/imports/${reportImport.id}/approve-and-schedule`,
            {
                publish_at: publishAt,
                review_note:
                    reviewNote.trim() || null,
            },
            {
                preserveScroll: true,

                onError: (errors) => {
                    if (errors.action_otp) {
                        return; // MIXXTUNE_TWO_STEP_ACTIONS_V1: code box handles it
                    }

                    setApprovalError(
                        errors.approval ||
                        errors.publish_at ||
                        errors.review_note ||
                        'Approval could not be completed.'
                    );
                },

                onFinish: () => {
                    setApprovalProcessing(false);
                },
            }
        );
    };

    const mappingOptions = [
        ...new Set(
            (mappingCounts ?? [])
                .map((item) => item.mapping_status)
                .filter(Boolean)
        ),
    ];

    return (
        <PanelLayout
            role={role}
            title="Report Data"
            subtitle={
                reportImport.original_filename ||
                'Revenue report'
            }
        >
            <Head title="Report Data" />

            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <a
                        href="/admin/reports/imports"
                        className="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        <ArrowLeft size={16} />
                        Back to Imports
                    </a>

                    <a
                        href={`/admin/reports/imports/${reportImport.id}/download`}
                        className="inline-flex items-center gap-2 rounded-xl bg-violet-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-violet-700"
                    >
                        <Download size={16} />
                        Download Original
                    </a>
                </div>

                <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <div className="text-lg font-semibold text-slate-900">
                                {reportImport.original_filename}
                            </div>

                            <div className="mt-1 text-sm text-slate-500">
                                Reporting Month:{' '}
                                {reportImport.reporting_month || '—'}
                                {' · '}
                                Status:{' '}
                                {reportImport.status || '—'}
                            </div>
                        </div>

                        <div className="text-sm text-slate-500">
                            Import #{reportImport.id}
                        </div>
                    </div>

                    <div className="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                        <SummaryCard
                            label="Stored Rows"
                            value={formatNumber(
                                summary.row_count
                            )}
                        />

                        <SummaryCard
                            label="Collected Revenue"
                            value={formatNumber(
                                summary.collected_revenue
                            )}
                        />

                        <SummaryCard
                            label="Earnings"
                            value={formatNumber(
                                summary.earnings
                            )}
                        />

                        <SummaryCard
                            label="Streams"
                            value={formatNumber(
                                summary.streams
                            )}
                        />

                        <SummaryCard
                            label="Sale Units"
                            value={formatNumber(
                                summary.sale_units
                            )}
                        />
                    </div>

                    <div className="mt-5 flex flex-wrap gap-2">
                        {(mappingCounts ?? []).map(
                            (item, index) => (
                                <span
                                    key={
                                        item.mapping_status ??
                                        `blank-${index}`
                                    }
                                    className={`inline-flex rounded-full px-3 py-1 text-xs font-semibold ring-1 ring-inset ${statusClass(
                                        item.mapping_status
                                    )}`}
                                >
                                    {item.mapping_status ||
                                        'No Status'}
                                    :{' '}
                                    {formatNumber(
                                        item.total
                                    )}
                                </span>
                            )
                        )}

                        {(mappingCounts ?? []).length === 0 && (
                            <span className="text-sm text-slate-500">
                                No stored report rows for this import.
                            </span>
                        )}
                    </div>
                </section>

                <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <div className="text-lg font-semibold text-slate-900">
                                Final Financial Review
                            </div>

                            <div className="mt-1 max-w-3xl text-sm text-slate-500">
                                Verify mapping, commercial rates and calculated
                                earnings before scheduling this revenue batch.
                                Approval does not publish revenue or credit
                                wallets immediately.
                            </div>
                        </div>

                        <span
                            className={[
                                'inline-flex rounded-full px-3 py-1.5 text-xs font-semibold ring-1 ring-inset',
                                financialStatus === 'published'
                                    ? 'bg-emerald-50 text-emerald-700 ring-emerald-200'
                                    : alreadyApproved
                                      ? 'bg-blue-50 text-blue-700 ring-blue-200'
                                      : financialReview.ready
                                        ? 'bg-emerald-50 text-emerald-700 ring-emerald-200'
                                        : 'bg-amber-50 text-amber-700 ring-amber-200',
                            ].join(' ')}
                        >
                            {financialStatus === 'published'
                                ? 'Published'
                                : alreadyApproved
                                  ? 'Approved & Scheduled'
                                  : financialReview.ready
                                    ? 'Ready for Approval'
                                    : 'Review Blocked'}
                        </span>
                    </div>

                    <div className="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <SummaryCard
                            label="Collected Revenue"
                            value={formatNumber(
                                financialReview.collected_revenue
                            )}
                        />

                        <SummaryCard
                            label="Calculated Earnings"
                            value={formatNumber(
                                financialReview.earnings
                            )}
                        />

                        <SummaryCard
                            label="Mapped Rows"
                            value={formatNumber(
                                financialReview.mapped_rows
                            )}
                        />

                        <SummaryCard
                            label="Unmapped Rows"
                            value={formatNumber(
                                financialReview.unmapped_rows
                            )}
                        />
                    </div>

                    <div className="mt-4 grid gap-3 lg:grid-cols-3">
                        <ReviewCheck
                            title="ISRC / Ownership Mapping"
                            ok={
                                Number(
                                    financialReview.unmapped_rows || 0
                                ) === 0
                            }
                            detail={
                                Number(
                                    financialReview.unmapped_rows || 0
                                ) === 0
                                    ? 'All stored rows are mapped.'
                                    : `${formatNumber(
                                          financialReview.unmapped_rows
                                      )} rows unresolved · ${formatNumber(
                                          financialReview.unmapped_revenue
                                      )} Collected Revenue`
                            }
                        />

                        <ReviewCheck
                            title="Commercial Revenue Rate"
                            ok={
                                Number(
                                    financialReview.missing_rate_rows || 0
                                ) === 0
                            }
                            detail={
                                Number(
                                    financialReview.missing_rate_rows || 0
                                ) === 0
                                    ? 'No positive-revenue mapped rows have a missing rate.'
                                    : `${formatNumber(
                                          financialReview.missing_rate_rows
                                      )} rows blocked · ${formatNumber(
                                          financialReview.missing_rate_revenue
                                      )} Collected Revenue`
                            }
                        />

                        <ReviewCheck
                            title="Earnings Calculation"
                            ok={
                                Number(
                                    financialReview.invalid_earnings_rows || 0
                                ) === 0
                            }
                            detail={
                                Number(
                                    financialReview.invalid_earnings_rows || 0
                                ) === 0
                                    ? 'Mapped positive-revenue rows have calculated earnings.'
                                    : `${formatNumber(
                                          financialReview.invalid_earnings_rows
                                      )} rows are missing calculated earnings.`
                            }
                        />
                    </div>

                    {canMap &&
                        canEditRows &&
                        unmappedRowCount > 0 && (
                            <div className="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-violet-200 bg-violet-50 p-4">
                                <div className="text-sm text-violet-800">
                                    {formatNumber(unmappedRowCount)}{' '}
                                    rows are still unmapped. Map them to
                                    their label / owner — earnings
                                    recalculate automatically afterwards.
                                </div>

                                <a
                                    href={mapUrl()}
                                    className="inline-flex items-center gap-2 whitespace-nowrap rounded-xl bg-violet-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-violet-700"
                                >
                                    Map unmapped rows
                                    <ArrowRight size={16} />
                                </a>
                            </div>
                        )}

                    {role === 'super_admin' &&
                        !alreadyApproved &&
                        (missingRateLabels ?? []).length > 0 && (
                            <div className="mt-6 overflow-hidden rounded-xl border border-amber-200">
                                <div className="flex flex-wrap items-start justify-between gap-3 bg-amber-50 px-5 py-4">
                                    <div>
                                        <div className="font-semibold text-amber-950">
                                            Missing Revenue Rates
                                        </div>

                                        <div className="mt-1 text-sm text-amber-800">
                                            These labels have mapped positive
                                            Collected Revenue but no valid
                                            commercial revenue rate. Set the
                                            label rate before approving this
                                            revenue batch.
                                        </div>
                                    </div>

                                    <div className="rounded-full bg-white px-3 py-1 text-xs font-semibold text-amber-800 ring-1 ring-amber-200">
                                        {formatNumber(
                                            missingRateLabels.length
                                        )}{' '}
                                        labels blocked
                                    </div>
                                </div>

                                <form onSubmit={saveRevenueRates}>
                                    <div className="overflow-x-auto">
                                        <table className="min-w-[1050px] w-full">
                                        <thead className="bg-slate-50">
                                            <tr>
                                                {[
                                                    'Label',
                                                    'Account',
                                                    'Current Rate',
                                                    'Affected Rows',
                                                    'Collected Revenue',
                                                    'Revenue Rate (%)',
                                                    'Action',
                                                ].map(
                                                    (heading) => (
                                                        <th
                                                            key={
                                                                heading
                                                            }
                                                            className="whitespace-nowrap px-4 py-3 text-left text-xs font-semibold uppercase text-slate-500"
                                                        >
                                                            {
                                                                heading
                                                            }
                                                        </th>
                                                    )
                                                )}
                                            </tr>
                                        </thead>

                                        <tbody className="divide-y divide-slate-100 bg-white">
                                            {missingRateLabels.map(
                                                (item) => (
                                                    <tr
                                                        key={
                                                            item.label_id
                                                        }
                                                    >
                                                        <td className="px-4 py-3">
                                                            <div className="font-semibold text-slate-900">
                                                                {item.label_name ||
                                                                    '—'}
                                                            </div>

                                                            <div className="mt-0.5 text-xs text-slate-500">
                                                                Label #
                                                                {
                                                                    item.label_id
                                                                }
                                                            </div>
                                                        </td>

                                                        <td className="px-4 py-3">
                                                            <div className="text-sm text-slate-700">
                                                                {item.user_name ||
                                                                    '—'}
                                                            </div>

                                                            <div className="mt-0.5 text-xs text-slate-500">
                                                                {item.email ||
                                                                    '—'}
                                                            </div>
                                                        </td>

                                                        <td className="px-4 py-3">
                                                            <span className="inline-flex rounded-full bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-700 ring-1 ring-red-200">
                                                                {item.current_rate ===
                                                                null
                                                                    ? 'Missing'
                                                                    : `${formatNumber(
                                                                          item.current_rate
                                                                      )}%`}
                                                            </span>
                                                        </td>

                                                        <td className="whitespace-nowrap px-4 py-3 text-sm text-slate-700">
                                                            {formatNumber(
                                                                item.affected_rows
                                                            )}
                                                        </td>

                                                        <td className="whitespace-nowrap px-4 py-3 text-sm font-semibold text-slate-900">
                                                            {formatNumber(
                                                                item.collected_revenue
                                                            )}
                                                        </td>

                                                        <td className="whitespace-nowrap px-4 py-3">
                                                            <input
                                                                type="number"
                                                                min="0.0001"
                                                                max="100"
                                                                step="0.0001"
                                                                value={
                                                                    revenueRates[
                                                                        item.label_id
                                                                    ] ?? ''
                                                                }
                                                                onChange={(event) =>
                                                                    setRevenueRates(
                                                                        (current) => ({
                                                                            ...current,
                                                                            [item.label_id]:
                                                                                event.target.value,
                                                                        })
                                                                    )
                                                                }
                                                                placeholder="e.g. 80"
                                                                className="w-32 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                                            />
                                                        </td>

                                                        <td className="whitespace-nowrap px-4 py-3">
                                                            {item.user_id ? (
                                                                <a
                                                                    href={`/admin/users/${item.user_id}/edit`}
                                                                    target="_blank"
                                                                    rel="noreferrer"
                                                                    className="inline-flex rounded-lg bg-violet-600 px-3 py-2 text-xs font-semibold text-white hover:bg-violet-700"
                                                                >
                                                                    Edit Rate
                                                                </a>
                                                            ) : (
                                                                <span className="text-xs font-semibold text-red-600">
                                                                    No account
                                                                </span>
                                                            )}
                                                        </td>
                                                    </tr>
                                                )
                                            )}
                                        </tbody>
                                    </table>
                                </div>


                                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-amber-200 bg-amber-50/60 px-5 py-4">
                                        <div>
                                            <div className="text-xs text-amber-800">
                                                Enter only confirmed commercial rates.
                                                Blank labels remain blocked.
                                                Saving recalculates review-pending rows automatically.
                                            </div>

                                            {rateError && (
                                                <div className="mt-2 text-xs font-semibold text-red-600">
                                                    {rateError}
                                                </div>
                                            )}
                                        </div>

                                        <button
                                            type="submit"
                                            disabled={rateSaving}
                                            className={[
                                                'rounded-lg px-4 py-2 text-sm font-semibold text-white',
                                                rateSaving
                                                    ? 'cursor-not-allowed bg-slate-300'
                                                    : 'bg-emerald-600 hover:bg-emerald-700',
                                            ].join(' ')}
                                        >
                                            {rateSaving
                                                ? 'Saving...'
                                                : 'Save Entered Rates'}
                                        </button>
                                    </div>
                                </form>
                            </div>
                        )}

                    {!alreadyApproved &&
                        role === 'super_admin' && (
                            <form
                                onSubmit={submitApproval}
                                className="mt-6 border-t border-slate-200 pt-6"
                            >
                                <div className="grid gap-5 lg:grid-cols-[280px_minmax(0,1fr)]">
                                    <div>
                                        <label className="block text-sm font-semibold text-slate-700">
                                            Publish Date
                                        </label>

                                        <input
                                            type="date"
                                            value={publishAt}
                                            onChange={(event) =>
                                                setPublishAt(
                                                    event.target.value
                                                )
                                            }
                                            min={
                                                new Date()
                                                    .toISOString()
                                                    .slice(0, 10)
                                            }
                                            className="mt-2 w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                                        />

                                        <div className="mt-2 text-xs text-slate-500">
                                            Users must not receive this batch
                                            before this date.
                                        </div>
                                    </div>

                                    <div>
                                        <label className="block text-sm font-semibold text-slate-700">
                                            Review Note
                                        </label>

                                        <textarea
                                            value={reviewNote}
                                            onChange={(event) =>
                                                setReviewNote(
                                                    event.target.value
                                                )
                                            }
                                            rows={3}
                                            maxLength={2000}
                                            placeholder="Optional internal review note..."
                                            className="mt-2 w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                                        />
                                    </div>
                                </div>

                                {!financialReview.ready && (
                                    <div className="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                                        Approval is blocked until all revenue
                                        rows are mapped, all positive mapped
                                        revenue has a valid commercial rate,
                                        and earnings calculation is complete.
                                    </div>
                                )}

                                {approvalError && (
                                    <div className="mt-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
                                        {approvalError}
                                    </div>
                                )}

                                <div className="mt-5 flex flex-wrap items-center justify-between gap-3">
                                    <div className="text-xs text-slate-500">
                                        Approving freezes the current financial
                                        review totals and schedules the batch.
                                        It does not credit wallets now.
                                    </div>

                                    <button
                                        type="submit"
                                        disabled={
                                            !canApprove ||
                                            approvalProcessing
                                        }
                                        className={[
                                            'rounded-xl px-5 py-2.5 text-sm font-semibold text-white',
                                            canApprove &&
                                            !approvalProcessing
                                                ? 'bg-emerald-600 hover:bg-emerald-700'
                                                : 'cursor-not-allowed bg-slate-300',
                                        ].join(' ')}
                                    >
                                        {approvalProcessing
                                            ? 'Approving...'
                                            : 'Approve & Schedule'}
                                    </button>
                                </div>
                            </form>
                        )}

                    {alreadyApproved && (
                        <div className="mt-6 rounded-xl border border-blue-200 bg-blue-50 p-4">
                            <div className="text-sm font-semibold text-blue-900">
                                Financial review approved
                            </div>

                            <div className="mt-1 text-sm text-blue-700">
                                Scheduled publish:{' '}
                                {formatPublishDate(financialReview.publish_at)}
                            </div>

                            {financialReview.review_note && (
                                <div className="mt-2 text-sm text-blue-700">
                                    Review note:{' '}
                                    {financialReview.review_note}
                                </div>
                            )}
                        </div>
                    )}
                </section>

                <form
                    onSubmit={applyFilters}
                    className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
                >
                    <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <div className="text-sm font-semibold text-slate-900">
                            Filter rows
                            {activeFilterCount > 0 && (
                                <span className="ml-2 rounded-full bg-violet-100 px-2 py-0.5 text-xs font-semibold text-violet-700">
                                    {activeFilterCount} active
                                </span>
                            )}
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                onClick={() =>
                                    setShowColumnPicker((v) => !v)
                                }
                                className="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                                style={{ display: 'none' }} /* W268 MIXXTUNE_REPORT_CSV_STANDARD: the file always has the standard layout */
                                title="Choose which columns are included in the CSV"
                            >
                                Columns ({exportColCount})
                                <span className="text-xs text-slate-400">
                                    {showColumnPicker ? '▲' : '▼'}
                                </span>
                            </button>

                            {exportColCount === 0 ? (
                                <span
                                    className="inline-flex cursor-not-allowed items-center gap-2 rounded-xl border border-slate-200 bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-400"
                                    title="Pick at least one column to download"
                                >
                                    <Download size={16} />
                                    Download filtered rows (CSV)
                                </span>
                            ) : (
                                <a
                                    href={exportHref()}
                                    className="inline-flex items-center gap-2 rounded-xl border border-emerald-300 bg-emerald-50 px-4 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-100"
                                    title="Download exactly the rows shown below (all applied filters) in the standard report layout (16 columns, separated by ;)"
                                >
                                    <Download size={16} />
                                    Download filtered rows (CSV)
                                </a>
                            )}
                        </div>
                    </div>

                    {showColumnPicker && (
                        <div className="mb-3 rounded-xl border border-slate-200 bg-slate-50 p-4">
                            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                <div className="text-xs font-semibold text-slate-600">
                                    Download layout — slot by slot
                                </div>
                                <div className="flex gap-3 text-xs font-semibold">
                                    <button
                                        type="button"
                                        onClick={addSlot}
                                        className="text-violet-600 hover:underline"
                                    >
                                        + Add column
                                    </button>
                                    <button
                                        type="button"
                                        onClick={resetSlots}
                                        className="text-slate-500 hover:underline"
                                    >
                                        Reset
                                    </button>
                                </div>
                            </div>

                            <div className="space-y-1.5">
                                {exportSlots.map((slot, index) => (
                                    <div
                                        key={index}
                                        className="flex flex-wrap items-center gap-2 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5"
                                    >
                                        <span className="w-6 text-center text-xs font-semibold tabular-nums text-slate-400">
                                            {slotLabel(index)}
                                        </span>

                                        <select
                                            value={slot.f}
                                            onChange={(event) =>
                                                setSlotField(
                                                    index,
                                                    event.target.value
                                                )
                                            }
                                            className="h-9 min-w-[150px] flex-1 rounded-lg border border-slate-300 bg-white px-2 text-sm"
                                            title="Which report field goes in this slot"
                                        >
                                            <option value="">— empty —</option>
                                            {EXPORT_COLUMNS.map(
                                                ([key, label]) => (
                                                    <option
                                                        key={key}
                                                        value={key}
                                                    >
                                                        {label}
                                                    </option>
                                                )
                                            )}
                                        </select>

                                        <input
                                            type="text"
                                            value={slot.h}
                                            onChange={(event) =>
                                                setSlotHeader(
                                                    index,
                                                    event.target.value
                                                )
                                            }
                                            disabled={slot.f === ''}
                                            placeholder="Header name in the file"
                                            className="h-9 min-w-[150px] flex-1 rounded-lg border border-slate-300 px-2 text-sm disabled:bg-slate-100 disabled:text-slate-400"
                                            title="The column heading written into the CSV"
                                        />

                                        <button
                                            type="button"
                                            onClick={() => removeSlot(index)}
                                            disabled={exportSlots.length <= 1}
                                            className="rounded px-2 py-1 text-sm font-semibold text-slate-400 hover:bg-slate-100 hover:text-red-600 disabled:opacity-30"
                                            title="Remove this slot"
                                        >
                                            ✕
                                        </button>
                                    </div>
                                ))}
                            </div>

                            <div className="mt-2 text-xs text-slate-500">
                                For each slot (A, B, C …) pick which report field
                                goes there and type the header name you want in
                                the file. Choosing a field moves it here from any
                                other slot. Set a slot to “— empty —” to skip it,
                                or “+ Add column” for an extra one. This layout is
                                remembered on this device and used as the default
                                next time.
                            </div>
                        </div>
                    )}

                    <div className="relative">
                        <Search
                            size={17}
                            className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"
                        />

                        <input
                            type="search"
                            value={filterForm.search}
                            onChange={(event) =>
                                setFilterField('search', event.target.value)
                            }
                            placeholder="Search across track, artist, label, ISRC, UPC, platform, country..."
                            className="w-full rounded-xl border border-slate-300 py-2.5 pl-10 pr-3 text-sm"
                        />
                    </div>

                    <div className="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        {[
                            ['track_title', 'Track'],
                            ['track_artist', 'Artist'],
                            ['album_title', 'Album'],
                            ['album_artist', 'Album artist'],
                            ['label_name', 'Label'],
                            ['isrc', 'ISRC'],
                            ['upc', 'UPC'],
                        ].map(([key, label]) => (
                            <label key={key} className="block">
                                <span className="mb-1 block text-xs font-semibold text-slate-600">
                                    {label}
                                </span>
                                <input
                                    type="text"
                                    value={filterForm[key]}
                                    onChange={(event) =>
                                        setFilterField(key, event.target.value)
                                    }
                                    placeholder={`Any ${label.toLowerCase()}`}
                                    className={`h-10 w-full rounded-lg border border-slate-300 px-3 text-sm ${
                                        key === 'isrc' || key === 'upc' ? 'font-mono' : ''
                                    }`}
                                />
                            </label>
                        ))}

                        {[
                            ['platform', 'Platform', facets.platform],
                            ['country_code', 'Country', facets.country_code],
                            ['currency', 'Currency', facets.currency],
                            ['sale_month', 'Sales month', facets.sale_month],
                        ].map(([key, label, options]) => (
                            <label key={key} className="block">
                                <span className="mb-1 block text-xs font-semibold text-slate-600">
                                    {label}
                                </span>
                                <select
                                    value={filterForm[key]}
                                    onChange={(event) =>
                                        setFilterField(key, event.target.value)
                                    }
                                    className="h-10 w-full rounded-lg border border-slate-300 bg-white px-2 text-sm"
                                >
                                    <option value="">All</option>
                                    {(options || []).map((opt) => (
                                        <option key={opt} value={opt}>
                                            {key === 'country_code' ? countryName(opt) : opt}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        ))}

                        <label className="block">
                            <span className="mb-1 block text-xs font-semibold text-slate-600">
                                Mapping
                            </span>
                            <select
                                value={filterForm.mapping_status}
                                onChange={(event) =>
                                    setFilterField('mapping_status', event.target.value)
                                }
                                className="h-10 w-full rounded-lg border border-slate-300 bg-white px-2 text-sm"
                            >
                                <option value="">All mapping status</option>
                                {mappingOptions.map((status) => (
                                    <option key={status} value={status}>
                                        {status}
                                    </option>
                                ))}
                            </select>
                        </label>
                    </div>

                    <div className="mt-4 flex flex-wrap gap-2">
                        <button
                            type="submit"
                            className="rounded-xl bg-violet-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-violet-700"
                        >
                            Apply filters
                        </button>

                        <button
                            type="button"
                            onClick={clearFilters}
                            className="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            Clear
                        </button>
                    </div>
                </form>

                <section className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div className="border-b border-slate-200 px-5 py-4">
                        <div className="font-semibold text-slate-900">
                            Report Rows
                        </div>

                        <div className="mt-1 text-xs text-slate-500">
                            Showing server-side paginated data.
                            50 rows per page.
                        </div>
                    </div>

                    <div className="overflow-x-auto">
                        <table className="min-w-[1900px] w-full">
                            <thead className="bg-slate-50">
                                <tr>
                                    {[
                                        'Track',
                                        'Artist',
                                        'Label',
                                        'ISRC',
                                        'UPC',
                                        'Platform',
                                        'Country',
                                        'Sales Month',
                                        'Streams',
                                        'Units',
                                        'Currency',
                                        'Collected Revenue',
                                        'Applied Rate',
                                        'Earnings',
                                        'Mapping',
                                        'Actions',
                                    ].map((heading) => (
                                        <th
                                            key={heading}
                                            className="whitespace-nowrap px-4 py-3 text-left text-xs font-semibold uppercase text-slate-500"
                                        >
                                            {heading}
                                        </th>
                                    ))}
                                </tr>
                            </thead>

                            <tbody className="divide-y divide-slate-100">
                                {(rows.data ?? []).map(
                                    (row) => (
                                        <tr
                                            key={row.id}
                                            className="hover:bg-slate-50/70"
                                        >
                                            <Cell>
                                                {row.track_title ||
                                                    '—'}
                                            </Cell>

                                            <Cell>
                                                {row.track_artist ||
                                                    '—'}
                                            </Cell>

                                            <Cell>
                                                {row.label_name ||
                                                    '—'}
                                            </Cell>

                                            <Cell mono>
                                                {row.isrc || '—'}
                                            </Cell>

                                            <Cell mono>
                                                {row.upc || '—'}
                                            </Cell>

                                            <Cell>
                                                {row.platform ||
                                                    '—'}
                                            </Cell>

                                            <Cell>
                                                {countryName(row.country_code) ||
                                                    '—'}
                                            </Cell>

                                            <Cell>
                                                {row.sale_month ||
                                                    '—'}
                                            </Cell>

                                            <Cell numeric>
                                                {formatNumber(
                                                    row.streams
                                                )}
                                            </Cell>

                                            <Cell numeric>
                                                {formatNumber(
                                                    row.sale_units
                                                )}
                                            </Cell>

                                            <Cell>
                                                {row.currency ||
                                                    '—'}
                                            </Cell>

                                            <Cell numeric>
                                                {formatNumber(
                                                    row.collected_revenue
                                                )}
                                            </Cell>

                                            <Cell numeric>
                                                {formatRate(
                                                    row.label_rate
                                                )}
                                            </Cell>

                                            <Cell numeric>
                                                {formatNumber(
                                                    row.earnings
                                                )}
                                            </Cell>

                                            <Cell>
                                                <span
                                                    className={`inline-flex rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset ${statusClass(
                                                        row.mapping_status
                                                    )}`}
                                                >
                                                    {row.mapping_status ||
                                                        'No Status'}
                                                </span>
                                            </Cell>

                                            <Cell>
                                                {canEditRows ? (
                                                    <div className="flex items-center gap-2">
                                                        {canMap &&
                                                            rowNeedsMapping(row) && (
                                                                <a
                                                                    href={mapUrl(row.isrc)}
                                                                    title="Open the mapping screen for this ISRC"
                                                                    className="rounded-lg bg-violet-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-violet-700"
                                                                >
                                                                    Map
                                                                </a>
                                                            )}

                                                        <button
                                                            type="button"
                                                            onClick={() => setEditRow(row)}
                                                            className="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                                                        >
                                                            Edit
                                                        </button>
                                                    </div>
                                                ) : (
                                                    <span className="text-xs text-slate-400">—</span>
                                                )}
                                            </Cell>
                                        </tr>
                                    )
                                )}

                                {(rows.data ?? []).length === 0 && (
                                    <tr>
                                        <td
                                            colSpan="16"
                                            className="px-6 py-14 text-center text-sm text-slate-500"
                                        >
                                            No report rows found for this import.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    <Pagination
                        links={rows.links ?? []}
                        from={rows.from}
                        to={rows.to}
                        total={rows.total}
                    />
                </section>
            </div>

            {editRow && (
                <RowEditModal
                    imp={reportImport}
                    row={editRow}
                    onClose={() => setEditRow(null)}
                />
            )}
        </PanelLayout>
    );
}

/* W142 (Wave B): edit one row's ISRC / names; server re-maps + recalculates earnings */
function RowEditModal({ imp, row, onClose }) {
    const [form, setForm] = useState({
        isrc: row.isrc || '',
        upc: row.upc || '',
        track_title: row.track_title || '',
        track_artist: row.track_artist || '',
        album_title: row.album_title || '',
        album_artist: row.album_artist || '',
        label_name: row.label_name || '',
    });
    const [saving, setSaving] = useState(false);

    const save = (e) => {
        e.preventDefault();
        setSaving(true);
        router.patch(`/admin/reports/imports/${imp.id}/rows/${row.id}`, form, {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => setSaving(false),
            onSuccess: () => onClose(),
        });
    };

    const field = (key, label, mono) => (
        <label className="block">
            <span className="mb-1 block text-xs font-semibold text-slate-600">{label}</span>
            <input
                value={form[key]}
                onChange={(e) => setForm((f) => ({ ...f, [key]: e.target.value }))}
                className={`h-10 w-full rounded-lg border border-slate-300 px-3 text-sm ${mono ? 'font-mono' : ''}`}
            />
        </label>
    );

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4">
            <form onSubmit={save} className="w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl">
                <div className="flex items-center justify-between">
                    <h3 className="text-base font-semibold text-slate-900">Edit row</h3>
                    <button type="button" onClick={onClose} className="text-sm font-semibold text-slate-500">
                        Close
                    </button>
                </div>
                <p className="mt-1 text-xs text-slate-500">
                    Fix the ISRC or names. On save the row is re-mapped and its earnings recalculated — the totals above update too.
                </p>

                <div className="mt-4 grid gap-3 sm:grid-cols-2">
                    {field('isrc', 'ISRC', true)}
                    {field('upc', 'UPC', true)}
                    {field('track_title', 'Track title')}
                    {field('track_artist', 'Track artist')}
                    {field('album_title', 'Album title')}
                    {field('album_artist', 'Album artist')}
                    <div className="sm:col-span-2">{field('label_name', 'Label name')}</div>
                </div>

                <div className="mt-5 flex justify-end gap-2">
                    <button type="button" onClick={onClose} className="h-10 rounded-xl border border-slate-300 px-4 text-sm font-semibold">
                        Cancel
                    </button>
                    <button type="submit" disabled={saving} className="h-10 rounded-xl bg-violet-600 px-5 text-sm font-semibold text-white disabled:opacity-40">
                        {saving ? 'Saving…' : 'Save & re-map'}
                    </button>
                </div>
            </form>
        </div>
    );
}

function SummaryCard({
    label,
    value,
}) {
    return (
        <div className="rounded-xl border border-slate-200 bg-slate-50 p-4">
            <div className="text-xs font-semibold uppercase tracking-wide text-slate-500">
                {label}
            </div>

            <div className="mt-2 text-xl font-bold text-slate-900">
                {value}
            </div>
        </div>
    );
}

function ReviewCheck({
    title,
    ok,
    detail,
}) {
    return (
        <div
            className={[
                'rounded-xl border p-4',
                ok
                    ? 'border-emerald-200 bg-emerald-50'
                    : 'border-amber-200 bg-amber-50',
            ].join(' ')}
        >
            <div
                className={[
                    'text-sm font-semibold',
                    ok
                        ? 'text-emerald-800'
                        : 'text-amber-800',
                ].join(' ')}
            >
                {ok ? '✓ ' : '⚠ '}
                {title}
            </div>

            <div
                className={[
                    'mt-1 text-xs leading-5',
                    ok
                        ? 'text-emerald-700'
                        : 'text-amber-700',
                ].join(' ')}
            >
                {detail}
            </div>
        </div>
    );
}

function Cell({
    children,
    mono = false,
    numeric = false,
}) {
    return (
        <td
            className={[
                'whitespace-nowrap px-4 py-3 text-sm text-slate-600',
                mono
                    ? 'font-mono text-xs'
                    : '',
                numeric
                    ? 'text-right tabular-nums'
                    : '',
            ].join(' ')}
        >
            {children}
        </td>
    );
}

function Pagination({
    links = [],
    from,
    to,
    total,
}) {
    if (!links.length) {
        return null;
    }

    return (
        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-5 py-4">
            <div className="text-sm text-slate-500">
                {from ?? 0}–{to ?? 0} of{' '}
                {formatNumber(total ?? 0)}
            </div>

            <div className="flex flex-wrap gap-1">
                {links.map((link, index) => (
                    <button
                        key={`${link.label}-${index}`}
                        type="button"
                        disabled={!link.url}
                        onClick={() => {
                            if (!link.url) {
                                return;
                            }

                            router.visit(
                                link.url,
                                {
                                    preserveState: true,
                                    preserveScroll: true,
                                }
                            );
                        }}
                        className={[
                            'min-w-9 rounded-lg border px-3 py-2 text-sm',
                            link.active
                                ? 'border-violet-600 bg-violet-600 text-white'
                                : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50',
                            !link.url
                                ? 'cursor-not-allowed opacity-40'
                                : '',
                        ].join(' ')}
                        dangerouslySetInnerHTML={{
                            __html: link.label,
                        }}
                    />
                ))}
            </div>
        </div>
    );
}
