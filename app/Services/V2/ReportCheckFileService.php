<?php

namespace App\Services\V2;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * W278 MIXXTUNE_REPORT_CHECK_FILES
 *
 * A report uploaded ONLY to be checked (Report Check -> Separate files): a company's own file, as it arrives.
 * It is read into two tables of its own (report_check_files / report_check_lines), summed per song, store and
 * sale month. It never becomes a revenue import: no report line, no earning, no statement, no wallet is touched.
 *
 * Any layout is accepted: the columns are found by their names; when the store or the money column cannot be
 * found, the file waits ("needs_columns") until the super admin says which column is which. The choice is
 * remembered for the next file of the same company.
 */
class ReportCheckFileService
{
    /** field => [label, required, names it is known under (lower case, signs as spaces)] */
    public const FIELDS = [
        'store' => ['Store / platform', true, ['platform', 'store', 'store name', 'dsp', 'service', 'retailer', 'partner', 'vendor', 'shop', 'digital service provider', 'sale source', 'source', 'channel', 'distribution channel', 'provider']],
        'amount' => ['Money (revenue)', true, ['net revenue', 'net amount', 'net income', 'royalty', 'royalties', 'royalty amount', 'net royalty', 'amount payable', 'payable', 'earnings', 'net', 'collected revenue', 'revenue', 'amount', 'total', 'income', 'net sales', 'net receipts', 'gross revenue', 'gross amount', 'gross']],
        'streams' => ['Streams / quantity', false, ['quantity', 'streams', 'stream', 'units', 'qty', 'plays', 'total streams', 'sale units', 'unit count', 'number of units', 'count', 'net units', 'net quantity']],
        'isrc' => ['ISRC', false, ['isrc', 'isrc code', 'track isrc', 'isrc number']],
        'title' => ['Song name', false, ['track title', 'track name', 'title', 'song', 'song title', 'song name', 'track', 'asset title', 'product title', 'resource title']],
        'artist' => ['Singer', false, ['track artist', 'artist name', 'artist', 'artists', 'track artists', 'primary artist', 'display artist', 'performer']],
        'label' => ['Label', false, ['label name', 'label', 'sub label', 'sublabel', 'imprint', 'record label']],
        'sale_month' => ['Sale month', false, ['sales month', 'sale month', 'sales period', 'period', 'transaction month', 'usage month', 'activity period', 'sales date', 'sale date', 'transaction date', 'usage date', 'month', 'statement period', 'start date']],
        'currency' => ['Currency', false, ['client payment currency', 'currency', 'payment currency', 'royalty currency', 'currency code']],
    ];

    public function norm(string $header): string
    {
        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($header))));
    }

    /** @return array{0: array<int,string>, 1: string, 2: int} headers, delimiter, number of the heading row */
    public function readHeaders(string $csvPath): array
    {
        $handle = fopen($csvPath, 'r');
        $first = '';
        for ($i = 0; $i < 30 && ($line = fgets($handle)) !== false; $i++) {
            $first .= $line;
        }
        $counts = [];
        foreach ([';', ',', "\t", '|'] as $d) {
            $counts[$d] = substr_count($first, $d);
        }
        arsort($counts);
        $delimiter = (string) array_key_first($counts);
        rewind($handle);

        /* the heading row: within the first 30 rows, the one that names the most known columns */
        $best = [];
        $bestRow = 0;
        $bestScore = -1;
        $known = [];
        foreach (self::FIELDS as $spec) {
            foreach ($spec[2] as $alias) {
                $known[$alias] = true;
            }
        }
        for ($row = 0; $row < 30 && ($cells = fgetcsv($handle, 0, $delimiter)) !== false; $row++) {
            $cells = array_map(fn ($c) => trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $c)), $cells);
            $filled = count(array_filter($cells, fn ($c) => $c !== ''));
            if ($filled < 3) {
                continue;
            }
            $score = 0;
            foreach ($cells as $c) {
                if (isset($known[$this->norm($c)])) {
                    $score += 10;
                }
            }
            $score += min($filled, 9) / 10;
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $cells;
                $bestRow = $row;
            }
        }
        fclose($handle);

        return [$best, $delimiter, $bestRow];
    }

    /** @return array<string, ?int> field => column number */
    public function detect(array $headers): array
    {
        $normal = array_map(fn ($h) => $this->norm((string) $h), $headers);
        $map = [];

        foreach (self::FIELDS as $field => $spec) {
            $map[$field] = null;
            foreach ($spec[2] as $alias) {
                $at = array_search($alias, $normal, true);
                if ($at !== false) {
                    $map[$field] = (int) $at;
                    break;
                }
            }
        }

        return $map;
    }

    private function asCsv(string $absolute): array
    {
        $ext = strtolower(pathinfo($absolute, PATHINFO_EXTENSION));

        if (! in_array($ext, ['xlsx', 'xls', 'xlsm'], true)) {
            return [$absolute, false];
        }

        return [$this->excelToCsv($absolute), true];
    }

    /** Excel is turned into a temporary CSV a few thousand rows at a time (the same way the revenue import does). */
    private function excelToCsv(string $path): string
    {
        $previous = ini_get('memory_limit');
        ini_set('memory_limit', '1536M');

        $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($path);
        if (method_exists($reader, 'setReadDataOnly')) {
            $reader->setReadDataOnly(true);
        }
        $info = $reader->listWorksheetInfo($path);
        $totalRows = (int) ($info[0]['totalRows'] ?? 0);
        $lastColumn = $info[0]['lastColumnLetter'] ?? 'A';
        $sheetName = $info[0]['worksheetName'] ?? null;
        if ($sheetName !== null && method_exists($reader, 'setLoadSheetsOnly')) {
            $reader->setLoadSheetsOnly($sheetName);
        }

        $filter = new class implements \PhpOffice\PhpSpreadsheet\Reader\IReadFilter {
            public int $from = 0;

            public int $to = 0;

            public function readCell($columnAddress, $row, $worksheetName = ''): bool
            {
                return $row >= $this->from && $row <= $this->to;
            }
        };
        $reader->setReadFilter($filter);

        $tmp = tempnam(sys_get_temp_dir(), 'mtchk').'.csv';
        $out = fopen($tmp, 'w');

        try {
            for ($start = 1; $start <= $totalRows; $start += 2000) {
                $filter->from = $start;
                $filter->to = min($start + 1999, $totalRows);
                $book = $reader->load($path);
                $sheet = $book->getActiveSheet();
                for ($r = $filter->from; $r <= $filter->to; $r++) {
                    $cells = [];
                    foreach ($sheet->getRowIterator($r, $r) as $row) {
                        $it = $row->getCellIterator('A', $lastColumn);
                        $it->setIterateOnlyExistingCells(false);
                        foreach ($it as $cell) {
                            $cells[] = (string) $cell->getValue();
                        }
                    }
                    fputcsv($out, $cells);
                }
                $book->disconnectWorksheets();
                unset($book, $sheet);
            }
        } finally {
            fclose($out);
            ini_set('memory_limit', $previous);
        }

        return $tmp;
    }

    public function store(UploadedFile $upload, string $company, string $month, ?int $userId): int
    {
        $ext = strtolower($upload->getClientOriginalExtension() ?: 'csv');
        $path = $upload->storeAs('report-check', date('Ymd-His').'-'.Str::random(10).'.'.$ext, 'local');

        $id = DB::table('report_check_files')->insertGetId([
            'company' => mb_substr(trim($company), 0, 100),
            'month' => $month,
            'original_name' => mb_substr((string) $upload->getClientOriginalName(), 0, 255),
            'stored_path' => $path,
            'status' => 'uploaded',
            'uploaded_by' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->read($id);

        return $id;
    }

    /** Reads (or reads again) one uploaded file. $mapping: field => column number, when the super admin chose the columns. */
    public function read(int $fileId, ?array $mapping = null): void
    {
        $file = DB::table('report_check_files')->where('id', $fileId)->first();
        if (! $file) {
            return;
        }

        $tmp = null;

        try {
            [$csv, $isTmp] = $this->asCsv(Storage::disk('local')->path($file->stored_path));
            $tmp = $isTmp ? $csv : null;
            [$headers, $delimiter, $headRow] = $this->readHeaders($csv);

            if ($headers === []) {
                throw new \RuntimeException('No heading row was found in this file.');
            }

            $signature = sha1(json_encode(array_map(fn ($h) => $this->norm((string) $h), $headers)));

            if ($mapping === null) {
                /* the columns chosen for the last file of this company with the same headings */
                $earlier = DB::table('report_check_files')->where('company', $file->company)->where('id', '!=', $fileId)->whereNotNull('mapping')->orderByDesc('id')->limit(10)->pluck('mapping');
                foreach ($earlier as $json) {
                    $old = json_decode((string) $json, true);
                    if (is_array($old) && ($old['signature'] ?? '') === $signature && is_array($old['columns'] ?? null)) {
                        $mapping = $old['columns'];
                        break;
                    }
                }
            }

            $columns = $mapping ?? $this->detect($headers);
            $columns = array_map(fn ($c) => $c === null || $c === '' ? null : (int) $c, array_intersect_key($columns + array_fill_keys(array_keys(self::FIELDS), null), self::FIELDS));

            $base = ['headers' => json_encode(array_values($headers)), 'mapping' => json_encode(['signature' => $signature, 'columns' => $columns]), 'updated_at' => now()];

            if ($columns['store'] === null || $columns['amount'] === null) {
                DB::table('report_check_files')->where('id', $fileId)->update($base + ['status' => 'needs_columns', 'error' => null]);

                return;
            }

            /* comma as the decimal sign? decided once for the file from its money column */
            $handle = fopen($csv, 'r');
            for ($i = 0; $i <= $headRow; $i++) {
                fgetcsv($handle, 0, $delimiter);
            }
            $commaDecimal = false;
            for ($i = 0; $i < 400 && ($cells = fgetcsv($handle, 0, $delimiter)) !== false; $i++) {
                $v = trim((string) ($cells[$columns['amount']] ?? ''));
                if ($v !== '' && strpos($v, '.') === false && preg_match('/,\d{1,2}$|,\d{4,}$/', $v)) {
                    $commaDecimal = true;
                    break;
                }
            }
            rewind($handle);
            for ($i = 0; $i <= $headRow; $i++) {
                fgetcsv($handle, 0, $delimiter);
            }

            $sums = [];
            $lines = 0;
            $currency = null;
            $get = fn (array $cells, string $field) => $columns[$field] === null ? '' : trim((string) ($cells[$columns[$field]] ?? ''));

            while (($cells = fgetcsv($handle, 0, $delimiter)) !== false) {
                if ($cells === [null] || $cells === []) {
                    continue;
                }
                $store = $get($cells, 'store');
                $amount = $this->number($get($cells, 'amount'), $commaDecimal);
                $streams = $this->number($get($cells, 'streams'), $commaDecimal);
                if ($store === '' && $amount == 0.0 && $streams == 0.0) {
                    continue;
                }
                $lines++;
                $isrc = $get($cells, 'isrc');
                $sale = $this->month($get($cells, 'sale_month'));
                $key = strtoupper(str_replace(['-', ' '], '', $isrc)).'|'.mb_strtolower($store).'|'.$sale.($isrc === '' ? '|'.mb_strtolower($get($cells, 'title')) : '');

                if (! isset($sums[$key])) {
                    $sums[$key] = ['isrc' => $isrc !== '' ? mb_substr($isrc, 0, 40) : null, 'store' => mb_substr($store !== '' ? $store : 'Unknown', 0, 191), 'sale_month' => $sale !== '' ? $sale : null, 'title' => mb_substr($get($cells, 'title'), 0, 255) ?: null, 'artist' => mb_substr($get($cells, 'artist'), 0, 255) ?: null, 'label' => mb_substr($get($cells, 'label'), 0, 255) ?: null, 'streams' => 0.0, 'amount' => 0.0];
                }
                $sums[$key]['streams'] += $streams;
                $sums[$key]['amount'] += $amount;
                if ($currency === null && ($c = $get($cells, 'currency')) !== '') {
                    $currency = mb_substr(strtoupper($c), 0, 10);
                }
            }
            fclose($handle);

            if ($lines === 0) {
                throw new \RuntimeException('No line with a store and money was found under the heading row.');
            }

            /* a file read again (other columns chosen) gets a new reading number; the lines of the earlier
               reading stay in the table and are simply no longer used - nothing is deleted */
            $reading = (int) $file->reading + 1;
            DB::transaction(function () use ($fileId, $sums, $base, $lines, $currency, $reading) {
                foreach (array_chunk(array_values($sums), 500) as $part) {
                    DB::table('report_check_lines')->insert(array_map(fn ($r) => $r + ['file_id' => $fileId, 'reading' => $reading], $part));
                }
                DB::table('report_check_files')->where('id', $fileId)->update($base + [
                    'status' => 'ready', 'error' => null, 'reading' => $reading, 'lines_count' => $lines, 'kept_count' => count($sums),
                    'total_amount' => array_sum(array_column($sums, 'amount')), 'total_streams' => array_sum(array_column($sums, 'streams')), 'currency' => $currency,
                ]);
            });
        } catch (\Throwable $e) {
            DB::table('report_check_files')->where('id', $fileId)->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500), 'updated_at' => now()]);
        } finally {
            if ($tmp !== null && is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    private function number(string $value, bool $commaDecimal): float
    {
        $v = str_replace(['₹', '$', '€', '£', ' ', "\xC2\xA0"], '', trim($value));
        if ($v === '') {
            return 0.0;
        }
        $negative = false;
        if (preg_match('/^\((.*)\)$/', $v, $m)) {
            $negative = true;
            $v = $m[1];
        }
        if ($commaDecimal) {
            $v = str_replace(',', '.', str_replace('.', '', $v));
        } elseif (strpos($v, ',') !== false && strpos($v, '.') !== false && strrpos($v, ',') > strrpos($v, '.')) {
            $v = str_replace(',', '.', str_replace('.', '', $v));
        } else {
            $v = str_replace(',', '', $v);
        }
        if (! is_numeric($v)) {
            return 0.0;
        }

        return ($negative ? -1 : 1) * (float) $v;
    }

    private function month(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (preg_match('/^(\d{4})[-\/.]?(\d{2})(?:$|[-\/.]\d{2})/', $value, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            return $m[1].'-'.$m[2];
        }
        if (preg_match('/^(\d{1,2})[-\/.](\d{4})$/', $value, $m) && (int) $m[1] <= 12) {
            return $m[2].'-'.str_pad($m[1], 2, '0', STR_PAD_LEFT);
        }
        foreach (['M-y', 'F-y', 'M y', 'F y', 'M-Y', 'F-Y', 'M Y', 'F Y', 'd/m/Y', 'd-m-Y', 'd.m.Y'] as $format) {
            try {
                $parsed = \Carbon\Carbon::createFromFormat('!'.$format, $value);
                if ($parsed !== false) {
                    return $parsed->format('Y-m');
                }
            } catch (\Throwable $e) {
                /* next format */
            }
        }
        if (is_numeric($value) && (float) $value > 20000 && (float) $value < 80000) {
            /* an Excel day number */
            return \Carbon\Carbon::create(1899, 12, 30)->addDays((int) $value)->format('Y-m');
        }
        try {
            return \Carbon\Carbon::parse($value)->format('Y-m');
        } catch (\Throwable $e) {
            return '';
        }
    }

    /** @return array<int, array<string, mixed>> newest first */
    public function files(): array
    {
        return DB::table('report_check_files')->whereNull('removed_at')->orderByDesc('month')->orderByDesc('id')->limit(300)->get()
            ->map(function ($f) {
                $mapping = json_decode((string) $f->mapping, true);

                return [
                    'id' => (int) $f->id, 'company' => $f->company, 'month' => $f->month, 'name' => $f->original_name, 'status' => $f->status, 'error' => $f->error,
                    'lines' => (int) $f->lines_count, 'kept' => (int) $f->kept_count, 'amount' => (float) $f->total_amount, 'streams' => (float) $f->total_streams, 'currency' => $f->currency,
                    'headers' => json_decode((string) $f->headers, true) ?: [], 'columns' => is_array($mapping) ? ($mapping['columns'] ?? []) : [],
                    'uploaded_at' => (string) $f->created_at,
                ];
            })->all();
    }

    /** Taken out of the checks; the file and its lines are kept. */
    public function remove(int $fileId): void
    {
        DB::table('report_check_files')->where('id', $fileId)->whereNull('removed_at')->update(['removed_at' => now(), 'updated_at' => now()]);
    }

    public static function stamp(): string
    {
        try {
            return (string) DB::table('report_check_files')->max('updated_at').'|'.DB::table('report_check_files')->count();
        } catch (\Throwable $e) {
            return '';
        }
    }
}
