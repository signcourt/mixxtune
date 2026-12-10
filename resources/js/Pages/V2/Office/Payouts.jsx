import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Banknote, CheckCircle2, Copy } from 'lucide-react';

import PanelLayout from '@/V2/Shared/Layouts/PanelLayout';
import { uiConfirm } from '@/ui/dialog';

/* W279 MIXXTUNE_PAYOUT_DESK: approved payouts with the bank details; the only action is the bank reference (UTR) */

const inr = (v) => '₹' + new Intl.NumberFormat('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(v || 0));

function CopyField({ label, value, mono = false, big = false }) {
    const [done, setDone] = useState(false);
    const copy = async () => {
        try {
            await navigator.clipboard.writeText(String(value ?? ''));
            setDone(true);
            setTimeout(() => setDone(false), 1500);
        } catch {
            /* the value can still be selected by hand */
        }
    };

    return (
        <div className="min-w-0 rounded-xl bg-slate-50 px-3 py-2">
            <div className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">{label}</div>
            <div className="mt-0.5 flex items-center justify-between gap-2">
                <div className={`min-w-0 select-all break-all font-semibold text-slate-900 ${mono ? 'font-mono' : ''} ${big ? 'text-base' : 'text-sm'}`}>{value || '—'}</div>
                {value ? (
                    <button type="button" onClick={copy} title="Copy" className="shrink-0 rounded-lg border border-slate-200 bg-white p-1.5 text-slate-500 hover:text-violet-600">
                        {done ? <CheckCircle2 className="h-3.5 w-3.5 text-emerald-600" /> : <Copy className="h-3.5 w-3.5" />}
                    </button>
                ) : null}
            </div>
        </div>
    );
}

function PayoutCard({ w }) {
    const [utr, setUtr] = useState('');
    const [note, setNote] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    const save = async () => {
        const ok = await uiConfirm(`Mark ${w.number} (${inr(w.net)} to ${w.holder || w.owner}) as PAID with bank reference ${utr}?\n\nOnly do this after the money has left the bank.`, { okText: 'Yes, mark paid' });
        if (!ok) return;
        setBusy(true);
        setError('');
        router.post(`/office/payouts/${w.id}/paid`, { payment_reference: utr, admin_note: note }, {
            preserveScroll: true,
            onError: (errs) => {
                if (errs?.action_otp) return; /* the e-mailed code box handles it */
                setError(String(Object.values(errs ?? {})[0] ?? 'Could not be saved.'));
            },
            onFinish: () => setBusy(false),
        });
    };

    return (
        <article className={`rounded-2xl border bg-white ${w.ready ? 'border-slate-200' : 'border-red-200'}`}>
            <div className="flex flex-col gap-2 p-4 sm:flex-row sm:items-start sm:justify-between">
                <div className="min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="text-sm font-bold text-slate-900">{w.number}</span>
                        <span className="rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700">Approved — to pay</span>
                    </div>
                    <div className="mt-1 text-sm text-slate-600">{[w.owner, w.owner_email, w.client_id].filter(Boolean).join(' · ')}</div>
                    <div className="mt-0.5 text-xs text-slate-400">Requested {w.requested_at || '—'} · approved {w.approved_at || '—'}</div>
                </div>
                <div className="text-right">
                    <div className="text-xs font-semibold uppercase tracking-wide text-slate-400">Send exactly</div>
                    <div className="text-xl font-black text-slate-950">{inr(w.net)}</div>
                    {(w.gst > 0 || w.tds > 0) && (
                        <div className="text-xs text-slate-500">
                            requested {inr(w.amount)}
                            {w.gst > 0 ? ` + GST ${inr(w.gst)}` : ''}
                            {w.tds > 0 ? ` − TDS ${inr(w.tds)}` : ''}
                        </div>
                    )}
                </div>
            </div>

            <div className="grid gap-2 px-4 pb-4 sm:grid-cols-2 lg:grid-cols-4">
                <CopyField label="Account holder" value={w.holder} />
                <CopyField label="Account number" value={w.account_number} mono big />
                <CopyField label="IFSC" value={w.ifsc} mono big />
                <CopyField label="Amount" value={Number(w.net).toFixed(2)} mono big />
            </div>
            {w.bank && <div className="px-4 pb-3 text-xs text-slate-500">Bank: {w.bank}</div>}

            {!w.ready ? (
                <div className="border-t border-red-100 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                    Do not send this one yet: {w.problems.join(' · ')}. Tell the Super Admin.
                </div>
            ) : (
                <div className="space-y-3 border-t border-slate-100 bg-slate-50/60 px-4 py-4">
                    <div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] sm:items-end">
                        <label className="block">
                            <span className="text-xs font-semibold text-slate-600">Bank reference / transaction ID (UTR) after the transfer</span>
                            <input value={utr} onChange={(e) => setUtr(e.target.value.trim())} placeholder="e.g. AXISN26294012345" className="mt-1 h-10 w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm" />
                        </label>
                        <label className="block">
                            <span className="text-xs font-semibold text-slate-600">Note (optional)</span>
                            <input value={note} onChange={(e) => setNote(e.target.value)} placeholder="e.g. NEFT from Axis current account" className="mt-1 h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm" />
                        </label>
                        <button type="button" disabled={busy || utr.length < 3} onClick={save} className="h-10 rounded-xl bg-violet-600 px-5 text-sm font-semibold text-white disabled:opacity-40">
                            {busy ? 'Saving…' : 'Mark Paid'}
                        </button>
                    </div>
                    {error && <div className="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-700">{error}</div>}
                </div>
            )}
        </article>
    );
}

export default function Payouts({ role = 'staff', open = [], mine = [] }) {
    const flash = usePage().props?.flash ?? {};
    const total = open.filter((w) => w.ready).reduce((sum, w) => sum + Number(w.net || 0), 0);

    return (
        <>
            <Head title="Payouts" />
            <PanelLayout role={role} title="Payouts" subtitle="Approved withdrawals - send the money, then enter the bank reference">
                <div className="space-y-5">
                    {flash.success && <div className="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700">{flash.success}</div>}

                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5">
                        <div className="flex items-center gap-3">
                            <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-violet-100 text-violet-700">
                                <Banknote className="h-5 w-5" />
                            </div>
                            <div>
                                <div className="text-base font-bold text-slate-900">{open.length} to pay</div>
                                <div className="text-sm text-slate-500">Ready to send: {inr(total)}</div>
                            </div>
                        </div>
                        <div className="max-w-xl text-xs text-slate-500">
                            Send each amount exactly as shown to the account shown, then type the bank's reference here. A code is e-mailed to you before a request turns Paid. The owner gets the reference by e-mail and in their panel.
                        </div>
                    </div>

                    {open.length === 0 ? (
                        <div className="rounded-2xl border border-slate-200 bg-white p-10 text-center text-sm text-slate-400">Nothing to pay right now. You get a notification when a withdrawal is approved.</div>
                    ) : (
                        <div className="space-y-4">
                            {open.map((w) => <PayoutCard key={w.id} w={w} />)}
                        </div>
                    )}

                    {mine.length > 0 && (
                        <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white">
                            <div className="px-5 py-4 text-sm font-bold text-slate-900">Marked paid by you</div>
                            <div className="overflow-x-auto">
                                <table className="min-w-full text-sm">
                                    <thead className="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                        <tr>
                                            <th className="px-5 py-3">Request</th>
                                            <th className="px-5 py-3">Owner</th>
                                            <th className="px-5 py-3 text-right">Amount</th>
                                            <th className="px-5 py-3">Bank reference</th>
                                            <th className="px-5 py-3">Paid</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 text-slate-700">
                                        {mine.map((m) => (
                                            <tr key={m.id}>
                                                <td className="px-5 py-3 font-semibold text-slate-900">{m.number}</td>
                                                <td className="px-5 py-3">{m.owner}</td>
                                                <td className="px-5 py-3 text-right">{inr(m.amount)}</td>
                                                <td className="px-5 py-3 font-mono">{m.reference}</td>
                                                <td className="px-5 py-3 text-slate-500">{m.paid_at}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}
                </div>
            </PanelLayout>
        </>
    );
}
