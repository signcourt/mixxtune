import { Head, Link, router } from '@inertiajs/react';
import PanelLayout from '@/V2/Shared/Layouts/PanelLayout';
import PageMessages from '@/V2/Shared/Components/PageMessages';
import WorkFreshPopup from '@/V2/Shared/Work/WorkFreshPopup';
import { stepDone, stepPending, stepStillClaimed } from '@/V2/Shared/Work/stepActions';

/* W247 MIXXTUNE_WORK_STATION: a staff member's own work - channels, and the steps on their desk */
function StepCard({ s, later = false }) {
    return (
        <div className={`rounded-2xl border bg-white p-4 shadow-sm ${s.late ? 'border-rose-300' : s.status === 'pending' ? 'border-amber-300' : 'border-slate-200'}`}>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="rounded-full bg-violet-100 px-2.5 py-0.5 text-xs font-bold text-violet-700">Step {s.step}{s.round > 1 ? ` · round ${s.round}` : ''}</span>
                        <span className="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">{s.desk}</span>
                        {s.late && <span className="rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-bold text-rose-700">Late</span>}
                        {s.status === 'pending' && <span className="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-bold text-amber-800">Pending</span>}
                    </div>
                    <div className="mt-2 text-base font-bold text-slate-900">{s.title}</div>
                    <div className="text-sm text-slate-700">{s.song}</div>
                    <div className="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-xs text-slate-500">
                        <a href={s.channel_url} target="_blank" rel="noreferrer" className="font-semibold text-violet-700 hover:underline">{s.channel} ↗</a>
                        {s.release_date && <span>Release: {s.release_date}</span>}
                        {s.due && <span className={s.late ? 'font-semibold text-rose-600' : ''}>Due: {s.due}</span>}
                        {later && s.opens && <span>Opens: {s.opens}</span>}
                        {s.video_url && <a href={s.video_url} target="_blank" rel="noreferrer" className="font-semibold text-violet-700 hover:underline">Video ↗</a>}
                    </div>
                    {s.reason && <div className="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900">Pending reason: {s.reason}</div>}
                    {s.note && <div className="mt-2 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-700">{s.note}</div>}
                </div>
                {!later && (
                    <div className="flex flex-wrap gap-2">
                        <button onClick={() => stepDone(s)} className="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-700">{s.step === 7 ? 'All clear — Done' : 'Done'}</button>
                        {s.step === 7 && <button onClick={() => stepStillClaimed(s)} className="rounded-lg border border-rose-200 bg-rose-50 px-4 py-2 text-sm font-bold text-rose-700 hover:bg-rose-100">Still claimed</button>}
                        <button onClick={() => stepPending(s)} className="rounded-lg border border-amber-200 bg-amber-50 px-4 py-2 text-sm font-bold text-amber-800 hover:bg-amber-100">Pending</button>
                    </div>
                )}
            </div>
        </div>
    );
}

export default function My({ role, boss = false, channels = [], now = [], later = [], recent = [] }) {
    return (
        <PanelLayout role={role} title="Work Station" subtitle={boss ? 'Every open step on every channel' : 'Your channels and the work on your desk'}>
            <Head title="Work Station" />
            <PageMessages />
            <WorkFreshPopup />
            <div className="space-y-6">
                {boss && (
                    <div className="flex flex-wrap gap-2">
                        <Link href="/work/board" className="rounded-lg bg-violet-600 px-4 py-2 text-sm font-semibold text-white hover:bg-violet-700">Board</Link>
                        <Link href="/work/channels" className="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Channels &amp; desks</Link>
                    </div>
                )}

                <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div className="mb-3 font-bold text-slate-900">{boss ? 'Channels' : 'My channels'}</div>
                    {channels.length === 0 ? (
                        <div className="text-sm text-slate-500">{boss ? 'No channel yet — add one under Channels & desks.' : 'You are not on any channel yet. Your manager will put you on one.'}</div>
                    ) : (
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {channels.map((c) => (
                                <a key={c.id} href={c.url} target="_blank" rel="noreferrer" className="rounded-xl border border-slate-200 p-3 hover:border-violet-300 hover:bg-violet-50">
                                    <div className="font-semibold text-slate-900">▶ {c.name} ↗</div>
                                    {(c.category || c.desks.length > 0) && <div className="mt-1 text-xs text-slate-500">{[c.category, ...c.desks].filter(Boolean).join(' · ')}</div>}
                                </a>
                            ))}
                        </div>
                    )}
                </div>

                <div>
                    <div className="mb-3 font-bold text-slate-900">To do now ({now.length})</div>
                    {now.length === 0 ? (
                        <div className="rounded-2xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500">Nothing is waiting on your desk right now.</div>
                    ) : (
                        <div className="space-y-3">{now.map((s) => <StepCard key={s.id} s={s} />)}</div>
                    )}
                </div>

                {later.length > 0 && (
                    <div>
                        <div className="mb-3 font-bold text-slate-900">Coming on a date ({later.length})</div>
                        <div className="space-y-3">{later.map((s) => <StepCard key={s.id} s={s} later />)}</div>
                    </div>
                )}

                {recent.length > 0 && (
                    <div className="rounded-2xl border border-slate-200 bg-white shadow-sm">
                        <div className="border-b border-slate-100 p-4 font-bold text-slate-900">Done by me lately</div>
                        <div className="divide-y divide-slate-100">
                            {recent.map((r, i) => (
                                <div key={i} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2 text-sm">
                                    <span className="text-slate-800">✔ {r.title} — {r.song} <span className="text-slate-400">· {r.channel}</span></span>
                                    <span className="text-xs text-slate-500">{r.when}</span>
                                </div>
                            ))}
                        </div>
                    </div>
                )}
            </div>
        </PanelLayout>
    );
}
