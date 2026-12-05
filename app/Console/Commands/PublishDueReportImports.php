<?php

namespace App\Console\Commands;

use App\Services\V2\ReportImportScheduledPublisher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * MIXXTUNE_PUBLISH_DUE_REPORT_IMPORTS_V1
 */
class PublishDueReportImports extends Command
{
    protected $signature =
        'reports:publish-due-imports {--limit=25}';

    protected $description =
        'Publish approved report imports whose publish_at is due';

    public function handle(
        ReportImportScheduledPublisher $publisher
    ): int {
        $limit = max(
            1,
            min(
                100,
                (int) $this->option('limit')
            )
        );

        /*
         * W266 MIXXTUNE_PUBLISH_SPEED (one at a time)
         * A big report takes longer to publish than the scheduler's 10-minute overlap guard, so a second
         * and third publisher used to start behind the first and only slowed it down. A named database
         * lock lets exactly one run; the others leave at once. It is released when this process ends,
         * however it ends.
         */
        $w266Lock = 'mixxtune_publish_due_imports:'.DB::connection()->getDatabaseName();
        $w266HasLock = false;

        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $w266Got = DB::selectOne('SELECT GET_LOCK(?, 0) AS got', [$w266Lock]);

            if ((int) ($w266Got->got ?? 0) !== 1) {
                $this->info('Another publisher is already running - nothing to do.');

                return self::SUCCESS;
            }

            $w266HasLock = true;
        }

        try {
            return $this->w266Publish($publisher, $limit);
        } finally {
            if ($w266HasLock) {
                try {
                    DB::selectOne('SELECT RELEASE_LOCK(?) AS freed', [$w266Lock]);
                } catch (Throwable $e) {
                    /* the lock goes with the connection anyway */
                }
            }
        }
    }

    private function w266Publish(
        ReportImportScheduledPublisher $publisher,
        int $limit
    ): int {
        $ids = DB::table('report_imports')
            ->where(
                'financial_status',
                'approved_scheduled'
            )
            ->whereNotNull('publish_at')
            ->where(
                'publish_at',
                '<=',
                now()
            )
            ->orderBy('publish_at')
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        if ($ids->isEmpty()) {
            $this->info(
                'No due report imports.'
            );

            return self::SUCCESS;
        }

        $success = 0;
        $failed = 0;

        foreach ($ids as $id) {
            try {
                $result =
                    $publisher->publish(
                        (int) $id
                    );

                $success++;

                $this->info(
                    sprintf(
                        'Import #%d: %s',
                        $id,
                        $result['status']
                            ?? 'completed'
                    )
                );
            } catch (Throwable $e) {
                $failed++;

                $this->error(
                    sprintf(
                        'Import #%d FAILED: %s',
                        $id,
                        $e->getMessage()
                    )
                );

                report($e);
            }
        }

        $this->line(
            sprintf(
                'Processed=%d Success=%d Failed=%d',
                $ids->count(),
                $success,
                $failed
            )
        );

        /*
         * One failed import must not prevent another
         * due import from being processed.
         *
         * Return failure so monitoring can detect it.
         */
        return $failed > 0
            ? self::FAILURE
            : self::SUCCESS;
    }
}
