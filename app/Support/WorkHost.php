<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * W247 MIXXTUNE_WORK_STATION - work.mixxtune.com (staging: work-stg.mixxtune.com).
 * The same application on its own address, showing only the staff Work Station.
 */
final class WorkHost
{
    public static function host(): string
    {
        return 'work'.DistributorHost::suffix().'.'.DistributorHost::BASE;
    }

    public static function is(?Request $request = null): bool
    {
        try {
            $request = $request ?: request();

            return strtolower((string) $request->getHost()) === self::host();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** link used in bells: the Work Station's own address once its certificate works, the normal address until then */
    public static function ready(): bool
    {
        try {
            return (bool) app(\App\Services\V2\SystemSettingService::class)->get('work.host_ready', false);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
