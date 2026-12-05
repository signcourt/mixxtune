<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Services\V2\ReportAuditService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * W275 MIXXTUNE_REPORT_CHECK - super admin only (route group "super-admin", role:super_admin). Read only.
 */
class ReportAuditController extends Controller
{
    private const SHOWN = 150;

    private function result(Request $request, ReportAuditService $audit): array
    {
        return $audit->audit(
            trim((string) $request->input('month', '')) ?: null,
            trim((string) $request->input('compare', '')) ?: null,
            (int) $request->input('drop', ReportAuditService::DEFAULT_DROP),
            (float) $request->input('min', ReportAuditService::DEFAULT_MIN)
        );
    }

    public function index(Request $request, ReportAuditService $audit)
    {
        @set_time_limit(180);

        $data = $this->result($request, $audit);

        if (! ($data['empty'] ?? false)) {
            foreach (['missing', 'rate_drops', 'song_drops', 'song_jumps'] as $list) {
                $data[$list.'_listed'] = count($data[$list]);
                $data[$list] = array_slice($data[$list], 0, self::SHOWN);
            }
        }

        return Inertia::render('V2/Admin/ReportAudit/Index', [
            'role' => 'super_admin',
            'audit' => $data,
            'shown' => self::SHOWN,
        ]);
    }

    public function export(Request $request, ReportAuditService $audit): StreamedResponse
    {
        @set_time_limit(180);

        $data = $this->result($request, $audit);
        abort_if($data['empty'] ?? false, 404);

        $section = (string) $request->input('section', 'stores');
        $month = (string) $data['month'];
        $compare = (string) ($data['compare'] ?? '');

        $song = ['ISRC' => 'isrc', 'Track title' => 'title', 'Track Artist' => 'artist', 'Label' => 'label'];
        $layouts = [
            'stores' => ['list' => 'stores', 'cols' => ['Store' => 'name', 'Remark' => 'flags', 'Collected '.$month => 'amount', 'Collected '.$compare => 'prev_amount', 'Difference' => 'difference', 'Change %' => 'change', 'Streams '.$month => 'streams', 'Streams '.$compare => 'prev_streams', 'Per stream '.$month => 'rate', 'Per stream '.$compare => 'prev_rate', 'Per stream change %' => 'rate_change', 'Average of earlier months' => 'avg_amount', 'Sale months from' => 'sale_from', 'Sale months to' => 'sale_to', 'Lines' => 'lines']],
            'missing' => ['list' => 'missing', 'cols' => $song + ['Store' => 'store', 'Collected '.$compare => 'prev_amount', 'Streams '.$compare => 'prev_streams', 'Collected '.$month => null]],
            'rate' => ['list' => 'rate_drops', 'cols' => $song + ['Store' => 'store', 'Streams '.$month => 'streams', 'Collected '.$month => 'amount', 'Per stream '.$month => 'rate', 'Streams '.$compare => 'prev_streams', 'Collected '.$compare => 'prev_amount', 'Per stream '.$compare => 'prev_rate', 'Per stream change %' => 'rate_change', 'Short by (at last month rate)' => 'short']],
            'drops' => ['list' => 'song_drops', 'cols' => $song + ['Collected '.$month => 'amount', 'Collected '.$compare => 'prev_amount', 'Difference' => 'difference', 'Change %' => 'change', 'Streams '.$month => 'streams', 'Streams '.$compare => 'prev_streams', 'Stores '.$month => 'stores_now', 'Stores '.$compare => 'stores_before']],
            'jumps' => ['list' => 'song_jumps', 'cols' => $song + ['Collected '.$month => 'amount', 'Collected '.$compare => 'prev_amount', 'Difference' => 'difference', 'Change %' => 'change', 'Streams '.$month => 'streams', 'Streams '.$compare => 'prev_streams', 'Stores '.$month => 'stores_now', 'Stores '.$compare => 'stores_before']],
        ];
        abort_unless(isset($layouts[$section]), 404);

        $layout = $layouts[$section];
        $rows = $data[$layout['list']];
        $remarks = ['missing' => 'No report this month', 'missing_older' => 'No report (also not in the compared month)', 'new' => 'New store', 'drop' => 'Sudden fall', 'jump' => 'Sudden rise', 'rate' => 'Paid less per stream', 'more_streams_less_money' => 'More streams but less money'];

        return response()->streamDownload(function () use ($rows, $layout, $remarks) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_keys($layout['cols']), ';');

            foreach ($rows as $row) {
                $line = [];
                foreach ($layout['cols'] as $field) {
                    $value = $field === null ? 0 : ($row[$field] ?? '');
                    if ($field === 'flags') {
                        $value = implode(', ', array_map(fn ($f) => $remarks[$f] ?? $f, (array) $value));
                    }
                    $line[] = $value;
                }
                fputcsv($out, $line, ';');
            }

            fclose($out);
        }, 'report-check_'.$section.'_'.$month.($compare !== '' ? '_vs_'.$compare : '').'.csv', [
            'Content-Type' => 'text/csv',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }
}
