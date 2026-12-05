<?php

namespace App\Console\Commands\V2;

use App\Services\V2\ReportRowFiller;
use Illuminate\Console\Command;

/**
 * W264: fills the missing details (UPC, song, singer, album) of stored report lines from our catalogue,
 * by ISRC. Without --apply it only counts what it would fill.
 */
class ReportsFillDetails extends Command
{
    protected $signature = 'reports:fill-details {--apply : write the values (otherwise only count)} {--import= : one report import only} {--recent= : only reports uploaded in the last N days} {--limit=0 : stop after about this many lines} {--undo : take back everything this command ever filled}';

    protected $description = 'Fill missing UPC / song / singer / album of report lines from the catalogue (by ISRC)';

    public function handle(ReportRowFiller $filler): int
    {
        if ($this->option('undo')) {
            $this->line('taken back: '.$filler->undo().' values');

            return self::SUCCESS;
        }

        $apply = (bool) $this->option('apply');
        $stats = $filler->persist(
            $this->option('import') !== null ? (int) $this->option('import') : null,
            $apply,
            $this->option('recent') !== null ? (int) $this->option('recent') : null,
            (int) $this->option('limit')
        );

        $this->line(($apply ? 'FILLED' : 'WOULD FILL (nothing written)')
            .' - lines looked at: '.$stats['scanned']
            .' | lines completed: '.$stats['lines']
            .' | values: '.$stats['values']
            .' [upc '.$stats['fields']['upc'].', song '.$stats['fields']['track_title'].', singer '.$stats['fields']['track_artist']
            .', album '.$stats['fields']['album_title'].', album artist '.$stats['fields']['album_artist'].']'
            .(($stats['busy'] ?? 0) > 0 ? ' | left for the next run (lines in use right now): '.$stats['busy'] : ''));

        /* W270: the file's own "sale source" goes into lines where it is still empty */
        $source = $filler->persistSaleSource(
            $this->option('import') !== null ? (int) $this->option('import') : null,
            $apply,
            $this->option('recent') !== null ? (int) $this->option('recent') : null,
            (int) $this->option('limit')
        );

        $this->line(($apply ? 'SALE SOURCE FILLED' : 'SALE SOURCE WOULD FILL (nothing written)')
            .' - lines looked at: '.$source['scanned']
            .' | lines completed: '.$source['lines']
            .($source['busy'] > 0 ? ' | left for the next run (lines in use right now): '.$source['busy'] : ''));

        return self::SUCCESS;
    }
}
