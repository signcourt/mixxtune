<?php

namespace App\Services\V2;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * W281 MIXXTUNE_ADVANCE_LEDGER
 *
 * What an owner reads about an advance in the wallet history:
 *  - "Advance given" (+) for every amount put on a recoupment plan,
 *  - "Advance recovery for <what it was>" (-) for every repayment,
 *  - the note the team chose to show.
 *
 * Read only. An advance is paid outside the wallet and a repayment from a report
 * is taken before the royalty reaches the wallet, so these lines are SHOWN in
 * the history but never written to wallet_transactions and never change a balance.
 */
class AdvanceLedger
{
    public const WHAT = [
        'advance' => 'Advance',
        'youtube_promotion' => 'YouTube promotion',
        'meta_ads' => 'Meta ads',
        'google_ads' => 'Google ads',
        'music_video_promotion' => 'Music video promotion',
        'influencer_promotion' => 'Influencer promotion',
        'pr_media' => 'PR / media',
        'artwork_production' => 'Artwork / production',
        'marketing' => 'Marketing',
        'distribution_expense' => 'Distribution expense',
        'legal_expense' => 'Legal expense',
        'other' => 'Other cost',
    ];

    public const GIVEN_IN_HISTORY = false;

    public static function ready(): bool
    {
        static $ok = null;

        return $ok ??= Schema::hasColumn('recoupment_plans', 'note_for_owner')
            && Schema::hasColumn('recoupment_expenses', 'details_for_owner');
    }

    public static function whatName(?string $category): string
    {
        $category = (string) $category;

        return self::WHAT[$category] ?? ucfirst(str_replace('_', ' ', $category ?: 'cost'));
    }

    /** plan id => ['number', 'title', 'what', 'note'] */
    public static function plans(iterable $planIds): Collection
    {
        $ids = collect($planIds)->filter()->map(fn ($v) => (int) $v)->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }
        $ready = self::ready();
        $whats = DB::table('recoupment_expenses')->whereIn('recoupment_plan_id', $ids)->where('is_recoverable', true)
            ->orderBy('id')->get(['recoupment_plan_id', 'category'])->groupBy('recoupment_plan_id');

        return DB::table('recoupment_plans')->whereIn('id', $ids)->get()->mapWithKeys(function ($p) use ($whats, $ready) {
            $names = ($whats[$p->id] ?? collect())->pluck('category')->unique()->map(fn ($c) => self::whatName($c))->values();
            $what = $names->isEmpty() ? null : ($names->count() <= 3 ? $names->implode(', ') : $names->take(3)->implode(', ').' and more');
            $note = $ready && ($p->note_for_owner ?? false) ? trim((string) $p->notes) : '';

            return [$p->id => [
                'number' => $p->plan_number ?: '#'.$p->id,
                'title' => (string) $p->title,
                'what' => $what,
                'note' => $note !== '' ? $note : null,
            ]];
        });
    }

    /** every amount put on the plans of one owner (shown as "+ Advance given") */
    public static function given(int $userId, bool $activeOnly = false): Collection
    {
        $ready = self::ready();
        $q = DB::table('recoupment_expenses as e')->join('recoupment_plans as p', 'p.id', '=', 'e.recoupment_plan_id')
            ->where('p.user_id', $userId)->where('e.is_recoverable', true);
        if ($activeOnly) {
            $q->where('p.status', 'active')->where('p.outstanding_amount', '>', 0);
        }

        return $q->orderBy('e.id')->get(['e.*', 'p.plan_number', 'p.title as plan_title', 'p.status as plan_status'])->map(function ($e) use ($ready) {
            $made = $e->created_at ? Carbon::parse($e->created_at) : now();
            $paid = $e->expense_date ? Carbon::parse($e->expense_date, 'Asia/Kolkata')->startOfDay() : null;
            // a cost entered today for an older payment is listed on the day it was paid
            $at = $paid && $paid->toDateString() !== $made->copy()->timezone('Asia/Kolkata')->toDateString() ? $paid->copy()->addHours(12) : $made;
            $details = $ready && ($e->details_for_owner ?? false) ? trim((string) $e->description) : '';

            return [
                'id' => (int) $e->id,
                'plan_id' => (int) $e->recoupment_plan_id,
                'plan_number' => $e->plan_number ?: '#'.$e->recoupment_plan_id,
                'plan_title' => (string) $e->plan_title,
                'plan_status' => (string) $e->plan_status,
                'what' => self::whatName($e->category),
                'cash' => (string) $e->category === 'advance',
                'title' => (string) $e->title,
                'details' => $details !== '' ? $details : null,
                'reference' => $e->reference_number ?: null,
                'amount' => round((float) $e->amount, 2),
                'paid_on' => ($paid ?? $made->copy()->timezone('Asia/Kolkata'))->format('d M Y'),
                'at' => $at,
            ];
        });
    }

    /**
     * Lines that exist only for reading, in the same shape as a wallet history row:
     * advances given (+) and repayments that were taken from a report before the
     * royalty reached the wallet (-). Repayments taken from the wallet itself are
     * real wallet rows already and are not repeated here.
     */
    public static function lines(int $userId, ?Carbon $after, ?Carbon $upTo, bool $foldCharge = true): Collection
    {
        $inside = fn (Carbon $at) => ($after === null || $at->gt($after)) && ($upTo === null || $at->lte($upTo));
        $out = collect();
        /* W285 MIXXTUNE_ADVANCE_NOT_IN_HISTORY: owner's rule of 14 Dec - the amount given is NOT listed in the history
           (next to its own recoveries it read as a second debt). It is shown on the "Advance being repaid" card. */
        $given = self::GIVEN_IN_HISTORY ? self::given($userId)->filter(fn ($g) => $inside($g['at'])) : collect();
        $plans = self::plans($given->pluck('plan_id'));
        foreach ($given as $g) {
            $plan = $plans[$g['plan_id']] ?? null;
            $notes = array_values(array_filter([
                $g['title'] !== '' && strcasecmp($g['title'], $g['what']) !== 0 && strcasecmp($g['title'], 'Initial Advance') !== 0 ? $g['title'] : null,
                $g['details'],
                $plan['note'] ?? null,
            ]));
            $out->push([
                'id' => 'adv-given-'.$g['id'],
                'date' => $g['at']->copy()->timezone('Asia/Kolkata')->format('d M Y').($g['at']->copy()->timezone('Asia/Kolkata')->format('H:i') === '12:00' ? '' : ', '.$g['at']->copy()->timezone('Asia/Kolkata')->format('h:i A')),
                /* W282 MIXXTUNE_ADVANCE_RECEIVABLE: money the owner has to give back - red, never a green "+" */
                /* W283 MIXXTUNE_ADVANCE_COLOURS: money paid to the owner as an advance = green "+ Advance";
                   a promotion / cost run for the owner = red, to be recovered */
                /* W284 MIXXTUNE_ADVANCE_IS_MINUS: owner's rule of 14 Dec - an advance we paid is shown as a red minus,
                   never as a green plus in the middle of the history */
                'type' => $g['cash'] ? 'Advance paid to you' : $g['what'].' – to be recovered',
                'direction' => 'debit',
                'receivable' => ! $g['cash'],
                'amount' => $g['amount'],
                'balance_after' => null,
                'description' => $g['plan_title'].' ('.$g['plan_number'].')'.($g['reference'] ? ' · ref '.$g['reference'] : ''),
                'month' => null,
                'owner' => null,
                'wallet_id' => null,
                'outside_wallet' => $g['cash']
                    ? 'Advance already paid to you. It is recovered from your royalties – your wallet balance is not reduced by this line.'
                    : 'To be recovered from your royalties – your wallet balance is not reduced by this line',
                'notes' => $notes,
                '_at' => $g['at']->getTimestamp(),
            ]);
        }

        $rec = DB::table('recoupment_recoveries as r')->join('recoupment_plans as p', 'p.id', '=', 'r.recoupment_plan_id')
            ->leftJoin('wallet_transactions as t', 't.id', '=', 'r.wallet_transaction_id')
            ->where('p.user_id', $userId)->where('r.applied_recovery_amount', '>', 0)
            ->where(function ($w) {
                $w->whereNull('t.id')->orWhereNotIn('t.transaction_type', ['recoupment_recovery', 'recoupment']);
            })
            ->orderBy('r.id')->get(['r.id', 'r.recoupment_plan_id', 'r.applied_recovery_amount', 'r.reporting_month', 'r.created_at', 'r.outstanding_after', 'r.advance_charge_amount']);
        $rec = $rec->map(function ($r) {
            $r->at = $r->created_at ? Carbon::parse($r->created_at) : now();

            return $r;
        })->filter(fn ($r) => $inside($r->at));
        $plans = self::plans($rec->pluck('recoupment_plan_id'));
        foreach ($rec as $r) {
            $plan = $plans[$r->recoupment_plan_id] ?? ['number' => '#'.$r->recoupment_plan_id, 'title' => '', 'what' => null, 'note' => null];
            $month = null;
            try {
                $month = $r->reporting_month ? Carbon::parse($r->reporting_month)->format('M Y') : null;
            } catch (\Throwable $e) {
                $month = null;
            }
            $out->push([
                'id' => 'adv-rec-'.$r->id,
                'date' => $r->at->copy()->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                'type' => 'Advance recovery'.($plan['what'] ? ' for '.$plan['what'] : ''),
                'direction' => 'debit',
                // the owner reads one figure (as on the invoice); a super admin reads the charge apart
                'amount' => round((float) $r->applied_recovery_amount + ($foldCharge ? (float) ($r->advance_charge_amount ?? 0) : 0), 2),
                'balance_after' => null,
                'description' => trim($plan['title'].' ('.$plan['number'].')').' · still to repay ₹'.number_format((float) $r->outstanding_after, 2)
                    .(! $foldCharge && (float) ($r->advance_charge_amount ?? 0) > 0 ? ' · advance charge ₹'.number_format((float) $r->advance_charge_amount, 2) : ''),
                'month' => $month,
                'owner' => null,
                'wallet_id' => null,
                'outside_wallet' => 'Taken from this royalty before it reached the wallet',
                'notes' => array_values(array_filter([$plan['note']])),
                '_at' => $r->at->getTimestamp(),
            ]);
        }

        return $out;
    }

    /**
     * W283: each recovery line gets the invoice that was made for it (number + download address), when there is one.
     * Wallet rows are matched through recoupment_recoveries.wallet_transaction_id, report recoveries by their own id.
     */
    public static function withInvoices(Collection $rows, int $userId): Collection
    {
        try {
            $byRecovery = [];
            foreach (DB::table('invoices')->where('user_id', $userId)->where('invoice_type', 'advance_recovery')->orderBy('id')->get(['id', 'invoice_number', 'notes']) as $inv) {
                if (preg_match('/\\[recovery:(\\d+)\\]/', (string) $inv->notes, $m)) {
                    $byRecovery[(int) $m[1]] = ['number' => (string) $inv->invoice_number, 'url' => '/invoices/'.$inv->id.'/download'];
                }
            }
            if ($byRecovery === []) {
                return $rows;
            }
            $txIds = $rows->pluck('id')->filter(fn ($id) => is_numeric($id))->values();
            $byTx = $txIds->isEmpty() ? collect() : DB::table('recoupment_recoveries')->whereIn('wallet_transaction_id', $txIds)->pluck('id', 'wallet_transaction_id');

            return $rows->map(function ($row) use ($byRecovery, $byTx) {
                $rid = null;
                if (is_string($row['id']) && str_starts_with($row['id'], 'adv-rec-')) {
                    $rid = (int) substr($row['id'], 8);
                } elseif (is_numeric($row['id']) && isset($byTx[$row['id']])) {
                    $rid = (int) $byTx[$row['id']];
                }
                if ($rid && isset($byRecovery[$rid])) {
                    $row['invoice'] = $byRecovery[$rid];
                }

                return $row;
            });
        } catch (\Throwable $e) {
            return $rows; // the history must never break over an invoice link
        }
    }
}
