import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { AlertTriangle, CheckCircle2, Coins, Download, FileUp, GitCompare, Music2, Search, Store, TrendingDown, TrendingUp } from 'lucide-react';

import PanelLayout from '@/V2/Shared/Layouts/PanelLayout';

/* W275 MIXXTUNE_REPORT_CHECK: what looks unnatural in the store reports (super admin, read only) */

const num = (value) => Number(value || 0).toLocaleString('en-IN', { maximumFractionDigits: 0 });
/* W278: the dashboard is in INR; a check file is shown in its own currency (or as plain numbers when unknown) */
let showCurrency = 'INR';
const money = (value) => {
    if (value === null || value === undefined) return '—';
    if (!showCurrency) return Number(value || 0).toLocaleString('en-IN', { maximumFractionDigits: 2 });
    try {
        return new Intl.NumberFormat('en-IN', { style: 'currency', currency: showCurrency, maximumFractionDigits: 2 }).format(Number(value || 0));
    } catch {
        return `${showCurrency} ${Number(value || 0).toLocaleString('en-IN', { maximumFractionDigits: 2 })}`;
    }
};
const rate = (value) => {
    if (value === null || value === undefined) return '—';
    const sign = showCurrency === 'INR' ? '₹' : showCurrency === 'EUR' ? '€' : showCurrency === 'USD' ? '$' : showCurrency === 'GBP' ? '£' : '';
    const n = Number(value);
    return `${sign}${n.toFixed(n !== 0 && Math.abs(n) < 0.01 ? 6 : 4)}`;
};
const pct = (value) => (value === null || value === undefined ? '—' : `${value > 0 ? '+' : ''}${Number(value).toFixed(1)}%`);
const monthName = (month) => {
    if (!month) return '—';
    const [year, value] = String(month).split('-');
    if (!year || !value) return month;
    return new Date(Number(year), Number(value) - 1, 1).toLocaleDateString('en-IN', { month: 'short', year: 'numeric' });
};

const REMARK = {
    missing: ['No report this month', 'bg-red-100 text-red-700'],
    missing_older: ['No report (older store)', 'bg-slate-100 text-slate-600'],
    new: ['New store', 'bg-sky-100 text-sky-700'],
    drop: ['Sudden fall', 'bg-red-100 text-red-700'],
    jump: ['Sudden rise', 'bg-amber-100 text-amber-700'],
    rate: ['Paid less per stream', 'bg-red-100 text-red-700'],
    more_streams_less_money: ['More streams, less money', 'bg-red-100 text-red-700'],
};

function Tone({ value, good = false }) {
    if (value === null || value === undefined) return <span className="text-slate-400">—</span>;
    const down = Number(value) < 0;
    return <span className={down ? 'font-semibold text-red-600' : good ? 'font-semibold text-emerald-600' : 'text-slate-700'}>{pct(value)}</span>;
}

function Card({ label, value, note, tone }) {
    return (
        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div className="text-xs font-semibold uppercase tracking-wide text-slate-400">{label}</div>
            <div className={`mt-1 text-xl font-black ${tone === 'bad' ? 'text-red-600' : 'text-slate-950'}`}>{value}</div>
            {note && <div className="mt-1 text-xs text-slate-500">{note}</div>}
        </div>
    );
}

function Section({ icon: Icon, title, text, count, listed, shown, exportHref, children }) {
    return (
        <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div className="flex flex-wrap items-start justify-between gap-4 p-5">
                <div className="flex min-w-0 items-start gap-3">
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-600">
                        <Icon className="h-5 w-5" />
                    </div>
                    <div className="min-w-0">
                        <div className="text-base font-bold text-slate-900">
                            {title}
                            {count !== undefined && <span className="ml-2 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-bold text-slate-600">{num(count)}</span>}
                        </div>
                        <div className="mt-0.5 max-w-3xl text-sm text-slate-500">{text}</div>
                    </div>
                </div>
                {exportHref && (
                    <a
                        href={exportHref}
                        className="inline-flex shrink-0 items-center gap-2 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50"
                    >
                        <Download className="h-4 w-4" />
                        Download all (CSV)
                    </a>
                )}
            </div>
            <div className="overflow-x-auto">{children}</div>
            {listed > shown && (
                <div className="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">
                    Showing the first {num(shown)} of {num(listed)}. The CSV has all of them.
                </div>
            )}
        </div>
    );
}

const th = 'px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500';
const thr = `${th} text-right`;
const td = 'px-4 py-3 text-sm';
const tdr = `${td} text-right`;

function Song({ row }) {
    return (
        <td className={td}>
            <div className="font-semibold text-slate-900">{row.title}</div>
            <div className="mt-0.5 text-xs text-slate-500">
                {[row.artist, row.isrc, row.label].filter(Boolean).join(' · ')}
            </div>
        </td>
    );
}

function Empty({ cols, text }) {
    return (
        <tr>
            <td colSpan={cols} className="px-5 py-10 text-center text-sm text-slate-400">
                <CheckCircle2 className="mx-auto mb-2 h-5 w-5 text-emerald-500" />
                {text}
            </td>
        </tr>
    );
}

export default function Index({ role = 'super_admin', audit = {}, shown = 150, tab = 'dashboard', source = null, companies = [], files = [], fields = {}, against = null, fileCurrency = null }) {
    showCurrency = tab === 'files' ? fileCurrency || '' : 'INR';
    const empty = !!audit.empty;
    const onFiles = tab === 'files';
    const where = onFiles ? { tab: 'files', source: source && source !== '-' ? source : undefined } : {};

    const { month, compare, counts = {}, now = {}, before = null } = audit;
    const params = { ...where, month, compare: compare || undefined, drop: audit.drop, min: audit.min, company: audit.by_company ? 1 : undefined };
    const go = (change) => router.get('/super-admin/report-check', { ...params, ...change }, { preserveScroll: true });
    const csv = (section) => {
        const query = new URLSearchParams({ section, month, drop: audit.drop, min: audit.min });
        if (compare) query.set('compare', compare);
        if (audit.by_company) query.set('company', '1');
        if (onFiles) { query.set('tab', 'files'); if (where.source) query.set('source', where.source); }
        return `/super-admin/report-check/export?${query.toString()}`;
    };

    const totalChange = before && before.amount > 0 ? ((now.amount - before.amount) / before.amount) * 100 : null;
    const nowRate = now.streams > 0 ? now.amount / now.streams : null;
    const beforeRate = before && before.streams > 0 ? before.amount / before.streams : null;
    const rateChange = nowRate !== null && beforeRate ? ((nowRate - beforeRate) / beforeRate) * 100 : null;
    /* W277: stores that reported streams this month, biggest shortfall first */
    const perStream = (audit.stores || [])
        .filter((s) => Number(s.streams) > 0)
        .sort((a, b) => Number(b.short ?? -Infinity) - Number(a.short ?? -Infinity));
    const input = 'rounded-xl border border-slate-300 bg-white py-2 pl-3 pr-9 text-sm text-slate-800 shadow-sm';

    return (
        <>
            <Head title="Report Check" />

            <PanelLayout role={role} title="Report Check" subtitle="What looks unnatural in the store reports">
                <div className="space-y-6">
                    {/* W278 MIXXTUNE_REPORT_CHECK_FILES: two places to check */}
                    <div className="flex flex-wrap gap-2">
                        {[['dashboard', 'Dashboard reports', 'Everything imported into the dashboard'], ['files', 'Separate files', 'A company\'s own file, uploaded only for checking']].map(([key, label, hint]) => (
                            <button
                                key={key}
                                type="button"
                                title={hint}
                                onClick={() => router.get('/super-admin/report-check', key === 'files' ? { tab: 'files' } : {})}
                                className={`rounded-xl px-4 py-2.5 text-sm font-semibold shadow-sm transition ${tab === key ? 'bg-violet-600 text-white' : 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50'}`}
                            >
                                {label}
                            </button>
                        ))}
                    </div>

                    {onFiles && <FilesPanel files={files} fields={fields} companies={companies} source={where.source} />}

                    {empty ? (
                        <div className="rounded-2xl border border-slate-200 bg-white p-10 text-center text-sm text-slate-500">
                            {onFiles ? 'Upload a file above - its check appears here as soon as it is read.' : 'No report has been imported yet.'}
                        </div>
                    ) : (
                    <>
                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <div className="flex flex-wrap items-end gap-4">
                            {onFiles && (
                                <label className="text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    Company
                                    <select className={`mt-1 block ${input}`} value={where.source || ''} onChange={(e) => router.get('/super-admin/report-check', { tab: 'files', source: e.target.value })}>
                                        {companies.map((c) => (
                                            <option key={c} value={c}>{c}</option>
                                        ))}
                                    </select>
                                </label>
                            )}
                            <label className="text-xs font-semibold uppercase tracking-wide text-slate-500">
                                Report month
                                <select className={`mt-1 block ${input}`} value={month} onChange={(e) => go({ month: e.target.value, compare: undefined })}>
                                    {(audit.months || []).map((m) => (
                                        <option key={m} value={m}>{monthName(m)}</option>
                                    ))}
                                </select>
                            </label>
                            <label className="text-xs font-semibold uppercase tracking-wide text-slate-500">
                                Compare with
                                <select className={`mt-1 block ${input}`} value={compare || ''} onChange={(e) => go({ compare: e.target.value })} disabled={!(audit.compare_options || []).length}>
                                    {!(audit.compare_options || []).length && <option value="">No earlier report</option>}
                                    {(audit.compare_options || []).map((m) => (
                                        <option key={m} value={m}>{monthName(m)}</option>
                                    ))}
                                </select>
                            </label>
                            <label className="text-xs font-semibold uppercase tracking-wide text-slate-500">
                                Store names
                                <select className={`mt-1 block ${input}`} value={audit.by_company ? '1' : ''} onChange={(e) => go({ company: e.target.value || undefined })}>
                                    <option value="">As written in the reports</option>
                                    <option value="1">One company, one name</option>
                                </select>
                            </label>
                            <label className="text-xs font-semibold uppercase tracking-wide text-slate-500">
                                Flag a fall of
                                <select className={`mt-1 block ${input}`} value={audit.drop} onChange={(e) => go({ drop: e.target.value })}>
                                    {[20, 30, 40, 50, 60, 70, 80].map((v) => (
                                        <option key={v} value={v}>{v}% or more</option>
                                    ))}
                                </select>
                            </label>
                            <label className="text-xs font-semibold uppercase tracking-wide text-slate-500">
                                Ignore amounts under
                                <select className={`mt-1 block ${input}`} value={Number(audit.min)} onChange={(e) => go({ min: e.target.value })}>
                                    {[1, 10, 50, 100, 500, 1000, 5000].map((v) => (
                                        <option key={v} value={v}>{num(v)}</option>
                                    ))}
                                </select>
                            </label>
                        </div>
                        <div className="mt-4 flex items-start gap-2 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800">
                            <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                            <span>
                                {onFiles
                                    ? `Only the files uploaded here for ${where.source} are used - in the money and currency of those files. Nothing of this goes into the dashboard, earnings or wallets. `
                                    : 'All amounts are what the store paid (collected revenue), before any label rate. '}
                                A flag is a place to ask about, not proof:
                                stores report late, songs rise and fade, a release may have been taken down.
                            </span>
                        </div>
                    </div>

                    {onFiles && against && <Against against={against} source={where.source} month={month} csv={csv} shown={shown} />}

                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <Card
                            label={`Collected ${monthName(month)}`}
                            value={money(now.amount)}
                            note={before ? `${monthName(compare)}: ${money(before.amount)} (${pct(totalChange)})` : 'No earlier report to compare'}
                            tone={totalChange !== null && totalChange <= -audit.drop ? 'bad' : undefined}
                        />
                        <Card
                            label="Paid per stream"
                            value={rate(nowRate)}
                            note={before ? `${monthName(compare)}: ${rate(beforeRate)} (${pct(rateChange)})` : `${num(now.streams)} streams`}
                            tone={rateChange !== null && rateChange <= -30 ? 'bad' : undefined}
                        />
                        <Card
                            label="Stores that sent a report"
                            value={`${num(now.stores)} of ${num(audit.known_stores)}`}
                            note={audit.stores_missing ? `${num(audit.stores_missing)} store(s) of ${monthName(compare)} are missing` : 'No store of the compared month is missing'}
                            tone={audit.stores_missing ? 'bad' : undefined}
                        />
                        <Card
                            label="Money to ask about"
                            value={money((counts.missing_amount || 0) + (counts.rate_amount || 0) + (counts.store_gone_amount || 0))}
                            note={`Song missing at a store ${money(counts.missing_amount)} · less per stream ${money(counts.rate_amount)} · store not reported ${money(counts.store_gone_amount)}`}
                            tone="bad"
                        />
                    </div>

                    <Section
                        icon={Store}
                        title="Stores"
                        count={audit.stores_flagged}
                        text={`Every store we ever got a report from. The number is how many need a look. "Sale months" shows which months of sales the store included in this report - a store that reports late shows old months here.`}
                        exportHref={csv('stores')}
                    >
                        <table className="min-w-full">
                            <thead className="bg-slate-50">
                                <tr>
                                    <th className={th}>Store</th>
                                    <th className={th}>Remark</th>
                                    <th className={thr}>{monthName(month)}</th>
                                    <th className={thr}>{compare ? monthName(compare) : 'Before'}</th>
                                    <th className={thr}>Change</th>
                                    <th className={thr}>Streams</th>
                                    <th className={thr}>Per stream</th>
                                    <th className={thr}>Per stream change</th>
                                    <th className={th}>Sale months</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 text-slate-700">
                                {(audit.stores || []).map((s, index) => (
                                    <tr key={`${s.name}-${index}`} className="hover:bg-slate-50">
                                        <td className={`${td} font-semibold text-slate-900`}>{s.name}</td>
                                        <td className={td}>
                                            <div className="flex flex-wrap gap-1">
                                                {s.flags.length ? (
                                                    s.flags.map((f) => (
                                                        <span key={f} className={`rounded-full px-2 py-0.5 text-xs font-semibold ${(REMARK[f] || [f, 'bg-slate-100 text-slate-600'])[1]}`}>
                                                            {(REMARK[f] || [f])[0]}
                                                        </span>
                                                    ))
                                                ) : (
                                                    <span className="text-xs text-emerald-600">Looks normal</span>
                                                )}
                                            </div>
                                        </td>
                                        <td className={`${tdr} font-bold text-slate-950`}>{s.lines ? money(s.amount) : '—'}</td>
                                        <td className={tdr}>{money(s.prev_amount)}</td>
                                        <td className={tdr}><Tone value={s.lines ? s.change : s.prev_amount ? -100 : null} /></td>
                                        <td className={tdr}>{s.lines ? num(s.streams) : '—'}</td>
                                        <td className={tdr}>{rate(s.rate)}</td>
                                        <td className={tdr}><Tone value={s.rate_change} /></td>
                                        <td className={`${td} whitespace-nowrap text-xs text-slate-500`}>
                                            {s.sale_from ? (s.sale_from === s.sale_to ? s.sale_from : `${s.sale_from} → ${s.sale_to}`) : '—'}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </Section>

                    <Section
                        icon={Coins}
                        title="Pay per stream - what should have come"
                        count={perStream.filter((s) => Number(s.short) > 0).length}
                        text={`For every store: what it paid for one stream in ${monthName(month)}, what it usually paid (all earlier months shown here together), and what the streams of ${monthName(month)} would have brought at that price. Type your own "should be" price for a store and save it - then that price is used instead, and the loss of all months shown is added up. At these prices ${monthName(month)} is short by ${money(audit.short_total)}${audit.targets_set ? `; against your own prices the months shown are short by ${money(audit.short_running_total)}` : ''}.`}
                        exportHref={csv('perstream')}
                    >
                        <table className="min-w-full">
                            <thead className="bg-slate-50">
                                <tr>
                                    <th className={th}>Store</th>
                                    <th className={thr}>Streams</th>
                                    <th className={thr}>Paid</th>
                                    <th className={thr}>Per stream now</th>
                                    <th className={thr}>Usual per stream</th>
                                    <th className={th}>Should be (your price)</th>
                                    <th className={thr}>Should have come</th>
                                    <th className={thr}>Short by</th>
                                    <th className={thr}>All months shown</th>
                                    <th className={th}>Per stream, month by month</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 text-slate-700">
                                {perStream.length ? (
                                    perStream.map((s, index) => (
                                        <tr key={`${s.name}-ps-${index}`} className="hover:bg-slate-50">
                                            <td className={`${td} font-semibold text-slate-900`}>{s.name}</td>
                                            <td className={tdr}>{num(s.streams)}</td>
                                            <td className={tdr}>{money(s.amount)}</td>
                                            <td className={`${tdr} font-bold text-slate-950`}>{rate(s.rate)}</td>
                                            <td className={tdr}>{rate(s.usual_rate)}</td>
                                            <td className={td}><RateBox store={s.name} value={s.target_rate} /></td>
                                            <td className={tdr}>
                                                {s.expected === null ? '—' : money(s.expected)}
                                                {s.basis && <div className="text-[11px] text-slate-400">{s.basis === 'target' ? 'at your price' : 'at the usual price'}</div>}
                                            </td>
                                            <td className={`${tdr} font-bold ${Number(s.short) > 0 ? 'text-red-600' : 'text-emerald-600'}`}>
                                                {s.short === null ? '—' : Number(s.short) > 0 ? money(s.short) : 'Nothing'}
                                                {s.short_percent !== null && Number(s.short) > 0 && <div className="text-[11px] font-semibold">{pct(s.short_percent)}</div>}
                                            </td>
                                            <td className={`${tdr} ${Number(s.short_running) > 0 ? 'font-semibold text-red-600' : ''}`}>{s.short_running === null ? '—' : money(s.short_running)}</td>
                                            <td className={`${td} whitespace-nowrap text-xs text-slate-500`}>
                                                {(audit.window || []).map((m, i) => (s.rates?.[i] === null || s.rates?.[i] === undefined ? null : `${monthName(m)} ${rate(s.rates[i])}`)).filter(Boolean).slice(0, 4).join('  ·  ') || '—'}
                                            </td>
                                        </tr>
                                    ))
                                ) : (
                                    <Empty cols={10} text="No store reported streams this month." />
                                )}
                            </tbody>
                        </table>
                    </Section>

                    <Section
                        icon={Search}
                        title="Songs missing at a store"
                        count={counts.missing}
                        listed={audit.missing_listed}
                        shown={shown}
                        text={`The store did send a report for ${monthName(month)}, but these songs - which earned there in ${monthName(compare)} - are not in it at all. Together they earned ${money(counts.missing_amount)} at those stores last time.`}
                        exportHref={compare ? csv('missing') : null}
                    >
                        <table className="min-w-full">
                            <thead className="bg-slate-50">
                                <tr>
                                    <th className={th}>Song</th>
                                    <th className={th}>Store</th>
                                    <th className={thr}>{monthName(compare)}</th>
                                    <th className={thr}>Streams then</th>
                                    <th className={thr}>{monthName(month)}</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 text-slate-700">
                                {(audit.missing || []).length ? (
                                    audit.missing.map((r, index) => (
                                        <tr key={`${r.isrc}-${r.store}-${index}`} className="hover:bg-slate-50">
                                            <Song row={r} />
                                            <td className={`${td} font-semibold`}>{r.store}</td>
                                            <td className={`${tdr} font-bold text-slate-950`}>{money(r.prev_amount)}</td>
                                            <td className={tdr}>{num(r.prev_streams)}</td>
                                            <td className={`${tdr} font-semibold text-red-600`}>Nothing</td>
                                        </tr>
                                    ))
                                ) : (
                                    <Empty cols={5} text={compare ? 'No song is missing at a store that reported.' : 'There is no earlier report to compare with.'} />
                                )}
                            </tbody>
                        </table>
                    </Section>

                    <Section
                        icon={TrendingDown}
                        title="Paid less per stream"
                        count={counts.rate}
                        listed={audit.rate_drops_listed}
                        shown={shown}
                        text={`Same song, same store: the money for each stream fell by ${audit.drop}% or more. "Short by" is what the streams of ${monthName(month)} would have brought at the earlier price - together ${money(counts.rate_amount)}.`}
                        exportHref={compare ? csv('rate') : null}
                    >
                        <table className="min-w-full">
                            <thead className="bg-slate-50">
                                <tr>
                                    <th className={th}>Song</th>
                                    <th className={th}>Store</th>
                                    <th className={thr}>Streams now</th>
                                    <th className={thr}>Paid now</th>
                                    <th className={thr}>Per stream now</th>
                                    <th className={thr}>Per stream before</th>
                                    <th className={thr}>Change</th>
                                    <th className={thr}>Short by</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 text-slate-700">
                                {(audit.rate_drops || []).length ? (
                                    audit.rate_drops.map((r, index) => (
                                        <tr key={`${r.isrc}-${r.store}-${index}`} className="hover:bg-slate-50">
                                            <Song row={r} />
                                            <td className={`${td} font-semibold`}>{r.store}</td>
                                            <td className={tdr}>{num(r.streams)}</td>
                                            <td className={tdr}>{money(r.amount)}</td>
                                            <td className={tdr}>{rate(r.rate)}</td>
                                            <td className={tdr}>{rate(r.prev_rate)}</td>
                                            <td className={tdr}><Tone value={r.rate_change} /></td>
                                            <td className={`${tdr} font-bold text-red-600`}>{money(r.short)}</td>
                                        </tr>
                                    ))
                                ) : (
                                    <Empty cols={8} text="No song was paid clearly less per stream." />
                                )}
                            </tbody>
                        </table>
                    </Section>

                    <Section
                        icon={Music2}
                        title="Songs that fell suddenly"
                        count={counts.song_drop}
                        listed={audit.song_drops_listed}
                        shown={shown}
                        text={`All stores together, the song collected ${audit.drop}% or more less than in ${monthName(compare)} - together ${money(counts.song_drop_amount)} less.`}
                        exportHref={compare ? csv('drops') : null}
                    >
                        <SongChange rows={audit.song_drops || []} month={month} compare={compare} empty="No song fell that much." />
                    </Section>

                    <Section
                        icon={TrendingUp}
                        title="Songs that rose suddenly"
                        count={counts.song_jump}
                        listed={audit.song_jumps_listed}
                        shown={shown}
                        text={`Songs that collected more than three times the amount of ${monthName(compare)}. Usually good news - worth a look only when it makes no sense.`}
                        exportHref={compare ? csv('jumps') : null}
                    >
                        <SongChange rows={audit.song_jumps || []} month={month} compare={compare} good empty="No song rose that much." />
                    </Section>
                    </>
                    )}
                </div>
            </PanelLayout>
        </>
    );
}

/* W278: upload a company's own file only for checking; list of the files; column choice when needed */
function FilesPanel({ files, fields, companies, source }) {
    const [company, setCompany] = useState(source || companies[0] || 'Believe');
    const [month, setMonth] = useState('');
    const [file, setFile] = useState(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const box = 'rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 shadow-sm';

    const upload = () => {
        setError('');
        if (!company.trim() || !month || !file) {
            setError('Choose the company, the report month and the file.');
            return;
        }
        setBusy(true);
        router.post('/super-admin/report-check/upload', { company, month, file }, {
            forceFormData: true,
            onError: (errors) => setError(Object.values(errors).join(' ')),
            onFinish: () => setBusy(false),
        });
    };

    return (
        <div className="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div className="flex items-start gap-3">
                <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-600">
                    <FileUp className="h-5 w-5" />
                </div>
                <div>
                    <div className="text-base font-bold text-slate-900">Upload a file to check</div>
                    <div className="mt-0.5 max-w-3xl text-sm text-slate-500">
                        The company's own report, as it arrives (CSV or Excel). It is kept here month after month and checked against the earlier files of the same company and against the dashboard.
                        It never becomes a revenue import.
                    </div>
                </div>
            </div>

            <div className="flex flex-wrap items-end gap-4">
                <label className="text-xs font-semibold uppercase tracking-wide text-slate-500">
                    Company
                    <input list="w278-companies" className={`mt-1 block w-44 ${box}`} value={company} onChange={(e) => setCompany(e.target.value)} placeholder="Believe" />
                    <datalist id="w278-companies">
                        {[...new Set(['Believe', 'Warner', ...companies])].map((c) => (
                            <option key={c} value={c} />
                        ))}
                    </datalist>
                </label>
                <label className="text-xs font-semibold uppercase tracking-wide text-slate-500">
                    Report month
                    <input type="month" className={`mt-1 block ${box}`} value={month} onChange={(e) => setMonth(e.target.value)} />
                </label>
                <label className="text-xs font-semibold uppercase tracking-wide text-slate-500">
                    File
                    <input type="file" accept=".csv,.txt,.xlsx,.xls,.xlsm" className="mt-1 block text-sm text-slate-700" onChange={(e) => setFile(e.target.files?.[0] || null)} />
                </label>
                <button type="button" onClick={upload} disabled={busy} className="rounded-xl bg-violet-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-violet-700 disabled:opacity-60">
                    {busy ? 'Reading the file…' : 'Upload and check'}
                </button>
            </div>
            {error && <div className="rounded-xl bg-red-50 px-4 py-2.5 text-sm text-red-700">{error}</div>}

            {files.length > 0 && (
                <div className="overflow-x-auto rounded-xl border border-slate-200">
                    <table className="min-w-full">
                        <thead className="bg-slate-50">
                            <tr>
                                <th className={th}>Company</th>
                                <th className={th}>Month</th>
                                <th className={th}>File</th>
                                <th className={th}>State</th>
                                <th className={thr}>Lines</th>
                                <th className={thr}>Money</th>
                                <th className={thr}>Streams</th>
                                <th className={th}></th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 text-slate-700">
                            {files.map((f) => (
                                <FileRow key={f.id} file={f} fields={fields} />
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    );
}

function FileRow({ file, fields }) {
    const [open, setOpen] = useState(file.status === 'needs_columns');
    const [columns, setColumns] = useState(() => {
        const start = {};
        Object.keys(fields).forEach((key) => {
            const value = file.columns?.[key];
            start[key] = value === null || value === undefined ? '' : String(value);
        });
        return start;
    });
    const [busy, setBusy] = useState(false);
    const state = {
        ready: ['Read', 'bg-emerald-100 text-emerald-700'],
        needs_columns: ['Tell me the columns', 'bg-amber-100 text-amber-700'],
        failed: ['Could not be read', 'bg-red-100 text-red-700'],
        uploaded: ['Waiting', 'bg-slate-100 text-slate-600'],
    }[file.status] || [file.status, 'bg-slate-100 text-slate-600'];
    const save = () => {
        setBusy(true);
        router.post('/super-admin/report-check/columns', { file_id: file.id, columns }, { preserveScroll: true, onFinish: () => setBusy(false) });
    };
    const remove = () => router.post('/super-admin/report-check/remove', { file_id: file.id }, { preserveScroll: true });

    return (
        <>
            <tr className="hover:bg-slate-50">
                <td className={`${td} font-semibold text-slate-900`}>{file.company}</td>
                <td className={td}>{monthName(file.month)}</td>
                <td className={`${td} max-w-xs truncate`} title={file.name}>{file.name}</td>
                <td className={td}>
                    <span className={`rounded-full px-2 py-0.5 text-xs font-semibold ${state[1]}`}>{state[0]}</span>
                    {file.error && <div className="mt-1 max-w-xs text-xs text-red-600">{file.error}</div>}
                </td>
                <td className={tdr}>{file.status === 'ready' ? num(file.lines) : '—'}</td>
                <td className={tdr}>{file.status === 'ready' ? `${file.currency ? `${file.currency} ` : ''}${Number(file.amount).toLocaleString('en-IN', { maximumFractionDigits: 2 })}` : '—'}</td>
                <td className={tdr}>{file.status === 'ready' ? num(file.streams) : '—'}</td>
                <td className={`${td} whitespace-nowrap text-right`}>
                    {file.headers.length > 0 && (
                        <button type="button" onClick={() => setOpen(!open)} className="mr-3 text-xs font-semibold text-violet-600 hover:underline">
                            {open ? 'Hide columns' : 'Columns'}
                        </button>
                    )}
                    <button type="button" onClick={remove} className="text-xs font-semibold text-slate-500 hover:text-red-600 hover:underline">
                        Leave out
                    </button>
                </td>
            </tr>
            {open && file.headers.length > 0 && (
                <tr>
                    <td colSpan="8" className="bg-slate-50 px-4 py-4">
                        <div className="mb-3 text-sm text-slate-600">
                            Which column of this file is which? The store and the money column are needed; the rest makes the check more detailed.
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {Object.entries(fields).map(([key, field]) => (
                                <label key={key} className="text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    {field.label}
                                    {field.required ? ' *' : ''}
                                    <select
                                        className="mt-1 block w-full rounded-xl border border-slate-300 bg-white py-2 pl-3 pr-9 text-sm normal-case text-slate-800"
                                        value={columns[key]}
                                        onChange={(e) => setColumns({ ...columns, [key]: e.target.value })}
                                    >
                                        <option value="">— not in this file —</option>
                                        {file.headers.map((h, index) => (
                                            <option key={index} value={String(index)}>{h || `(column ${index + 1})`}</option>
                                        ))}
                                    </select>
                                </label>
                            ))}
                        </div>
                        <button
                            type="button"
                            onClick={save}
                            disabled={busy || columns.store === '' || columns.amount === ''}
                            className="mt-4 rounded-xl bg-violet-600 px-4 py-2 text-sm font-semibold text-white hover:bg-violet-700 disabled:opacity-60"
                        >
                            {busy ? 'Reading the file…' : 'Read the file with these columns'}
                        </button>
                    </td>
                </tr>
            )}
        </>
    );
}

/* W278: the chosen file against the dashboard's reports of the same month */
function Against({ against, source, month, csv, shown }) {
    const label = { same: ['Same', 'bg-emerald-100 text-emerald-700'], differs: ['Different amount', 'bg-red-100 text-red-700'], file_only: ['Not in the dashboard', 'bg-red-100 text-red-700'] };
    const plain = (value) => (value === null || value === undefined ? '—' : Number(value).toLocaleString('en-IN', { maximumFractionDigits: 2 }));

    return (
        <Section
            icon={GitCompare}
            title={`${source} file against the dashboard`}
            count={against.stores.filter((s) => s.status !== 'same').length}
            text={
                against.has_dashboard
                    ? `${monthName(month)}: the file has ${plain(against.file_total)}, the dashboard (all companies together) has ${plain(against.dash_total)}. Of ${num(against.songs_in_file)} songs in the file, ${num(against.songs_same)} carry the same amount in the dashboard, ${num(against.differ_count)} a different one, and ${num(against.not_in_dashboard_count)} are not in the dashboard at all (${plain(against.not_in_dashboard_amount)} in the file). Amounts only compare when both are in the same currency.`
                    : `The dashboard has no report for ${monthName(month)} yet, so there is nothing to compare with.`
            }
            exportHref={csv('vs_stores')}
        >
            <table className="min-w-full">
                <thead className="bg-slate-50">
                    <tr>
                        <th className={th}>Store</th>
                        <th className={th}>Result</th>
                        <th className={thr}>In the file</th>
                        <th className={thr}>In the dashboard</th>
                        <th className={thr}>Difference</th>
                        <th className={thr}>Streams file / dashboard</th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 text-slate-700">
                    {against.stores.map((s, index) => (
                        <tr key={`${s.name}-vs-${index}`} className="hover:bg-slate-50">
                            <td className={`${td} font-semibold text-slate-900`}>{s.name}</td>
                            <td className={td}><span className={`rounded-full px-2 py-0.5 text-xs font-semibold ${label[s.status][1]}`}>{label[s.status][0]}</span></td>
                            <td className={`${tdr} font-bold text-slate-950`}>{plain(s.file_amount)}</td>
                            <td className={tdr}>{plain(s.dash_amount)}</td>
                            <td className={`${tdr} ${s.difference ? 'font-semibold text-red-600' : ''}`}>{plain(s.difference)}</td>
                            <td className={tdr}>{num(s.file_streams)} / {s.dash_streams === null ? '—' : num(s.dash_streams)}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
            {(against.not_in_dashboard.length > 0 || against.differ.length > 0) && (
                <div className="grid gap-0 border-t border-slate-200 lg:grid-cols-2">
                    <div className="border-slate-200 lg:border-r">
                        <div className="flex items-center justify-between px-4 py-3">
                            <div className="text-sm font-bold text-slate-900">Songs of the file that the dashboard does not have ({num(against.not_in_dashboard_count)})</div>
                            <a href={csv('vs_missing')} className="text-xs font-semibold text-violet-600 hover:underline">CSV</a>
                        </div>
                        <table className="min-w-full">
                            <tbody className="divide-y divide-slate-100 text-slate-700">
                                {against.not_in_dashboard.slice(0, 25).map((r, index) => (
                                    <tr key={`${r.isrc}-nd-${index}`}>
                                        <Song row={r} />
                                        <td className={`${tdr} font-bold text-slate-950`}>{plain(r.file_amount)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <div>
                        <div className="flex items-center justify-between px-4 py-3">
                            <div className="text-sm font-bold text-slate-900">Songs with a different amount ({num(against.differ_count)})</div>
                            <a href={csv('vs_differ')} className="text-xs font-semibold text-violet-600 hover:underline">CSV</a>
                        </div>
                        <table className="min-w-full">
                            <tbody className="divide-y divide-slate-100 text-slate-700">
                                {against.differ.slice(0, 25).map((r, index) => (
                                    <tr key={`${r.isrc}-df-${index}`}>
                                        <Song row={r} />
                                        <td className={tdr}>{plain(r.file_amount)} / {plain(r.dash_amount)}</td>
                                        <td className={`${tdr} font-semibold text-red-600`}>{plain(r.difference)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}
        </Section>
    );
}

/* W277: the owner's own "should be" price per stream for one store */
function RateBox({ store, value }) {
    const [text, setText] = useState(value === null || value === undefined ? '' : String(value));
    const [busy, setBusy] = useState(false);
    const changed = text !== (value === null || value === undefined ? '' : String(value));
    const save = () => {
        setBusy(true);
        router.post('/super-admin/report-check/rate', { store, rate: text === '' ? null : text }, { preserveScroll: true, onFinish: () => setBusy(false) });
    };

    return (
        <div className="flex items-center gap-1.5">
            <span className="text-xs text-slate-400">₹</span>
            <input
                type="number"
                min="0"
                step="any"
                value={text}
                onChange={(e) => setText(e.target.value)}
                placeholder="none"
                className="w-24 rounded-lg border border-slate-300 bg-white px-2 py-1 text-sm text-slate-800"
            />
            {changed && (
                <button type="button" onClick={save} disabled={busy} className="rounded-lg bg-violet-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-violet-700 disabled:opacity-60">
                    {busy ? '…' : 'Save'}
                </button>
            )}
        </div>
    );
}

function SongChange({ rows, month, compare, empty, good = false }) {
    return (
        <table className="min-w-full">
            <thead className="bg-slate-50">
                <tr>
                    <th className={th}>Song</th>
                    <th className={thr}>{monthName(month)}</th>
                    <th className={thr}>{monthName(compare)}</th>
                    <th className={thr}>Difference</th>
                    <th className={thr}>Change</th>
                    <th className={thr}>Streams now / before</th>
                    <th className={thr}>Stores now / before</th>
                </tr>
            </thead>
            <tbody className="divide-y divide-slate-100 text-slate-700">
                {rows.length ? (
                    rows.map((r, index) => (
                        <tr key={`${r.isrc}-${index}`} className="hover:bg-slate-50">
                            <Song row={r} />
                            <td className={`${tdr} font-bold text-slate-950`}>{money(r.amount)}</td>
                            <td className={tdr}>{money(r.prev_amount)}</td>
                            <td className={`${tdr} font-semibold ${good ? 'text-emerald-600' : 'text-red-600'}`}>{money(r.difference)}</td>
                            <td className={tdr}><Tone value={r.change} good={good} /></td>
                            <td className={tdr}>{num(r.streams)} / {num(r.prev_streams)}</td>
                            <td className={`${tdr} ${r.stores_now < r.stores_before ? 'font-semibold text-red-600' : ''}`}>{r.stores_now} / {r.stores_before}</td>
                        </tr>
                    ))
                ) : (
                    <Empty cols={7} text={compare ? empty : 'There is no earlier report to compare with.'} />
                )}
            </tbody>
        </table>
    );
}
