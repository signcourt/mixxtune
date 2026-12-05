<?php

namespace App\Services\V2;

use Illuminate\Support\Facades\DB;

/**
 * W264 MIXXTUNE_REPORT_DOWNLOAD_FILL
 *
 * Some report lines arrive from the stores without their details: the ISRC is there but the UPC, the singer,
 * the song name or the album name is empty. When a report is DOWNLOADED those gaps are filled, so the file
 * a user opens is complete. Nothing is written to the database - the stored report lines stay exactly as
 * they were imported, and no money figure is touched.
 *
 * Where a missing value comes from, in this order:
 *   1. our own catalogue (tracks / releases), found by the line's ISRC;
 *   2. other report lines of the same ISRC that do carry the value;
 *   3. for a line without ISRC but with UPC: the release with that UPC (and its only track, when it is a single);
 *   4. the label name: the label the line is mapped to.
 * A value that is present in the line is never replaced.
 */
class ReportRowFiller
{
    private const FIELDS = ['upc', 'track_title', 'track_artist', 'album_title', 'album_artist'];

    /** @var array<string, array<string, string>> */
    private array $byIsrc = [];

    /** @var array<string, array<string, string>> */
    private array $byUpc = [];

    /** @var array<int, string> */
    private array $labels = [];

    /** @var array<string, array<int, array{isrc:string, artist:string}>> */
    private array $bySong = [];

    public function fill(iterable $rows): void
    {
        $needIsrc = [];
        $needUpc = [];
        $needLabel = [];

        /* W270 MIXXTUNE_CODES_BY_SONG_NAME: a line with neither ISRC nor UPC, but with a song name and a label -
           when exactly ONE song of that label carries this name, its ISRC is used (in the download only) */
        try {
            $this->codesBySongName($rows);
        } catch (\Throwable $e) {
            /* the line simply stays as it was */
        }

        foreach ($rows as $row) {
            $isrc = $this->key($row->isrc ?? null);
            $upc = $this->key($row->upc ?? null);

            if ($this->blank($row->label_name ?? null) && ! empty($row->label_id) && ! isset($this->labels[(int) $row->label_id])) {
                $needLabel[(int) $row->label_id] = true;
            }

            if (! $this->hasGap($row, $isrc)) {
                continue;
            }

            if ($isrc !== '') {
                if (! isset($this->byIsrc[$isrc])) {
                    $needIsrc[$isrc] = trim((string) $row->isrc);
                }
            } elseif ($upc !== '' && ! isset($this->byUpc[$upc])) {
                $needUpc[$upc] = trim((string) $row->upc);
            }
        }

        if ($needIsrc !== []) {
            $this->loadIsrc($needIsrc);
        }

        if ($needUpc !== []) {
            $this->loadUpc($needUpc);
        }

        if ($needLabel !== []) {
            foreach (DB::table('labels')->whereIn('id', array_keys($needLabel))->pluck('name', 'id') as $id => $name) {
                $this->labels[(int) $id] = (string) $name;
            }

            foreach (array_keys($needLabel) as $id) {
                $this->labels[$id] ??= '';
            }
        }

        foreach ($rows as $row) {
            $isrc = $this->key($row->isrc ?? null);
            $upc = $this->key($row->upc ?? null);

            $found = $isrc !== ''
                ? ($this->byIsrc[$isrc] ?? [])
                : ($upc !== '' ? ($this->byUpc[$upc] ?? []) : []);

            foreach (self::FIELDS as $field) {
                if ($this->blank($row->{$field} ?? null) && ($found[$field] ?? '') !== '') {
                    $row->{$field} = $found[$field];
                }
            }

            if ($isrc === '' && ($found['isrc'] ?? '') !== '') {
                $row->isrc = $found['isrc'];
            }

            if ($this->blank($row->label_name ?? null) && ! empty($row->label_id) && ($this->labels[(int) $row->label_id] ?? '') !== '') {
                $row->label_name = $this->labels[(int) $row->label_id];
            }

            /* W270 MIXXTUNE_SALE_SOURCE: older imports never stored the file's "sale source" column;
               every line still carries its own copy of the file (raw_data), so it is read from there */
            if ($this->blank($row->cms ?? null)) {
                $source = $this->saleSource($row->raw_data ?? null);

                if ($source !== '') {
                    $row->cms = $source;
                }
            }
        }
    }

    private function saleSource($raw): string
    {
        if (is_string($raw) && $raw !== '') {
            $raw = json_decode($raw, true);
        }

        if (! is_array($raw)) {
            return '';
        }

        foreach ($raw as $key => $value) {
            $name = strtolower(trim(str_replace(['_', '-'], ' ', (string) $key)));

            if (in_array($name, ['sale source', 'sales source', 'cms'], true) && is_scalar($value) && trim((string) $value) !== '') {
                return trim((string) $value);
            }
        }

        return '';
    }

    /**
     * W264: write the missing details into the stored report lines, so analytics, screens and every
     * download show the same complete line. Only lines that HAVE an ISRC are touched, only fields that are
     * EMPTY are written (upc, track_title, track_artist, album_title, album_artist), no code or money
     * figure is ever changed, and every value written is recorded in report_row_fills so it can be undone.
     *
     * @return array{scanned:int, lines:int, values:int, fields:array<string,int>}
     */
    public function persist(?int $importId = null, bool $apply = false, ?int $sinceDays = null, int $limit = 0): array
    {
        $stats = ['scanned' => 0, 'lines' => 0, 'values' => 0, 'busy' => 0, 'fields' => array_fill_keys(self::FIELDS, 0)];

        /* W264b: never queue up behind a long job (a report being published) - give up on a busy chunk after 5 s */
        if ($apply && in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            try {
                DB::statement('SET SESSION innodb_lock_wait_timeout = 5');
            } catch (\Throwable $e) {
                /* the default wait is used */
            }
        }

        $busyInARow = 0;

        $query = DB::table('report_rows')
            ->whereNotNull('isrc')
            ->where('isrc', '!=', '')
            ->where(function ($q) {
                foreach (self::FIELDS as $field) {
                    $q->orWhereNull($field)->orWhere($field, '');
                }
            });

        if ($importId !== null) {
            $query->where('report_import_id', $importId);
        }

        if ($sinceDays !== null) {
            $query->whereIn('report_import_id', DB::table('report_imports')->where('created_at', '>=', now()->subDays($sinceDays))->select('id'));
        }

        $query->select(array_merge(['id', 'isrc'], self::FIELDS))->chunkById(1000, function ($rows) use (&$stats, $apply, $limit, &$busyInARow) {
            $before = [];

            foreach ($rows as $row) {
                $before[$row->id] = (array) $row;
            }

            $this->fill($rows);

            /* W264b: work out the whole chunk first, then write it and its undo record together in one short
               transaction. If the lines are busy (a report being published holds them for a while) the chunk
               is left for the next run instead of stopping the whole job - and never written without its record. */
            $log = [];
            $writes = [];
            $now = now();
            $chunk = ['lines' => 0, 'values' => 0, 'fields' => array_fill_keys(self::FIELDS, 0)];

            foreach ($rows as $row) {
                $stats['scanned']++;
                $changes = [];

                foreach (self::FIELDS as $field) {
                    if ($this->blank($before[$row->id][$field] ?? null) && ! $this->blank($row->{$field} ?? null)) {
                        $changes[$field] = mb_substr(trim((string) $row->{$field}), 0, $field === 'upc' ? 30 : 255);
                    }
                }

                if ($changes === []) {
                    continue;
                }

                $chunk['lines']++;
                $writes[$row->id] = $changes;

                foreach ($changes as $field => $value) {
                    $chunk['values']++;
                    $chunk['fields'][$field]++;
                    $log[] = ['report_row_id' => $row->id, 'field' => $field, 'value' => $value, 'created_at' => $now];
                }
            }

            if ($apply && $writes !== []) {
                try {
                    DB::transaction(function () use ($writes, $log) {
                        foreach ($writes as $rowId => $changes) {
                            foreach ($changes as $field => $value) {
                                /* written only while the field is still empty */
                                DB::table('report_rows')
                                    ->where('id', $rowId)
                                    ->where(function ($q) use ($field) {
                                        $q->whereNull($field)->orWhere($field, '');
                                    })
                                    ->update([$field => $value]);
                            }
                        }

                        foreach (array_chunk($log, 500) as $part) {
                            DB::table('report_row_fills')->insert($part);
                        }
                    });
                } catch (\Illuminate\Database\QueryException $e) {
                    $code = (int) ($e->errorInfo[1] ?? 0);

                    /* 1205 = lock wait timeout, 1213 = deadlock: the lines are in use right now */
                    if (! in_array($code, [1205, 1213], true)) {
                        throw $e;
                    }

                    $stats['busy'] = ($stats['busy'] ?? 0) + $chunk['lines'];
                    $chunk = ['lines' => 0, 'values' => 0, 'fields' => array_fill_keys(self::FIELDS, 0)];
                    $busyInARow++;

                    /* the whole report is in use: stop here, the next run picks it up */
                    if ($busyInARow >= 3) {
                        return false;
                    }
                }

                if ($chunk['lines'] > 0) {
                    $busyInARow = 0;
                }
            }

            $stats['lines'] += $chunk['lines'];
            $stats['values'] += $chunk['values'];

            foreach (self::FIELDS as $field) {
                $stats['fields'][$field] += $chunk['fields'][$field];
            }

            /* the look-up memory is per ISRC; keep it from growing without end on a very large run */
            if (count($this->byIsrc) > 60000) {
                $this->byIsrc = [];
            }

            return ! ($limit > 0 && $stats['scanned'] >= $limit);
        });

        return $stats;
    }

    /**
     * W270: writes the file's own "sale source" into lines where our source field is still empty. Nothing else is
     * touched; every value written is recorded in report_row_fills (field "cms") so it can be taken back.
     *
     * @return array{scanned:int, lines:int, busy:int}
     */
    public function persistSaleSource(?int $importId = null, bool $apply = false, ?int $sinceDays = null, int $limit = 0): array
    {
        $stats = ['scanned' => 0, 'lines' => 0, 'busy' => 0];
        $busyInARow = 0;

        $query = DB::table('report_rows')
            ->whereNotNull('raw_data')
            ->where(function ($q) {
                $q->whereNull('cms')->orWhere('cms', '');
            });

        if ($importId !== null) {
            $query->where('report_import_id', $importId);
        }

        if ($sinceDays !== null) {
            $query->whereIn('report_import_id', DB::table('report_imports')->where('created_at', '>=', now()->subDays($sinceDays))->select('id'));
        }

        $query->select(['id', 'raw_data'])->chunkById(1000, function ($rows) use (&$stats, $apply, $limit, &$busyInARow) {
            $writes = [];
            $log = [];
            $now = now();

            foreach ($rows as $row) {
                $stats['scanned']++;
                $source = mb_substr($this->saleSource($row->raw_data), 0, 255);

                if ($source !== '') {
                    $writes[$row->id] = $source;
                    $log[] = ['report_row_id' => $row->id, 'field' => 'cms', 'value' => $source, 'created_at' => $now];
                }
            }

            if (! $apply) {
                $stats['lines'] += count($writes);
            } elseif ($writes !== []) {
                try {
                    DB::transaction(function () use ($writes, $log) {
                        /* one statement per distinct value (a report has only a handful of sources) */
                        $byValue = [];

                        foreach ($writes as $rowId => $value) {
                            $byValue[$value][] = $rowId;
                        }

                        foreach ($byValue as $value => $ids) {
                            DB::table('report_rows')
                                ->whereIn('id', $ids)
                                ->where(function ($q) {
                                    $q->whereNull('cms')->orWhere('cms', '');
                                })
                                ->update(['cms' => (string) $value]);
                        }

                        foreach (array_chunk($log, 500) as $part) {
                            DB::table('report_row_fills')->insert($part);
                        }
                    });

                    $stats['lines'] += count($writes);
                    $busyInARow = 0;
                } catch (\Illuminate\Database\QueryException $e) {
                    if (! in_array((int) ($e->errorInfo[1] ?? 0), [1205, 1213], true)) {
                        throw $e;
                    }

                    /* the lines are in use right now (a report is being published): left for the next run */
                    $stats['busy'] += count($writes);

                    if (++$busyInARow >= 3) {
                        return false;
                    }
                }
            }

            return ! ($limit > 0 && $stats['scanned'] >= $limit);
        });

        return $stats;
    }

    /** Puts back every value this service wrote (only where the line still holds that same value). */
    public function undo(): int
    {
        $done = 0;

        DB::table('report_row_fills')->whereNull('undone_at')->orderBy('id')->chunkById(1000, function ($fills) use (&$done) {
            foreach ($fills as $fill) {
                if (! in_array($fill->field, array_merge(self::FIELDS, ['cms']), true)) {
                    continue;
                }

                $done += DB::table('report_rows')
                    ->where('id', $fill->report_row_id)
                    ->where($fill->field, $fill->value)
                    ->update([$fill->field => null]);
            }

            DB::table('report_row_fills')->whereIn('id', $fills->pluck('id')->all())->update(['undone_at' => now()]);
        });

        return $done;
    }

    private function hasGap($row, string $isrc): bool
    {
        if ($isrc === '') {
            return true;
        }

        foreach (self::FIELDS as $field) {
            if ($this->blank($row->{$field} ?? null)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, string> $need normalised ISRC => ISRC as written in the line */
    private function loadIsrc(array $need): void
    {
        foreach (array_keys($need) as $key) {
            $this->byIsrc[$key] = [];
        }

        $values = array_values(array_unique(array_merge(array_keys($need), array_values($need))));

        /* 1. our catalogue */
        foreach (array_chunk($values, 500) as $part) {
            $tracks = DB::table('tracks as t')
                ->leftJoin('releases as r', 'r.id', '=', 't.release_id')
                ->whereIn('t.isrc', $part)
                ->get([
                    't.isrc', 't.title as track_title', 't.primary_artist_name as track_artist',
                    'r.title as album_title', 'r.primary_artist_name as album_artist', 'r.upc',
                ]);

            foreach ($tracks as $t) {
                $key = $this->key($t->isrc);

                if (! isset($this->byIsrc[$key])) {
                    continue;
                }

                foreach (self::FIELDS as $field) {
                    if (($this->byIsrc[$key][$field] ?? '') === '' && ! $this->blank($t->{$field} ?? null)) {
                        $this->byIsrc[$key][$field] = trim((string) $t->{$field});
                    }
                }
            }
        }

        /* 2. other report lines of the same ISRC, only for what is still missing */
        $still = [];

        foreach ($need as $key => $raw) {
            foreach (self::FIELDS as $field) {
                if (($this->byIsrc[$key][$field] ?? '') === '') {
                    $still[$key] = true;
                    $still[$raw] = true;
                    break;
                }
            }
        }

        foreach (array_chunk(array_map('strval', array_keys($still)), 300) as $part) {
            $found = DB::table('report_rows')
                ->whereIn('isrc', $part)
                ->groupBy('isrc')
                ->selectRaw(
                    "isrc,
                     MAX(NULLIF(TRIM(upc), '')) as upc,
                     MAX(NULLIF(TRIM(track_title), '')) as track_title,
                     MAX(NULLIF(TRIM(track_artist), '')) as track_artist,
                     MAX(NULLIF(TRIM(album_title), '')) as album_title,
                     MAX(NULLIF(TRIM(album_artist), '')) as album_artist"
                )
                ->get();

            foreach ($found as $f) {
                $key = $this->key($f->isrc);

                if (! isset($this->byIsrc[$key])) {
                    continue;
                }

                foreach (self::FIELDS as $field) {
                    if (($this->byIsrc[$key][$field] ?? '') === '' && ! $this->blank($f->{$field} ?? null)) {
                        $this->byIsrc[$key][$field] = trim((string) $f->{$field});
                    }
                }
            }
        }
    }

    /** @param array<string, string> $need normalised UPC => UPC as written in the line */
    private function loadUpc(array $need): void
    {
        foreach (array_keys($need) as $key) {
            $this->byUpc[$key] = [];
        }

        $values = array_values(array_unique(array_merge(array_map('strval', array_keys($need)), array_values($need))));

        foreach (array_chunk($values, 500) as $part) {
            $releases = DB::table('releases')
                ->whereIn('upc', $part)
                ->get(['id', 'upc', 'title', 'primary_artist_name']);

            if ($releases->isEmpty()) {
                continue;
            }

            $tracks = DB::table('tracks')
                ->whereIn('release_id', $releases->pluck('id')->all())
                ->get(['release_id', 'isrc', 'title', 'primary_artist_name'])
                ->groupBy('release_id');

            foreach ($releases as $r) {
                $key = $this->key($r->upc);

                if (! isset($this->byUpc[$key])) {
                    continue;
                }

                $this->byUpc[$key]['album_title'] = trim((string) $r->title);
                $this->byUpc[$key]['album_artist'] = trim((string) $r->primary_artist_name);

                /* only a single (one track on the release) tells us which song the line is */
                $own = $tracks->get($r->id);

                if ($own && $own->count() === 1) {
                    $only = $own->first();
                    $this->byUpc[$key]['track_title'] = trim((string) $only->title);
                    $this->byUpc[$key]['track_artist'] = trim((string) $only->primary_artist_name);
                    $this->byUpc[$key]['isrc'] = trim((string) $only->isrc);
                }
            }
        }
    }

    private function codesBySongName(iterable $rows): void
    {
        $want = [];

        foreach ($rows as $row) {
            if ($this->key($row->isrc ?? null) !== '' || $this->key($row->upc ?? null) !== '' || empty($row->label_id) || $this->blank($row->track_title ?? null)) {
                continue;
            }

            $want[] = $row;
        }

        foreach ($want as $row) {
            $label = (int) $row->label_id;
            $title = trim((string) $row->track_title);
            $import = (int) ($row->report_import_id ?? 0);
            $key = $label.'|'.$import.'|'.mb_strtolower($title);

            if (! array_key_exists($key, $this->bySong)) {
                /* 1. the label's own catalogue */
                $found = DB::table('tracks as t')
                    ->join('releases as r', 'r.id', '=', 't.release_id')
                    ->where('r.label_id', $label)
                    ->where('t.title', $title)
                    ->whereNotNull('t.isrc')->where('t.isrc', '!=', '')
                    ->limit(50)
                    ->get(['t.isrc', 't.primary_artist_name as artist']);

                /* 2. the other lines of the same report, same label */
                if ($found->isEmpty() && $import > 0) {
                    $found = DB::table('report_rows')
                        ->where('report_import_id', $import)
                        ->where('label_id', $label)
                        ->where('track_title', $title)
                        ->whereNotNull('isrc')->where('isrc', '!=', '')
                        ->select(['isrc', 'track_artist as artist'])
                        ->distinct()
                        ->limit(50)
                        ->get();
                }

                $this->bySong[$key] = $found->map(fn ($f) => ['isrc' => trim((string) $f->isrc), 'artist' => mb_strtolower(trim((string) $f->artist))])->all();
            }

            $options = $this->bySong[$key];
            $codes = array_values(array_unique(array_map(fn ($o) => $this->key($o['isrc']), $options)));

            /* several songs with this name: the singer decides, otherwise the line is left alone */
            if (count($codes) > 1 && ! $this->blank($row->track_artist ?? null)) {
                $artist = mb_strtolower(trim((string) $row->track_artist));
                $options = array_values(array_filter($options, fn ($o) => $o['artist'] === $artist));
                $codes = array_values(array_unique(array_map(fn ($o) => $this->key($o['isrc']), $options)));
            }

            if (count($codes) === 1) {
                $row->isrc = $options[0]['isrc'];
            }
        }
    }

    private function blank($value): bool
    {
        return $value === null || trim((string) $value) === '';
    }

    private function key($value): string
    {
        return strtoupper((string) preg_replace('/[^A-Z0-9]/i', '', trim((string) $value)));
    }
}
