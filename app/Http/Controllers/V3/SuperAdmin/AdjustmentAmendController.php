<?php

namespace App\Http\Controllers\V3\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Finance\FinancialAdjustment;
use App\Models\User;
use App\Services\V2\AdjustmentAmender;
use App\Services\V2\PermissionService;
use App\Services\V2\ActionOtpGuard;
use App\Services\V2\FinanceAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/* W288 MIXXTUNE_ADJUSTMENT_AMEND: correct a wrongly typed manual adjustment; open one user's money page from the Users list. */
class AdjustmentAmendController extends Controller
{
    private function input(Request $request): array
    {
        $data = $request->validate([
            'amount' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        return [isset($data['amount']) && $data['amount'] !== '' ? (float) $data['amount'] : null, array_key_exists('reason', $data) && $data['reason'] !== null ? (string) $data['reason'] : null];
    }

    /** What the correction would do - nothing is written. */
    public function preview(Request $request, FinancialAdjustment $adjustment, AdjustmentAmender $amender)
    {
        [$amount, $reason] = $this->input($request);

        return response()->json($amender->public($amender->plan($adjustment, $amount, $reason)));
    }

    public function amend(Request $request, FinancialAdjustment $adjustment, AdjustmentAmender $amender)
    {
        [$amount, $reason] = $this->input($request);
        abort_unless(AdjustmentAmender::ready(), 503);

        app(ActionOtpGuard::class)->require(
            Auth::user(),
            'adjustment.amend:'.$adjustment->id,
            'correct adjustment '.($adjustment->adjustment_number ?: '#'.$adjustment->id)
        );

        $before = FinanceAudit::pick($adjustment, ['id', 'adjustment_number', 'user_id', 'direction', 'amount', 'reason', 'status']);
        $result = $amender->apply((int) $adjustment->id, $amount, $reason, Auth::user());
        if (! $result['saved']) {
            return back()->with('success', 'Nothing was changed.');
        }
        FinanceAudit::log(
            'finance.adjustment_corrected',
            'Adjustment '.($adjustment->adjustment_number ?: '#'.$adjustment->id).' corrected: ₹'.number_format($result['old_amount'], 2).' → ₹'.number_format($result['new_amount'], 2)
                .($result['old_reason'] !== $result['new_reason'] ? ' · text changed' : '').' · wallet ₹'.number_format($result['wallet_balance_now'], 2).' → ₹'.number_format($result['wallet_balance_after'], 2),
            FinanceAudit::pick($adjustment->fresh(), ['id', 'amount', 'reason']),
            $adjustment,
            $before
        );

        return back()->with('success', 'Corrected. Wallet balance is now ₹'.number_format($result['wallet_balance_after'], 2).'.');
    }

    /** Users list → "Revenue": the wallet, history and adjustments of that one user. */
    public function revenue(Request $request, User $user, PermissionService $permissions)
    {
        abort_unless(in_array($permissions->role($request->user()), ['admin', 'super_admin'], true), 403);
        $walletId = DB::table('wallets')->where('user_id', $user->id)->orderBy('id')->value('id');
        if (! $walletId) {
            return back()->with('error', ($user->name ?: 'This user').' has no wallet yet (no money has been posted to this account).');
        }

        return redirect('/wallet?wallet='.$walletId.'&focus=1#history');
    }
}
