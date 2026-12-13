<?php

namespace App\Http\Controllers\V2;

use App\Http\Controllers\Controller;
use App\Services\V2\AdvanceLedger;
use App\Services\V2\LabelAccess\LabelFinancialContextService;
use App\Services\V2\PermissionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * W287 MIXXTUNE_ADVANCE_VOUCHER
 * The voucher for an amount put on a recoupment plan (an advance paid to the owner, or a promotion / cost run for
 * the owner). Built from the plan and the cost as they are stored; nothing is written. The owner of the plan and
 * the team (admin / super admin) may open it.
 */
class AdvanceVoucherController extends Controller
{
    public function show(Request $request, int $expense, PermissionService $permissions, LabelFinancialContextService $financialContext)
    {
        $e = DB::table('recoupment_expenses')->where('id', $expense)->first();
        abort_unless($e && $e->is_recoverable, 404);
        $plan = DB::table('recoupment_plans')->where('id', $e->recoupment_plan_id)->first();
        abort_unless($plan, 404);

        $actor = $request->user();
        if (! in_array($permissions->role($actor), ['admin', 'super_admin'], true)) {
            abort_unless((int) $plan->user_id === (int) $financialContext->owner($actor)->id, 403);
        }

        $owner = DB::table('users')->where('id', $plan->user_id)->first();
        $profile = DB::table('payout_profiles')->where('user_id', $plan->user_id)->first();
        $company = DB::table('system_settings')->where('group', 'company')->pluck('value', 'key');
        $cash = (string) $e->category === 'advance';
        $paid = $e->expense_date ? Carbon::parse($e->expense_date) : Carbon::parse($e->created_at);
        $number = 'ADV-'.$plan->id.'-'.$e->id;
        $recovery = max(0, (float) $plan->recovery_uplift_percentage);
        if ($plan->maximum_recovery_percentage !== null) {
            $recovery = min($recovery, max(0, (float) $plan->maximum_recovery_percentage));
        }
        $recovery = min($recovery, max(0, (float) $plan->base_percentage));

        return Pdf::loadView('pdf.advance-voucher', [
            'number' => $number,
            'cash' => $cash,
            'what' => AdvanceLedger::whatName($e->category),
            'expense' => $e,
            'plan' => $plan,
            'paidOn' => $paid->format('d M Y'),
            'recoveryPct' => rtrim(rtrim(number_format($recovery, 2), '0'), '.'),
            'ownerName' => $profile->account_holder_name ?? ($owner->name ?? 'Owner'),
            'ownerAddress' => $profile ? implode(', ', array_filter([$profile->address_line_1 ?? null, $profile->address_line_2 ?? null, $profile->city ?? null, $profile->state ?? null, $profile->postal_code ?? null])) : '',
            'ownerGstin' => $profile->gst_number ?? null,
            'companyName' => ($company['company.legal_name'] ?? null) ?: (($company['company.name'] ?? null) ?: config('app.name')),
            'companyAddress' => $company['company.address'] ?? '',
            'companyGstin' => $company['company.gst_number'] ?? null,
            'details' => AdvanceLedger::ready() && ($e->details_for_owner ?? false) ? trim((string) $e->description) : '',
            'note' => AdvanceLedger::ready() && ($plan->note_for_owner ?? false) ? trim((string) $plan->notes) : '',
        ])->download($number.'.pdf');
    }
}
