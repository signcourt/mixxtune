<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Services\V2\ReportAuditService;
use App\Services\V2\ReportCheckFileService;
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
            (float) $request->input('min', ReportAuditService::DEFAULT_MIN),
            $request->boolean('company'),
            $this->source($request, $audit)
        );
    }

    /** W278: on the "Separate files" tab the checks run on one company's uploaded files (null = the dashboard). */
    private function source(Request $request, ReportAuditService $audit): ?string
    {
        if ((string) $request->input('tab', '') !== 'files') {
            return null;
        }

        $companies = $audit->companies();
        $wanted = trim((string) $request->input('source', ''));

        return in_array($wanted, $companies, true) ? $wanted : ($companies[0] ?? '-');
    }

    public function index(Request $request, ReportAuditService $audit, ReportCheckFileService $files)
    {
        @set_time_limit(180);

        $tab = (string) $request->input('tab', '') === 'files' ? 'files' : 'dashboard';
        $source = $this->source($request, $audit);
        $data = $this->result($request, $audit);

        $against = null;
        if ($tab === 'files' && ! ($data['empty'] ?? false)) {
            $against = $audit->againstDashboard((string) $source, (string) $data['month'], $request->boolean('company'), (float) $data['min']);
            foreach (['not_in_dashboard', 'differ'] as $list) {
                $against[$list] = array_slice($against[$list], 0, self::SHOWN);
            }
        }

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
            'tab' => $tab,
            'source' => $source,
            'companies' => $audit->companies(),
            'files' => $tab === 'files' ? $files->files() : [],
            'fields' => $tab === 'files' ? array_map(fn ($f) => ['label' => $f[0], 'required' => $f[1]], ReportCheckFileService::FIELDS) : [],
            'against' => $against,
            'fileCurrency' => $tab === 'files' && ! ($data['empty'] ?? false)
                ? (\Illuminate\Support\Facades\DB::table('report_check_files')->where('company', $source)->where('month', $data['month'])->where('status', 'ready')->whereNull('removed_at')->whereNotNull('currency')->value('currency') ?: null)
                : null,
        ]);
    }

    /** W278: a report uploaded only to be checked. It never becomes a revenue import. */
    public function upload(Request $request, ReportCheckFileService $files)
    {
        @set_time_limit(600);

        $data = $request->validate([
            'company' => ['required', 'string', 'max:100'],
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'file' => ['required', 'file', 'max:512000', 'mimes:csv,txt,xlsx,xls,xlsm'],
        ]);

        $files->store($request->file('file'), $data['company'], $data['month'], $request->user()?->id);

        return redirect('/super-admin/report-check?tab=files&source='.rawurlencode(trim($data['company'])).'&month='.$data['month']);
    }

    /** W278: which column of the file is the store, the money, the streams ... then the file is read. */
    public function columns(Request $request, ReportCheckFileService $files)
    {
        @set_time_limit(600);

        $data = $request->validate([
            'file_id' => ['required', 'integer'],
            'columns' => ['required', 'array'],
            'columns.store' => ['required', 'integer', 'min:0'],
            'columns.amount' => ['required', 'integer', 'min:0'],
        ]);

        $columns = [];
        foreach (array_keys(ReportCheckFileService::FIELDS) as $field) {
            $value = $data['columns'][$field] ?? ($request->input('columns.'.$field));
            $columns[$field] = $value === null || $value === '' ? null : (int) $value;
        }

        $files->read((int) $data['file_id'], $columns);

        return back();
    }

    /** W278: takes a check file out of the checks (the file and its lines are kept). */
    public function removeFile(Request $request, ReportCheckFileService $files)
    {
        $data = $request->validate(['file_id' => ['required', 'integer']]);
        $files->remove((int) $data['file_id']);

        return back();
    }

    /** W277: the owner's own "should be" price per stream for one store (empty = no price of his own). */
    public function saveRate(Request $request, ReportAuditService $audit)
    {
        $data = $request->validate([
            'store' => ['required', 'string', 'max:191'],
            'rate' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ]);

        $audit->saveTarget($data['store'], isset($data['rate']) && $data['rate'] !== '' ? (float) $data['rate'] : null, $request->user()?->id);

        return back();
    }

    public function export(Request $request, ReportAuditService $audit): StreamedResponse
    {
        @set_time_limit(180);

        $data = $this->result($request, $audit);
        abort_if($data['empty'] ?? false, 404);

        $section = (string) $request->input('section', 'stores');

        if (in_array($section, ['vs_stores', 'vs_missing', 'vs_differ'], true)) {
            $source = $this->source($request, $audit);
            abort_if($source === null, 404);
            $against = $audit->againstDashboard($source, (string) $data['month'], $request->boolean('company'), (float) $data['min']);
            $data['vs_stores'] = $against['stores'];
            $data['vs_missing'] = $against['not_in_dashboard'];
            $data['vs_differ'] = $against['differ'];
        }
        $month = (string) $data['month'];
        $compare = (string) ($data['compare'] ?? '');

        $song = ['ISRC' => 'isrc', 'Track title' => 'title', 'Track Artist' => 'artist', 'Label' => 'label'];
        $layouts = [
            'stores' => ['list' => 'stores', 'cols' => ['Store' => 'name', 'Remark' => 'flags', 'Collected '.$month => 'amount', 'Collected '.$compare => 'prev_amount', 'Difference' => 'difference', 'Change %' => 'change', 'Streams '.$month => 'streams', 'Streams '.$compare => 'prev_streams', 'Per stream '.$month => 'rate', 'Per stream '.$compare => 'prev_rate', 'Per stream change %' => 'rate_change', 'Average of earlier months' => 'avg_amount', 'Sale months from' => 'sale_from', 'Sale months to' => 'sale_to', 'Lines' => 'lines']],
            'perstream' => ['list' => 'stores', 'cols' => ['Store' => 'name', 'Streams '.$month => 'streams', 'Collected '.$month => 'amount', 'Per stream '.$month => 'rate', 'Usual per stream (earlier months)' => 'usual_rate', 'Should be per stream (our own)' => 'target_rate', 'Compared against' => 'basis', 'Should have been' => 'expected', 'Short by' => 'short', 'Against that %' => 'short_percent', 'Short by, all months shown (own price only)' => 'short_running']],
            'vs_stores' => ['list' => 'vs_stores', 'cols' => ['Store' => 'name', 'Result' => 'status', 'In the file' => 'file_amount', 'In the dashboard' => 'dash_amount', 'Difference' => 'difference', 'Streams in the file' => 'file_streams', 'Streams in the dashboard' => 'dash_streams']],
            'vs_missing' => ['list' => 'vs_missing', 'cols' => ['ISRC' => 'isrc', 'Track title' => 'title', 'Track Artist' => 'artist', 'In the file' => 'file_amount', 'Streams in the file' => 'file_streams', 'In the dashboard' => null]],
            'vs_differ' => ['list' => 'vs_differ', 'cols' => ['ISRC' => 'isrc', 'Track title' => 'title', 'Track Artist' => 'artist', 'In the file' => 'file_amount', 'In the dashboard' => 'dash_amount', 'Difference' => 'difference', 'Streams in the file' => 'file_streams', 'Streams in the dashboard' => 'dash_streams']],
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
        }, 'report-check_'.($this->source($request, $audit) !== null ? preg_replace('/[^A-Za-z0-9]+/', '-', (string) $this->source($request, $audit)).'_' : '').$section.'_'.$month.($compare !== '' ? '_vs_'.$compare : '').'.csv', [
            'Content-Type' => 'text/csv',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }
}
