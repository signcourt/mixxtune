import { router } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { uiAlert, uiConfirm } from '@/ui/dialog';

/*
 * W261 MIXXTUNE_UNMAPPED_NO_ISRC
 * Some report lines come without an ISRC (the sender left the code empty). The list below this box works
 * by ISRC, so those lines never showed up there - but the report could not be approved because of them.
 * Here they are listed by song / artist / label name, and the Super Admin gives them a label by hand.
 * Only these lines change; no ISRC rule is saved (there is no code to remember).
 */
const inr = (v) => new Intl.NumberFormat('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 4 }).format(Number(v || 0));
const rateText = (l) => (l?.revenue_share_percentage === null || l?.revenue_share_percentage === undefined || l?.revenue_share_percentage === '' ? 'RATE NOT SET' : `${Number(l.revenue_share_percentage).toFixed(2)}%`);

export default function NoIsrcRows({ data = null, labels = [], reportImportId = null }) {
    const rows = data?.rows || [];
    const [picked, setPicked] = useState([]);
    const [labelId, setLabelId] = useState('');
    const [find, setFind] = useState('');
    const [saving, setSaving] = useState(false);

    const shown = useMemo(() => {
        const q = find.trim().toLowerCase();
        const list = q ? labels.filter((l) => `${l.name} ${l.account_name || ''} ${l.account_email || ''} ${l.public_id || ''}`.toLowerCase().includes(q)) : labels;
        return list.slice(0, 300);
    }, [labels, find]);

    if (!data || Number(data.count || 0) === 0) return null;

    const toggle = (id) => setPicked((p) => (p.includes(id) ? p.filter((x) => x !== id) : [...p, id]));
    const all = rows.length > 0 && picked.length === rows.length;
    /* the label written in the file, if exactly one of our labels has that name */
    const guess = (row) => {
        const n = String(row.label_name || '').trim().toLowerCase();
        if (!n) return null;
        const m = labels.filter((l) => String(l.name || '').trim().toLowerCase() === n);
        return m.length === 1 ? m[0] : null;
    };
    const useGuess = (row) => { const g = guess(row); if (g) { setLabelId(String(g.id)); setFind(''); setPicked((p) => (p.includes(row.id) ? p : [...p, row.id])); } };

    const save = async () => {
        const label = labels.find((l) => String(l.id) === String(labelId));
        if (!picked.length) { await uiAlert('Tick the lines you want to map first.'); return; }
        if (!label) { await uiAlert('Choose the label these lines belong to.'); return; }
        if (label.revenue_share_percentage === null || label.revenue_share_percentage === undefined || label.revenue_share_percentage === '') {
            await uiAlert(`Revenue Rate is not set for "${label.name}".\n\nSet the Label Rate first (Accounts & Access → Labels), then map these lines.`);
            return;
        }
        const total = rows.filter((r) => picked.includes(r.id)).reduce((s, r) => s + Number(r.collected_revenue || 0), 0);
        if (!(await uiConfirm(`Give ${picked.length} line${picked.length === 1 ? '' : 's'} (revenue ${inr(total)}) to "${label.name}"${label.account_name ? ` — ${label.account_name}` : ''} at ${rateText(label)}?\n\nOnly these lines change. You can do this only while the report is under review.`, { okText: 'Yes, map them' }))) return;
        setSaving(true);
        router.post('/super-admin/unmapped-revenue/map-rows-without-isrc', { row_ids: picked, catalogue_label_id: Number(labelId), report_import_id: reportImportId || null }, {
            preserveScroll: true,
            onSuccess: () => { setPicked([]); },
            onFinish: () => setSaving(false),
        });
    };

    return (
        <section data-no-isrc-rows="1" className="overflow-hidden rounded-2xl border border-amber-300 bg-white shadow-sm">
            <div className="border-b border-amber-200 bg-amber-50 px-5 py-4">
                <h2 className="font-bold text-amber-950">Lines without an ISRC — {Number(data.count).toLocaleString('en-IN')} line{Number(data.count) === 1 ? '' : 's'} · revenue {inr(data.revenue)}</h2>
                <p className="mt-1 text-xs text-amber-900">The report has no ISRC on these lines, so they cannot be matched by code and do not appear in the list below. Check each one by its song, artist and label name, then give it its label here. The report cannot be approved until they are mapped.</p>
            </div>
            <div className="overflow-x-auto">
                <table className="w-full min-w-[980px] text-left text-sm">
                    <thead className="bg-slate-50 text-[11px] font-bold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th className="px-4 py-3"><input type="checkbox" checked={all} onChange={() => setPicked(all ? [] : rows.map((r) => r.id))} aria-label="Select all" /></th>
                            <th className="px-3 py-3">Song</th><th className="px-3 py-3">Artist</th><th className="px-3 py-3">Label in the file</th><th className="px-3 py-3">Store</th><th className="px-3 py-3">Month</th><th className="px-3 py-3 text-right">Revenue</th><th className="px-3 py-3">Report</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((r) => {
                            const g = guess(r);
                            return (
                                <tr key={r.id} className="border-t border-slate-100">
                                    <td className="px-4 py-3"><input type="checkbox" checked={picked.includes(r.id)} onChange={() => toggle(r.id)} aria-label={`Select line ${r.id}`} /></td>
                                    <td className="px-3 py-3"><div className="font-semibold text-slate-900">{r.track_title || '—'}</div><div className="text-xs text-slate-500">{r.album_title || ''}{r.upc ? ` · UPC ${r.upc}` : ''}</div></td>
                                    <td className="px-3 py-3 text-slate-700">{r.track_artist || '—'}</td>
                                    <td className="px-3 py-3 text-slate-700">{r.label_name || '—'}{g && <button type="button" onClick={() => useGuess(r)} className="ml-2 rounded-md border border-violet-200 px-2 py-0.5 text-[11px] font-semibold text-violet-700 hover:bg-violet-50">use this label</button>}</td>
                                    <td className="px-3 py-3 text-slate-700">{r.platform || '—'}</td>
                                    <td className="px-3 py-3 text-slate-700">{r.sale_month || '—'}</td>
                                    <td className="px-3 py-3 text-right font-semibold text-slate-900">{inr(r.collected_revenue)}</td>
                                    <td className="px-3 py-3 text-xs text-slate-500">#{r.report_import_id}</td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
            {Number(data.count) > rows.length && <div className="border-t border-slate-100 px-5 py-2 text-xs text-slate-500">Showing the {rows.length} biggest lines. Map these and the next ones appear.</div>}
            <div className="flex flex-wrap items-end gap-3 border-t border-slate-200 bg-slate-50 px-5 py-4">
                <label className="block text-xs font-semibold text-slate-600">Find a label
                    <input value={find} onChange={(e) => setFind(e.target.value)} placeholder="label or account name" className="mt-1 block h-10 w-56 rounded-lg border border-slate-300 px-3 text-sm" />
                </label>
                <label className="block min-w-0 flex-1 text-xs font-semibold text-slate-600">These lines belong to
                    <select value={labelId} onChange={(e) => setLabelId(e.target.value)} className="mt-1 block h-10 w-full rounded-lg border border-slate-300 px-3 text-sm">
                        <option value="">— choose the label —</option>
                        {labelId && !shown.some((l) => String(l.id) === String(labelId)) && labels.filter((l) => String(l.id) === String(labelId)).map((l) => <option key={l.id} value={l.id}>{l.name}{l.account_name ? ` — ${l.account_name}` : ''} · {rateText(l)}</option>)}
                        {shown.map((l) => <option key={l.id} value={l.id}>{l.name}{l.account_name ? ` — ${l.account_name}` : ''} · {rateText(l)} · #{l.id}</option>)}
                    </select>
                </label>
                <button type="button" onClick={save} disabled={saving || !picked.length || !labelId} className="h-10 rounded-lg bg-violet-700 px-5 text-sm font-bold text-white hover:bg-violet-800 disabled:cursor-not-allowed disabled:opacity-50">{saving ? 'Mapping…' : `Map ${picked.length} selected line${picked.length === 1 ? '' : 's'}`}</button>
            </div>
        </section>
    );
}
