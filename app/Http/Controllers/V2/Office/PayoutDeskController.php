<?php

namespace App\Http\Controllers\V2\Office;

use App\Http\Controllers\Controller;
use App\Models\Finance\WithdrawalRequest;
use App\Services\V2\FinanceAudit;
use App\Services\V2\PanelNotificationService;
use App\Services\V2\PayoutDesk;
use App\Services\V2\WithdrawalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * W279 MIXXTUNE_PAYOUT_DESK - office staff chosen by a Super Admin (Office -> Staff -> Payout desk).
 * They see approved payouts and enter the bank reference. Nothing else.
 */
class PayoutDeskController extends Controller
{
    private function member(Request $request): void
    {
        abort_unless(PayoutDesk::on($request->user()), 403, 'You are not on the payout desk.');
    }

    public function index(Request $request)
    {
        $this->member($request);

        $open = WithdrawalRequest::query()->whereIn('status', ['approved', 'processing'])
            ->with(['user:id,name,email,client_id', 'payoutProfile', 'invoice:id,withdrawal_id,invoice_number,gst_amount,tds_percentage,tds_amount,net_payable'])
            ->orderBy('approved_at')->orderBy('id')->limit(300)->get()
            ->map(fn (WithdrawalRequest $w) => PayoutDesk::row($w))->values();

        /* what this person marked paid lately - no bank details any more, just the record */
        $mine = WithdrawalRequest::query()->where('status', 'paid')->where('updated_by', $request->user()->id)
            ->with('user:id,name')->orderByDesc('paid_at')->limit(30)->get()
            ->map(fn (WithdrawalRequest $w) => [
                'id' => (int) $w->id, 'number' => (string) ($w->withdrawal_number ?: '#'.$w->id), 'owner' => (string) ($w->user?->name ?? ''),
                'amount' => round((float) $w->amount, 2), 'reference' => (string) $w->payment_reference,
                'paid_at' => $w->paid_at?->copy()->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            ])->values();

        return Inertia::render('V2/Office/Payouts', ['role' => 'staff', 'open' => $open, 'mine' => $mine]);
    }

    public function paid(Request $request, WithdrawalRequest $withdrawal, WithdrawalService $service): RedirectResponse
    {
        $this->member($request);

        $validated = $request->validate([
            'payment_reference' => ['required', 'string', 'min:3', 'max:150'],
            'admin_note' => ['nullable', 'string', 'max:2000'],
        ]);

        /* only a request that waits to be paid - checked before any code is e-mailed */
        abort_unless(in_array($withdrawal->status, ['approved', 'processing'], true), 422, 'This request is not waiting to be paid (now '.$withdrawal->status.'). Reload the page.');

        if ($withdrawal->status === 'processing' || \App\Models\Finance\BankPayout::query()->where('withdrawal_id', $withdrawal->id)->whereNotIn('status', \App\Models\Finance\BankPayout::FAILED)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['payment_reference' => 'This request is being paid through Razorpay - it turns Paid by itself.']);
        }

        PayoutDesk::assertCompanyReady(); /* W280 */

        /* the same guards as on the Super Admin page: bank-change hold, KYC, e-mailed code (and second approval when on) */
        app(\App\Services\V2\BankChangeGuard::class)->assertPayoutAllowed((int) $withdrawal->user_id);
        app(\App\Services\V2\ActionOtpGuard::class)->require(
            $request->user(),
            'withdrawal.paid:'.$withdrawal->id,
            'mark withdrawal #'.$withdrawal->id.' as paid'
        );

        $pick = ['id', 'withdrawal_number', 'user_id', 'amount', 'currency', 'status', 'payment_method', 'payment_reference'];
        $before = FinanceAudit::pick($withdrawal, $pick);

        $service->markPaid($withdrawal, $request->user(), $validated['payment_reference'], $validated['admin_note'] ?? null);

        FinanceAudit::log(
            'finance.withdrawal_paid',
            'Withdrawal '.($withdrawal->withdrawal_number ?: '#'.$withdrawal->id).' marked paid from the payout desk by '.$request->user()->name.', UTR '.$validated['payment_reference'].'.',
            FinanceAudit::pick($withdrawal->fresh(), $pick),
            $withdrawal,
            $before
        );

        try {
            if ($owner = $withdrawal->user ?? \App\Models\User::query()->find($withdrawal->user_id)) {
                app(PanelNotificationService::class)->send($owner, 'withdrawal.paid', 'Payout sent',
                    'Your withdrawal '.($withdrawal->withdrawal_number ?: '').' of ₹'.number_format((float) $withdrawal->amount, 2).' has been sent to your bank account. Bank reference (UTR): '.$validated['payment_reference'].'.', '/withdrawals');
            }
        } catch (\Throwable $e) {
            report($e);
        }
        PayoutDesk::mailOwnerPaid($withdrawal, $validated['payment_reference']);

        return back()->with('success', 'Marked as paid. The owner has been told, with the bank reference.');
    }
}
