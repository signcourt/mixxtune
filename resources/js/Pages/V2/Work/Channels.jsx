import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import PanelLayout from '@/V2/Shared/Layouts/PanelLayout';
import PageMessages from '@/V2/Shared/Components/PageMessages';
import { uiConfirm } from '@/ui/dialog';

/* W247 MIXXTUNE_WORK_STATION: channels (name + link) and who sits on which desk of each channel */
function ChannelCard({ c, desks, people }) {
    const [edit, setEdit] = useState(false);
    /* W252: a channel is one short row; a click on it opens the desks below */
    const [open, setOpen] = useState(false);
    const filled = Object.keys(desks).filter((k) => k !== 'manager' && c.staff.some((s) => s.desk === k)).length;
    const need = Object.keys(desks).filter((k) => k !== 'manager').length;
    const form = useForm({ id: c.id, name: c.name, url: c.url, category: c.category || '', active: c.active });
    const seat = useForm({ user_id: '', desk: 'audio' });
    const save = (e) => {
        e.preventDefault();
        form.post('/work/channels', { preserveScroll: true, onSuccess: () => setEdit(false) });
    };
    const add = (e) => {
        e.preventDefault();
        seat.post(`/work/channels/${c.id}/staff`, { preserveScroll: true, onSuccess: () => seat.reset('user_id') });
    };
    const remove = async (s) => {
        if (!(await uiConfirm(`Take ${s.name} off the ${desks[s.desk] || s.desk} desk of ${c.name}?`, { okText: 'Yes, remove' }))) return;
        router.post(`/work/channels/${c.id}/staff/${s.id}/remove`, {}, { preserveScroll: true });
    };
    const list = seat.data.desk === 'manager' ? people.filter((p) => p.role === 'admin') : people;

    return (
        <div className={`rounded-xl border bg-white shadow-sm ${c.active ? 'border-slate-200' : 'border-slate-200 opacity-70'}`}>
            <div className="flex items-center justify-between gap-3 px-4 py-2.5">
                <button type="button" onClick={() => setOpen(!open)} className="flex min-w-0 flex-1 items-center gap-2 text-left">
                    <span className="w-3 shrink-0 text-xs text-slate-400">{open ? '▼' : '▶'}</span>
                    <span className="truncate text-sm font-bold text-slate-900">{c.name}</span>
                    {c.category && <span className="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">{c.category}</span>}
                    {!c.active && <span className="shrink-0 rounded-full bg-slate-200 px-2 py-0.5 text-[11px] font-semibold text-slate-600">not active</span>}
                </button>
                <div className="flex shrink-0 items-center gap-3 text-xs">
                    <span className={`font-semibold ${filled === need ? 'text-emerald-700' : 'text-rose-600'}`}>{filled}/{need} desks</span>
                    <span className="text-slate-500">{c.open_jobs} in work</span>
                    <a href={c.url} target="_blank" rel="noreferrer" className="font-semibold text-violet-700 hover:underline">Open ↗</a>
                </div>
            </div>
            {open && (
            <div className="border-t border-slate-100 p-4">
            {edit ? (
                <form onSubmit={save} className="grid gap-2 md:grid-cols-6">
                    <input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} className="rounded-lg border border-slate-200 px-3 py-2 text-sm md:col-span-2" required />
                    <input value={form.data.url} onChange={(e) => form.setData('url', e.target.value)} className="rounded-lg border border-slate-200 px-3 py-2 text-sm md:col-span-2" required />
                    <input value={form.data.category} onChange={(e) => form.setData('category', e.target.value)} placeholder="Category" maxLength={80} className="rounded-lg border border-slate-200 px-3 py-2 text-sm" />
                    <label className="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" checked={form.data.active} onChange={(e) => form.setData('active', e.target.checked)} /> Active</label>
                    <div className="flex gap-2 md:col-span-6">
                        <button disabled={form.processing} className="rounded-lg bg-violet-600 px-4 py-1.5 text-sm font-semibold text-white hover:bg-violet-700">Save</button>
                        <button type="button" onClick={() => setEdit(false)} className="rounded-lg border border-slate-200 px-4 py-1.5 text-sm font-semibold text-slate-700">Cancel</button>
                    </div>
                </form>
            ) : (
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <div className="min-w-0">
                        <a href={c.url} target="_blank" rel="noreferrer" className="truncate text-xs text-violet-700 hover:underline">{c.url}</a>
                    </div>
                    <button onClick={() => setEdit(true)} className="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Edit</button>
                </div>
            )}

            <div className="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                {Object.entries(desks).map(([key, label]) => {
                    const on = c.staff.filter((s) => s.desk === key);
                    return (
                        <div key={key} className="rounded-lg border border-slate-100 bg-slate-50 px-3 py-2">
                            <div className="text-xs font-bold uppercase tracking-wide text-slate-500">{label}</div>
                            {on.length === 0 ? (
                                <div className={`mt-1 text-xs ${key === 'manager' ? 'text-slate-400' : 'text-rose-600'}`}>{key === 'manager' ? 'Super Admin gets the alerts' : 'Nobody yet'}</div>
                            ) : (
                                <div className="mt-1 flex flex-wrap gap-1.5">
                                    {on.map((s) => (
                                        <span key={s.id} title={s.email} className="inline-flex items-center gap-1 rounded-full bg-white px-2.5 py-1 text-xs font-semibold text-slate-800 shadow-sm">
                                            {s.name}{s.role === 'admin' ? ' (Manager)' : ''}
                                            <button onClick={() => remove(s)} title="Remove" className="text-slate-400 hover:text-rose-600">×</button>
                                        </span>
                                    ))}
                                </div>
                            )}
                        </div>
                    );
                })}
            </div>

            <form onSubmit={add} className="mt-3 flex flex-wrap gap-2">
                <select value={seat.data.desk} onChange={(e) => seat.setData('desk', e.target.value)} className="rounded-lg border border-slate-200 px-3 py-1.5 text-sm">
                    {Object.entries(desks).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
                </select>
                <select value={seat.data.user_id} onChange={(e) => seat.setData('user_id', e.target.value)} className="rounded-lg border border-slate-200 px-3 py-1.5 text-sm min-w-[12rem]" required>
                    <option value="">Staff member…</option>
                    {list.map((p) => <option key={p.id} value={p.id}>{p.name}{p.role === 'admin' ? ' (Manager)' : ' (Staff)'} — {p.email}</option>)}
                </select>
                <button disabled={seat.processing} className="rounded-lg bg-violet-600 px-4 py-1.5 text-sm font-semibold text-white hover:bg-violet-700 disabled:opacity-50">Put on desk</button>{/* W248 button */}
            </form>
            </div>
            )}
        </div>
    );
}

export default function Channels({ role, channels = [], desks = {}, people = [] }) {
    const form = useForm({ name: '', url: '', category: '', active: true });
    const create = (e) => {
        e.preventDefault();
        form.post('/work/channels', { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <PanelLayout role={role} title="Channels & desks" subtitle="Each channel, its link, and who works on which desk">
            <Head title="Channels & desks" />
            <PageMessages />
            <div className="space-y-6">
                <form onSubmit={create} className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div className="mb-3 font-bold text-slate-900">Add a channel</div>
                    <div className="grid gap-3 md:grid-cols-6">
                        <input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} placeholder="Channel name" className="rounded-lg border border-slate-200 px-3 py-2 text-sm md:col-span-2" required />
                        <input value={form.data.url} onChange={(e) => form.setData('url', e.target.value)} placeholder="https://www.youtube.com/@channel" className="rounded-lg border border-slate-200 px-3 py-2 text-sm md:col-span-2" required />
                        <input value={form.data.category} onChange={(e) => form.setData('category', e.target.value)} placeholder="Category (music, kids, bhakti…)" maxLength={80} className="rounded-lg border border-slate-200 px-3 py-2 text-sm" />
                        <button disabled={form.processing} className="rounded-lg bg-violet-600 px-4 py-2 text-sm font-semibold text-white hover:bg-violet-700">Add</button>
                    </div>
                    {people.length === 0 && <div className="mt-3 text-xs text-slate-500">No staff account yet — a Super Admin adds staff under Office → Staff.</div>}
                </form>
                {channels.length === 0 ? (
                    <div className="rounded-2xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500">No channel yet.</div>
                ) : (
                    <div className="space-y-2">
                        <div className="text-xs text-slate-500">{channels.length} channel{channels.length === 1 ? '' : 's'} — click a name to open its desks.</div>
                        {channels.map((c) => <ChannelCard key={c.id} c={c} desks={desks} people={people} />)}
                    </div>
                )}
            </div>
        </PanelLayout>
    );
}
