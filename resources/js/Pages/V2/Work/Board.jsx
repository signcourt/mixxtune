import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import PanelLayout from '@/V2/Shared/Layouts/PanelLayout';
import PageMessages from '@/V2/Shared/Components/PageMessages';
import { uiPrompt } from '@/ui/dialog';
import { stepDone, stepPending, stepStillClaimed } from '@/V2/Shared/Work/stepActions';

/* W247 MIXXTUNE_WORK_STATION: Manager / Super Admin board - every content item, which step, with whom */
const CHIP = {
    done: 'bg-emerald-100 text-emerald-800 border-emerald-200',
    open: 'bg-blue-100 text-blue-800 border-blue-200',
    pending: 'bg-amber-100 text-amber-900 border-amber-300',
    waiting: 'bg-slate-100 text-slate-500 border-slate-200',
    cancelled: 'bg-slate-50 text-slate-400 border-slate-200 line-through',
};

export default function Board({ role, channels = [], channelId = 0, show = 'open', jobs = [], pending = [], calendar = [], counts = {} }) {
    const [openJob, setOpenJob] = useState(null);
    const form = useForm({ channel_id: channelId || '', song_name: '', release_date: '', claim_days: 30, skip: [] });
    const toggleSkip = (n) => form.setData('skip', form.data.skip.includes(n) ? form.data.skip.filter((x) => x !== n) : [...form.data.skip, n]);
    const go = (params) => router.get('/work/board', { channel: channelId || undefined, show: show === 'closed' ? 'closed' : undefined, ...params }, { preserveScroll: true });
    const active = channels.filter((c) => c.active);

    const create = (e) => {
        e.preventDefault();
        form.post('/work/jobs', { preserveScroll: true, onSuccess: () => form.reset('song_name', 'release_date', 'skip') });
    };
    const closeJob = async (j) => {
        const why = await uiPrompt(`Close the work on "${j.song}"? Its history is kept. Reason (optional):`, '');
        if (why === null) return;
        router.post(`/work/jobs/${j.id}/cancel`, { why }, { preserveScroll: true });
    };
    const claimDate = async (j) => {
        const date = await uiPrompt(`Claim release day for "${j.song}" (YYYY-MM-DD):`, j.claim_on_iso || '');
        if (date === null || !date.trim()) return;
        router.post(`/work/jobs/${j.id}/claim-date`, { date: date.trim() }, { preserveScroll: true });
    };

    const Card = ({ label, value, tone = 'text-slate-900' }) => (
        <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div className="text-sm text-slate-500">{label}</div>
            <div className={`mt-1 text-2xl font-bold ${tone}`}>{value ?? 0}</div>
        </div>
    );

    return (
        <PanelLayout role={role} title="Work board" subtitle="Every video / content: which step it is on, and with whom">
            <Head title="Work board" />
            <PageMessages />
            <div className="space-y-6">
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <Card label="Content in work" value={counts.open} />
                    <Card label="Due today" value={counts.today} tone="text-blue-700" />
                    <Card label="Pending (with a reason)" value={counts.pending} tone="text-amber-700" />
                    <Card label="Late" value={counts.late} tone="text-rose-700" />
                </div>

                <form onSubmit={create} className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div className="mb-3 font-bold text-slate-900">New content work</div>
                    {active.length === 0 ? (
                        <div className="text-sm text-slate-500">Add a channel first: <Link href="/work/channels" className="font-semibold text-violet-700">Channels &amp; desks →</Link></div>
                    ) : (
                        <div className="grid gap-3 md:grid-cols-5">
                            <select value={form.data.channel_id} onChange={(e) => form.setData('channel_id', e.target.value)} className="rounded-lg border border-slate-200 px-3 py-2 text-sm" required>
                                <option value="">Channel…</option>
                                {active.map((c) => <option key={c.id} value={c.id}>{c.name}{c.category ? ` (${c.category})` : ''}</option>)}
                            </select>
                            <input value={form.data.song_name} onChange={(e) => form.setData('song_name', e.target.value)} placeholder="Content / video title" className="rounded-lg border border-slate-200 px-3 py-2 text-sm md:col-span-2" required maxLength={200} />
                            <label className="text-xs text-slate-500">Release date
                                <input type="date" value={form.data.release_date} onChange={(e) => form.setData('release_date', e.target.value)} className="mt-0.5 w-full rounded-lg border border-slate-200 px-3 py-1.5 text-sm text-slate-900" />
                            </label>
                            <label className="text-xs text-slate-500">Release claim after (days)
                                <input type="number" min="1" max="365" value={form.data.claim_days} onChange={(e) => form.setData('claim_days', e.target.value)} className="mt-0.5 w-full rounded-lg border border-slate-200 px-3 py-1.5 text-sm text-slate-900" />
                            </label>
                            <div className="flex flex-wrap items-center gap-4 text-sm text-slate-700 md:col-span-5">
                                <span className="text-xs text-slate-500">This content needs:</span>
                                {[[1, 'Audio'], [2, 'Video'], [3, 'Poster / thumbnail']].map(([n, label]) => (
                                    <label key={n} className="flex items-center gap-1.5"><input type="checkbox" checked={!form.data.skip.includes(n)} onChange={() => toggleSkip(n)} /> {label}</label>
                                ))}
                            </div>
                            <button disabled={form.processing} className="rounded-lg bg-violet-600 px-4 py-2 text-sm font-semibold text-white hover:bg-violet-700 disabled:opacity-50 md:col-span-5 md:justify-self-start">Create — tell the desks</button>
                        </div>
                    )}
                </form>

                {pending.length > 0 && (
                    <div className="rounded-2xl border border-amber-200 bg-white shadow-sm">
                        <div className="border-b border-amber-100 p-4 font-bold text-slate-900">Pending — reasons ({pending.length})</div>
                        <div className="divide-y divide-slate-100">
                            {pending.map((p) => (
                                <div key={p.id} className="p-4 text-sm">
                                    <div className="font-semibold text-slate-900">{p.title} — {p.song} <span className="font-normal text-slate-400">· {p.channel}</span></div>
                                    <div className="mt-1 text-amber-900">“{p.reason}”</div>
                                    <div className="mt-1 text-xs text-slate-500">{p.by || '—'} · since {p.since}{p.due ? ` · due ${p.due}` : ''}</div>
                                </div>
                            ))}
                        </div>
                    </div>
                )}

                <div className="rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-4">
                        <div className="font-bold text-slate-900">{show === 'closed' ? 'Finished / closed' : 'Content in work'} ({jobs.length})</div>
                        <div className="flex flex-wrap gap-2">
                            <select value={channelId || ''} onChange={(e) => go({ channel: e.target.value || undefined })} className="rounded-lg border border-slate-200 px-3 py-1.5 text-sm">
                                <option value="">All channels</option>
                                {channels.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </select>
                            <button onClick={() => go({ show: show === 'closed' ? undefined : 'closed' })} className="rounded-lg border border-slate-200 px-3 py-1.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">{show === 'closed' ? 'Show content in work' : 'Show finished'}</button>
                        </div>
                    </div>
                    {jobs.length === 0 ? (
                        <div className="p-8 text-center text-sm text-slate-500">Nothing here.</div>
                    ) : (
                        <div className="divide-y divide-slate-100">
                            {jobs.map((j) => (
                                <div key={j.id} className="p-4">
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <button onClick={() => setOpenJob(openJob === j.id ? null : j.id)} className="min-w-0 text-left">
                                            <div className="font-semibold text-slate-900">{j.song} <span className="font-normal text-slate-400">· {j.channel}</span></div>
                                            <div className="text-xs text-slate-500">
                                                {j.release_date ? `Release ${j.release_date} · ` : ''}Now: <span className="font-semibold text-slate-700">{j.at}</span>
                                                {j.claim_on ? ` · claim release ${j.claim_on}` : ''}
                                            </div>
                                        </button>
                                        <div className="flex flex-wrap gap-2 text-xs">
                                            {j.video_url && <a href={j.video_url} target="_blank" rel="noreferrer" className="rounded-lg border border-slate-200 px-2.5 py-1 font-semibold text-violet-700 hover:bg-violet-50">Video ↗</a>}
                                            {j.status === 'open' && j.claim_on && <button onClick={() => claimDate(j)} className="rounded-lg border border-slate-200 px-2.5 py-1 font-semibold text-slate-700 hover:bg-slate-50">Change claim day</button>}
                                            {j.status === 'open' && <button onClick={() => closeJob(j)} className="rounded-lg border border-slate-200 px-2.5 py-1 font-semibold text-slate-500 hover:bg-slate-50">Close</button>}
                                        </div>
                                    </div>
                                    <div className="mt-3 flex flex-wrap gap-1.5">
                                        {j.steps.map((s) => (
                                            <span key={s.id} title={`${s.title} — ${s.desk}`} className={`rounded-full border px-2.5 py-1 text-xs font-semibold ${s.late ? 'border-rose-300 bg-rose-100 text-rose-800' : CHIP[s.status] || CHIP.waiting}`}>
                                                {s.status === 'done' ? '✔ ' : ''}{s.step}. {s.title}{s.status === 'cancelled' ? ' · not needed' : ''}{s.round > 1 ? ` (${s.round})` : ''}{s.late ? ' · late' : s.status === 'pending' ? ' · pending' : s.opens ? ` · ${s.opens}` : ''}
                                            </span>
                                        ))}
                                    </div>
                                    {openJob === j.id && (
                                        <div className="mt-3 overflow-x-auto rounded-xl border border-slate-100">
                                            <table className="w-full text-left text-xs">
                                                <thead className="bg-slate-50 text-slate-500"><tr><th className="p-2">Step</th><th className="p-2">Desk</th><th className="p-2">With</th><th className="p-2">State</th><th className="p-2">Due</th><th className="p-2">Note</th><th className="p-2"></th></tr></thead>
                                                <tbody className="divide-y divide-slate-100">
                                                    {j.steps.map((s) => (
                                                        <tr key={s.id}>
                                                            <td className="p-2 font-semibold text-slate-800">{s.step}. {s.title}{s.round > 1 ? ` (round ${s.round})` : ''}</td>
                                                            <td className="p-2 text-slate-600">{s.desk}</td>
                                                            <td className="p-2 text-slate-600">{s.with || <span className="text-rose-600">nobody on this desk</span>}</td>
                                                            <td className="p-2">{s.status}{s.done_at ? ` · ${s.done_at}` : ''}{s.opens ? ` · opens ${s.opens}` : ''}</td>
                                                            <td className={`p-2 ${s.late ? 'font-semibold text-rose-600' : 'text-slate-600'}`}>{s.due || '—'}</td>
                                                            <td className="p-2 text-slate-600">{s.reason || s.note || ''}{s.link ? <a href={s.link} target="_blank" rel="noreferrer" className="ml-1 font-semibold text-violet-700">link ↗</a> : null}</td>
                                                            <td className="p-2 whitespace-nowrap">
                                                                {s.can_act && j.status === 'open' && (
                                                                    <>
                                                                        <button onClick={() => stepDone({ ...s, song: j.song, need_link: s.step === 4 })} className="font-semibold text-emerald-700 hover:underline">Done</button>
                                                                        {s.step === 7 && <button onClick={() => stepStillClaimed({ ...s, song: j.song })} className="ml-2 font-semibold text-rose-700 hover:underline">Still claimed</button>}
                                                                        <button onClick={() => stepPending({ ...s, song: j.song })} className="ml-2 font-semibold text-amber-700 hover:underline">Pending</button>
                                                                    </>
                                                                )}
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                </div>

                <div className="rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div className="border-b border-slate-100 p-4 font-bold text-slate-900">Calendar — coming dates ({calendar.length})</div>
                    {calendar.length === 0 ? (
                        <div className="p-8 text-center text-sm text-slate-500">No dated step is open.</div>
                    ) : (
                        <div className="divide-y divide-slate-100">
                            {calendar.map((c, i) => (
                                <div key={i} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2 text-sm">
                                    <span className={`w-36 shrink-0 font-semibold ${c.late ? 'text-rose-600' : c.today ? 'text-blue-700' : 'text-slate-700'}`}>{c.date}{c.late ? ' · late' : c.today ? ' · today' : ''}</span>
                                    <span className="min-w-0 flex-1 text-slate-800">{c.title} — {c.song} <span className="text-slate-400">· {c.channel}</span></span>
                                    <span className="text-xs text-slate-500">{c.desk}{c.status === 'pending' ? ' · pending' : ''}</span>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </PanelLayout>
    );
}
