<?php

namespace App\Services\V2;

use App\Models\Finance\FinancialAdjustment;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/*
 * W288 MIXXTUNE_ADJUSTMENT_AMEND
 *
 * Corrects a manual wallet adjustment that was typed wrong (amount and / or the text), in place:
 * the entry gets the right amount, every later "available balance" figure of that wallet and the wallet
 * balance itself move by the difference - as if the right amount had been typed the first time.
 *
 * Safety:
 *  - only a posted manual adjustment, never a reversal, a royalty, a recovery or a withdrawal;
 *  - the wallet's later history is replayed first; if it does not add up to the wallet's balance today,
 *    or any balance would fall below zero, nothing is changed;
 *  - what the entry and every shifted row looked like before is written to financial_adjustment_edits.
 * Nothing is deleted.
 */
class AdjustmentAmender
{
    private const TOL = 0.005;

    /** entry kinds that record the PENDING balance in balance_before / balance_after */
    private const PENDING_KINDS = ['royalty_statement', 'pending_release', 'royalty_pending_release'];

    public static function ready(): bool
    {
        static $ok = null;

        return $ok ??= Schema::hasTable('financial_adjustment_edits');
    }

    /** What an edit would do. Writes nothing. */
    public function plan(FinancialAdjustment $a, ?float $newAmount, ?string $newReason): array
    {
        $errors = [];
        $old = round((float) $a->amount, 8);
        $new = $newAmount === null ? $old : round($newAmount, 8);
        $reason = $newReason === null ? (string) $a->reason : trim($newReason);

        if ($a->status !== 'posted') {
            $errors[] = 'Only a posted adjustment can be corrected (this one is '.$a->status.').';
        }
        if ($a->reversal_of_id || $a->type === 'reversal') {
            $errors[] = 'A reversal entry cannot be corrected.';
        }
        if ($new <= 0) {
            $errors[] = 'The amount must be more than zero.';
        }
        if ($reason === '') {
            $errors[] = 'The reason cannot be empty.';
        }
        $tx = $a->wallet_transaction_id ? DB::table('wallet_transactions')->where('id', $a->wallet_transaction_id)->first() : null;
        if (! $tx || $tx->transaction_type !== 'manual_adjustment' || ! in_array($tx->direction, ['credit', 'debit'], true)) {
            $errors[] = 'The wallet entry of this adjustment was not found.';

            return ['ok' => false, 'errors' => $errors];
        }
        $wallet = DB::table('wallets')->where('id', $tx->wallet_id)->first();
        $sign = $tx->direction === 'credit' ? 1 : -1;
        if (! $wallet || abs((float) $tx->amount - $old) > self::TOL || $tx->direction !== $a->direction
            || abs((float) $tx->balance_after - ((float) $tx->balance_before + $sign * $old)) > self::TOL) {
            $errors[] = 'This entry does not match its wallet record, so it cannot be recalculated here. Use Reverse and post it again.';

            return ['ok' => false, 'errors' => $errors];
        }

        $diff = round(($new - $old) * $sign, 8);
        $shift = [];
        $firstNegative = null;
        $avail = (float) $tx->balance_after;
        $pend = null;
        foreach (DB::table('wallet_transactions')->where('wallet_id', $tx->wallet_id)->where('id', '>', $tx->id)->orderBy('id')
            ->get(['id', 'transaction_type', 'direction', 'amount', 'balance_before', 'balance_after', 'created_at']) as $r) {
            if (! in_array($r->direction, ['credit', 'debit'], true)) {
                continue; // e.g. history kept from the old system: it carries no running balance of this wallet
            }
            $before = (float) $r->balance_before;
            $after = (float) $r->balance_after;
            $fitsAvail = abs($before - $avail) <= self::TOL;
            $fitsPend = $pend !== null && abs($before - $pend) <= self::TOL;
            $pendingKind = in_array($r->transaction_type, self::PENDING_KINDS, true) || str_contains((string) $r->transaction_type, 'pending');
            if ($fitsAvail && ! ($pendingKind && ($fitsPend || $pend === null))) {
                $shift[(int) $r->id] = [$before, $after];
                if ($after + $diff < -self::TOL && $firstNegative === null) {
                    $firstNegative = ['id' => (int) $r->id, 'balance' => round($after + $diff, 2)];
                }
                $avail = $after;
            } elseif ($fitsPend || $pend === null) {
                $pend = $after;
            } else {
                $errors[] = 'The later history of this wallet does not add up (entry #'.$r->id.'), so it cannot be recalculated here. Use Reverse and post it again.';

                return ['ok' => false, 'errors' => $errors];
            }
        }
        if (abs($avail - (float) $wallet->available_balance) > self::TOL || ($pend !== null && abs($pend - (float) $wallet->pending_balance) > self::TOL)) {
            $errors[] = 'The history of this wallet does not add up to its balance today, so it cannot be recalculated here. Use Reverse and post it again.';
        }
        $balanceNew = round((float) $wallet->available_balance + $diff, 8);
        if ($balanceNew < -self::TOL) {
            $errors[] = 'With this amount the wallet would be ₹'.number_format(abs($balanceNew), 2).' below zero today (money was already used).';
        } elseif ($firstNegative) {
            $errors[] = 'With this amount the wallet would have been below zero at a later entry (₹'.number_format($firstNegative['balance'], 2).' at entry #'.$firstNegative['id'].').';
        }

        return [
            'ok' => $errors === [],
            'errors' => $errors,
            'changed' => abs($diff) > 0.000000005 || $reason !== (string) $a->reason,
            'adjustment_id' => (int) $a->id,
            'number' => $a->adjustment_number,
            'direction' => $tx->direction,
            'old_amount' => round($old, 2),
            'new_amount' => round($new, 2),
            'old_reason' => (string) $a->reason,
            'new_reason' => $reason,
            'difference' => round($diff, 2),
            'later_entries' => count($shift),
            'wallet_balance_now' => round((float) $wallet->available_balance, 2),
            'wallet_balance_after' => round($balanceNew, 2),
            '_diff' => $diff, '_new' => $new, '_shift' => $shift, '_tx' => (int) $tx->id, '_wallet' => (int) $wallet->id, '_sign' => $sign,
        ];
    }

    public function public(array $plan): array
    {
        return array_filter($plan, fn ($k) => ! str_starts_with((string) $k, '_'), ARRAY_FILTER_USE_KEY);
    }

    /** Writes the correction. Everything in one transaction, the wallet row locked. */
    public function apply(int $adjustmentId, ?float $newAmount, ?string $newReason, ?User $actor): array
    {
        return DB::transaction(function () use ($adjustmentId, $newAmount, $newReason, $actor) {
            $peek = FinancialAdjustment::query()->findOrFail($adjustmentId);
            $walletId = (int) DB::table('wallet_transactions')->where('id', $peek->wallet_transaction_id)->value('wallet_id');
            DB::table('wallets')->where('id', $walletId)->lockForUpdate()->first();
            $a = FinancialAdjustment::query()->whereKey($adjustmentId)->lockForUpdate()->firstOrFail();

            $plan = $this->plan($a, $newAmount, $newReason);
            if (! $plan['ok']) {
                throw ValidationException::withMessages(['amount' => implode(' ', $plan['errors'])]);
            }
            if (! $plan['changed']) {
                return $this->public($plan) + ['saved' => false];
            }
            $diff = $plan['_diff'];
            $wallet = DB::table('wallets')->where('id', $plan['_wallet'])->first();
            $tx = DB::table('wallet_transactions')->where('id', $plan['_tx'])->first();

            DB::table('financial_adjustment_edits')->insert([
                'financial_adjustment_id' => $a->id,
                'wallet_transaction_id' => $tx->id,
                'wallet_id' => $wallet->id,
                'old_amount' => $a->amount,
                'new_amount' => $plan['_new'],
                'old_reason' => $a->reason,
                'new_reason' => $plan['new_reason'],
                'wallet_balance_before' => $wallet->available_balance,
                'wallet_balance_after' => round((float) $wallet->available_balance + $diff, 8),
                'rows_before' => json_encode(['entry' => [(float) $tx->balance_before, (float) $tx->balance_after], 'later' => $plan['_shift']]),
                'edited_by' => $actor?->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $txUpdate = ['amount' => $plan['_new'], 'balance_after' => round((float) $tx->balance_before + $plan['_sign'] * $plan['_new'], 8)];
            if ((string) $tx->description === (string) $a->reason) {
                $txUpdate['description'] = $plan['new_reason'];
            }
            DB::table('wallet_transactions')->where('id', $tx->id)->update($txUpdate);
            if (abs($diff) > 0.000000005) {
                foreach (array_chunk(array_keys($plan['_shift']), 500) as $ids) {
                    DB::table('wallet_transactions')->whereIn('id', $ids)->update([
                        'balance_before' => DB::raw('balance_before + ('.sprintf('%.8F', $diff).')'),
                        'balance_after' => DB::raw('balance_after + ('.sprintf('%.8F', $diff).')'),
                    ]);
                }
                $amountDiff = round($plan['_new'] - (float) $a->amount, 8);
                DB::table('wallets')->where('id', $wallet->id)->update([
                    'available_balance' => round((float) $wallet->available_balance + $diff, 8),
                    ($plan['_sign'] > 0 ? 'lifetime_credits' : 'lifetime_debits') => round((float) ($plan['_sign'] > 0 ? $wallet->lifetime_credits : $wallet->lifetime_debits) + $amountDiff, 8),
                    'updated_at' => now(),
                ]);
            }
            DB::table('financial_adjustments')->where('id', $a->id)->update(['amount' => $plan['_new'], 'reason' => $plan['new_reason'], 'updated_at' => now()]);

            return $this->public($plan) + ['saved' => true];
        });
    }

    /** W289 MIXXTUNE_REVENUE_FOCUS: the header of the one-user money page opened from the Users list. Read only. */
    public static function focusInfo(int $walletId): ?array
    {
        $w = DB::table('wallets')->where('id', $walletId)->first();
        $u = $w ? DB::table('users')->where('id', $w->user_id)->first() : null;
        if (! $w || ! $u) {
            return null;
        }
        $plans = DB::table('recoupment_plans')->where('user_id', $u->id)->where('status', 'active')->where('outstanding_amount', '>', 0);

        return [
            'user_id' => (int) $u->id,
            'name' => (string) $u->name,
            'email' => (string) $u->email,
            'client_id' => $u->client_id ?? null,
            'available' => round((float) $w->available_balance, 2),
            'advance_outstanding' => round((float) (clone $plans)->sum('outstanding_amount'), 2),
            'advance_plans' => (int) (clone $plans)->count(),
        ];
    }

    /** For the history of one wallet: which rows a super admin may correct, and which were corrected before. */
    public static function withEditInfo(Collection $rows): Collection
    {
        try {
            $ids = $rows->pluck('id')->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id)->values();
            if ($ids->isEmpty() || ! self::ready()) {
                return $rows;
            }
            $adj = DB::table('financial_adjustments')->whereIn('wallet_transaction_id', $ids)->get()->keyBy('wallet_transaction_id');
            $edited = DB::table('financial_adjustment_edits')->whereIn('wallet_transaction_id', $ids)->selectRaw('wallet_transaction_id, COUNT(*) as n')->groupBy('wallet_transaction_id')->pluck('n', 'wallet_transaction_id');

            return $rows->map(function ($row) use ($adj, $edited) {
                $a = is_numeric($row['id']) ? ($adj[(int) $row['id']] ?? null) : null;
                if ($a) {
                    if ($a->status === 'posted' && ! $a->reversal_of_id && $a->type !== 'reversal') {
                        $row['edit'] = ['id' => (int) $a->id, 'amount' => round((float) $a->amount, 2), 'reason' => (string) $a->reason, 'number' => $a->adjustment_number];
                    }
                    $row['corrected'] = (int) ($edited[(int) $row['id']] ?? 0);
                }

                return $row;
            });
        } catch (\Throwable $e) {
            return $rows;
        }
    }
}
