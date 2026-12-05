import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { AlertTriangle, CheckCircle2, Coins, Download, Music2, Search, Store, TrendingDown, TrendingUp } from 'lucide-react';

import PanelLayout from '@/V2/Shared/Layouts/PanelLayout';

/* W275 MIXXTUNE_REPORT_CHECK: what looks unnatural in the store reports (super admin, read only) */

const num = (value) => Number(value || 0).toLocaleString('en-IN', { maximumFractionDigits: 0 });
const money = (value) =>
    value === null || value === undefined
        ? '—'
        : new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 2 }).format(Number(value || 0));
const rate = (value) => (value === null || value === undefined ? '—' : `₹${Number(value).toFixed(4)}`);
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

export default function Index({ role = 'super_admin', audit = {}, shown = 150 }) {
    if (audit.empty) {
        return (
            <>
                <Head title="Report Check" />
                <PanelLayout role={role} title="Report Check" subtitle="What looks unnatural in the store reports">
                    <div className="rounded-2xl border border-slate-200 bg-white p-10 text-center text-sm text-slate-500">
                        No report has been imported yet.
                    </div>
                </PanelLayout>
            </>
        );
    }

    const { month, compare, counts = {}, now = {}, before = null } = audit;
    const params = { month, compare: compare || undefined, drop: audit.drop, min: audit.min, company: audit.by_company ? 1 : undefined };
    const go = (change) => router.get('/super-admin/report-check', { ...params, ...change }, { preserveScroll: true });
    const csv = (section) => {
        const query = new URLSearchParams({ section, month, drop: audit.drop, min: audit.min });
        if (compare) query.set('compare', compare);
        if (audit.by_company) query.set('company', '1');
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
                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <div className="flex flex-wrap items-end gap-4">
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
                                    {[10, 50, 100, 500, 1000, 5000].map((v) => (
                                        <option key={v} value={v}>₹{num(v)}</option>
                                    ))}
                                </select>
                            </label>
                        </div>
                        <div className="mt-4 flex items-start gap-2 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800">
                            <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                            <span>
                                All amounts are what the store paid (collected revenue), before any label rate. A flag is a place to ask about, not proof:
                                stores report late, songs rise and fade, a release may have been taken down.
                            </span>
                        </div>
                    </div>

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
                </div>
            </PanelLayout>
        </>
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
