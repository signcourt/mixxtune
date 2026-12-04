import { Head, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import PanelLayout from '@/V2/Shared/Layouts/PanelLayout';
import PageMessages from '@/V2/Shared/Components/PageMessages';

/* W251 MIXXTUNE_WORK_CLOCK: Super Admin - every staff member's day: worked / inactive / break / no signal */
const hms = (s) => `${Math.floor(s / 3600)}h ${String(Math.floor((s % 3600) / 60)).padStart(2, '0')}m ${String(s % 60).padStart(2, '0')}s`;
const LIVE = {
    active: ['Working now', 'bg-emerald-500'],
    idle: ['Inactive now', 'bg-amber-400'],
    break: ['On break', 'bg-blue-400'],
    off: ['No signal', 'bg-rose-500'],
};
const SEG = { active: 'bg-emerald-500', idle: 'bg-amber-400', break: 'bg-blue-400', off: 'bg-rose-300' };
const SEG_LABEL = { active: 'Working', idle: 'Inactive', break: 'Break', off: 'No signal (page closed / logged out)' };
const DAY = { green: 'bg-emerald-100 text-emerald-800', yellow: 'bg-amber-100 text-amber-800', red: 'bg-rose-100 text-rose-800' };

export default function WorkTime({ date, today, isToday, rows = [], targetHours = 8, week = {}, dayNames = {}, shift: dayShift = null, lunch = null, askAfter = 120, answerWithin = 60 }) {
    const [open, setOpen] = useState(null);
    /* W254: office hours of the week */
    const [weekOpen, setWeekOpen] = useState(false);
    const [days, setDays] = useState(week);
    const setDay = (d, k, v) => setDays({ ...days, [d]: { ...days[d], [k]: v } });
    const saveWeek = () => router.post('/office/admin/worktime/week', { days }, { preserveScroll: true, onSuccess: () => setWeekOpen(false) });
    /* W253: lunch break for everybody */
    const [lunchAt, setLunchAt] = useState(lunch?.at || '');
    const [lunchMin, setLunchMin] = useState(lunch?.minutes || 30);

    /* today's numbers refresh by themselves */
    useEffect(() => {
        if (!isToday) return undefined;
        const t = window.setInterval(() => router.reload({ only: ['rows'], preserveScroll: true }), 60000);
        return () => window.clearInterval(t);
    }, [isToday]);

    const go = (d) => router.get('/office/admin/worktime', { date: d }, { preserveScroll: true });
    const shift = (n) => {
        const d = new Date(`${date}T00:00:00`);
        d.setDate(d.getDate() + n);
        const iso = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
        if (iso <= today) go(iso);
    };

    return (
        <PanelLayout role="super_admin" title="Work time" subtitle="From login to logout: how long each staff member really worked">
            <Head title="Work time" />
            <PageMessages />
            <div className="space-y-5">
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div className="flex items-center gap-2">
                        <button onClick={() => shift(-1)} className="rounded-lg border border-slate-200 px-3 py-1.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">←</button>
                        <input type="date" value={date} max={today} onChange={(e) => e.target.value && go(e.target.value)} className="rounded-lg border border-slate-200 px-3 py-1.5 text-sm" />
                        <button onClick={() => shift(1)} disabled={isToday} className="rounded-lg border border-slate-200 px-3 py-1.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-40">→</button>
                        {!isToday && <button onClick={() => go(today)} className="rounded-lg bg-violet-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-violet-700">Today</button>}
                    </div>
                    <div className="flex flex-wrap items-center gap-3 text-sm text-slate-600">
                        <span>{dayShift ? <>This day: <span className="font-semibold text-slate-900">{dayShift}</span> · full day = {targetHours} h of work{lunch ? ' (lunch taken out)' : ''}</> : <span className="font-semibold text-slate-900">This day is a weekly off</span>}</span>
                        <button onClick={() => { setDays(week); setWeekOpen(true); }} className="rounded-lg bg-violet-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-violet-700">🗓 Office hours (week)</button>
                    </div>
                </div>

                <form onSubmit={(e) => { e.preventDefault(); router.post('/office/admin/worktime/lunch', { at: lunchAt, minutes: lunchMin }, { preserveScroll: true }); }} className="flex flex-wrap items-center gap-2 rounded-2xl border border-slate-200 bg-white p-4 text-sm text-slate-600 shadow-sm">
                    <span className="font-bold text-slate-900">🍽️ Lunch break</span>
                    every day at
                    <input type="time" value={lunchAt} onChange={(e) => setLunchAt(e.target.value)} className="rounded-lg border border-slate-200 px-2 py-1.5 text-sm" />
                    for
                    <input type="number" min="5" max="180" value={lunchMin} onChange={(e) => setLunchMin(e.target.value)} className="w-20 rounded-lg border border-slate-200 px-2 py-1.5 text-sm" />
                    minutes
                    <button className="rounded-lg bg-violet-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-violet-700">Save</button>
                    {lunch && <button type="button" onClick={() => { setLunchAt(''); router.post('/office/admin/worktime/lunch', { at: '', minutes: 0 }, { preserveScroll: true }); }} className="rounded-lg border border-slate-200 px-3 py-1.5 text-sm font-semibold text-slate-600 hover:bg-slate-50">Remove</button>}
                    <span className="text-xs text-slate-500">{lunch ? `Now: ${lunch.from} – ${lunch.to}. At that time every staff screen shows "Lunch break" in the centre, and it is break time for everybody — confirmed or not.` : 'Not set.'}</span>
                </form>

                <div className="flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-500">
                    <span><span className="mr-1 inline-block h-2.5 w-2.5 rounded-full bg-emerald-500" />Green: working (keyboard / mouse in use)</span>
                    <span><span className="mr-1 inline-block h-2.5 w-2.5 rounded-full bg-amber-400" />Yellow: inactive (no activity for {Math.round(askAfter / 60)} min and no answer in {answerWithin}s)</span>
                    <span><span className="mr-1 inline-block h-2.5 w-2.5 rounded-full bg-rose-500" />Red: no signal (page closed, computer off, logged out)</span>
                    <span><span className="mr-1 inline-block h-2.5 w-2.5 rounded-full bg-blue-400" />Blue: break</span>
                </div>

                {rows.length === 0 ? (
                    <div className="rounded-2xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500">No staff yet.</div>
                ) : rows.map((s) => {
                    const [liveText, liveDot] = LIVE[s.live] || LIVE.off;
                    const span = s.first_ts && s.last_ts ? Math.max(1, s.last_ts - s.first_ts) : 0;
                    return (
                        <div key={s.id} className="rounded-2xl border border-slate-200 bg-white shadow-sm">
                            <button onClick={() => setOpen(open === s.id ? null : s.id)} className="flex w-full flex-wrap items-center justify-between gap-3 p-4 text-left">
                                <div className="min-w-0">
                                    <div className="flex items-center gap-2 font-semibold text-slate-900">
                                        {isToday && <span className={`inline-block h-3 w-3 rounded-full ${s.first ? liveDot : 'bg-slate-300'}`} title={liveText} />}
                                        {s.name}
                                        {isToday && s.first && <span className="text-xs font-normal text-slate-500">· {liveText}</span>}
                                        {!s.account_active && <span className="rounded bg-slate-200 px-1.5 text-[11px] text-slate-600">Inactive account</span>}
                                    </div>
                                    <div className="text-xs text-slate-500">
                                        {s.first ? `${s.first} – ${s.last}` : (s.holiday ? 'Weekly off' : 'No login on this day')}
                                        {s.late ? <span className="font-semibold text-rose-600"> · came {hms(s.late)} late</span> : null}
                                        {s.first && (!isToday || s.live === 'off') ? ` · stopped at ${s.last} (computer off, page closed or logged out)` : ''}
                                        {s.mode ? ` · ${s.mode === 'system' ? 'whole-computer check' : 'this page only (permission not given)'}` : ''}
                                    </div>
                                </div>
                                <div className="flex flex-wrap items-center gap-x-5 gap-y-1 text-sm">
                                    <span className="font-mono font-bold text-emerald-700">{hms(s.active)}</span>
                                    <span className="font-mono text-amber-700">{hms(s.idle)}</span>
                                    <span className="font-mono text-blue-700">{hms(s.break)}</span>
                                    <span className="font-mono text-rose-700">{hms(s.off)}</span>
                                    {s.holiday
                                        ? <span className="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-600">Weekly off</span>
                                        : <span className={`rounded-full px-2.5 py-1 text-xs font-bold ${DAY[s.colour]}`}>{s.left === 0 ? 'Time complete' : `${hms(s.left)} short`}</span>}
                                </div>
                            </button>
                            <div className="px-4 pb-4">
                                <div className="h-2 overflow-hidden rounded-full bg-slate-100"><div className={`h-full ${s.colour === 'green' ? 'bg-emerald-500' : s.colour === 'yellow' ? 'bg-amber-400' : 'bg-rose-400'}`} style={{ width: `${s.percent}%` }} /></div>
                                {span > 0 && (
                                    <div className="relative mt-2 h-4 overflow-hidden rounded bg-slate-100" title="The day, from first login to last signal">
                                        {s.segments.map((g, i) => (
                                            <div key={i} title={`${SEG_LABEL[g.state]} ${g.from} – ${g.to}`} className={`absolute top-0 h-full ${SEG[g.state]}`} style={{ left: `${(100 * (g.from_ts - s.first_ts)) / span}%`, width: `${Math.max(0.3, (100 * (g.to_ts - g.from_ts)) / span)}%` }} />
                                        ))}
                                    </div>
                                )}
                                {open === s.id && (
                                    <div className="mt-3 overflow-x-auto rounded-xl border border-slate-100">
                                        {s.segments.length === 0 ? (
                                            <div className="p-4 text-center text-xs text-slate-500">Nothing recorded on this day.</div>
                                        ) : (
                                            <table className="w-full text-left text-xs">
                                                <thead className="bg-slate-50 text-slate-500"><tr><th className="p-2">From</th><th className="p-2">To</th><th className="p-2">What</th><th className="p-2 text-right">How long</th></tr></thead>
                                                <tbody className="divide-y divide-slate-100">
                                                    {s.segments.map((g, i) => (
                                                        <tr key={i}>
                                                            <td className="p-2 font-mono">{g.from}</td>
                                                            <td className="p-2 font-mono">{g.to}</td>
                                                            <td className="p-2"><span className={`mr-1.5 inline-block h-2 w-2 rounded-full ${SEG[g.state]}`} />{g.lunch ? 'Lunch break (not at the computer)' : SEG_LABEL[g.state]}</td>
                                                            <td className="p-2 text-right font-mono">{hms(g.seconds)}</td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        )}
                                    </div>
                                )}
                            </div>
                        </div>
                    );
                })}
                {weekOpen && (
                    <div className="fixed inset-0 z-[80] flex items-center justify-center bg-slate-900/50 p-4" role="dialog" aria-modal="true">
                        <div className="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl">
                            <div className="text-base font-bold text-slate-900">Office hours of the week</div>
                            <p className="mt-1 text-xs text-slate-500">Tick the working days and set from – to. A day without a tick is a weekly off. A full day of work = these hours minus the lunch break.</p>
                            <div className="mt-3 divide-y divide-slate-100">
                                {Object.entries(dayNames).map(([d, name]) => (
                                    <div key={d} className="flex flex-wrap items-center gap-3 py-2 text-sm">
                                        <label className="flex w-32 items-center gap-2 font-semibold text-slate-800">
                                            <input type="checkbox" checked={Boolean(days[d]?.on)} onChange={(e) => setDay(d, 'on', e.target.checked)} /> {name}
                                        </label>
                                        {days[d]?.on ? (
                                            <>
                                                <input type="time" value={days[d]?.from || '10:00'} onChange={(e) => setDay(d, 'from', e.target.value)} className="rounded-lg border border-slate-200 px-2 py-1.5 text-sm" />
                                                <span className="text-slate-400">to</span>
                                                <input type="time" value={days[d]?.to || '19:00'} onChange={(e) => setDay(d, 'to', e.target.value)} className="rounded-lg border border-slate-200 px-2 py-1.5 text-sm" />
                                            </>
                                        ) : <span className="text-sm font-semibold text-slate-400">Off</span>}
                                    </div>
                                ))}
                            </div>
                            <button type="button" onClick={() => { const m = days.mon; const n = {}; Object.keys(dayNames).forEach((d) => { n[d] = days[d]?.on ? { ...days[d], from: m.from, to: m.to } : days[d]; }); setDays(n); }} className="mt-2 text-xs font-semibold text-violet-700 hover:underline">Copy Monday&apos;s time to every working day</button>
                            <div className="mt-5 flex justify-end gap-2">
                                <button onClick={() => setWeekOpen(false)} className="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
                                <button onClick={saveWeek} className="rounded-xl bg-violet-600 px-4 py-2 text-sm font-semibold text-white hover:bg-violet-700">Save</button>
                            </div>
                        </div>
                    </div>
                )}
                <div className="text-xs text-slate-400">Columns: worked · inactive · break · no signal. Click a name for the full list of stretches. Only &quot;in use / not in use&quot; is recorded — never what is typed or shown on the screen.</div>
            </div>
        </PanelLayout>
    );
}
