import { Head, Link, router } from "@inertiajs/react";
import { ChevronDown, Download, History, ReceiptText, Search, WalletCards, X } from "lucide-react";
import { useEffect, useRef, useState } from "react";

import PanelLayout from "@/V2/Shared/Layouts/PanelLayout";
import WalletPaymentRequest, { WalletRequestStatus } from "@/V2/Shared/Components/WalletPaymentRequest"; /* W233 (W198) */

/* MIXXTUNE_WALLET_V2 (W44) - W70: the 4 small cards (on the way / in withdrawal / lifetime / paid out) removed */

export default function Index({
    role = "artist",
    wallet = {},
    transactions = {},
    minimumWithdrawal = 0,
    withdrawalEnabled = true,
    kycVerified = true,
    payoutRequest = null, /* W233 (W198) */
    owners = null,
    ownerSearch = "",
    advances = [],
    historyWallet = null,
    historyOwner = null,
    sort = "available",
    focus = null, /* W289 */
}) {
    const staff = role === "admin" || role === "super_admin";
    const currency = wallet.currency ?? "INR";
    const money = (v) => {
        try {
            return new Intl.NumberFormat("en-IN", { style: "currency", currency, minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(v ?? 0));
        } catch {
            return `${currency} ${Number(v ?? 0).toFixed(2)}`;
        }
    };

    const available = Number(wallet.available_balance ?? 0);
    const minimum = Number(minimumWithdrawal ?? 0);
    // MIXXTUNE_WALLET_ADVANCE_MINUS_V1: the owner's real balance net of any
    // advance still being repaid. While an advance is outstanding this is
    // negative and the payout button stays off.
    const outstanding = (advances ?? []).reduce((s, a) => s + Number(a.outstanding ?? 0), 0);
    const netBalance = available - outstanding;      // the big headline number (can be negative)
    const hasAdvance = outstanding > 0;
    // Payout needs: no advance left AND at least the minimum withdraw-able.
    const canRequest = !staff && withdrawalEnabled && !hasAdvance && minimum > 0 && available >= minimum;
    // MIXXTUNE_KYC_BEFORE_WITHDRAWAL_V1: KYC page differs for artist vs label/owner.
    const kycUrl = role === "artist" ? "/artist/kyc" : "/kyc-profile";
    const today = new Intl.DateTimeFormat("en-GB", { day: "2-digit", month: "long", year: "numeric" }).format(new Date());

    /* W289 MIXXTUNE_REVENUE_FOCUS (page): opened from Users -> Revenue. Only this one owner: a short header and the history. */
    if (staff && focus) {
        return (
            <PanelLayout role={role} title={`Revenue · ${focus.name}`} subtitle="This owner's wallet history, adjustments and invoices">
                <Head title={`Revenue · ${focus.name}`} />
                <div className="mx-auto w-full max-w-[1500px] space-y-5">
                    <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                            <div className="min-w-0">
                                <div className="truncate text-xl font-bold text-slate-950">{focus.name}</div>
                                <div className="truncate text-sm text-slate-500">{[focus.client_id, focus.email].filter(Boolean).join(" · ")}</div>
                            </div>
                            <div className="flex flex-wrap items-end gap-6">
                                <div>
                                    <div className="text-xs font-semibold uppercase tracking-wide text-slate-500">Wallet balance</div>
                                    <div className="text-2xl font-black text-slate-950">{money(focus.available)}</div>
                                </div>
                                {focus.advance_outstanding > 0 && (
                                    <div>
                                        <div className="text-xs font-semibold uppercase tracking-wide text-slate-500">Advance still to recover</div>
                                        <div className="text-2xl font-black text-rose-600">{money(focus.advance_outstanding)}</div>
                                    </div>
                                )}
                                <div className="flex flex-wrap gap-2">
                                    {role === "super_admin" && <a href="/super-admin/finance/adjustments" className="inline-flex h-10 items-center rounded-xl bg-violet-600 px-4 text-sm font-semibold text-white hover:bg-violet-700">New adjustment</a>}
                                    <a href="/admin/users" className="inline-flex h-10 items-center rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50">Back to Users</a>
                                </div>
                            </div>
                        </div>
                        {role === "super_admin" && <p className="mt-3 text-xs text-slate-500">A manual adjustment typed wrong can be corrected with “Edit entry” under it. Royalty, advance recovery and withdrawal entries come from reports, plans and payouts and are not edited here.</p>}
                    </section>
                    <HistorySection transactions={transactions} money={money} staff={staff} historyWallet={historyWallet} historyOwner={historyOwner} role={role} focus />
                </div>
            </PanelLayout>
        );
    }

    return (
        <PanelLayout role={role} title="Wallet" subtitle={staff ? "Every owner's balance and wallet history" : "Balance, payments and transaction history"}>
            <Head title="Wallet" />

            <div className="mx-auto w-full max-w-[1500px] space-y-5">
                {/* balance */}
                <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div className="flex flex-col gap-5 lg:flex-row lg:items-start lg:justify-between">
                        <div>
                            <div className="flex items-center gap-2 text-sm font-semibold text-slate-500">
                                <WalletCards className="h-4 w-4" /> {staff ? "All owner wallets · available now" : hasAdvance ? `Balance on ${today}` : `Available balance on ${today}`}
                            </div>
                            <div className={`mt-1 text-[34px] font-black tracking-tight sm:text-[40px] ${!staff && netBalance < 0 ? "text-rose-600" : "text-slate-950"}`}>
                                {!staff && netBalance < 0 ? `-${money(Math.abs(netBalance))}` : money(staff ? available : netBalance)}
                            </div>
                            {staff ? (
                                <p className="text-sm text-slate-500">
                                    {wallet.owners_with_money ?? 0} of {wallet.wallet_count ?? 0} owners have money to withdraw. This page only shows balances — nothing here moves money.
                                </p>
                            ) : hasAdvance ? (
                                <p className="text-sm text-slate-500">
                                    This is your balance after the advance still being recovered. Withdrawable now: <span className="font-semibold text-slate-700">{money(0)}</span>.
                                </p>
                            ) : (
                                <p className="text-sm text-slate-500">Money you can ask to be paid to your bank now.</p>
                            )}
                        </div>

                        {!staff && (
                            <div className="lg:text-right">
                                <WalletRequestStatus info={payoutRequest} money={money} />
                                {canRequest ? (
                                    kycVerified ? (
                                        <WalletPaymentRequest info={payoutRequest} available={available} minimum={minimum} money={money} />
                                    ) : (
                                        <div className="space-y-2">
                                            <Link href={kycUrl} className="inline-flex h-12 items-center justify-center rounded-xl bg-violet-600 px-6 text-[15px] font-semibold text-white shadow-sm hover:bg-violet-700">
                                                Complete KYC to withdraw
                                            </Link>
                                            <p className="max-w-xs text-xs text-slate-500 lg:ml-auto">
                                                Finish your KYC verification first — then you can request a payment.
                                            </p>
                                        </div>
                                    )
                                ) : (
                                    <div className="space-y-2">
                                        <button type="button" disabled className="inline-flex h-12 cursor-not-allowed items-center justify-center rounded-xl bg-slate-200 px-6 text-[15px] font-semibold text-slate-500">
                                            Request my payment
                                        </button>
                                        {/* MIXXTUNE_WALLET_ADVANCE_MINUS_V1: one clear line — advance first, then the threshold. */}
                                        {!withdrawalEnabled ? (
                                            <p className="max-w-xs text-xs text-slate-500 lg:ml-auto">
                                                Withdrawals are currently unavailable for this account. Please contact support.
                                            </p>
                                        ) : hasAdvance ? (
                                            <p className="max-w-xs text-xs text-slate-500 lg:ml-auto">
                                                Payments unlock once the outstanding advance of {money(outstanding)} is fully recovered.
                                            </p>
                                        ) : minimum > 0 ? (
                                            <p className="max-w-xs text-xs text-slate-500 lg:ml-auto">
                                                Payments can be requested once your balance reaches {money(minimum)}.
                                            </p>
                                        ) : (
                                            <p className="max-w-xs text-xs text-slate-500 lg:ml-auto">Payments are not open yet.</p>
                                        )}
                                    </div>
                                )}
                            </div>
                        )}
                    </div>
                </section>

                {!staff && advances.length > 0 && <AdvanceCard advances={advances} />}

                {staff && owners && <OwnerBalances owners={owners} initialSearch={ownerSearch} sort={sort} money={money} role={role} activeWallet={historyWallet} />}

                <HistorySection transactions={transactions} money={money} staff={staff} historyWallet={historyWallet} historyOwner={historyOwner} role={role} />
            </div>
        </PanelLayout>
    );
}


function Pager({ page, name }) {
    if (!page || !(page.last_page > 1)) return null;
    return (
        <div className="flex items-center justify-between border-t border-slate-100 px-4 py-3 text-sm">
            {page.prev_page_url ? <Link href={page.prev_page_url} preserveScroll preserveState className="font-semibold text-violet-700">← Previous</Link> : <span />}
            <span className="text-xs text-slate-500">{name} page {page.current_page} of {page.last_page}</span>
            {page.next_page_url ? <Link href={page.next_page_url} preserveScroll preserveState className="font-semibold text-violet-700">Next →</Link> : <span />}
        </div>
    );
}

/* W288 MIXXTUNE_ADJUSTMENT_AMEND (form): correct a wrongly typed manual adjustment. The server works out what changes
   and shows it before anything is saved; saving asks for the e-mailed code. */
function EditAdjustment({ t, money }) {
    const [open, setOpen] = useState(false);
    const [amount, setAmount] = useState(String(t.edit.amount));
    const [reason, setReason] = useState(t.edit.reason);
    const [plan, setPlan] = useState(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState("");
    useEffect(() => {
        if (!open) return undefined;
        let live = true;
        const h = setTimeout(async () => {
            try {
                const q = new URLSearchParams({ amount, reason });
                const r = await fetch(`/super-admin/finance/adjustments/${t.edit.id}/amend-preview?${q}`, { headers: { Accept: "application/json" }, credentials: "same-origin" });
                const body = r.ok ? await r.json() : null;
                if (live) setPlan(body);
            } catch {
                if (live) setPlan(null);
            }
        }, 350);
        return () => { live = false; clearTimeout(h); };
    }, [open, amount, reason]);
    const save = () => {
        setBusy(true);
        setError("");
        router.post(`/super-admin/finance/adjustments/${t.edit.id}/amend`, { amount, reason }, {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
            onError: (errs) => {
                if (errs?.action_otp) return; /* the e-mailed code box handles it; press Save again after the code */
                setError(String(Object.values(errs ?? {})[0] ?? "Could not be saved."));
            },
            onFinish: () => setBusy(false),
        });
    };
    if (!open) {
        return <button type="button" onClick={() => setOpen(true)} className="mt-1 rounded-md border border-slate-200 px-2 py-0.5 text-[11px] font-semibold text-slate-700 hover:bg-slate-50">Edit entry</button>;
    }
    return (
        <div className="mt-2 max-w-xl rounded-lg border border-violet-200 bg-violet-50/50 p-3">
            <div className="text-xs font-semibold text-slate-900">Correct {t.edit.number || "this adjustment"}</div>
            <div className="mt-2 grid gap-2 sm:grid-cols-[140px_1fr]">
                <label className="text-[11px] font-medium text-slate-600">Amount (₹)
                    <input type="number" min="0.01" step="0.01" value={amount} onChange={(e) => setAmount(e.target.value)} className="mt-1 h-9 w-full rounded-lg border border-slate-300 px-2 text-sm text-slate-900" />
                </label>
                <label className="text-[11px] font-medium text-slate-600">Reason (the owner sees it)
                    <input type="text" maxLength={500} value={reason} onChange={(e) => setReason(e.target.value)} className="mt-1 h-9 w-full rounded-lg border border-slate-300 px-2 text-sm text-slate-900" />
                </label>
            </div>
            {plan && plan.errors?.length > 0 && <div className="mt-2 rounded bg-rose-50 px-2 py-1 text-[11px] font-medium text-rose-700">{plan.errors.join(" ")}</div>}
            {plan && plan.ok && plan.changed && (
                <div className="mt-2 text-[11px] text-slate-700">
                    {plan.difference !== 0
                        ? <>Entry {money(plan.old_amount)} → <strong>{money(plan.new_amount)}</strong>. Wallet balance {money(plan.wallet_balance_now)} → <strong>{money(plan.wallet_balance_after)}</strong>; the balance shown on {plan.later_entries} later {plan.later_entries === 1 ? "entry" : "entries"} moves with it.</>
                        : <>Only the text changes. No amount or balance changes.</>}
                </div>
            )}
            {plan && plan.ok && !plan.changed && <div className="mt-2 text-[11px] text-slate-500">Nothing changed yet.</div>}
            {error && <div className="mt-2 rounded bg-rose-50 px-2 py-1 text-[11px] font-medium text-rose-700">{error}</div>}
            <div className="mt-2 flex gap-2">
                <button type="button" disabled={busy || !plan?.ok || !plan?.changed} onClick={save} className="rounded-lg bg-violet-600 px-3 py-1.5 text-xs font-semibold text-white disabled:opacity-50">{busy ? "Saving…" : "Save correction"}</button>
                <button type="button" onClick={() => { setOpen(false); setAmount(String(t.edit.amount)); setReason(t.edit.reason); setError(""); }} className="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700">Cancel</button>
            </div>
        </div>
    );
}

function HistorySection({ transactions, money, staff, historyWallet, historyOwner, role, focus = false }) {
    const rows = transactions.data ?? [];

    /* W190: fold same-reference advance-recovery legs into ONE displayed row.
       Backend keeps every leg as its own record; this only groups them for display
       so a single recoupment run reads as one "Advance recovery", not two. */
    const foldedRows = (() => {
        const refOf = (t) => {
            const m = String(t?.description ?? "").match(/\bRCP-[A-Za-z0-9-]+/);
            return m ? m[0] : null;
        };
        const isRecovery = (t) =>
            String(t?.type ?? "") === "Advance recovery" &&
            (t?.direction ?? "debit") !== "credit";
        const out = [];
        const groupIndex = {};
        for (const t of rows) {
            const ref = refOf(t);
            if (ref && isRecovery(t)) {
                const key = "rec:" + ref;
                if (key in groupIndex) {
                    const g = out[groupIndex[key]];
                    g._amount += Number(t.amount ?? 0);
                    const b = t.balance_after;
                    if (b !== null && b !== undefined) {
                        const nb = Number(b);
                        if (g._balance === null || g._balance === undefined || nb < g._balance) g._balance = nb;
                    }
                    g._count += 1;
                    g.description = "Advance recovered (" + ref + ")";
                    continue;
                }
                groupIndex[key] = out.length;
                out.push({
                    ...t,
                    _amount: Number(t.amount ?? 0),
                    _balance: (t.balance_after === null || t.balance_after === undefined) ? null : Number(t.balance_after),
                    _count: 1,
                });
                continue;
            }
            out.push({ ...t, _amount: Number(t.amount ?? 0), _balance: t.balance_after, _count: 1 });
        }
        return out;
    })();
    const foldedCollapsed = rows.length - foldedRows.length;
    const clear = () => router.get(window.location.pathname, { wallet: undefined, owner_search: new URLSearchParams(window.location.search).get("owner_search") || undefined }, { preserveScroll: true, preserveState: true });

    /* W71: one clickable title "Transaction history & Invoices"; it opens the list below and scrolls to it */
    const startOpen = () => {
        if (historyWallet) return true;
        try {
            return new URLSearchParams(window.location.search).has("tx_page") || window.location.hash === "#history";
        } catch {
            return false;
        }
    };
    const [open, setOpen] = useState(startOpen);
    const bodyRef = useRef(null);
    useEffect(() => {
        if (historyWallet) setOpen(true);
    }, [historyWallet]);
    const toggle = () => {
        setOpen((was) => {
            if (!was) setTimeout(() => bodyRef.current?.scrollIntoView({ behavior: "smooth", block: "start" }), 60);
            return !was;
        });
    };
    const rawTotal = Math.max(transactions.total ?? 0, rows.length);
    const total = (foldedCollapsed > 0 && rawTotal === rows.length)
        ? foldedRows.length
        : rawTotal;
    const title = staff ? (historyWallet ? `History · ${historyOwner ?? "owner"}` : "Wallet history & Invoices") : "Transaction history & Invoices";

    return (
        <section id="history" className="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div className={`flex flex-wrap items-center justify-between gap-2 px-4 py-3 sm:px-5 ${open ? "border-b border-slate-100" : ""}`}>
                <div className="flex min-w-0 items-center gap-2">
                    <button type="button" onClick={toggle} aria-expanded={open} aria-controls="history-body" className="group flex min-w-0 items-center gap-2 rounded-lg py-1 pr-2 text-left">
                        <History className="h-4 w-4 shrink-0 text-slate-500" />
                        <h2 className="truncate text-base font-semibold text-slate-900 group-hover:text-violet-700">{title}</h2>
                        <span className="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">{total} {total === 1 ? "entry" : "entries"}</span>
                        <ChevronDown className={`h-4 w-4 shrink-0 text-slate-500 transition-transform ${open ? "rotate-180" : ""}`} />
                    </button>
                    {historyWallet && !focus && (
                        <button type="button" onClick={clear} className="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600">
                            <X className="h-3 w-3" /> show all
                        </button>
                    )}
                </div>
                <Link href={role === "super_admin" ? "/admin/invoices" : "/invoices"} className="inline-flex h-9 items-center gap-1 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-700">
                    <ReceiptText className="h-3.5 w-3.5" /> Invoices
                </Link>
            </div>

            {!open ? null : (
            <div id="history-body" ref={bodyRef} className="scroll-mt-4">
            {rows.length === 0 ? (
                <div className="px-5 py-12 text-center">
                    <ReceiptText className="mx-auto h-9 w-9 text-slate-300" />
                    <p className="mt-2 text-sm font-semibold text-slate-700">No wallet entries yet</p>
                    <p className="mt-1 text-xs text-slate-500">{staff ? "Royalties, adjustments and withdrawals of owners appear here." : "Your royalties and payments will appear here."}</p>
                </div>
            ) : (
                <ul className="divide-y divide-slate-100">
                    {foldedRows.map((t) => {
                        const credit = t.direction === "credit";
                        return (
                            <li key={t.id} className="flex items-start justify-between gap-3 px-4 py-3 sm:px-5">
                                <div className="min-w-0">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="text-sm font-semibold text-slate-900">{t.type}</span>
                                        {t.month && <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">{t.month}</span>}
                                    </div>
                                    {staff && t.owner && <div className="text-xs font-medium text-slate-700">{t.owner}</div>}
                                    {t.description && <div className="break-words text-xs text-slate-500">{t.description}</div>}
                                    {/* W281 MIXXTUNE_ADVANCE_LEDGER (row): what the advance was for + the note shown to the owner */}
                                    {(t.notes ?? []).map((n, i) => <div key={i} className="whitespace-pre-line break-words text-xs text-slate-700">{n}</div>)}
                                    {t.outside_wallet && <div className="mt-0.5 inline-block rounded bg-amber-50 px-1.5 py-0.5 text-[11px] font-medium text-amber-800">{t.outside_wallet}</div>}
                                    <div className="text-[11px] text-slate-400">{t.date}{t.corrected > 0 ? ` · corrected ${t.corrected}×` : ""}</div>
                                    {/* W288 MIXXTUNE_ADJUSTMENT_AMEND (row) */}
                                    {t.edit && <EditAdjustment t={t} money={money} />}
                                </div>
                                <div className="shrink-0 text-right">
                                    <div className={`whitespace-nowrap text-sm font-bold ${credit ? "text-emerald-700" : "text-rose-600"}`}>{t.receivable ? "" : credit ? "+" : "−"}{money(t._amount ?? t.amount)}</div>
                                    {/* W282 MIXXTUNE_ADVANCE_RECEIVABLE */}
                                    {t.receivable && <div className="whitespace-nowrap text-[11px] font-medium text-rose-600">to recover</div>}
                                    {/* W283 MIXXTUNE_ADVANCE_COLOURS (invoice) */}
                                    {t.invoice && <a href={t.invoice.url} className="mt-1 inline-flex items-center gap-1 whitespace-nowrap rounded-md border border-slate-200 px-2 py-0.5 text-[11px] font-semibold text-slate-700 hover:bg-slate-50"><ReceiptText className="h-3 w-3" /> Invoice {t.invoice.number}</a>}
                                    {(t._balance ?? t.balance_after) !== null && (t._balance ?? t.balance_after) !== undefined && <div className="whitespace-nowrap text-[11px] text-slate-500">balance {money(t._balance ?? t.balance_after)}</div>}
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
            <Pager page={transactions} name="History" />
            </div>
            )}
        </section>
    );
}

/* MIXXTUNE_FINANCE_CLEANUP_V1 + W44: per-owner wallet list for staff */
function OwnerBalances({ owners, initialSearch = "", sort, money, role, activeWallet }) {
    const [search, setSearch] = useState(initialSearch ?? "");
    const first = useRef(true);
    const rows = owners.data ?? [];

    const go = (patch) => router.get(window.location.pathname, { owner_search: search.trim() || undefined, sort: sort !== "available" ? sort : undefined, wallet: activeWallet || undefined, ...patch }, { preserveState: true, preserveScroll: true, replace: true });

    useEffect(() => {
        if (first.current) {
            first.current = false;
            return;
        }
        const t = setTimeout(() => go({ owner_search: search.trim() || undefined, owners_page: undefined }), 400);
        return () => clearTimeout(t);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    const showHistory = (id) => {
        go({ wallet: id, tx_page: undefined });
        setTimeout(() => document.getElementById("history")?.scrollIntoView({ behavior: "smooth" }), 400);
    };

    return (
        <section className="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div className="flex flex-col gap-2 border-b border-slate-100 p-3 sm:px-5 lg:flex-row lg:items-center">
                <div className="min-w-0 flex-1">
                    <h2 className="text-base font-semibold text-slate-900">Balance per owner</h2>
                    <p className="text-xs text-slate-500">{Number(owners.total ?? rows.length).toLocaleString("en-IN")} wallets</p>
                </div>
                <div className="relative lg:w-72">
                    <Search className="pointer-events-none absolute left-3 top-3 h-4 w-4 text-slate-400" />
                    <input type="search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Owner name, e-mail or client ID" className="h-10 w-full rounded-xl border border-slate-300 pl-9 pr-3 text-sm" />
                </div>
                <div className="grid grid-cols-2 gap-2 sm:flex">
                    <select value={sort} onChange={(e) => go({ sort: e.target.value === "available" ? undefined : e.target.value, owners_page: undefined })} className="h-10 min-w-0 rounded-xl border border-slate-300 bg-white pl-3 pr-8 text-sm">
                        <option value="available">Most available</option>
                        <option value="pending">Most on the way</option>
                        <option value="earned">Most earned</option>
                        <option value="recent">Recently changed</option>
                    </select>
                    <a href="/admin/wallet/export" className="inline-flex h-10 items-center justify-center gap-1.5 whitespace-nowrap rounded-xl border border-slate-300 px-3 text-sm font-semibold text-slate-700">
                        <Download className="h-4 w-4" /> CSV
                    </a>
                </div>
            </div>

            {rows.length === 0 ? (
                <p className="px-5 py-10 text-center text-sm text-slate-500">No owner wallets found.</p>
            ) : (
                <ul className="divide-y divide-slate-100">
                    {rows.map((w) => (
                        <li key={w.id} className={`flex flex-col gap-2 px-4 py-3 sm:px-5 lg:flex-row lg:items-center ${activeWallet === w.id ? "bg-violet-50/60" : ""}`}>
                            <div className="min-w-0 flex-1">
                                <div className="truncate text-sm font-semibold text-slate-900">{w.owner_name || `User #${w.user_id}`}</div>
                                <div className="truncate text-xs text-slate-500">{w.owner_email || "—"} · {w.owner_role || "—"}{w.client_id ? ` · ${w.client_id}` : ""}{w.updated ? ` · changed ${w.updated}` : ""}</div>
                            </div>
                            <div className="grid grid-cols-3 gap-2 text-right text-xs lg:w-[420px]">
                                <div><div className="text-slate-500">Available</div><div className="text-sm font-black text-slate-900">{money(w.available_balance)}</div></div>
                                <div><div className="text-slate-500">On the way</div><div className="text-sm font-semibold text-slate-700">{money(w.royalty_pending)}</div></div>
                                <div><div className="text-slate-500">In withdrawal</div><div className={`text-sm font-semibold ${w.in_withdrawal > 0 ? "text-amber-700" : "text-slate-700"}`}>{money(w.in_withdrawal)}</div></div>
                            </div>
                            <div className="flex shrink-0 gap-1.5">
                                <button type="button" onClick={() => showHistory(w.id)} className="inline-flex h-9 items-center gap-1 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-700">
                                    <History className="h-3.5 w-3.5" /> History
                                </button>
                                {role === "super_admin" && (
                                    <Link href="/super-admin/finance/adjustments" className="inline-flex h-9 items-center rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-700">
                                        Adjust
                                    </Link>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            <Pager page={owners} name="Owners" />
        </section>
    );
}

/* MIXXTUNE_RECOUPMENT_V2: the owner sees the advance being repaid */
function AdvanceCard({ advances }) {
    const inr = (v) => new Intl.NumberFormat("en-IN", { style: "currency", currency: "INR", maximumFractionDigits: 2 }).format(Number(v || 0));

    return (
        <section className="rounded-2xl border border-amber-200 bg-amber-50/60 px-5 py-5 sm:px-6">
            <h2 className="text-[16px] font-semibold text-slate-950">Advance being repaid</h2>
            <p className="mt-1 text-sm text-slate-600">
                A part of your royalties goes to repay the advance / costs below until they are fully recovered. Questions? Open a support ticket.
            </p>
            <div className="mt-4 space-y-3">
                {advances.map((a) => {
                    const pct = a.total > 0 ? Math.min(100, Math.round((a.recovered / a.total) * 100)) : 0;
                    return (
                        <div key={a.plan_number} className="rounded-lg border border-amber-200 bg-white px-4 py-3">
                            <div className="flex flex-wrap items-baseline justify-between gap-2">
                                <div className="text-sm font-semibold text-slate-900">{a.title} <span className="font-normal text-slate-500">· {a.plan_number}</span></div>
                                <div className="text-sm font-semibold text-amber-800">Still to repay {inr(a.outstanding)}</div>
                            </div>
                            <div className="mt-2 h-2 overflow-hidden rounded-full bg-slate-100">
                                <div className="h-full rounded-full bg-emerald-500" style={{ width: `${pct}%` }} />
                            </div>
                            <div className="mt-1.5 flex flex-wrap justify-between gap-2 text-xs text-slate-500">
                                <span>Repaid {inr(a.recovered)} of {inr(a.total)} ({pct}%)</span>
                                <span>{a.recovery}% of revenue used for repayment</span>
                            </div>
                            {/* W281 MIXXTUNE_ADVANCE_LEDGER (card): each amount given and what it was for */}
                            {(a.given ?? []).length > 0 && (
                                <ul className="mt-3 divide-y divide-slate-100 border-t border-slate-100">
                                    {a.given.map((g) => (
                                        <li key={g.id} className="flex items-start justify-between gap-3 py-2">
                                            <div className="min-w-0">
                                                <div className="text-sm font-medium text-slate-900">{g.what}{g.title && g.title !== g.what && g.title !== "Initial Advance" ? ` – ${g.title}` : ""}</div>
                                                {g.details && <div className="whitespace-pre-line break-words text-xs text-slate-600">{g.details}</div>}
                                                <div className="text-[11px] text-slate-400">{g.paid_on}{g.reference ? ` · ref ${g.reference}` : ""}</div>
                                            </div>
                                            <div className="shrink-0 text-right">
                                                <div className="whitespace-nowrap text-sm font-semibold text-slate-900">{inr(g.amount)}</div>
                                                {/* W287 MIXXTUNE_ADVANCE_VOUCHER */}
                                                <a href={`/wallet/advance-voucher/${g.id}`} className="mt-1 inline-flex items-center gap-1 whitespace-nowrap rounded-md border border-slate-200 px-2 py-0.5 text-[11px] font-semibold text-slate-700 hover:bg-slate-50"><ReceiptText className="h-3 w-3" /> Voucher</a>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {a.note && <div className="mt-2 whitespace-pre-line break-words rounded-lg bg-amber-50 px-3 py-2 text-xs text-slate-700">{a.note}</div>}
                        </div>
                    );
                })}
            </div>
        </section>
    );
}
