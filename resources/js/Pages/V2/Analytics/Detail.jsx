import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Globe2, Layers3, Music2, Store, Users } from 'lucide-react';

import PanelLayout from '@/V2/Shared/Layouts/PanelLayout';

/* W273 MIXXTUNE_ANALYTICS_DRILL: the page behind a click on an artist, a label or a song in Analytics */

const numberFormat = (value) =>
    Number(value || 0).toLocaleString('en-IN', { maximumFractionDigits: 0 });

const moneyFormat = (value, currency = 'INR') => {
    try {
        return new Intl.NumberFormat('en-IN', { style: 'currency', currency, maximumFractionDigits: 2 }).format(Number(value || 0));
    } catch {
        return `${currency} ${Number(value || 0).toLocaleString('en-IN')}`;
    }
};

const monthFormat = (month) => {
    if (!month) return '';
    const [year, value] = String(month).split('-');
    return new Date(Number(year), Number(value) - 1, 1).toLocaleDateString('en-IN', { month: 'short', year: 'numeric' });
};

const clean = (object) => {
    const out = {};
    Object.entries(object || {}).forEach(([key, value]) => {
        if (value !== null && value !== undefined && value !== '') out[key] = value;
    });
    return out;
};

function ShareTable({ icon: Icon, title, subtitle, firstHead, rows, total, currency, moneyLabel, empty }) {
    return (
        <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div className="flex items-center gap-3 p-5">
                <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-slate-100 text-slate-600">
                    <Icon className="h-5 w-5" />
                </div>
                <div>
                    <div className="text-base font-bold text-slate-900">{title}</div>
                    <div className="text-sm text-slate-500">{subtitle}</div>
                </div>
            </div>
            <div className="overflow-x-auto">
                <table className="min-w-full">
                    <thead className="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th className="px-5 py-3">#</th>
                            <th className="px-5 py-3">{firstHead}</th>
                            <th className="px-5 py-3 text-right">Streams</th>
                            <th className="px-5 py-3 text-right">{moneyLabel}</th>
                            <th className="px-5 py-3 text-right">Share</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {rows.length ? (
                            rows.map((row, index) => {
                                const value = Number(row.collected_revenue || 0);
                                const share = total > 0 ? (value / total) * 100 : 0;
                                return (
                                    <tr key={`${row.name}-${index}`} className="hover:bg-slate-50">
                                        <td className="px-5 py-3 text-sm text-slate-400">{index + 1}</td>
                                        <td className="px-5 py-3 text-sm font-semibold text-slate-900">{row.name || 'Unknown'}</td>
                                        <td className="px-5 py-3 text-right text-sm text-slate-700">{numberFormat(row.streams)}</td>
                                        <td className="px-5 py-3 text-right text-sm font-bold text-slate-950">{moneyFormat(value, currency)}</td>
                                        <td className="px-5 py-3 text-right text-sm text-slate-600">{share.toFixed(1)}%</td>
                                    </tr>
                                );
                            })
                        ) : (
                            <tr>
                                <td colSpan="5" className="px-5 py-12 text-center text-sm text-slate-400">{empty}</td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

export default function Detail({
    role = 'artist',
    by = 'artist',
    name = '',
    artist = '',
    isrc = '',
    filters = {},
    preview = false,
    moneyLabel = 'Gross Revenue',
    currency = 'INR',
    total = 0,
    streams = 0,
    tracks = [],
    stores = [],
    countries = [],
}) {
    const keep = { ...clean(filters), ...(preview ? { preview: 1 } : {}) };
    const back = () => router.get('/analytics', keep);
    const openTrack = (track) =>
        router.get('/analytics/detail', {
            ...keep,
            by: 'track',
            d_name: track.title || '',
            d_artist: track.artist || '',
            d_isrc: track.isrc || '',
        });

    const period = filters?.month
        ? monthFormat(filters.month)
        : filters?.from_month || filters?.to_month
          ? `${monthFormat(filters.from_month) || 'Start'} – ${monthFormat(filters.to_month) || 'Latest'}`
          : 'All months';

    const kind = by === 'artist' ? 'Artist' : by === 'label' ? 'Label' : 'Song';
    const KindIcon = by === 'artist' ? Users : by === 'label' ? Layers3 : Music2;
    const money = moneyLabel === 'Gross Revenue' ? 'Gross revenue' : 'Your earnings';

    return (
        <>
            <Head title={`${name || kind} – Analytics`} />

            <PanelLayout role={role} title="Financial Analytics" subtitle={`${kind} details`}>
                <div className="space-y-6">
                    <button
                        type="button"
                        onClick={back}
                        className="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50"
                    >
                        <ArrowLeft className="h-4 w-4" />
                        Back to Analytics
                    </button>

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <div className="flex flex-wrap items-center justify-between gap-5">
                            <div className="flex min-w-0 items-center gap-4">
                                <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-violet-100 text-violet-700">
                                    <KindIcon className="h-6 w-6" />
                                </div>
                                <div className="min-w-0">
                                    <div className="text-xs font-semibold uppercase tracking-wide text-slate-400">{kind}</div>
                                    <div className="truncate text-xl font-black text-slate-950">{name || 'Unknown'}</div>
                                    <div className="mt-0.5 text-sm text-slate-500">
                                        {by === 'track' && artist ? `${artist} · ` : ''}
                                        {by === 'track' && isrc ? `ISRC ${isrc} · ` : ''}
                                        {period}
                                    </div>
                                </div>
                            </div>

                            <div className="flex gap-8">
                                <div className="text-right">
                                    <div className="text-xs font-semibold uppercase tracking-wide text-slate-400">Streams</div>
                                    <div className="text-lg font-black text-slate-950">{numberFormat(streams)}</div>
                                </div>
                                <div className="text-right">
                                    <div className="text-xs font-semibold uppercase tracking-wide text-slate-400">{money}</div>
                                    <div className="text-lg font-black text-slate-950">{moneyFormat(total, currency)}</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {by !== 'track' && (
                        <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                            <div className="flex items-center gap-3 p-5">
                                <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-slate-100 text-slate-600">
                                    <Music2 className="h-5 w-5" />
                                </div>
                                <div>
                                    <div className="text-base font-bold text-slate-900">Songs</div>
                                    <div className="text-sm text-slate-500">
                                        {numberFormat(tracks.length)} {tracks.length === 1 ? 'song' : 'songs'} of this {kind.toLowerCase()} · click a song to see its stores
                                    </div>
                                </div>
                            </div>
                            <div className="overflow-x-auto">
                                <table className="min-w-full">
                                    <thead className="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                        <tr>
                                            <th className="px-5 py-3">#</th>
                                            <th className="px-5 py-3">Track</th>
                                            <th className="px-5 py-3">ISRC</th>
                                            <th className="px-5 py-3 text-right">Streams</th>
                                            <th className="px-5 py-3 text-right">{money}</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {tracks.length ? (
                                            tracks.map((track, index) => (
                                                <tr
                                                    key={`${track.isrc ?? ''}-${index}`}
                                                    onClick={() => openTrack(track)}
                                                    className="cursor-pointer hover:bg-slate-50"
                                                >
                                                    <td className="px-5 py-3 text-sm text-slate-400">{index + 1}</td>
                                                    <td className="px-5 py-3">
                                                        <div className="font-semibold text-slate-900">{track.title}</div>
                                                        <div className="mt-0.5 text-xs text-slate-500">{track.artist}</div>
                                                    </td>
                                                    <td className="px-5 py-3 text-sm text-slate-600">{track.isrc || '—'}</td>
                                                    <td className="px-5 py-3 text-right text-sm text-slate-700">{numberFormat(track.streams)}</td>
                                                    <td className="px-5 py-3 text-right text-sm font-bold text-slate-950">
                                                        {moneyFormat(track.collected_revenue, currency)}
                                                    </td>
                                                </tr>
                                            ))
                                        ) : (
                                            <tr>
                                                <td colSpan="5" className="px-5 py-12 text-center text-sm text-slate-400">
                                                    No songs in this period.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    <ShareTable
                        icon={Store}
                        title="Stores"
                        subtitle={`Which store brought how much for this ${kind.toLowerCase()}`}
                        firstHead="Store"
                        rows={stores}
                        total={Number(total || 0)}
                        currency={currency}
                        moneyLabel={money}
                        empty="No store data in this period."
                    />

                    {by === 'track' && (
                        <ShareTable
                            icon={Globe2}
                            title="Countries"
                            subtitle="Where this song was played"
                            firstHead="Country"
                            rows={countries}
                            total={Number(total || 0)}
                            currency={currency}
                            moneyLabel={money}
                            empty="This report has no country column."
                        />
                    )}
                </div>
            </PanelLayout>
        </>
    );
}
