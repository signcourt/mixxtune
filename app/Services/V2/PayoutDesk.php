<?php

namespace App\Services\V2;

use App\Mail\StaffAlertMail;
use App\Mail\WithdrawalPaidMail;
use App\Models\Finance\PayoutProfile;
use App\Models\Finance\WithdrawalRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/**
 * W279 MIXXTUNE_PAYOUT_DESK
 *
 * The payout desk: chosen office staff see the APPROVED withdrawals with everything needed to send the money
 * (holder, full account number, IFSC, net amount) and can do one thing - enter the bank reference (UTR) and mark
 * the request paid. They cannot approve, reject or delete, and see nothing else of the finance pages.
 * Marking paid goes through the same guards as for a Super Admin (e-mailed code, bank-change hold, second approval
 * when switched on) and the same service; every payment is written to the audit log with the person's name.
 */
class PayoutDesk
{
    public static function on(?User $user): bool
    {
        if (! $user || $user->role !== 'staff' || $user->account_status !== 'active') {
            return false;
        }
        try {
            return DB::table('office_payout_desk')->where('user_id', $user->id)->where('active', true)->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** @return array<int, int> user id => 1 for staff on the desk */
    public static function members(): array
    {
        try {
            return Schema::hasTable('office_payout_desk') ? DB::table('office_payout_desk')->where('active', true)->pluck('active', 'user_id')->all() : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function set(User $staff, bool $on, ?int $by): void
    {
        $values = ['active' => $on, 'granted_by' => $by, 'updated_at' => now()];
        if (DB::table('office_payout_desk')->where('user_id', $staff->id)->exists()) {
            DB::table('office_payout_desk')->where('user_id', $staff->id)->update($values);
        } else {
            DB::table('office_payout_desk')->insert($values + ['user_id' => $staff->id, 'created_at' => now()]);
        }
    }

    public const COMPANY_MISSING = 'Company legal name and address are not filled in Master Settings (Company profile) - the payout document cannot be made';

    /** W280: the payout document needs the company's legal name and address (Master Settings -> Company profile). */
    public static function companyReady(): bool
    {
        try {
            $company = DB::table('system_settings')->where('group', 'company')->pluck('value', 'key');

            return filled($company['company.legal_name'] ?? null) && filled($company['company.address'] ?? null);
        } catch (\Throwable $e) {
            return true; /* never block a payment because this check itself failed */
        }
    }

    /** W280: a clear message instead of an error page. */
    public static function assertCompanyReady(): void
    {
        if (! self::companyReady()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'payment_reference' => 'Not saved: '.self::COMPANY_MISSING.'. A Super Admin fills Master Settings → Company profile (Legal name, Address) once; then Mark Paid works. Nothing was changed.',
            ]);
        }
    }

    /** One approved request with everything needed to send the money. */
    public static function row(WithdrawalRequest $w): array
    {
        $profile = PayoutProfile::query()->where('user_id', $w->user_id)->first();
        $problems = [];
        if (! $profile) {
            $problems[] = 'No payout profile';
        } else {
            if ($profile->kyc_status !== 'verified') {
                $problems[] = 'KYC '.($profile->kyc_status ?: 'pending');
            }
            if (! $profile->bank_account_number || ! $profile->ifsc_code) {
                $problems[] = 'No bank account / IFSC';
            }
            try {
                if ($until = app(BankChangeGuard::class)->holdUntil($profile)) {
                    $problems[] = 'Bank changed - hold until '.$until->copy()->timezone('Asia/Kolkata')->format('d M, h:i A');
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        if (! self::companyReady()) {
            $problems[] = self::COMPANY_MISSING; /* W280 company details */
        }

        $gateway = $w->status === 'processing' || \App\Models\Finance\BankPayout::query()->where('withdrawal_id', $w->id)->whereNotIn('status', \App\Models\Finance\BankPayout::FAILED)->exists();
        if ($gateway) {
            $problems[] = 'Being paid through Razorpay - nothing to do here';
        }

        $money = self::money($w, $profile);

        return [
            'id' => (int) $w->id,
            'number' => (string) ($w->withdrawal_number ?: '#'.$w->id),
            'status' => (string) $w->status,
            'owner' => (string) ($w->user?->name ?? ''),
            'owner_email' => (string) ($w->user?->email ?? ''),
            'client_id' => (string) ($w->user?->client_id ?? ''),
            'amount' => round((float) $w->amount, 2),
            'gst' => $money['gst'],
            'tds' => $money['tds'],
            'tds_percent' => $money['tds_percent'],
            'net' => $money['net'],
            'holder' => (string) ($profile?->account_holder_name ?? ''),
            'account_number' => (string) ($profile?->bank_account_number ?? ''),
            'ifsc' => (string) ($profile?->ifsc_code ?? ''),
            'bank' => (string) ($profile?->bank_name ?? ''),
            'approved_at' => $w->approved_at?->copy()->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            'requested_at' => $w->requested_at?->copy()->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            'problems' => $problems,
            'ready' => $problems === [],
        ];
    }

    /** @return array{gst: float, tds: float, tds_percent: float, net: float} what is really transferred */
    public static function money(WithdrawalRequest $w, ?PayoutProfile $profile = null): array
    {
        $invoice = $w->invoice;
        if ($invoice) {
            return ['gst' => round((float) $invoice->gst_amount, 2), 'tds' => round((float) $invoice->tds_amount, 2), 'tds_percent' => (float) $invoice->tds_percentage, 'net' => round((float) $invoice->net_payable, 2)];
        }
        try {
            if ($w->user && in_array($w->status, ['pending', 'approved', 'processing'], true)) {
                $calc = app(PayoutDeductionService::class)->preview($w->user, (float) $w->amount, (int) $w->id, $profile ?? $w->payoutProfile);

                return ['gst' => (float) $calc['gst_amount'], 'tds' => (float) $calc['tds_amount'], 'tds_percent' => (float) $calc['tds_percent'], 'net' => (float) $calc['net']];
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return ['gst' => 0.0, 'tds' => 0.0, 'tds_percent' => 0.0, 'net' => round((float) $w->amount, 2)];
    }

    /** A request was approved: the desk gets a bell and an e-mail (no bank details in the e-mail). */
    public static function announceApproved(WithdrawalRequest $w): void
    {
        try {
            $ids = array_keys(self::members());
            if ($ids === []) {
                return;
            }
            $net = self::money($w)['net'];
            $number = (string) ($w->withdrawal_number ?: '#'.$w->id);
            $owner = (string) ($w->user?->name ?? User::query()->whereKey($w->user_id)->value('name') ?? 'an owner');
            $text = 'Payout '.$number.' of ₹'.number_format($net, 2).' to '.$owner.' is approved. Send it and enter the bank reference (UTR).';

            foreach (User::query()->whereIn('id', $ids)->where('role', 'staff')->where('account_status', 'active')->get() as $staff) {
                try {
                    app(PanelNotificationService::class)->send($staff, 'payout.to_send', 'Payout to send', $text, '/office/payouts');
                    if ($staff->email) {
                        Mail::to($staff->email)->send(new StaffAlertMail('Payout to send - '.$number, (string) ($staff->name ?: 'there'), [
                            'Request: '.$number,
                            'Owner: '.$owner,
                            'Amount to transfer: ₹'.number_format($net, 2),
                            'Open Payouts in your panel for the bank details, send the money, then enter the bank reference (UTR).',
                        ], url('/office/payouts')));
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** The owner's e-mail with the payment details. The bell notice is sent by the caller as before. */
    public static function mailOwnerPaid(WithdrawalRequest $w, string $reference): void
    {
        try {
            $w = $w->fresh() ?? $w;
            $owner = $w->user ?? User::query()->find($w->user_id);
            if (! $owner || ! $owner->email) {
                return;
            }
            $profile = PayoutProfile::query()->where('user_id', $w->user_id)->first();
            $money = self::money($w, $profile);
            $rows = [['Withdrawal', (string) ($w->withdrawal_number ?: '#'.$w->id)], ['Amount requested', '₹'.number_format((float) $w->amount, 2)]];
            if ($money['gst'] > 0) {
                $rows[] = ['GST added', '₹'.number_format($money['gst'], 2)];
            }
            if ($money['tds'] > 0) {
                $rows[] = ['TDS deducted ('.rtrim(rtrim(number_format($money['tds_percent'], 2), '0'), '.').'%)', '₹'.number_format($money['tds'], 2)];
            }
            $rows[] = ['Paid to your bank', '₹'.number_format($money['net'], 2)];
            $rows[] = ['Bank reference (UTR)', $reference];
            $rows[] = ['Paid on', ($w->paid_at ?? now())->copy()->timezone('Asia/Kolkata')->format('d M Y, h:i A').' IST'];
            if ($profile) {
                $rows[] = ['Bank account', trim((string) ($profile->masked_bank_account ?? '').($profile->ifsc_code ? ' · '.$profile->ifsc_code : ''))];
            }

            Mail::to($owner->email)->send(new WithdrawalPaidMail((string) ($owner->name ?: 'there'), (string) ($w->withdrawal_number ?: '#'.$w->id), $rows, url('/withdrawals')));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
