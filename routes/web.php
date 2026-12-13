<?php

use App\Http\Controllers\V2\GeneratedReportController;

use App\Http\Controllers\Admin\AdminManagementController;
use App\Http\Controllers\Admin\RevenueImportController;

use App\Http\Controllers\Admin\IsrcUpcController;

use App\Http\Controllers\Admin\CatalogueController;

use App\Http\Controllers\Admin\ReleaseDeliveryController;

use App\Http\Controllers\Admin\DistributionStoreController;

use App\Http\Controllers\Admin\ReleaseTrackController;

use App\Http\Controllers\Admin\ArtistController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RoyaltyController;
use App\Http\Controllers\Admin\RoyaltyPostingController;
use App\Http\Controllers\Admin\RoyaltyLedgerController;
use App\Http\Controllers\Admin\WalletController;
use App\Http\Controllers\Admin\WithdrawalController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\RevenueLabelMappingController;
use App\Http\Controllers\Auth\AcceptArtistInvitationController;
use App\Http\Controllers\Auth\ArtistPasswordSetupController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\ProfileController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use App\Http\Controllers\Artist\DashboardController as ArtistDashboardController;
use App\Http\Controllers\Artist\WalletController as ArtistWalletController;
use App\Http\Controllers\V2\Admin\NotificationManagementController;

/*
|--------------------------------------------------------------------------
| Public Home Website
|--------------------------------------------------------------------------
*/


/*
|--------------------------------------------------------------------------
| Artist Panel
|--------------------------------------------------------------------------
*/


/*
|--------------------------------------------------------------------------
| Admin Panel
|--------------------------------------------------------------------------
*/


/*
|--------------------------------------------------------------------------
| Profile Routes
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {
    Route::get('/profile', [
        ProfileController::class,
        'edit',
    ])->name('profile.edit');

    Route::patch('/profile', [
        ProfileController::class,
        'update',
    ])->name('profile.update');

    Route::delete('/profile', [
        ProfileController::class,
        'destroy',
    ])->name('profile.destroy');
});

/*
|--------------------------------------------------------------------------
| Laravel Authentication Routes
|--------------------------------------------------------------------------
*/



/*
|--------------------------------------------------------------------------
| Mixx Tune dashboard compatibility route
|--------------------------------------------------------------------------
|
| Default Laravel authentication controllers and legacy tests may request
| route("dashboard"). This route safely redirects each authenticated user
| to the correct role-based panel.
|
| mixxtune.dashboard.compatibility
|
*/
Route::middleware('auth')->get('/dashboard', function (
    \Illuminate\Http\Request $request
) {
    $role = strtolower(
        trim((string) $request->user()->role)
    );

    $destination = match ($role) {
        'super_admin', 'super-admin' =>
            '/super-admin/dashboard',

        'admin' =>
            '/admin/dashboard',

        'label' =>
            '/label/dashboard',

        default =>
            '/artist/dashboard',
    };

    return redirect()->to($destination);
})->name('dashboard');


/*
|--------------------------------------------------------------------------
| Mixx Tune Single-Domain Panel Routes
|--------------------------------------------------------------------------
|
| Main domain:
| https://www.mixxtune.com
|
| Public      /
| Artist      /artist/*
| Label       /label/*
| Admin       /admin/*
| Super Admin /super-admin/*
|
| These routes are safe aliases. Existing routes remain active during
| migration and can be removed only after full browser verification.
|
*/

Route::middleware([
    'auth',
    'verified',
])->group(function () {
    /*
     * Artist panel aliases
     */
    Route::prefix('artist')
        ->name('single.artist.')
        ->middleware('role:artist')
        ->group(function () {
            Route::get('/', function () {
                return redirect()->route(
                    'single.artist.dashboard'
                );
            })->name('home');

            Route::get('/dashboard', function () {
                return redirect()->route(
                    'single.artist.dashboard'
                );
            })->name('dashboard');

            Route::get('/releases', function () {
                return redirect()->route(
                    'v2.releases.index'
                );
            })->name('releases.index');

            Route::get('/releases/create', function () {
                return redirect()->route(
                    'v2.releases.create'
                );
            })->name('releases.create');

            Route::get('/catalogue', function () {
                return redirect()->route(
                    'v2.catalogue.index'
                );
            })->name('catalogue.index');

            Route::get('/reports', function () {
                return redirect()->route(
                    'v2.reports.index'
                );
            })->name('reports.index');

            Route::get('/royalties', function () {
                return redirect()->route(
                    'v2.royalties.index'
                );
            })->name('royalties.index');

            Route::get('/wallet', function () {
                return redirect()->route(
                    'v2.wallet.index'
                );
            })->name('wallet.index');

            Route::get('/statements', function () {
                return redirect()->route(
                    'v2.statements.index'
                );
            })->name('statements.index');

            Route::get('/invoices', function () {
                return redirect()->route(
                    'v2.invoices.index'
                );
            })->name('invoices.index');

            Route::get('/withdrawals', function () {
                return redirect()->route(
                    'v2.withdrawals.index'
                );
            })->name('withdrawals.index');

            Route::get('/kyc', function () {
                return redirect()->route(
                    'v2.kyc-profile.edit'
                );
            })->name('kyc.edit');

            Route::get('/support', function () {
                return redirect()->route(
                    'v2.support.index'
                );
            })->name('support.index');

            Route::get('/settings', function () {
                return inertia('Profile/Settings');
            })->name('settings.index');
        });

    /*
     * Label panel aliases
     */
    Route::prefix('label')
        ->name('single.label.')
        ->middleware('role:label')
        ->group(function () {
            Route::get('/', function () {
                return redirect()->route(
                    'single.label.dashboard'
                );
            })->name('home');

            Route::get('/dashboard', function () {
                return redirect()->route(
                    'v2.label.dashboard'
                );
            })->name('dashboard');

            /* W92: '/label/artists' is now the real page (no /v2) - redirect removed */

            /* W92: '/label/revenue-sharing' is now the real page (no /v2) - redirect removed */

            Route::get('/releases', function () {
                return redirect()->route(
                    'v2.releases.index'
                );
            })->name('releases.index');

            Route::get('/catalogue', function () {
                return redirect()->route(
                    'v2.catalogue.index'
                );
            })->name('catalogue.index');

            Route::get('/reports', function () {
                return redirect()->route(
                    'v2.reports.index'
                );
            })->name('reports.index');

            Route::get('/royalties', function () {
                return redirect()->route(
                    'v2.royalties.index'
                );
            })->name('royalties.index');

            Route::get('/wallet', function () {
                return redirect()->route(
                    'v2.wallet.index'
                );
            })->name('wallet.index');

            Route::get('/withdrawals', function () {
                return redirect()->route(
                    'v2.withdrawals.index'
                );
            })->name('withdrawals.index');

            Route::get('/support', function () {
                return redirect()->route(
                    'v2.support.index'
                );
            })->name('support.index');

            Route::get('/settings', function () {
                return inertia('Profile/Settings');
            })->name('settings.index');
        });

    /*
     * Admin panel aliases
     */
    Route::prefix('admin')
        ->name('single.admin.')
        ->middleware('role:admin')
        ->group(function () {
            Route::get('/', function () {
                return redirect()->route(
                    'single.admin.dashboard'
                );
            })->name('home');

            Route::get('/dashboard', function () {
                return redirect()->route(
                    'v2.admin.dashboard'
                );
            })->name('dashboard');

            /* W92: '/admin/artists' is now the real page (no /v2) - redirect removed */

            /* W92: '/admin/labels' is now the real page (no /v2) - redirect removed */

            /* W92: '/admin/release-reviews' is now the real page (no /v2) - redirect removed */

            /* W92: '/admin/distribution' is now the real page (no /v2) - redirect removed */

            /* W92: '/admin/reports' is now the real page (no /v2) - redirect removed */


            /* W92: '/admin/reports/imports' is now the real page (no /v2) - duplicate routes removed */



            /* W92: '/admin/royalties' is now the real page (no /v2) - redirect removed */

            /* W92: '/admin/wallet' is now the real page (no /v2) - redirect removed */

            /* W92: '/admin/withdrawals' is now the real page (no /v2) - redirect removed */

            /* W92: '/admin/support' is now the real page (no /v2) - redirect removed */

            /* W92: '/admin/settings' is now the real page (no /v2) - redirect removed */


            /*
             * ----------------------------------------------------------
             * Operational admin path bridge
             * ----------------------------------------------------------
             *
             * These routes preserve required legacy workflows while
             * moving the browser-facing contract to:
             *
             *     www.mixxtune.com/admin/*
             *
             * No admin subdomain is required for these endpoints.
             */


            /*
             * Delivery Management
             */

            Route::get(
                '/delivery-status',
                [
                    \App\Http\Controllers\Admin\ReleaseDeliveryController::class,
                    'index',
                ]
            )->name('delivery-status.index');

            Route::get(
                '/delivery-status/{release}',
                [
                    \App\Http\Controllers\Admin\ReleaseDeliveryController::class,
                    'show',
                ]
            )->name('delivery-status.show');

            Route::patch(
                '/delivery-status/{delivery}',
                [
                    \App\Http\Controllers\Admin\ReleaseDeliveryController::class,
                    'update',
                ]
            )->name('delivery-status.update');

            Route::post(
                '/delivery-status/{release}/sync',
                [
                    \App\Http\Controllers\Admin\ReleaseDeliveryController::class,
                    'syncStores',
                ]
            )->name('delivery-status.sync');

            Route::patch(
                '/delivery-status/{release}/bulk-update',
                [
                    \App\Http\Controllers\Admin\ReleaseDeliveryController::class,
                    'bulkUpdate',
                ]
            )->name('delivery-status.bulk-update');


            /*
             * ISRC / UPC
             */

            Route::get(
                '/isrc-upc',
                [
                    \App\Http\Controllers\Admin\IsrcUpcController::class,
                    'index',
                ]
            )->name('isrc-upc.index');

            Route::post(
                '/isrc-upc/generate-isrc',
                [
                    \App\Http\Controllers\Admin\IsrcUpcController::class,
                    'bulkGenerateIsrc',
                ]
            )->name('isrc-upc.generate-isrc');

            Route::post(
                '/isrc-upc/generate-upc',
                [
                    \App\Http\Controllers\Admin\IsrcUpcController::class,
                    'bulkGenerateUpc',
                ]
            )->name('isrc-upc.generate-upc');

            Route::patch(
                '/isrc-upc/tracks/{track}',
                [
                    \App\Http\Controllers\Admin\IsrcUpcController::class,
                    'updateTrack',
                ]
            )->name('isrc-upc.tracks.update');

            Route::patch(
                '/isrc-upc/releases/{release}',
                [
                    \App\Http\Controllers\Admin\IsrcUpcController::class,
                    'updateRelease',
                ]
            )->name('isrc-upc.releases.update');


            /*
             * Legacy Revenue Imports
             */

            Route::get(
                '/revenue-imports',
                [
                    \App\Http\Controllers\Admin\RevenueImportController::class,
                    'index',
                ]
            )->name('revenue-imports.index');

            Route::post(
                '/revenue-imports',
                [
                    \App\Http\Controllers\Admin\RevenueImportController::class,
                    'store',
                ]
            )->name('revenue-imports.store');

            Route::get(
                '/revenue-imports/{revenueImport}',
                [
                    \App\Http\Controllers\Admin\RevenueImportController::class,
                    'show',
                ]
            )->name('revenue-imports.show');

            Route::post(
                '/revenue-imports/{revenueImport}/process',
                [
                    \App\Http\Controllers\Admin\RevenueImportController::class,
                    'process',
                ]
            )->name('revenue-imports.process');

            Route::delete(
                '/revenue-imports/{revenueImport}',
                [
                    \App\Http\Controllers\Admin\RevenueImportController::class,
                    'destroy',
                ]
            )->name('revenue-imports.destroy');

            /* W137 MIXXTUNE_REPORT_COLUMN_PREFS: which columns labels/artists may see */
            Route::post(
                '/revenue-reports/columns/default',
                [
                    \App\Http\Controllers\Admin\RevenueImportController::class,
                    'saveDefaultColumns',
                ]
            )->name('revenue-reports.columns.default');

            Route::post(
                '/revenue-reports/columns/label/{label}',
                [
                    \App\Http\Controllers\Admin\RevenueImportController::class,
                    'saveLabelColumns',
                ]
            )->name('revenue-reports.columns.label');


            /*
             * Revenue Label Mapping
             */

            Route::get(
                '/revenue-label-mappings',
                [
                    \App\Http\Controllers\Admin\RevenueLabelMappingController::class,
                    'index',
                ]
            )->name('revenue-label-mappings.index');

            Route::post(
                '/revenue-label-mappings/create-label',
                [
                    \App\Http\Controllers\Admin\RevenueLabelMappingController::class,
                    'createLabel',
                ]
            )->name('revenue-label-mappings.create-label');

            Route::put(
                '/revenue-label-mappings/{mapping}',
                [
                    \App\Http\Controllers\Admin\RevenueLabelMappingController::class,
                    'update',
                ]
            )->name('revenue-label-mappings.update');


            /*
             * Royalty Posting
             */

            Route::get(
                '/royalties/posting',
                [
                    \App\Http\Controllers\Admin\RoyaltyPostingController::class,
                    'index',
                ]
            )->name('royalty-posting.index');

            Route::post(
                '/royalties/posting',
                [
                    \App\Http\Controllers\Admin\RoyaltyPostingController::class,
                    'store',
                ]
            )->name('royalty-posting.store');


            /*
             * Royalty Ledgers
             */

            Route::get(
                '/royalty-ledgers',
                [
                    \App\Http\Controllers\Admin\RoyaltyLedgerController::class,
                    'index',
                ]
            )->name('royalty-ledgers.index');

            Route::get(
                '/royalty-ledgers/{id}',
                [
                    \App\Http\Controllers\Admin\RoyaltyLedgerController::class,
                    'show',
                ]
            )->name('royalty-ledgers.show');



            /*
             * Distribution Stores
             */

            Route::get(
                '/settings/distribution-stores',
                [
                    \App\Http\Controllers\Admin\DistributionStoreController::class,
                    'index',
                ]
            )->name('distribution-stores.index');

            Route::post(
                '/settings/distribution-stores',
                [
                    \App\Http\Controllers\Admin\DistributionStoreController::class,
                    'store',
                ]
            )->name('distribution-stores.store');

            Route::post(
                '/settings/distribution-stores/{distributionStore}',
                [
                    \App\Http\Controllers\Admin\DistributionStoreController::class,
                    'update',
                ]
            )->name('distribution-stores.update');

            Route::post(
                '/settings/distribution-stores/{distributionStore}/toggle',
                [
                    \App\Http\Controllers\Admin\DistributionStoreController::class,
                    'toggle',
                ]
            )->name('distribution-stores.toggle');

            Route::delete(
                '/settings/distribution-stores/{distributionStore}',
                [
                    \App\Http\Controllers\Admin\DistributionStoreController::class,
                    'destroy',
                ]
            )->name('distribution-stores.destroy');


            /*
             * Admin Management
             */

            Route::get(
                '/admin-management',
                [
                    \App\Http\Controllers\Admin\AdminManagementController::class,
                    'index',
                ]
            )->name('management.index');

            Route::post(
                '/admin-management',
                [
                    \App\Http\Controllers\Admin\AdminManagementController::class,
                    'store',
                ]
            )->name('management.store');

            Route::patch(
                '/admin-management/{admin}/toggle-status',
                [
                    \App\Http\Controllers\Admin\AdminManagementController::class,
                    'toggleStatus',
                ]
            )->name('management.toggle-status');

            Route::delete(
                '/admin-management/{admin}',
                [
                    \App\Http\Controllers\Admin\AdminManagementController::class,
                    'destroy',
                ]
            )->name('management.destroy');

        });

    /*
     * Super Admin aliases
     *
     * Super Admin currently uses the same V2 admin backend, but gets a
     * separate public URL namespace for future role-specific screens.
     */
    Route::prefix('super-admin')
        ->name('single.super-admin.')
        ->middleware('role:super_admin')
        ->group(function () {

            /*
             * MIXXTUNE_SUPERADMIN_ROYALTY_LEDGER_LIFECYCLE_V1
             *
             * Manager keeps scoped read-only ledger access.
             * Approval/cancellation/wallet posting are Super Admin only.
             */
            Route::get(
                '/royalty-ledgers',
                [
                    \App\Http\Controllers\Admin\RoyaltyLedgerController::class,
                    'index',
                ]
            )->name('royalty-ledgers.index');

            /*
             * FF431_K17C2_SUPERADMIN_LOCAL_PRECEDENCE
             *
             * Static Rights-import batch routes MUST stay above
             * /royalty-ledgers/{id} inside this same Super Admin group.
             */
            /*
             * FF431_K17B_RIGHTS_LEDGER_BATCH_ROUTES
             *
             * Exact Rights-import batch actions.
             * Super Admin only because this block already lives inside
             * the existing super_admin middleware group.
             */
            Route::post(
                '/royalty-ledgers/rights-import/approve',
                [
                    \App\Http\Controllers\Admin\RoyaltyLedgerController::class,
                    'approveRightsImportBatch',
                ]
            )->name(
                'royalty-ledgers.rights-import.approve'
            );

            Route::post(
                '/royalty-ledgers/rights-import/credit-wallet',
                [
                    \App\Http\Controllers\Admin\RoyaltyLedgerController::class,
                    'creditRightsImportBatch',
                ]
            )->name(
                'royalty-ledgers.rights-import.credit-wallet'
            );


            Route::get(
                '/royalty-ledgers/{id}',
                [
                    \App\Http\Controllers\Admin\RoyaltyLedgerController::class,
                    'show',
                ]
            )->name('royalty-ledgers.show');

            Route::post(
                '/royalty-ledgers/{id}/approve',
                [
                    \App\Http\Controllers\Admin\RoyaltyLedgerController::class,
                    'approve',
                ]
            )->name('royalty-ledgers.approve');

            Route::post(
                '/royalty-ledgers/{id}/cancel',
                [
                    \App\Http\Controllers\Admin\RoyaltyLedgerController::class,
                    'cancel',
                ]
            )->name('royalty-ledgers.cancel');

            Route::post(
                '/royalty-ledgers/{id}/credit-wallet',
                [
                    \App\Http\Controllers\Admin\RoyaltyLedgerController::class,
                    'creditWallet',
                ]
            )->name('royalty-ledgers.credit-wallet');



            /*
             * Master Report Analyzer
             *
             * Super Admin only.
             * Raw vendor/master report preprocessing and audit.
             * Completely separate from the existing revenue import/mapping flow.
             */
            Route::get(
                '/master-report-analyzer/batches',
                [
                    \App\Http\Controllers\V2\Admin\MasterReportAnalyzerController::class,
                    'index',
                ]
            )->name('master-report-analyzer.index');

            Route::post(
                '/master-report-analyzer/upload',
                [
                    \App\Http\Controllers\V2\Admin\MasterReportAnalyzerController::class,
                    'upload',
                ]
            )->name('master-report-analyzer.upload');

            Route::get(
                '/master-report-analyzer/{masterReportBatch}/overview',
                [
                    \App\Http\Controllers\V2\Admin\MasterReportAnalyzerController::class,
                    'overview',
                ]
            )->name('master-report-analyzer.overview');

            Route::get(
                '/master-report-analyzer/{masterReportBatch}/stores',
                [
                    \App\Http\Controllers\V2\Admin\MasterReportAnalyzerController::class,
                    'stores',
                ]
            )->name('master-report-analyzer.stores');

            Route::get(
                '/master-report-analyzer/{masterReportBatch}/tracks',
                [
                    \App\Http\Controllers\V2\Admin\MasterReportAnalyzerController::class,
                    'tracks',
                ]
            )->name('master-report-analyzer.tracks');

            Route::get(
                '/master-report-analyzer/{masterReportBatch}/reconciliation',
                [
                    \App\Http\Controllers\V2\Admin\MasterReportAnalyzerController::class,
                    'reconciliation',
                ]
            )->name('master-report-analyzer.reconciliation');

            Route::get(
                '/master-report-analyzer/{masterReportBatch}/filter-options',
                [
                    \App\Http\Controllers\V2\Admin\MasterReportAnalyzerController::class,
                    'filterOptions',
                ]
            )->name('master-report-analyzer.filter-options');

            Route::post(
                '/master-report-analyzer/{masterReportBatch}/export',
                [
                    \App\Http\Controllers\V2\Admin\MasterReportAnalyzerController::class,
                    'export',
                ]
            )->name('master-report-analyzer.export');

            Route::get(
                '/master-report-analyzer/{masterReportBatch}/original',
                [
                    \App\Http\Controllers\V2\Admin\MasterReportAnalyzerController::class,
                    'downloadOriginal',
                ]
            )->name('master-report-analyzer.original');

            Route::delete(
                '/master-report-analyzer/{masterReportBatch}',
                [
                    \App\Http\Controllers\V2\Admin\MasterReportAnalyzerController::class,
                    'destroy',
                ]
            )->name('master-report-analyzer.destroy');

            /* W275 MIXXTUNE_REPORT_CHECK (read only) */
            Route::get(
                '/report-check',
                [
                    \App\Http\Controllers\V2\Admin\ReportAuditController::class,
                    'index',
                ]
            )->name('report-check.index');

            Route::get(
                '/report-check/export',
                [
                    \App\Http\Controllers\V2\Admin\ReportAuditController::class,
                    'export',
                ]
            )->name('report-check.export');

            /* W277: the super admin's own "should be" price per stream */
            Route::post(
                '/report-check/rate',
                [
                    \App\Http\Controllers\V2\Admin\ReportAuditController::class,
                    'saveRate',
                ]
            )->name('report-check.rate');

            /* W278 MIXXTUNE_REPORT_CHECK_FILES: files uploaded only for checking */
            Route::post('/report-check/upload', [\App\Http\Controllers\V2\Admin\ReportAuditController::class, 'upload'])->name('report-check.upload');
            Route::post('/report-check/columns', [\App\Http\Controllers\V2\Admin\ReportAuditController::class, 'columns'])->name('report-check.columns');
            Route::post('/report-check/remove', [\App\Http\Controllers\V2\Admin\ReportAuditController::class, 'removeFile'])->name('report-check.remove');

            Route::get(
                '/unmapped-revenue',
                [
                    \App\Http\Controllers\V2\Admin\UnmappedRevenueController::class,
                    'index',
                ]
            )->name('unmapped-revenue.index');

            Route::get(
                '/unmapped-revenue/export-mapping',
                [
                    \App\Http\Controllers\V2\Admin\UnmappedRevenueController::class,
                    'exportMappingWorkbook',
                ]
            )->name('unmapped-revenue.export-mapping');

            Route::post(
                '/unmapped-revenue/preview-mapping',
                [
                    \App\Http\Controllers\V2\Admin\UnmappedRevenueController::class,
                    'previewMappingWorkbook',
                ]
            )->name('unmapped-revenue.preview-mapping');


            Route::post(
                '/unmapped-revenue/apply-mapping',
                [
                    \App\Http\Controllers\V2\Admin\UnmappedRevenueController::class,
                    'applyMappingWorkbook',
                ]
            )->name('unmapped-revenue.apply-mapping');

            Route::post(
                '/unmapped-revenue',
                [
                    \App\Http\Controllers\V2\Admin\UnmappedRevenueController::class,
                    'store',
                ]
            )->name('unmapped-revenue.store');

            /*
             * MIXXTUNE_BULK_SELECTED_MAPPING_BACKEND_V1
             */
            /* W261: report lines without an ISRC, mapped by hand */
            Route::post(
                '/unmapped-revenue/map-rows-without-isrc',
                [
                    \App\Http\Controllers\V2\Admin\UnmappedRevenueController::class,
                    'mapRowsWithoutIsrc',
                ]
            )->name('unmapped-revenue.map-rows-without-isrc');

            Route::post(
                '/unmapped-revenue/bulk-map-selected',
                [
                    \App\Http\Controllers\V2\Admin\UnmappedRevenueController::class,
                    'bulkMapSelected',
                ]
            )->name(
                'unmapped-revenue.bulk-map-selected'
            );
            Route::post(
                '/unmapped-revenue/create-and-map-label',
                [
                    \App\Http\Controllers\V2\Admin\UnmappedRevenueController::class,
                    'createAndMapLabel',
                ]
            )->name('unmapped-revenue.create-and-map-label');

            /*
             * MIXXTUNE_UNMAPPED_AUTO_RESOLVE_V1
             */
            Route::post(
                '/unmapped-revenue/auto-resolve',
                [
                    \App\Http\Controllers\V2\Admin\UnmappedRevenueController::class,
                    'autoResolve',
                ]
            )->name(
                'unmapped-revenue.auto-resolve'
            );

            Route::post(
                '/unmapped-revenue/apply-all',
                [
                    \App\Http\Controllers\V2\Admin\UnmappedRevenueController::class,
                    'applyAll',
                ]
            )->name('unmapped-revenue.apply-all');


            /*
             * MIXXTUNE_BULK_POSTERS_V1
             * Super Admin: posters for many releases at once
             * (file name = UPC or catalogue number, exact match only).
             */
            Route::get(
                '/posters',
                [\App\Http\Controllers\V2\Admin\BulkPosterController::class, 'index']
            )->name('posters.index');

            Route::get(
                '/posters/missing.csv',
                [\App\Http\Controllers\V2\Admin\BulkPosterController::class, 'missingCsv']
            )->name('posters.missing');

            Route::post(
                '/posters/match',
                [\App\Http\Controllers\V2\Admin\BulkPosterController::class, 'match']
            )->name('posters.match');

            Route::post(
                '/posters/upload',
                [\App\Http\Controllers\V2\Admin\BulkPosterController::class, 'upload']
            )->middleware('throttle:240,1')->name('posters.upload');

            /*
             * MIXXTUNE_CATALOGUE_HEALTH_V1
             * Super Admin, read only: what is missing in the catalogue.
             */
            Route::get(
                '/catalogue-health',
                [\App\Http\Controllers\V2\Admin\CatalogueHealthController::class, 'index']
            )->name('catalogue-health.index');

            Route::get(
                '/catalogue-health/export',
                [\App\Http\Controllers\V2\Admin\CatalogueHealthController::class, 'export']
            )->name('catalogue-health.export');

            /*
             * Legacy Catalogue Bulk Import
             *
             * Super Admin only.
             * Metadata staging/validation only.
             * No audio upload.
             * No automatic UPC/ISRC generation.
             */
            Route::get(
                '/legacy-catalogue-imports',
                [
                    \App\Http\Controllers\V2\Admin\LegacyCatalogueImportController::class,
                    'index',
                ]
            )->name('legacy-catalogue-imports.index');

            Route::post(
                '/legacy-catalogue-imports',
                [
                    \App\Http\Controllers\V2\Admin\LegacyCatalogueImportController::class,
                    'store',
                ]
            )->name('legacy-catalogue-imports.store');

            Route::post(
                '/legacy-catalogue-imports/{legacyCatalogueImport}/dry-run',
                [
                    \App\Http\Controllers\V2\Admin\LegacyCatalogueImportController::class,
                    'dryRun',
                ]
            )->name(
                'legacy-catalogue-imports.dry-run'
            );

            Route::post(
                '/legacy-catalogue-imports/{legacyCatalogueImport}/approve-entities',
                [
                    \App\Http\Controllers\V2\Admin\LegacyCatalogueImportController::class,
                    'approveEntities',
                ]
            )->name(
                'legacy-catalogue-imports.approve-entities'
            );

            Route::post(
                '/legacy-catalogue-imports/{legacyCatalogueImport}/import',
                [
                    \App\Http\Controllers\V2\Admin\LegacyCatalogueImportController::class,
                    'import',
                ]
            )->name(
                'legacy-catalogue-imports.import'
            );

            Route::get(
                '/legacy-catalogue-imports/{legacyCatalogueImport}',
                [
                    \App\Http\Controllers\V2\Admin\LegacyCatalogueImportController::class,
                    'show',
                ]
            )->name('legacy-catalogue-imports.show');

            Route::get('/', function () {
                return redirect()->route(
                    'single.super-admin.dashboard'
                );
            })->name('home');

            Route::get('/dashboard', function () {
                return redirect()->route(
                    'v2.admin.dashboard'
                );
            })->name('dashboard');

            Route::get('/users', function () {
                return redirect()->route(
                    'v2.admin.users.index'
                );
            })->name('users.index');

            Route::get('/admins', function () {
                return redirect()->route(
                    'v2.admin.admins.index'
                );
            })->name('admins.index');

            Route::get('/labels', function () {
                return redirect()->route(
                    'v2.admin.labels.index'
                );
            })->name('labels.index');

            Route::get('/artists', function () {
                return redirect()->route(
                    'v2.admin.artists.index'
                );
            })->name('artists.index');

            Route::get('/finance', function () {
                return redirect()->route(
                    'v2.admin.finance.index'
                );
            })->name('finance.index');

            Route::get('/profit', function () {
                return redirect()->route(
                    'v2.admin.profit.index'
                );
            })->name('profit.index');

            Route::get('/distribution', function () {
                return redirect()->route(
                    'v2.admin.delivery-management.index'
                );
            })->name('distribution.index');

            Route::get('/logs', function () {
                return redirect()->route(
                    'v2.admin.audit-logs.index'
                );
            })->name('logs.index');

            Route::get('/settings', function () {
                return redirect()->route(
                    'v2.admin.settings.index'
                );
            })->name('settings.index');
        });
});


/*
|--------------------------------------------------------------------------
| Mixx Tune Public Marketing Pages
|--------------------------------------------------------------------------
*/

Route::get('/distribution', function () {
    return \Inertia\Inertia::render(
        'Public/Distribution'
    );
})->name('public.marketing.distribution');

Route::get('/pricing', function () {
    return \Inertia\Inertia::render(
        'Public/Pricing'
    );
})->name('public.marketing.pricing');

Route::get('/about', function () {
    return \Inertia\Inertia::render(
        'Public/About'
    );
})->name('public.marketing.about');

Route::get('/contact', function () {
    return \Inertia\Inertia::render(
        'Public/Contact'
    );
})->name('public.marketing.contact');


Route::get('/help', function () {
    return \Inertia\Inertia::render(
        'Public/Help'
    );
})->name('public.marketing.help');

Route::get('/privacy', function () {
    return \Inertia\Inertia::render(
        'Public/Privacy'
    );
})->name('public.marketing.privacy');

Route::get('/terms', function () {
    return \Inertia\Inertia::render(
        'Public/Terms'
    );
})->name('public.marketing.terms');


Route::get('/sitemap.xml', function () {
    $urls = [
        '/',
        '/distribution',
        '/pricing',
        '/about',
        '/contact',
        '/help',
        '/privacy',
        '/terms',
    ];

    $xml = '<?xml version="1.0" encoding="UTF-8"?>'
        . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

    foreach ($urls as $url) {
        $xml .= '<url>'
            . '<loc>'
            . e('https://www.mixxtune.com' . $url)
            . '</loc>'
            . '</url>';
    }

    $xml .= '</urlset>';

    return response(
        $xml,
        200,
        [
            'Content-Type' =>
                'application/xml',
        ]
    );
})->name('public.sitemap');

/* End Mixx Tune Single-Domain Panel Routes */


require __DIR__.'/auth.php';


Route::middleware(['auth', 'verified'])
    ->put(
        '/sidebar/navigation-order',
        [\App\Http\Controllers\V2\SidebarPreferenceController::class, 'update']
    )
    ->name('v2.sidebar.navigation-order.update');


/* W92: /dashboard sends each role to its own dashboard (the old /v2/dashboard page is /label/dashboard or /artist/dashboard) */


Route::middleware(['auth', 'verified'])
    ->get(
        '/releases/create',
        [\App\Http\Controllers\V2\ReleaseController::class, 'create']
    )
    ->name('v2.releases.create');


Route::middleware(['auth', 'verified'])
    ->post(
        '/releases',
        [\App\Http\Controllers\V2\ReleaseController::class, 'store']
    )
    ->name('v2.releases.store');


Route::middleware(['auth', 'verified'])
    ->get(
        '/releases/{release}',
        [\App\Http\Controllers\V2\ReleaseController::class, 'show']
    )
    ->name('v2.releases.show');


Route::middleware(['auth', 'verified'])
    ->get(
        '/releases/{release}/edit',
        [\App\Http\Controllers\V2\ReleaseController::class, 'edit']
    )
    ->name('v2.releases.edit');


Route::middleware(['auth', 'verified'])
    ->patch(
        '/releases/{release}',
        [\App\Http\Controllers\V2\ReleaseController::class, 'update']
    )
    ->name('v2.releases.update');


Route::middleware(['auth', 'verified'])
    ->delete(
        '/releases/{release}',
        [\App\Http\Controllers\V2\ReleaseController::class, 'destroy']
    )
    ->name('v2.releases.destroy');


Route::middleware(['auth', 'verified'])
    ->post(
        '/releases/{release}/tracks',
        [\App\Http\Controllers\V2\ReleaseTrackController::class, 'store']
    )
    ->name('v2.release-tracks.store');


Route::middleware(['auth', 'verified'])
    ->patch(
        '/tracks/{track}',
        [\App\Http\Controllers\V2\ReleaseTrackController::class, 'update']
    )
    ->name('v2.release-tracks.update');


Route::middleware(['auth', 'verified'])
    ->delete(
        '/tracks/{track}',
        [\App\Http\Controllers\V2\ReleaseTrackController::class, 'destroy']
    )
    ->name('v2.release-tracks.destroy');


Route::middleware(['auth', 'verified'])
    ->get(
        '/tracks/{track}/stream',
        [\App\Http\Controllers\V2\ReleaseTrackController::class, 'stream']
    )
    ->name('v2.release-tracks.stream');


Route::middleware(['auth', 'verified'])
    ->get(
        '/tracks/{track}/download',
        [\App\Http\Controllers\V2\ReleaseTrackController::class, 'download']
    )
    ->name('v2.release-tracks.download');


/* W194: poster download (original quality) + change. */
Route::middleware(['auth', 'verified'])
    ->get(
        '/releases/{release}/artwork/download',
        [\App\Http\Controllers\V2\ReleaseTrackController::class, 'downloadArtwork']
    )
    ->name('v2.releases.artwork-download');


Route::middleware(['auth', 'verified'])
    ->post(
        '/releases/{release}/artwork',
        [\App\Http\Controllers\V2\ReleaseTrackController::class, 'updateArtwork']
    )
    ->name('v2.releases.artwork-update');


/* W195 MIXXTUNE_POSTER_CHANGE_REQUEST: owner requests a poster change; super-admin/admin review. */
Route::middleware(['auth', 'verified'])
    ->post(
        '/releases/{release}/artwork-request',
        [\App\Http\Controllers\V2\PosterChangeRequestController::class, 'store']
    )
    ->name('v2.releases.artwork-request');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/poster-requests',
        [\App\Http\Controllers\V2\PosterChangeRequestController::class, 'index']
    )
    ->name('v2.admin.poster-requests.index');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/poster-requests/{posterRequest}/approve',
        [\App\Http\Controllers\V2\PosterChangeRequestController::class, 'approve']
    )
    ->name('v2.admin.poster-requests.approve');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/poster-requests/{posterRequest}/reject',
        [\App\Http\Controllers\V2\PosterChangeRequestController::class, 'reject']
    )
    ->name('v2.admin.poster-requests.reject');


Route::middleware(['auth', 'verified'])
    ->patch(
        '/releases/{release}/distribution',
        [\App\Http\Controllers\V2\ReleaseController::class, 'saveDistribution']
    )
    ->name('v2.releases.distribution.update');


Route::middleware(['auth', 'verified'])
    ->post(
        '/releases/{release}/submit',
        [\App\Http\Controllers\V2\ReleaseController::class, 'submitForReview']
    )
    ->name('v2.releases.submit');


Route::middleware(['auth', 'verified'])
    ->get(
        '/releases',
        [\App\Http\Controllers\V2\ReleaseController::class, 'index']
    )
    ->name('v2.releases.index');


Route::middleware(['auth', 'verified'])
    ->get(
        '/releases/{release}/submission-checklist',
        [\App\Http\Controllers\V2\ReleaseController::class, 'submissionChecklist']
    )
    ->name('v2.releases.submission-checklist');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/release-reviews',
        [\App\Http\Controllers\V2\Admin\ReleaseReviewController::class, 'index']
    )
    ->name('v2.admin.release-reviews.index');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/release-reviews/{release}',
        [\App\Http\Controllers\V2\Admin\ReleaseReviewController::class, 'show']
    )
    ->name('v2.admin.release-reviews.show');


Route::middleware(['auth', 'verified'])
    ->patch(
        '/admin/release-reviews/{release}/metadata',
        [\App\Http\Controllers\V2\Admin\ReleaseReviewController::class, 'updateMetadata']
    )
    ->name('v2.admin.release-reviews.metadata.update');

Route::middleware(['auth', 'verified'])
    ->patch(
        '/admin/release-reviews/{release}/tracks/{track}/metadata',
        [\App\Http\Controllers\V2\Admin\ReleaseReviewController::class, 'updateTrackMetadata']
    )
    ->name('v2.admin.release-reviews.track-metadata.update');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/release-reviews/{release}/approve',
        [\App\Http\Controllers\V2\Admin\ReleaseReviewController::class, 'approve']
    )
    ->name('v2.admin.release-reviews.approve');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/release-reviews/{release}/reject',
        [\App\Http\Controllers\V2\Admin\ReleaseReviewController::class, 'reject']
    )
    ->name('v2.admin.release-reviews.reject');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/release-reviews/{release}/request-changes',
        [\App\Http\Controllers\V2\Admin\ReleaseReviewController::class, 'requestChanges']
    )
    ->name('v2.admin.release-reviews.request-changes');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/release-reviews/{release}/start-processing',
        [\App\Http\Controllers\V2\Admin\ReleaseReviewController::class, 'startProcessing']
    )
    ->name('v2.admin.release-reviews.start-processing');


Route::middleware(['auth', 'verified'])
    ->get(
        '/releases/{release}/delivery',
        [\App\Http\Controllers\V2\DeliveryController::class, 'show']
    )
    ->name('v2.releases.delivery.show');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/releases/{release}/delivery',
        [\App\Http\Controllers\V2\Admin\DeliveryController::class, 'index']
    )
    ->name('v2.admin.delivery.index');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/releases/{release}/delivery/initialise',
        [\App\Http\Controllers\V2\Admin\DeliveryController::class, 'initialise']
    )
    ->name('v2.admin.delivery.initialise');


Route::middleware(['auth', 'verified'])
    ->patch(
        '/admin/deliveries/{deliveryRecord}',
        [\App\Http\Controllers\V2\Admin\DeliveryController::class, 'update']
    )
    ->name('v2.admin.delivery.update');


Route::middleware(['auth', 'verified'])
    ->patch(
        '/admin/releases/{release}/delivery/bulk',
        [\App\Http\Controllers\V2\Admin\DeliveryController::class, 'bulkUpdate']
    )
    ->name('v2.admin.delivery.bulk-update');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/identifiers/pending',
        [\App\Http\Controllers\V2\Admin\IdentifierController::class, 'pending']
    )
    ->name('v2.admin.identifiers.pending');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/tracks/{track}/isrc/assign',
        [\App\Http\Controllers\V2\Admin\IdentifierController::class, 'assignIsrc']
    )
    ->name('v2.admin.identifiers.isrc.assign');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/tracks/{track}/isrc/generate',
        [\App\Http\Controllers\V2\Admin\IdentifierController::class, 'generateIsrc']
    )
    ->name('v2.admin.identifiers.isrc.generate');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/releases/{release}/upc/assign',
        [\App\Http\Controllers\V2\Admin\IdentifierController::class, 'assignUpc']
    )
    ->name('v2.admin.identifiers.upc.assign');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/releases/{release}/upc/generate',
        [\App\Http\Controllers\V2\Admin\IdentifierController::class, 'generateUpc']
    )
    ->name('v2.admin.identifiers.upc.generate');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/identifiers/isrc/bulk-generate',
        [\App\Http\Controllers\V2\Admin\IdentifierController::class, 'bulkGenerateIsrc']
    )
    ->name('v2.admin.identifiers.isrc.bulk');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/identifiers/upc/bulk-generate',
        [\App\Http\Controllers\V2\Admin\IdentifierController::class, 'bulkGenerateUpc']
    )
    ->name('v2.admin.identifiers.upc.bulk');

/* W116 MIXXTUNE_CODE_LISTS: upload the UPC / ISRC codes allotted to Mixx Tune */
Route::middleware(['auth', 'verified'])->post('/admin/identifiers/lists', [\App\Http\Controllers\V2\Admin\IdentifierController::class, 'uploadList'])->middleware('throttle:20,1,code-lists')->name('v2.admin.identifiers.lists');


Route::middleware(['auth', 'verified'])
    ->get(
        '/notifications',
        [\App\Http\Controllers\V2\NotificationController::class, 'index']
    )
    ->name('v2.notifications.index');


Route::middleware(['auth', 'verified'])
    ->patch(
        '/notifications/{notification}/read',
        [\App\Http\Controllers\V2\NotificationController::class, 'markRead']
    )
    ->name('v2.notifications.read');


Route::middleware(['auth', 'verified'])
    ->patch(
        '/notifications/read-all',
        [\App\Http\Controllers\V2\NotificationController::class, 'markAllRead']
    )
    ->name('v2.notifications.read-all');


Route::middleware(['auth', 'verified'])
    ->delete(
        '/notifications/{notification}',
        [\App\Http\Controllers\V2\NotificationController::class, 'dismiss']
    )
    ->name('v2.notifications.dismiss');

Route::middleware(['auth', 'verified'])
    ->patch(
        '/notifications/{notification}/star',
        [\App\Http\Controllers\V2\NotificationController::class, 'toggleStar']
    )
    ->name('v2.notifications.star');


Route::middleware(['auth', 'verified'])
    ->get(
        '/catalogue',
        [\App\Http\Controllers\V2\CatalogueController::class, 'index']
    )
    ->name('v2.catalogue.index');


Route::middleware(['auth', 'verified'])
    ->get(
        '/catalogue/export',
        [\App\Http\Controllers\V2\CatalogueController::class, 'export']
    )
    ->name('v2.catalogue.export');


Route::middleware(['auth', 'verified'])
    ->get(
        '/catalogue/{catalogueItem}',
        [\App\Http\Controllers\V2\CatalogueController::class, 'show']
    )
    ->name('v2.catalogue.show');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/catalogue/releases/{release}/sync',
        [\App\Http\Controllers\V2\Admin\CatalogueController::class, 'syncRelease']
    )
    ->name('v2.admin.catalogue.sync-release');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/catalogue/bulk-sync',
        [\App\Http\Controllers\V2\Admin\CatalogueController::class, 'bulkSync']
    )
    ->name('v2.admin.catalogue.bulk-sync');


Route::middleware(['auth', 'verified'])
    ->get(
        '/releases/{release}/activity',
        [\App\Http\Controllers\V2\ReleaseActivityController::class, 'index']
    )
    ->name('v2.releases.activity.index');


Route::middleware(['auth', 'verified'])
    ->get(
        '/tracks/{track}/credits',
        [\App\Http\Controllers\V2\TrackCreditsController::class, 'show']
    )
    ->name('v2.track-credits.show');


Route::middleware(['auth', 'verified'])
    ->post(
        '/tracks/{track}/contributors',
        [\App\Http\Controllers\V2\TrackCreditsController::class, 'createContributor']
    )
    ->name('v2.track-credits.contributors.create');


Route::middleware(['auth', 'verified'])
    ->post(
        '/tracks/{track}/contributors/attach',
        [\App\Http\Controllers\V2\TrackCreditsController::class, 'attachContributor']
    )
    ->name('v2.track-credits.contributors.attach');


Route::middleware(['auth', 'verified'])
    ->patch(
        '/track-contributors/{credit}',
        [\App\Http\Controllers\V2\TrackCreditsController::class, 'updateCredit']
    )
    ->name('v2.track-credits.credit.update');


Route::middleware(['auth', 'verified'])
    ->delete(
        '/track-contributors/{credit}',
        [\App\Http\Controllers\V2\TrackCreditsController::class, 'deleteCredit']
    )
    ->name('v2.track-credits.credit.delete');


Route::middleware(['auth', 'verified'])
    ->put(
        '/tracks/{track}/splits',
        [\App\Http\Controllers\V2\TrackCreditsController::class, 'replaceSplits']
    )
    ->name('v2.track-credits.splits.replace');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/tracks/{track}/audio-validation',
        [\App\Http\Controllers\V2\Admin\AudioValidationController::class, 'show']
    )
    ->name('v2.admin.audio-validation.show');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/tracks/{track}/audio-validation',
        [\App\Http\Controllers\V2\Admin\AudioValidationController::class, 'validateTrack']
    )
    ->name('v2.admin.audio-validation.run');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/audio-validation/bulk',
        [\App\Http\Controllers\V2\Admin\AudioValidationController::class, 'bulkValidate']
    )
    ->name('v2.admin.audio-validation.bulk');




Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/processing',
        [\App\Http\Controllers\V2\Admin\ProcessingController::class, 'index']
    )
    ->name('v2.admin.processing.index');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/processing/{release}',
        [\App\Http\Controllers\V2\Admin\ProcessingController::class, 'show']
    )
    ->name('v2.admin.processing.show');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/processing/{release}/generate-identifiers',
        [\App\Http\Controllers\V2\Admin\ProcessingController::class, 'generateIdentifiers']
    )
    ->name('v2.admin.processing.identifiers');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/processing/{release}/validate-audio',
        [\App\Http\Controllers\V2\Admin\ProcessingController::class, 'validateAudio']
    )
    ->name('v2.admin.processing.audio');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/processing/{release}/initialise-delivery',
        [\App\Http\Controllers\V2\Admin\ProcessingController::class, 'initialiseDelivery']
    )
    ->name('v2.admin.processing.delivery');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/distribution',
        [\App\Http\Controllers\V2\Admin\DeliveryManagementController::class, 'index']
    )
    ->name('v2.admin.delivery-management.index');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/distribution/{release}',
        [\App\Http\Controllers\V2\Admin\DeliveryManagementController::class, 'show']
    )
    ->name('v2.admin.delivery-management.show');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/distribution/{release}/initialise',
        [\App\Http\Controllers\V2\Admin\DeliveryManagementController::class, 'initialise']
    )
    ->name('v2.admin.delivery-management.initialise');


Route::middleware(['auth', 'verified'])
    ->patch(
        '/admin/distribution/deliveries/{deliveryRecord}',
        [\App\Http\Controllers\V2\Admin\DeliveryManagementController::class, 'update']
    )
    ->name('v2.admin.delivery-management.update');


Route::middleware(['auth', 'verified'])
    ->patch(
        '/admin/distribution/{release}/bulk',
        [\App\Http\Controllers\V2\Admin\DeliveryManagementController::class, 'bulkUpdate']
    )
    ->name('v2.admin.delivery-management.bulk');


Route::middleware(['auth', 'verified'])
    ->get(
        '/reports',
        [\App\Http\Controllers\V2\ReportController::class, 'index']
    )
    ->name('v2.reports.index');


Route::middleware(['auth', 'verified'])
    ->get(
        '/analytics',
        [\App\Http\Controllers\V2\AnalyticsController::class, 'index']
    )
    ->name('v2.analytics.index');

/* W273 MIXXTUNE_ANALYTICS_DRILL */
Route::middleware(['auth', 'verified'])
    ->get(
        '/analytics/detail',
        [\App\Http\Controllers\V2\AnalyticsController::class, 'detail']
    )
    ->name('v2.analytics.detail');

Route::middleware(['auth', 'verified'])
    ->get(
        '/analytics/export',
        [\App\Http\Controllers\V2\AnalyticsController::class, 'export']
    )
    ->name('v2.analytics.export');

Route::middleware(['auth','verified'])
    ->get(
        '/admin/reports',
        [\App\Http\Controllers\V2\ReportController::class,'index']
    )
    ->name('v2.admin.reports.index');



Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/reports/imports',
        [\App\Http\Controllers\V2\Admin\ReportImportController::class, 'index']
    )
    ->name('v2.admin.reports.imports.index');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/reports/imports',
        [\App\Http\Controllers\V2\Admin\ReportImportController::class, 'store']
    )
    ->name('v2.admin.reports.imports.store');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/reports/imports/{reportImport}/view',
        [\App\Http\Controllers\V2\Admin\ReportImportController::class, 'show']
    )
    ->name('v2.admin.reports.imports.show');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/reports/imports/{reportImport}/download',
        [\App\Http\Controllers\V2\Admin\ReportImportController::class, 'download']
    )
    ->name('v2.admin.reports.imports.download');

/* W145: download the currently-filtered report rows as CSV (store/track/label/ISRC/... wise) */
Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/reports/imports/{reportImport}/rows/export',
        [\App\Http\Controllers\V2\Admin\ReportImportController::class, 'exportRows']
    )
    ->name('v2.admin.reports.imports.rows.export');

Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/reports/imports/{reportImport}/re-detect-unmapped',
        [
            \App\Http\Controllers\V2\Admin\ReportImportController::class,
            'reDetectUnmapped'
        ]
    )
    ->name(
        'v2.admin.reports.imports.re-detect-unmapped'
    );


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/reports/imports/{reportImport}/approve-and-schedule',
        [\App\Http\Controllers\V2\Admin\ReportImportController::class, 'approveAndSchedule']
    )
    ->name(
        'v2.admin.reports.imports.approve-and-schedule'
    );

            /* login needed (was reachable without login - answered 403) */
            Route::middleware(['auth', 'verified'])->post(
                '/admin/reports/imports/{reportImport}/missing-revenue-rates',
                [\App\Http\Controllers\V2\Admin\ReportImportController::class, 'saveMissingRevenueRates']
            )->name(
                'v2.admin.reports.imports.missing-revenue-rates'
            );



Route::middleware(['auth', 'verified'])
    ->patch(
        '/admin/reports/imports/{reportImport}',
        [\App\Http\Controllers\V2\Admin\ReportImportController::class, 'update']
    )
    ->name('v2.admin.reports.imports.update');

/* W162: change a report's reporting month everywhere (published too), OTP-gated */
Route::middleware(['auth', 'verified'])
    ->patch(
        '/admin/reports/imports/{reportImport}/change-month',
        [\App\Http\Controllers\V2\Admin\ReportImportController::class, 'changeMonth']
    )
    ->name('v2.admin.reports.imports.change-month');

/* W142 (Wave B): edit one report row (ISRC / names) then re-map + recalc */
Route::middleware(['auth', 'verified'])
    ->patch(
        '/admin/reports/imports/{reportImport}/rows/{row}',
        [\App\Http\Controllers\V2\Admin\ReportImportController::class, 'updateRow']
    )
    ->name('v2.admin.reports.imports.rows.update');

Route::middleware(['auth', 'verified'])
    ->delete(
        '/admin/reports/imports/{reportImport}',
        [\App\Http\Controllers\V2\Admin\ReportImportController::class, 'destroy']
    )
    ->name('v2.admin.reports.imports.destroy');


Route::middleware(['auth', 'verified'])
    ->get(
        '/royalties',
        [\App\Http\Controllers\V2\RoyaltyController::class, 'index']
    )
    ->name('v2.royalties.index');

/* W150: owner Publishing dashboard (rights/performing royalties matched by ISRC) */
Route::middleware(['auth', 'verified'])
    ->get(
        '/publishing',
        [\App\Http\Controllers\V2\RoyaltyController::class, 'publishing']
    )
    ->name('v2.publishing.index');

Route::middleware(['auth','verified'])
    ->get(
        '/admin/royalties',
        [\App\Http\Controllers\V2\RoyaltyController::class,'index']
    )
    ->name('v2.admin.royalties.index');

/*
 * MIXXTUNE_RIGHTS_ROYALTY_UPLOAD_ROUTES_V1
 *
 * Rights royalty statement processing.
 * No wallet posting at import stage.
 */
/*
 * MIXXTUNE_RIGHTS_SUPERADMIN_LIFECYCLE_V1
 *
 * Raw Rights import inspection and every mutation are restricted
 * to Super Admin. Manager/Label/Artist use scoped royalty views.
 */
Route::middleware([
        'auth',
        'verified',
        'role:super_admin',
    ])
    ->prefix('admin/royalties/rights')
    ->name('v2.admin.royalties.rights.')
    ->group(function () {
        Route::post(
            '/inspect',
            [\App\Http\Controllers\V2\RightsRoyaltyImportController::class, 'inspect']
        )->name('inspect');

        Route::post(
            '/imports',
            [\App\Http\Controllers\V2\RightsRoyaltyImportController::class, 'store']
        )->name('store');

        Route::get(
            '/imports/{import:public_id}',
            [\App\Http\Controllers\V2\RightsRoyaltyImportController::class, 'show']
        )->name('show');

        Route::post(
            '/imports/{import:public_id}/approve',
            [\App\Http\Controllers\V2\RightsRoyaltyImportController::class, 'approve']
        )->name('approve');

        Route::post(
            '/imports/{import:public_id}/publish',
            [\App\Http\Controllers\V2\RightsRoyaltyImportController::class, 'publish']
        )->name('publish');
    });


/* IPRS Publishing Royalty - Phase 1: upload + parse IPRS statement files. */
Route::middleware(['auth', 'verified'])
    ->prefix('admin/iprs')
    ->name('v2.admin.iprs.')
    ->group(function () {
        Route::get(
            '/',
            [\App\Http\Controllers\V2\Admin\IprsImportController::class, 'index']
        )->name('index');

        Route::get(
            '/rates',
            [\App\Http\Controllers\V2\Admin\IprsImportController::class, 'rates']
        )->name('rates');

        Route::post(
            '/rates',
            [\App\Http\Controllers\V2\Admin\IprsImportController::class, 'saveRate']
        )->name('rates.save');

        Route::get(
            '/held',
            [\App\Http\Controllers\V2\Admin\IprsImportController::class, 'held']
        )->name('held');

        Route::post(
            '/held/release',
            [\App\Http\Controllers\V2\Admin\IprsImportController::class, 'releaseHeld']
        )->name('held.release');

        Route::post(
            '/uploads',
            [\App\Http\Controllers\V2\Admin\IprsImportController::class, 'store']
        )->name('store');

        Route::get(
            '/uploads/{iprsUpload:public_id}',
            [\App\Http\Controllers\V2\Admin\IprsImportController::class, 'show']
        )->name('show');

        Route::get(
            '/tracks/search',
            [\App\Http\Controllers\V2\Admin\IprsImportController::class, 'searchTracks']
        )->name('tracks.search');

        Route::post(
            '/uploads/{iprsUpload:public_id}/map',
            [\App\Http\Controllers\V2\Admin\IprsImportController::class, 'mapWork']
        )->name('map');

        Route::post(
            '/uploads/{iprsUpload:public_id}/unmap',
            [\App\Http\Controllers\V2\Admin\IprsImportController::class, 'unmapWork']
        )->name('unmap');

        Route::post(
            '/uploads/{iprsUpload:public_id}/publish',
            [\App\Http\Controllers\V2\Admin\IprsImportController::class, 'publish']
        )->name('publish');

        Route::delete(
            '/uploads/{iprsUpload:public_id}',
            [\App\Http\Controllers\V2\Admin\IprsImportController::class, 'destroy']
        )->name('destroy');
    });




Route::middleware(['auth', 'verified'])
    ->get(
        '/wallet',
        [\App\Http\Controllers\V2\WalletController::class, 'index']
    )
    ->name('v2.wallet.index');

/* W287 MIXXTUNE_ADVANCE_VOUCHER: PDF voucher of one amount put on an advance plan (its owner, or the team) */
Route::middleware(['auth', 'verified', 'throttle:30,1'])
    ->get('/wallet/advance-voucher/{expense}', [\App\Http\Controllers\V2\AdvanceVoucherController::class, 'show'])
    ->whereNumber('expense')
    ->name('v2.wallet.advance-voucher');

/* W288 MIXXTUNE_ADJUSTMENT_AMEND: correct a wrongly typed manual adjustment (super admin, e-mailed code) */
Route::middleware(['auth', 'verified', 'role:super_admin', 'throttle:60,1'])
    ->get('/super-admin/finance/adjustments/{adjustment}/amend-preview', [\App\Http\Controllers\V3\SuperAdmin\AdjustmentAmendController::class, 'preview'])
    ->whereNumber('adjustment')
    ->name('single.super-admin.finance.adjustments.amend-preview');
Route::middleware(['auth', 'verified', 'role:super_admin', 'throttle:20,1'])
    ->post('/super-admin/finance/adjustments/{adjustment}/amend', [\App\Http\Controllers\V3\SuperAdmin\AdjustmentAmendController::class, 'amend'])
    ->whereNumber('adjustment')
    ->name('single.super-admin.finance.adjustments.amend');
/* W288: Users list -> "Revenue" opens that user's wallet, history and adjustments */
Route::middleware(['auth', 'verified'])
    ->get('/admin/users/{user}/revenue', [\App\Http\Controllers\V3\SuperAdmin\AdjustmentAmendController::class, 'revenue'])
    ->whereNumber('user')
    ->name('v2.admin.users.revenue');

Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/wallet',
        [\App\Http\Controllers\V2\WalletController::class, 'index']
    )
    ->name('v2.admin.wallet.index');

/* MIXXTUNE_WALLET_V2: owner balances CSV */
Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/wallet/export',
        [\App\Http\Controllers\V2\WalletController::class, 'export']
    )
    ->name('v2.admin.wallet.export');



/*
|--------------------------------------------------------------------------
| Super Admin Business Profit
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/profit',
        [
            \App\Http\Controllers\V2\Admin\SuperAdminProfitController::class,
            'index',
        ]
    )
    ->name('v2.admin.profit.index');

Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/profit/export',
        [
            \App\Http\Controllers\V2\Admin\SuperAdminProfitController::class,
            'export',
        ]
    )
    ->name('v2.admin.profit.export');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/finance',
        [\App\Http\Controllers\V2\Admin\FinanceController::class, 'index']
    )
    ->name('v2.admin.finance.index');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/finance/statements/generate',
        [\App\Http\Controllers\V2\Admin\FinanceController::class, 'generate']
    )
    ->name('v2.admin.finance.generate');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/finance/statements/{statement}/approve',
        [\App\Http\Controllers\V2\Admin\FinanceController::class, 'approve']
    )
    ->name('v2.admin.finance.approve');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/finance/statements/{statement}/available',
        [\App\Http\Controllers\V2\Admin\FinanceController::class, 'makeAvailable']
    )
    ->name('v2.admin.finance.available');


// MIXXTUNE_FINANCE_HOLD_RELEASE_V1
Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/finance/holds/{hold}/release',
        [\App\Http\Controllers\V2\Admin\FinanceController::class, 'releaseHold']
    )
    ->whereNumber('hold')
    ->name('v2.admin.finance.hold.release');

/* W163: unified Held revenue screen (digital import holds + IPRS held) */
Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/finance/held',
        [\App\Http\Controllers\V2\Admin\FinanceController::class, 'heldRevenue']
    )
    ->name('v2.admin.finance.held');

/* W163: release ALL of one owner's digital import holds under one OTP */
Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/finance/held/release-owner',
        [\App\Http\Controllers\V2\Admin\FinanceController::class, 'releaseDigitalOwner']
    )
    ->name('v2.admin.finance.held.release-owner');


Route::middleware(['auth', 'verified'])
    ->get(
        '/kyc-profile',
        [\App\Http\Controllers\V2\PayoutProfileController::class, 'edit']
    )
    ->name('v2.kyc-profile.edit');

Route::middleware(['auth', 'verified'])
    ->post(
        '/kyc-profile/submit',
        [\App\Http\Controllers\V2\PayoutProfileController::class, 'submit']
    )
    ->name('v2.kyc-profile.submit');



Route::middleware(['auth', 'verified'])
    ->get(
        '/withdrawals',
        [\App\Http\Controllers\V2\WithdrawalController::class, 'index']
    )
    ->name('v2.withdrawals.index');


Route::middleware(['auth', 'verified'])
    ->post(
        '/withdrawals',
        [\App\Http\Controllers\V2\WithdrawalController::class, 'store']
    )
    ->name('v2.withdrawals.store');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/withdrawals',
        [\App\Http\Controllers\V2\Admin\WithdrawalManagementController::class, 'index']
    )
    ->name('v2.admin.withdrawals.index');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/withdrawals/export',
        [\App\Http\Controllers\V2\Admin\WithdrawalManagementController::class, 'export']
    )
    ->name('v2.admin.withdrawals.export');


/* MIXXTUNE_PAYOUT_FILES_V1: Axis payout file + TDS report (super admin) */
Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/payouts/axis-file',
        [\App\Http\Controllers\V2\Admin\PayoutFilesController::class, 'bankFile']
    )
    ->name('v2.admin.payouts.axis-file');

Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/payouts/tds-report',
        [\App\Http\Controllers\V2\Admin\PayoutFilesController::class, 'tdsReport']
    )
    ->name('v2.admin.payouts.tds-report');

/* MIXXTUNE_INVITATION_REMINDERS_V1: send due reminders now (super admin) */
Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/users/invitation-reminders',
        [\App\Http\Controllers\V2\Admin\InvitationReminderController::class, 'store']
    )
    ->name('v2.admin.users.invitation-reminders');


Route::middleware(['auth', 'verified'])
    ->delete(
        '/admin/withdrawals/{withdrawal}',
        [\App\Http\Controllers\V2\Admin\WithdrawalManagementController::class, 'destroy']
    )
    ->name('v2.admin.withdrawals.destroy');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/withdrawals/{withdrawal}/approve',
        [\App\Http\Controllers\V2\Admin\WithdrawalManagementController::class, 'approve']
    )
    ->name('v2.admin.withdrawals.approve');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/withdrawals/{withdrawal}/reject',
        [\App\Http\Controllers\V2\Admin\WithdrawalManagementController::class, 'reject']
    )
    ->name('v2.admin.withdrawals.reject');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/withdrawals/{withdrawal}/paid',
        [\App\Http\Controllers\V2\Admin\WithdrawalManagementController::class, 'markPaid']
    )
    ->name('v2.admin.withdrawals.paid');

/* W118 MIXXTUNE_MAKER_CHECKER: Administration -> Second approval */
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/admin/approvals', [\App\Http\Controllers\V2\Admin\ApprovalController::class, 'index'])->name('v2.admin.approvals.index');
    Route::post('/admin/approvals/switch', [\App\Http\Controllers\V2\Admin\ApprovalController::class, 'toggle'])->middleware('throttle:10,1,approvals-switch')->name('v2.admin.approvals.switch');
    Route::post('/admin/approvals/{approval}', [\App\Http\Controllers\V2\Admin\ApprovalController::class, 'decide'])->whereNumber('approval')->middleware('throttle:30,1,approvals-decide')->name('v2.admin.approvals.decide');
});

/* W120 MIXXTUNE_RELEASE_TRASH: Super Admin delete -> Trash (90 days) -> Restore / Delete forever */
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/admin/release-trash', [\App\Http\Controllers\V2\Admin\ReleaseTrashController::class, 'index'])->name('v2.admin.release-trash.index');
    Route::post('/admin/releases/{release}/trash', [\App\Http\Controllers\V2\Admin\ReleaseTrashController::class, 'trash'])->middleware('throttle:30,1,release-trash')->name('v2.admin.releases.trash');
    Route::post('/admin/release-trash/{row}/restore', [\App\Http\Controllers\V2\Admin\ReleaseTrashController::class, 'restore'])->whereNumber('row')->middleware('throttle:30,1,release-restore')->name('v2.admin.release-trash.restore');
    Route::post('/admin/release-trash/{row}/purge', [\App\Http\Controllers\V2\Admin\ReleaseTrashController::class, 'purge'])->whereNumber('row')->middleware('throttle:30,1,release-purge')->name('v2.admin.release-trash.purge');
    /* W208: bulk actions (Super Admin) - one confirmation code for the whole selection */
    Route::post('/admin/releases/bulk-trash', [\App\Http\Controllers\V2\Admin\ReleaseBulkController::class, 'trash'])->middleware('throttle:10,1,release-bulk')->name('v2.admin.releases.bulk-trash');
    Route::post('/admin/release-trash/bulk/restore', [\App\Http\Controllers\V2\Admin\ReleaseBulkController::class, 'restore'])->middleware('throttle:10,1,release-bulk')->name('v2.admin.release-trash.bulk-restore');
    Route::post('/admin/release-trash/bulk/purge', [\App\Http\Controllers\V2\Admin\ReleaseBulkController::class, 'purge'])->middleware('throttle:10,1,release-bulk')->name('v2.admin.release-trash.bulk-purge');
    /* W210: takedown - Super Admin does it (OTP), a Manager requests it (Approvals) */
    Route::post('/admin/releases/{release}/takedown', [\App\Http\Controllers\V2\Admin\ReleaseTakedownController::class, 'takeDown'])->middleware('throttle:20,1,release-takedown')->name('v2.admin.releases.takedown');
    Route::post('/admin/releases/{release}/takedown-request', [\App\Http\Controllers\V2\Admin\ReleaseTakedownController::class, 'requestTakedown'])->middleware('throttle:20,1,release-takedown')->name('v2.admin.releases.takedown-request');
    /* W219: bulk one-click Live (Super Admin, one code for the whole selection) */
    Route::post('/admin/releases/bulk-go-live', [\App\Http\Controllers\V2\Admin\ReleaseBulkController::class, 'goLive'])->middleware('throttle:10,1,release-bulk')->name('v2.admin.releases.bulk-go-live');
    /* W218: one-click Live - Super Admin (or a Manager with "mark live") marks every store + the release live, one code */
    Route::post('/admin/releases/{release}/go-live', [\App\Http\Controllers\V2\Admin\ReleaseGoLiveController::class, 'goLive'])->middleware('throttle:20,1,release-go-live')->name('v2.admin.releases.go-live');
    /* W211: WAV replacement - Super Admin replaces, Manager requests (Approvals), Super Admin listens + decides */
    Route::get('/admin/releases/{release}/audio-request-tracks', [\App\Http\Controllers\V2\Admin\AudioChangeController::class, 'tracks'])->name('v2.admin.audio-change.tracks');
    Route::post('/admin/tracks/{track}/audio-replace', [\App\Http\Controllers\V2\Admin\AudioChangeController::class, 'replace'])->middleware('throttle:20,1,audio-change')->name('v2.admin.audio-change.replace');
    Route::post('/admin/tracks/{track}/audio-request', [\App\Http\Controllers\V2\Admin\AudioChangeController::class, 'request'])->middleware('throttle:20,1,audio-change')->name('v2.admin.audio-change.request');
    Route::get('/admin/audio-requests/{row}/listen', [\App\Http\Controllers\V2\Admin\AudioChangeController::class, 'listen'])->whereNumber('row')->name('v2.admin.audio-change.listen');
});

/* W115 MIXXTUNE_RAZORPAY_PAYOUTS + MIXXTUNE_STAFF_SALARY (Super Admin only; checked in the controllers) */
Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('/admin/withdrawals/{withdrawal}/razorpay-pay', [\App\Http\Controllers\V2\Admin\WithdrawalManagementController::class, 'approvePay'])->middleware('throttle:30,1,wd-razorpay')->name('v2.admin.withdrawals.razorpay-pay');

    Route::get('/admin/razorpay', [\App\Http\Controllers\V2\Admin\RazorpayPayoutController::class, 'index'])->name('v2.admin.razorpay.index');
    Route::post('/admin/razorpay/settings', [\App\Http\Controllers\V2\Admin\RazorpayPayoutController::class, 'save'])->middleware('throttle:20,1,rzp-settings')->name('v2.admin.razorpay.save');
    Route::post('/admin/razorpay/test', [\App\Http\Controllers\V2\Admin\RazorpayPayoutController::class, 'test'])->middleware('throttle:10,1,rzp-test')->name('v2.admin.razorpay.test');
    Route::post('/admin/razorpay/payouts/{payout}/check', [\App\Http\Controllers\V2\Admin\RazorpayPayoutController::class, 'check'])->whereNumber('payout')->middleware('throttle:30,1,rzp-check')->name('v2.admin.razorpay.check');
    Route::post('/admin/razorpay/payouts/{payout}/close', [\App\Http\Controllers\V2\Admin\RazorpayPayoutController::class, 'closeNotPaid'])->whereNumber('payout')->middleware('throttle:10,1,rzp-close')->name('v2.admin.razorpay.close');

    Route::get('/admin/salaries', [\App\Http\Controllers\V2\Admin\PayrollController::class, 'index'])->name('v2.admin.salaries.index');
    Route::post('/admin/staff', [\App\Http\Controllers\V2\Admin\PayrollController::class, 'storeStaff'])->middleware('throttle:30,1,staff-save')->name('v2.admin.staff.store');
    Route::post('/admin/staff/{staff}', [\App\Http\Controllers\V2\Admin\PayrollController::class, 'updateStaff'])->whereNumber('staff')->middleware('throttle:30,1,staff-save')->name('v2.admin.staff.update');
    Route::post('/admin/salaries/runs', [\App\Http\Controllers\V2\Admin\PayrollController::class, 'createRun'])->middleware('throttle:10,1,salary-run')->name('v2.admin.salaries.create');
    Route::get('/admin/salaries/{run}', [\App\Http\Controllers\V2\Admin\PayrollController::class, 'showRun'])->whereNumber('run')->name('v2.admin.salaries.show');
    Route::delete('/admin/salaries/{run}', [\App\Http\Controllers\V2\Admin\PayrollController::class, 'deleteRun'])->whereNumber('run')->middleware('throttle:10,1,salary-run')->name('v2.admin.salaries.delete');
    Route::post('/admin/salaries/{run}/approve', [\App\Http\Controllers\V2\Admin\PayrollController::class, 'approve'])->whereNumber('run')->middleware('throttle:10,1,salary-run')->name('v2.admin.salaries.approve');
    Route::post('/admin/salaries/{run}/pay', [\App\Http\Controllers\V2\Admin\PayrollController::class, 'pay'])->whereNumber('run')->middleware('throttle:10,1,salary-pay')->name('v2.admin.salaries.pay');
    Route::post('/admin/salaries/items/{item}', [\App\Http\Controllers\V2\Admin\PayrollController::class, 'updateItem'])->whereNumber('item')->middleware('throttle:120,1,salary-item')->name('v2.admin.salaries.item');
    Route::post('/admin/salaries/items/{item}/paid', [\App\Http\Controllers\V2\Admin\PayrollController::class, 'markPaid'])->whereNumber('item')->middleware('throttle:30,1,salary-paid')->name('v2.admin.salaries.item-paid');
});


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/kyc',
        [\App\Http\Controllers\V2\Admin\KycReviewController::class, 'index']
    )
    ->name('v2.admin.kyc.index');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/kyc/{profile}/verify',
        [\App\Http\Controllers\V2\Admin\KycReviewController::class, 'decide']
    )
    ->name('v2.admin.kyc.verify');

/* MIXXTUNE_KYC_REVIEW_V1 */
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/admin/kyc/{profile}/history', [\App\Http\Controllers\V2\Admin\KycReviewController::class, 'history'])->whereNumber('profile')->name('v2.admin.kyc.history');
    Route::post('/admin/kyc/{profile}/reveal', [\App\Http\Controllers\V2\Admin\KycReviewController::class, 'reveal'])->whereNumber('profile')->middleware('throttle:30,1')->name('v2.admin.kyc.reveal');
    Route::post('/admin/kyc/remind', [\App\Http\Controllers\V2\Admin\KycReviewController::class, 'remind'])->name('v2.admin.kyc.remind');
});


Route::middleware(['auth', 'verified'])
    ->get(
        '/statements',
        [\App\Http\Controllers\V2\StatementController::class, 'index']
    )
    ->name('v2.statements.index');

Route::middleware(['auth','verified'])
    ->get(
        '/admin/statements',
        [\App\Http\Controllers\V2\StatementController::class,'index']
    )
    ->name('v2.admin.statements.index');



Route::middleware(['auth', 'verified'])
    ->get(
        '/statements/{statement}/download',
        [\App\Http\Controllers\V2\StatementController::class, 'download']
    )
    ->name('v2.statements.download');


Route::middleware(['auth', 'verified'])
    ->get(
        '/invoices',
        [\App\Http\Controllers\V2\InvoiceController::class, 'index']
    )
    ->name('v2.invoices.index');


Route::middleware(['auth', 'verified'])
    ->get(
        '/invoices/{invoice}/download',
        [\App\Http\Controllers\V2\InvoiceController::class, 'download']
    )
    ->name('v2.invoices.download');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/invoices',
        [\App\Http\Controllers\V2\Admin\InvoiceManagementController::class, 'index']
    )
    ->name('v2.admin.invoices.index');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/invoices/statements/{statement}/generate',
        [\App\Http\Controllers\V2\Admin\InvoiceManagementController::class, 'generate']
    )
    ->name('v2.admin.invoices.generate');

/* MIXXTUNE_INVOICES_V2: make every missing invoice in one click */
Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/invoices/generate-missing',
        [\App\Http\Controllers\V2\Admin\InvoiceManagementController::class, 'generateMissing']
    )
    ->name('v2.admin.invoices.generate-missing');

/* MIXXTUNE_INVOICE_BULK_DOWNLOAD_V1 (W180): ZIP of ticked / month invoices (GET so a plain link downloads it) */
Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/invoices/bulk-download',
        [\App\Http\Controllers\V2\Admin\InvoiceManagementController::class, 'bulkDownload']
    )
    ->name('v2.admin.invoices.bulk-download');

/* MIXXTUNE_INVOICE_BULK_RELEASE_V1 (W180): release ticked payouts (super admin only, enforced in controller) */
Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/invoices/bulk-release',
        [\App\Http\Controllers\V2\Admin\InvoiceManagementController::class, 'bulkRelease']
    )
    ->name('v2.admin.invoices.bulk-release');


Route::middleware(['auth', 'verified'])
    ->get(
        '/legal-operations',
        [
            \App\Http\Controllers\V2\LegalOperationsController::class,
            'index',
        ]
    )
    ->name('v2.legal-operations.index');


Route::middleware(['auth', 'verified'])
    ->get(
        '/support',
        [\App\Http\Controllers\V2\SupportTicketController::class, 'index']
    )
    ->name('v2.support.index');


Route::middleware(['auth', 'verified'])
    ->get(
        '/support/create',
        [\App\Http\Controllers\V2\SupportTicketController::class, 'create']
    )
    ->name('v2.support.create');


Route::middleware(['auth', 'verified'])
    ->post(
        '/support',
        [\App\Http\Controllers\V2\SupportTicketController::class, 'store']
    )
    ->name('v2.support.store');


Route::middleware(['auth', 'verified'])
    ->get(
        '/support/{ticket}',
        [\App\Http\Controllers\V2\SupportTicketController::class, 'show']
    )
    ->name('v2.support.show');


Route::middleware(['auth', 'verified'])
    ->post(
        '/support/{ticket}/reply',
        [\App\Http\Controllers\V2\SupportTicketController::class, 'reply']
    )
    ->name('v2.support.reply');

/* MIXXTUNE_SUPPORT_DESK_V1 */
Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('/support/{ticket}/close', [\App\Http\Controllers\V2\SupportTicketController::class, 'close'])->name('v2.support.close');
    Route::post('/support/{ticket}/reopen', [\App\Http\Controllers\V2\SupportTicketController::class, 'reopen'])->name('v2.support.reopen');
    Route::get('/support/{ticket}/files/{message}/{index}', [\App\Http\Controllers\V2\SupportTicketController::class, 'file'])
        ->whereNumber('index')->name('v2.support.file');
    Route::get('/admin/support/search-users', [\App\Http\Controllers\V2\Admin\SupportManagementController::class, 'searchUsers'])->name('v2.admin.support.search-users');
    Route::post('/admin/support', [\App\Http\Controllers\V2\Admin\SupportManagementController::class, 'store'])->name('v2.admin.support.store');
});


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/support',
        [\App\Http\Controllers\V2\Admin\SupportManagementController::class, 'index']
    )
    ->name('v2.admin.support.index');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/support/{ticket}',
        [\App\Http\Controllers\V2\Admin\SupportManagementController::class, 'show']
    )
    ->name('v2.admin.support.show');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/support/{ticket}/reply',
        [\App\Http\Controllers\V2\Admin\SupportManagementController::class, 'reply']
    )
    ->name('v2.admin.support.reply');


Route::middleware(['auth', 'verified'])
    ->patch(
        '/admin/support/{ticket}',
        [\App\Http\Controllers\V2\Admin\SupportManagementController::class, 'update']
    )
    ->name('v2.admin.support.update');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/admins',
        [\App\Http\Controllers\V2\Admin\AssignmentManagementController::class, 'admins']
    )
    ->name('v2.admin.admins.index');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/admins/{admin}',
        [\App\Http\Controllers\V2\Admin\AssignmentManagementController::class, 'showAdmin']
    )
    ->name('v2.admin.admins.show');


Route::middleware(['auth', 'verified'])
    ->patch(
        '/admin/admins/{admin}/assignments',
        [\App\Http\Controllers\V2\Admin\AssignmentManagementController::class, 'updateAssignments']
    )
    ->name('v2.admin.admins.assignments');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/artists',
        [\App\Http\Controllers\V2\Admin\AssignmentManagementController::class, 'artists']
    )
    ->name('v2.admin.artists.index');

Route::middleware([
    'auth',
    'verified',
])->group(function () {
    Route::get(
        '/admin/artists/create',
        [
            \App\Http\Controllers\V2\Admin\AssignmentManagementController::class,
            'createArtist',
        ]
    )->name('v2.admin.artists.create');

    Route::post(
        '/admin/artists',
        [
            \App\Http\Controllers\V2\Admin\AssignmentManagementController::class,
            'storeArtist',
        ]
    )->name('v2.admin.artists.store');

    Route::get(
        '/admin/artists/{artist}',
        [
            \App\Http\Controllers\V2\Admin\AssignmentManagementController::class,
            'showArtist',
        ]
    )->name('v2.admin.artists.show');

    Route::get(
        '/admin/artists/{artist}/edit',
        [
            \App\Http\Controllers\V2\Admin\AssignmentManagementController::class,
            'editArtist',
        ]
    )->name('v2.admin.artists.edit');

    Route::patch(
        '/admin/artists/{artist}',
        [
            \App\Http\Controllers\V2\Admin\AssignmentManagementController::class,
            'updateArtist',
        ]
    )->name('v2.admin.artists.update');

    Route::delete(
        '/admin/artists/{artist}',
        [
            \App\Http\Controllers\V2\Admin\AssignmentManagementController::class,
            'destroyArtist',
        ]
    )->name('v2.admin.artists.destroy');
});



Route::middleware(['auth', 'verified'])
    ->patch(
        '/admin/labels/{label}/admin',
        [\App\Http\Controllers\V2\Admin\AssignmentManagementController::class, 'assignLabelAdmin']
    )
    ->name('v2.admin.labels.assign-admin');


/*
 * FF419-C — Canonical Label Revenue Rate
 */
/*
 * MIXXTUNE_LABEL_BULK_ACTION_ROUTE_V2
 */
Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/labels/bulk-action',
        [
            \App\Http\Controllers\V2\Admin\AssignmentManagementController::class,
            'bulkLabelAction',
        ]
    )
    ->name('v2.admin.labels.bulk-action');


Route::middleware(['auth', 'verified'])
    ->patch(
        '/admin/labels/{label}/revenue-rate',
        [
            \App\Http\Controllers\V2\Admin\AssignmentManagementController::class,
            'updateLabelRevenueRate',
        ]
    )
    ->name('v2.admin.labels.revenue-rate');


Route::middleware(['auth', 'verified'])
    ->patch(
        '/admin/labels/{label}/withdrawal-status',
        [
            \App\Http\Controllers\V2\Admin\AssignmentManagementController::class,
            'updateLabelWithdrawalStatus',
        ]
    )
    ->name(
        'v2.admin.labels.withdrawal-status'
    );


Route::middleware(['auth', 'verified'])
    ->patch(
        '/admin/artists/{artist}/admin',
        [\App\Http\Controllers\V2\Admin\AssignmentManagementController::class, 'assignArtistAdmin']
    )
    ->name('v2.admin.artists.assign-admin');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/labels',
        [\App\Http\Controllers\V2\Admin\AssignmentManagementController::class, 'labels']
    )
    ->name('v2.admin.labels.index');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/settings',
        [\App\Http\Controllers\V2\Admin\SystemSettingsController::class, 'index']
    )
    ->name('v2.admin.settings.index');


Route::middleware(['auth', 'verified'])
    ->patch(
        '/admin/settings',
        [\App\Http\Controllers\V2\Admin\SystemSettingsController::class, 'update']
    )
    ->name('v2.admin.settings.update');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/settings/branding/upload',
        [\App\Http\Controllers\V2\Admin\SystemSettingsController::class, 'uploadBrandingAsset']
    )
    ->name('v2.admin.settings.branding.upload');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/audit-logs',
        [\App\Http\Controllers\V2\Admin\AuditLogController::class, 'index']
    )
    ->name('v2.admin.audit-logs.index');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/users',
        [\App\Http\Controllers\V2\Admin\UserManagementController::class, 'index']
    )
    ->name('v2.admin.users.index');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/users/create',
        [\App\Http\Controllers\V2\Admin\UserManagementController::class, 'create']
    )
    ->name('v2.admin.users.create');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/users',
        [\App\Http\Controllers\V2\Admin\UserManagementController::class, 'store']
    )
    ->name('v2.admin.users.store');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/users/{user}/toggle-status',
        [\App\Http\Controllers\V2\Admin\UserManagementController::class, 'toggleStatus']
    )
    ->name('v2.admin.users.toggle-status');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/users/{user}/resend-invitation',
        [\App\Http\Controllers\V2\Admin\UserManagementController::class, 'resendInvitation']
    )
    ->name('v2.admin.users.resend-invitation');


Route::middleware(['auth', 'verified'])
    ->get(
        '/admin/users/{user}/edit',
        [\App\Http\Controllers\V2\Admin\UserManagementController::class, 'edit']
    )
    ->name('v2.admin.users.edit');


Route::middleware(['auth', 'verified'])
    ->patch(
        '/admin/users/{user}',
        [\App\Http\Controllers\V2\Admin\UserManagementController::class, 'update']
    )
    ->name('v2.admin.users.update');

/*
 * MIXXTUNE_QUICK_LABEL_ROUTE_V2
 */
Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/users/{user}/quick-label',
        [
            \App\Http\Controllers\V2\Admin\UserManagementController::class,
            'quickLabel',
        ]
    )
    ->name('v2.admin.users.quick-label');



/*
 * MIXXTUNE_QUICK_EDIT_FIELD_CONFIG_ROUTE_V1
 */
Route::middleware(['auth', 'verified'])
    ->patch(
        '/admin/users/{user}/quick-edit-fields',
        [
            \App\Http\Controllers\V2\Admin\UserManagementController::class,
            'updateQuickEditFields',
        ]
    )
    ->name('v2.admin.users.quick-edit-fields');


/*
 * MIXXTUNE_USER_QUICK_EDIT_ROUTE_V1
 */
Route::middleware(['auth', 'verified'])
    ->patch(
        '/admin/users/{user}/quick-update',
        [
            \App\Http\Controllers\V2\Admin\UserManagementController::class,
            'quickUpdate',
        ]
    )
    ->name('v2.admin.users.quick-update');



Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/users/{user}/reset-password',
        [\App\Http\Controllers\V2\Admin\UserManagementController::class, 'resetPassword']
    )
    ->name('v2.admin.users.reset-password');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/users/{user}/invitation-link',
        [\App\Http\Controllers\V2\Admin\UserManagementController::class, 'invitationLink']
    )
    ->name('v2.admin.users.invitation-link');


Route::middleware(['auth', 'verified'])
    ->post(
        '/admin/users/{user}/impersonate',
        [\App\Http\Controllers\V2\Admin\UserImpersonationController::class, 'start']
    )
    ->name('v2.admin.users.impersonate');


Route::middleware(['auth'])
    ->post(
        '/impersonation/stop',
        [\App\Http\Controllers\V2\Admin\UserImpersonationController::class, 'stop']
    )
    ->name('v2.impersonation.stop');


Route::middleware(['auth', 'verified'])
    ->prefix('admin/stores')
    ->name('v2.admin.stores.')
    ->group(function () {
        Route::get(
            '/',
            [\App\Http\Controllers\V2\Admin\DistributionStoreController::class, 'index']
        )->name('index');

        Route::post(
            '/',
            [\App\Http\Controllers\V2\Admin\DistributionStoreController::class, 'store']
        )->name('store');

        Route::post(
            '/{distributionStore}',
            [\App\Http\Controllers\V2\Admin\DistributionStoreController::class, 'update']
        )->name('update');

        Route::post(
            '/{distributionStore}/toggle',
            [\App\Http\Controllers\V2\Admin\DistributionStoreController::class, 'toggle']
        )->name('toggle');

        Route::delete(
            '/{distributionStore}',
            [\App\Http\Controllers\V2\Admin\DistributionStoreController::class, 'destroy']
        )->name('destroy');
    });

/*
|--------------------------------------------------------------------------
| V2 OWNERSHIP ENGINE ROUTES
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'verified'])
    ->prefix('admin/ownership')
    ->name('v2.admin.ownership.')
    ->group(function () {
        Route::get(
            '/',
            [
                \App\Http\Controllers\V2\Admin\OwnershipTransferController::class,
                'index',
            ]
        )->name('index');

        /* W56 MIXXTUNE_OWNERSHIP_SAFE_V1 */
        Route::get('/search', [\App\Http\Controllers\V2\Admin\OwnershipTransferController::class, 'search'])->middleware('throttle:120,1')->name('search');
        Route::get('/preview', [\App\Http\Controllers\V2\Admin\OwnershipTransferController::class, 'preview'])->middleware('throttle:120,1')->name('preview');
        Route::get('/export', [\App\Http\Controllers\V2\Admin\OwnershipTransferController::class, 'export'])->name('export');

        Route::post(
            '/release',
            [
                \App\Http\Controllers\V2\Admin\OwnershipTransferController::class,
                'transferRelease',
            ]
        )->name('release');

        Route::post(
            '/track',
            [
                \App\Http\Controllers\V2\Admin\OwnershipTransferController::class,
                'transferTrack',
            ]
        )->name('track');

        Route::post(
            '/label-user',
            [
                \App\Http\Controllers\V2\Admin\OwnershipTransferController::class,
                'transferLabelUser',
            ]
        )->name('label-user');

        Route::post(
            '/artist-user',
            [
                \App\Http\Controllers\V2\Admin\OwnershipTransferController::class,
                'transferArtistUser',
            ]
        )->name('artist-user');
    });

/*
|--------------------------------------------------------------------------
| Unified User Invitation V2
|--------------------------------------------------------------------------
|
| Public invitation acceptance flow for Admin, Label and Artist accounts.
| Invitation tokens are stored as SHA-256 hashes.
|
*/


/*
|--------------------------------------------------------------------------
| Unified User Invitation V2
|--------------------------------------------------------------------------
|
| Public invitation acceptance flow for Admin, Label and Artist accounts.
| Invitation tokens are stored as SHA-256 hashes.
|
*/

/* W127 MIXXTUNE_OFFICE: staff tasks + attendance */
Route::middleware(['auth', 'verified'])->group(function () {
    /* staff (and Super Admin / Manager, who also have a My Office) */
    Route::get('/office', [\App\Http\Controllers\V2\Office\StaffOfficeController::class, 'index'])->name('v2.office.index');
    Route::post('/office/ping', [\App\Http\Controllers\V2\Office\StaffOfficeController::class, 'ping'])->middleware('throttle:120,1,office-ping')->name('v2.office.ping');
    Route::post('/office/clock-in', [\App\Http\Controllers\V2\Office\StaffOfficeController::class, 'clockIn'])->name('v2.office.clock-in');
    Route::post('/office/clock-out', [\App\Http\Controllers\V2\Office\StaffOfficeController::class, 'clockOut'])->name('v2.office.clock-out');
    Route::post('/office/break/start', [\App\Http\Controllers\V2\Office\StaffOfficeController::class, 'startBreak'])->name('v2.office.break.start');
    Route::post('/office/break/end', [\App\Http\Controllers\V2\Office\StaffOfficeController::class, 'endBreak'])->name('v2.office.break.end');
    Route::get('/office/summary', [\App\Http\Controllers\V2\Office\StaffOfficeController::class, 'summary'])->name('v2.office.summary');
    Route::post('/office/tasks/{task}/accept', [\App\Http\Controllers\V2\Office\StaffOfficeController::class, 'accept'])->whereNumber('task')->name('v2.office.tasks.accept');
    Route::post('/office/tasks/{task}/timer-start', [\App\Http\Controllers\V2\Office\StaffOfficeController::class, 'startTimer'])->whereNumber('task')->name('v2.office.tasks.timer-start');
    Route::post('/office/tasks/{task}/timer-pause', [\App\Http\Controllers\V2\Office\StaffOfficeController::class, 'pauseTimer'])->whereNumber('task')->name('v2.office.tasks.timer-pause');
    Route::post('/office/tasks/{task}/items/{item}', [\App\Http\Controllers\V2\Office\StaffOfficeController::class, 'toggleItem'])->whereNumber('task')->whereNumber('item')->name('v2.office.tasks.item');
    Route::post('/office/tasks/{task}/block', [\App\Http\Controllers\V2\Office\StaffOfficeController::class, 'block'])->whereNumber('task')->name('v2.office.tasks.block');
    Route::post('/office/tasks/{task}/submit', [\App\Http\Controllers\V2\Office\StaffOfficeController::class, 'submit'])->whereNumber('task')->name('v2.office.tasks.submit');
    /* W128 MIXXTUNE_OFFICE_MONITOR: staff pairs this computer */
    Route::post('/office/device/pair-code', [\App\Http\Controllers\V2\Office\StaffOfficeController::class, 'pairCode'])->middleware('throttle:20,1,office-pair-code')->name('v2.office.device.pair-code');

    /* Super Admin office */
    Route::get('/office/admin', [\App\Http\Controllers\V2\Office\OfficeAdminController::class, 'index'])->name('v2.office.admin.index');
    Route::get('/office/admin/staff', [\App\Http\Controllers\V2\Office\OfficeAdminController::class, 'staff'])->name('v2.office.admin.staff');
    Route::post('/office/admin/staff', [\App\Http\Controllers\V2\Office\OfficeAdminController::class, 'addStaff'])->middleware('throttle:30,1,office-staff')->name('v2.office.admin.staff.add');
    Route::post('/office/admin/staff/{user}/roles', [\App\Http\Controllers\V2\Office\OfficeAdminController::class, 'setStaffRoles'])->whereNumber('user')->name('v2.office.admin.staff.roles');
    Route::get('/office/admin/library', [\App\Http\Controllers\V2\Office\OfficeAdminController::class, 'library'])->name('v2.office.admin.library');
    Route::post('/office/admin/roles', [\App\Http\Controllers\V2\Office\OfficeAdminController::class, 'addRole'])->name('v2.office.admin.roles.add');
    Route::post('/office/admin/templates', [\App\Http\Controllers\V2\Office\OfficeAdminController::class, 'addTemplate'])->name('v2.office.admin.templates.add');
    Route::post('/office/admin/assign', [\App\Http\Controllers\V2\Office\OfficeAdminController::class, 'assign'])->middleware('throttle:60,1,office-assign')->name('v2.office.admin.assign');
    Route::post('/office/admin/tasks/{task}/verify', [\App\Http\Controllers\V2\Office\OfficeAdminController::class, 'verify'])->whereNumber('task')->name('v2.office.admin.verify');
    Route::post('/office/admin/tasks/{task}/changes', [\App\Http\Controllers\V2\Office\OfficeAdminController::class, 'requestChanges'])->whereNumber('task')->name('v2.office.admin.changes');
    Route::get('/office/admin/report', [\App\Http\Controllers\V2\Office\OfficeAdminController::class, 'report'])->name('v2.office.admin.report');
    /* W128 MIXXTUNE_OFFICE_MONITOR */
    Route::get('/office/admin/activity', [\App\Http\Controllers\V2\Office\OfficeAdminController::class, 'activity'])->name('v2.office.admin.activity');
    Route::get('/office/admin/settings', [\App\Http\Controllers\V2\Office\OfficeAdminController::class, 'settings'])->name('v2.office.admin.settings');
    Route::post('/office/admin/settings', [\App\Http\Controllers\V2\Office\OfficeAdminController::class, 'saveSettings'])->name('v2.office.admin.settings.save');
    Route::post('/office/admin/devices/{device}/rustdesk', [\App\Http\Controllers\V2\Office\OfficeAdminController::class, 'setRustdesk'])->whereNumber('device')->name('v2.office.admin.devices.rustdesk');
    Route::get('/office/admin/screenshot/{shot}', [\App\Http\Controllers\V2\Office\OfficeAdminController::class, 'screenshot'])->whereNumber('shot')->name('v2.office.admin.screenshot');
});

require __DIR__.'/single-domain.php';

/*
|--------------------------------------------------------------------------
| Mixx Tune V2 — Label User Access
|--------------------------------------------------------------------------
|
| SECURITY:
| UserAccessController performs an additional owner/master-label boundary
| check. These endpoints are never linked from Artist/Admin/Super Admin UI.
|
*/

Route::middleware(['auth', 'role:label'])
    ->prefix('label/user-access')
    ->name('v2.label.user-access.')
    ->group(function () {
        Route::get(
            '/',
            [
                \App\Http\Controllers\V2\Label\UserAccessController::class,
                'index'
            ]
        )->name('index');

        Route::post(
            '/',
            [
                \App\Http\Controllers\V2\Label\UserAccessController::class,
                'store'
            ]
        )->name('store');

        Route::put(
            '/{member}',
            [
                \App\Http\Controllers\V2\Label\UserAccessController::class,
                'update'
            ]
        )->name('update');

        Route::patch(
            '/{member}/status',
            [
                \App\Http\Controllers\V2\Label\UserAccessController::class,
                'status'
            ]
        )->name('status');

        Route::delete(
            '/{member}',
            [
                \App\Http\Controllers\V2\Label\UserAccessController::class,
                'destroy'
            ]
        )->name('destroy');
    });

Route::middleware('auth')->group(function () {
    Route::get(
        '/admin/notification-management',
        [NotificationManagementController::class, 'index']
    )->name('v2.admin.notification-management.index');

    Route::post(
        '/admin/notification-management',
        [NotificationManagementController::class, 'store']
    )->name('v2.admin.notification-management.store');

    /* MIXXTUNE_NOTIFY_TARGETED_V1 */
    Route::post(
        '/admin/notification-management/preview',
        [NotificationManagementController::class, 'preview']
    )->name('v2.admin.notification-management.preview');

    Route::get(
        '/admin/notification-management/search-users',
        [NotificationManagementController::class, 'searchUsers']
    )->name('v2.admin.notification-management.search-users');

    Route::get(
        '/admin/notification-management/search-labels',
        [NotificationManagementController::class, 'searchLabels']
    )->name('v2.admin.notification-management.search-labels');

    Route::get(
        '/admin/notification-management/{broadcast}/recipients',
        [NotificationManagementController::class, 'recipientsList']
    )->name('v2.admin.notification-management.recipients');
});

Route::middleware(['auth'])->group(function () {
    Route::get(
        '/generated-reports',
        [GeneratedReportController::class, 'index']
    )->name('v2.generated-reports.index');

    Route::post(
        '/generated-reports',
        [GeneratedReportController::class, 'store']
    )->name('v2.generated-reports.store');

    Route::get(
        '/generated-reports/{publicId}/download',
        [GeneratedReportController::class, 'download']
    )->name('v2.generated-reports.download');

    Route::get(
        '/generated-reports/{publicId}/pdf',
        [GeneratedReportController::class, 'pdf']
    )->name('v2.generated-reports.pdf');

    Route::get(
        '/reports/automatic/{month}/download',
        [GeneratedReportController::class, 'automaticDownload']
    )
        ->where(
            'month',
            '\\d{4}-\\d{2}'
        )
        ->name('v2.reports.automatic.download');

    Route::get(
        '/reports/automatic/{month}/pdf',
        [GeneratedReportController::class, 'automaticPdf']
    )
        ->where(
            'month',
            '\\d{4}-\\d{2}'
        )
        ->name('v2.reports.automatic.pdf');

    Route::delete(
        '/generated-reports/{publicId}',
        [GeneratedReportController::class, 'destroy']
    )->name('v2.generated-reports.destroy');
});


/* MIXXTUNE_LABEL_HIERARCHY_ROUTES */
Route::middleware([
    'auth',
    'verified',
    'role:super_admin',
])
    ->prefix('super-admin')
    ->group(function () {
        Route::get(
            '/label-hierarchy',
            [
                \App\Http\Controllers\V2\Admin\LabelHierarchyController::class,
                'index',
            ]
        )->name('v2.admin.label-hierarchy.index');

        Route::post(
            '/label-hierarchy',
            [
                \App\Http\Controllers\V2\Admin\LabelHierarchyController::class,
                'store',
            ]
        )->name('v2.admin.label-hierarchy.store');

        Route::put(
            '/label-hierarchy/{label}',
            [
                \App\Http\Controllers\V2\Admin\LabelHierarchyController::class,
                'update',
            ]
        )->name('v2.admin.label-hierarchy.update');

        Route::delete(
            '/label-hierarchy/{label}',
            [
                \App\Http\Controllers\V2\Admin\LabelHierarchyController::class,
                'destroy',
            ]
        )->name('v2.admin.label-hierarchy.destroy');
    });

/*
|--------------------------------------------------------------------------
| Finance V3 - Financial Adjustments
|--------------------------------------------------------------------------
| Super Admin only.
| Immutable ledger entries. Corrections are posted as reversals.
|--------------------------------------------------------------------------
*/
Route::middleware([
    'auth',
    'verified',
    'role:super_admin',
])
    ->prefix('super-admin/finance/adjustments')
    ->name('single.super-admin.finance.adjustments.')
    ->group(function () {
        Route::get(
            '/',
            [
                \App\Http\Controllers\V3\SuperAdmin\FinancialAdjustmentController::class,
                'index',
            ]
        )->name('index');

        Route::post(
            '/',
            [
                \App\Http\Controllers\V3\SuperAdmin\FinancialAdjustmentController::class,
                'store',
            ]
        )->name('store');

        Route::post(
            '/{adjustment}/reverse',
            [
                \App\Http\Controllers\V3\SuperAdmin\FinancialAdjustmentController::class,
                'reverse',
            ]
        )->name('reverse');

        /* MIXXTUNE_ADJUSTMENTS_V2 */
        Route::get('/owners', [\App\Http\Controllers\V3\SuperAdmin\FinancialAdjustmentController::class, 'owners'])->name('owners');
        Route::get('/export', [\App\Http\Controllers\V3\SuperAdmin\FinancialAdjustmentController::class, 'export'])->name('export');
    });

/*
|--------------------------------------------------------------------------
| Finance V3 - Recoupment Management
|--------------------------------------------------------------------------
| Super Admin only.
| Documents are stored privately and served only through authenticated
| controller downloads.
|--------------------------------------------------------------------------
*/
Route::middleware([
    'auth',
    'verified',
    'role:super_admin',
])
    ->prefix('super-admin/finance/recoupment')
    ->name('single.super-admin.finance.recoupment.')
    ->group(function () {
        Route::get(
            '/',
            [
                \App\Http\Controllers\V3\SuperAdmin\RecoupmentController::class,
                'index',
            ]
        )->name('index');

        /* MIXXTUNE_RECOUPMENT_V2: owner search, CSV, edit plan, take a cost out */
        Route::get('/owners', [\App\Http\Controllers\V3\SuperAdmin\RecoupmentController::class, 'owners'])->name('owners');
        Route::get('/export', [\App\Http\Controllers\V3\SuperAdmin\RecoupmentController::class, 'export'])->name('export');
        Route::post('/{plan}/update', [\App\Http\Controllers\V3\SuperAdmin\RecoupmentController::class, 'update'])->name('update');
        Route::post('/{plan}/delete', [\App\Http\Controllers\V3\SuperAdmin\RecoupmentController::class, 'destroy'])->name('delete');
        Route::post('/{plan}/expenses/{expense}/remove', [\App\Http\Controllers\V3\SuperAdmin\RecoupmentController::class, 'removeExpense'])->name('expenses.remove');

        Route::post(
            '/',
            [
                \App\Http\Controllers\V3\SuperAdmin\RecoupmentController::class,
                'store',
            ]
        )->name('store');

        Route::get(
            '/{plan}',
            [
                \App\Http\Controllers\V3\SuperAdmin\RecoupmentController::class,
                'details',
            ]
        )->name('details');

        Route::post(
            '/{plan}/expenses',
            [
                \App\Http\Controllers\V3\SuperAdmin\RecoupmentController::class,
                'addExpense',
            ]
        )->name('expenses.store');

        Route::post(
            '/{plan}/documents',
            [
                \App\Http\Controllers\V3\SuperAdmin\RecoupmentController::class,
                'uploadDocument',
            ]
        )->name('documents.store');

        /* MIXXTUNE_FINANCE_CLEANUP_V1: stop recovering an advance (code + audit) */
        Route::post(
            '/{plan}/cancel',
            [
                \App\Http\Controllers\V3\SuperAdmin\RecoupmentController::class,
                'cancel',
            ]
        )->name('cancel');

        Route::get(
            '/{plan}/documents/{document}/download',
            [
                \App\Http\Controllers\V3\SuperAdmin\RecoupmentController::class,
                'downloadDocument',
            ]
        )->name('documents.download');
    });

/*
 * MIXXTUNE_LABEL_OWNERSHIP_OTP_V1
 * Super-admin only: assign / transfer label ownership with e-mail OTP confirmation.
 */
Route::middleware(['auth', 'verified'])
    ->prefix('admin/labels/ownership')
    ->name('v2.admin.labels.ownership.')
    ->group(function () {
        Route::get('users', [\App\Http\Controllers\V2\Admin\LabelOwnershipController::class, 'users'])->name('users');
        Route::get('labels', [\App\Http\Controllers\V2\Admin\LabelOwnershipController::class, 'labels'])->name('labels');
        Route::post('otp', [\App\Http\Controllers\V2\Admin\LabelOwnershipController::class, 'sendOtp'])->middleware('throttle:10,1')->name('otp');
        Route::post('apply', [\App\Http\Controllers\V2\Admin\LabelOwnershipController::class, 'apply'])->middleware('throttle:20,1')->name('apply');
    });

/* MIXXTUNE_USER_REQUIRED_FIELDS_V1 */
Route::middleware(['auth', 'verified', 'throttle:30,1'])
    ->post(
        '/admin/user-form/required-fields',
        [\App\Http\Controllers\V2\Admin\UserRequiredFieldsController::class, 'update']
    )
    ->name('v2.admin.user-form.required-fields');

/* MIXXTUNE_LABEL_OWNER_BULK_IMPORT_V1 */
Route::middleware(['auth', 'verified'])
    ->prefix('admin/labels/ownership/bulk')
    ->name('v2.admin.labels.ownership.bulk.')
    ->group(function () {
        Route::get('template', [\App\Http\Controllers\V2\Admin\LabelOwnershipBulkController::class, 'template'])->name('template');
        Route::post('preview', [\App\Http\Controllers\V2\Admin\LabelOwnershipBulkController::class, 'preview'])->middleware('throttle:20,1')->name('preview');
        Route::post('otp', [\App\Http\Controllers\V2\Admin\LabelOwnershipBulkController::class, 'sendOtp'])->middleware('throttle:10,1')->name('otp');
        Route::post('confirm', [\App\Http\Controllers\V2\Admin\LabelOwnershipBulkController::class, 'confirm'])->middleware('throttle:20,1')->name('confirm');
        Route::post('run', [\App\Http\Controllers\V2\Admin\LabelOwnershipBulkController::class, 'run'])->middleware('throttle:120,1')->name('run');
    });

/* MIXXTUNE_LABEL_RATE_HISTORY_V1 */
Route::middleware(['auth', 'verified'])
    ->get('/admin/labels/rate-history', [\App\Http\Controllers\V2\Admin\LabelRateHistoryController::class, 'show'])
    ->name('v2.admin.labels.rate-history');

/* MIXXTUNE_OWNER_STATEMENT_V1 */
Route::middleware(['auth', 'verified'])
    ->prefix('admin/statement-emails')
    ->name('v2.admin.statement-emails.')
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\V2\Admin\StatementEmailController::class, 'index'])->name('index');
        Route::post('send', [\App\Http\Controllers\V2\Admin\StatementEmailController::class, 'send'])->middleware('throttle:60,1')->name('send');
        Route::get('preview', [\App\Http\Controllers\V2\Admin\StatementEmailController::class, 'preview'])->middleware('throttle:30,1')->name('preview');
    });

/* MIXXTUNE_BANK_CHANGE_PROTECTION_V1 */
Route::middleware(['auth', 'verified'])
    ->prefix('admin/bank-change')
    ->name('v2.admin.bank-change.')
    ->group(function () {
        Route::post('unlock', [\App\Http\Controllers\V2\Admin\BankChangeController::class, 'unlock'])->middleware('throttle:20,1')->name('unlock');
        Route::post('resend', [\App\Http\Controllers\V2\Admin\BankChangeController::class, 'resend'])->middleware('throttle:10,1')->name('resend');
    });

/* MIXXTUNE_TWO_STEP_ACTIONS_V1 */
Route::middleware(['auth', 'verified'])
    ->prefix('admin/action-otp')
    ->name('v2.admin.action-otp.')
    ->group(function () {
        Route::post('unlock', [\App\Http\Controllers\V2\Admin\ActionOtpController::class, 'unlock'])->middleware('throttle:20,1')->name('unlock');
        Route::post('resend', [\App\Http\Controllers\V2\Admin\ActionOtpController::class, 'resend'])->middleware('throttle:10,1')->name('resend');
    });

/* W80 MIXXTUNE_KYC_EDIT_LOCK: owner fills / corrects own KYC; Super Admin opens it again with a signed form */
Route::middleware(['auth', 'verified'])
    ->post('/kyc-profile', [\App\Http\Controllers\V2\PayoutProfileController::class, 'save'])
    ->middleware('throttle:20,1')
    ->name('v2.kyc-profile.save');

Route::middleware(['auth', 'verified'])
    ->prefix('admin')
    ->name('v2.admin.')
    ->group(function () {
        Route::post('users/{user}/kyc-unlock', [\App\Http\Controllers\V2\Admin\KycUnlockController::class, 'store'])->whereNumber('user')->middleware('throttle:20,1')->name('users.kyc-unlock');
        Route::post('users/{user}/kyc-unlock/revoke', [\App\Http\Controllers\V2\Admin\KycUnlockController::class, 'revoke'])->whereNumber('user')->name('users.kyc-unlock.revoke');
        Route::get('kyc-unlocks/{unlock}/document', [\App\Http\Controllers\V2\Admin\KycUnlockController::class, 'document'])->whereNumber('unlock')->name('kyc-unlocks.document');
    });

/* W107 MIXXTUNE_SIGNATURE_PICTURES: a signature logo, open to the receivers' mail apps (no login) */
Route::get('/mail-sig/{file}', [\App\Http\Controllers\V2\Admin\MailAccountController::class, 'signaturePicture'])
    ->where('file', '[a-f0-9]{32}\.(png|jpg|gif|webp)')
    ->middleware('throttle:600,1')
    ->name('v2.mail.signature-picture');

/* W95 MIXXTUNE_PANEL_MAIL: domain mailboxes inside the panel */
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/mail', [\App\Http\Controllers\V2\MailController::class, 'index'])->name('v2.mail.index');
    Route::get('/mail/messages/{message}/html', [\App\Http\Controllers\V2\MailController::class, 'html'])->whereNumber('message')->name('v2.mail.html');
    Route::get('/mail/attachments/{attachment}', [\App\Http\Controllers\V2\MailController::class, 'attachment'])->whereNumber('attachment')->name('v2.mail.attachment');
    Route::post('/mail/accounts/{account}/refresh', [\App\Http\Controllers\V2\MailController::class, 'refresh'])->whereNumber('account')->middleware('throttle:40,1') /* W212 */->name('v2.mail.refresh');
    /* W110: star, drafts, address suggestions */
    Route::post('/mail/messages/{message}/star', [\App\Http\Controllers\V2\MailController::class, 'star'])->whereNumber('message')->middleware('throttle:120,1,mail-star')->name('v2.mail.star');
    Route::post('/mail/accounts/{account}/drafts', [\App\Http\Controllers\V2\MailController::class, 'saveDraft'])->whereNumber('account')->middleware('throttle:120,1,mail-draft')->name('v2.mail.drafts.save');
    Route::post('/mail/drafts/{message}/delete', [\App\Http\Controllers\V2\MailController::class, 'deleteDraft'])->whereNumber('message')->middleware('throttle:60,1,mail-draft-del')->name('v2.mail.drafts.delete');
    Route::get('/mail/accounts/{account}/contacts', [\App\Http\Controllers\V2\MailController::class, 'contacts'])->whereNumber('account')->middleware('throttle:60,1,mail-contacts')->name('v2.mail.contacts');
    /* W113: Trash / Archive / Spam / read-unread / Snooze, for one or many mails */
    /* W117: Schedule send - Cancel (back to Drafts) / Send now */
    Route::post('/mail/scheduled/{message}/{what}', [\App\Http\Controllers\V2\MailController::class, 'scheduled'])->whereNumber('message')->whereIn('what', ['cancel', 'now'])->middleware('throttle:30,1,mail-scheduled')->name('v2.mail.scheduled');
    Route::post('/mail/accounts/{account}/act', [\App\Http\Controllers\V2\MailController::class, 'act'])->whereNumber('account')->middleware('throttle:120,1,mail-act')->name('v2.mail.act');
    Route::post('/mail/accounts/{account}/trash/empty', [\App\Http\Controllers\V2\MailController::class, 'emptyTrash'])->whereNumber('account')->middleware('throttle:10,1,mail-empty')->name('v2.mail.trash.empty');
    Route::post('/mail/accounts/{account}/send', [\App\Http\Controllers\V2\MailController::class, 'send'])->whereNumber('account')->middleware('throttle:30,1')->name('v2.mail.send');
    Route::get('/admin/mail-accounts', [\App\Http\Controllers\V2\Admin\MailAccountController::class, 'index'])->name('v2.admin.mail-accounts.index');
    Route::post('/admin/mail-accounts', [\App\Http\Controllers\V2\Admin\MailAccountController::class, 'store'])->middleware('throttle:20,1')->name('v2.admin.mail-accounts.store');
    Route::post('/admin/mail-accounts/{account}', [\App\Http\Controllers\V2\Admin\MailAccountController::class, 'update'])->whereNumber('account')->middleware('throttle:30,1')->name('v2.admin.mail-accounts.update');
    Route::post('/admin/mail-accounts/{account}/test', [\App\Http\Controllers\V2\Admin\MailAccountController::class, 'test'])->whereNumber('account')->middleware('throttle:20,1')->name('v2.admin.mail-accounts.test');
    Route::post('/admin/mail-accounts/{account}/delete', [\App\Http\Controllers\V2\Admin\MailAccountController::class, 'destroy'])->whereNumber('account')->name('v2.admin.mail-accounts.destroy');
    /* W107: signature logo kept on our own website */
    Route::post('/admin/mail-accounts/signature-picture', [\App\Http\Controllers\V2\Admin\MailAccountController::class, 'uploadSignaturePicture'])->middleware('throttle:30,1')->name('v2.admin.mail-accounts.signature-picture');
});

/* W94 MIXXTUNE_ACCOUNT_AGREEMENTS: signed agreement per Label / Artist account, renewal warnings */
Route::middleware(['auth', 'verified'])
    ->prefix('admin')
    ->name('v2.admin.')
    ->group(function () {
        Route::post('users/{user}/agreement', [\App\Http\Controllers\V2\Admin\AccountAgreementController::class, 'store'])->whereNumber('user')->name('users.agreement.store');
        Route::post('users/{user}/agreement/renew', [\App\Http\Controllers\V2\Admin\AccountAgreementController::class, 'renew'])->whereNumber('user')->name('users.agreement.renew');
        Route::post('users/{user}/agreement/end', [\App\Http\Controllers\V2\Admin\AccountAgreementController::class, 'end'])->whereNumber('user')->name('users.agreement.end');
        Route::post('agreements/{agreement}', [\App\Http\Controllers\V2\Admin\AccountAgreementController::class, 'update'])->whereNumber('agreement')->name('agreements.update');
        Route::get('agreements/{agreement}/document', [\App\Http\Controllers\V2\Admin\AccountAgreementController::class, 'document'])->whereNumber('agreement')->name('agreements.document');
        Route::post('agreements/popup-seen', [\App\Http\Controllers\V2\Admin\AccountAgreementController::class, 'seen'])->name('agreements.popup-seen');
    });

/* W81 MIXXTUNE_PANEL_ACCESS: default sidebar tabs per role (Super Admin) */
Route::middleware(['auth', 'verified'])
    ->prefix('admin')
    ->name('v2.admin.')
    ->group(function () {
        Route::get('panel-access', [\App\Http\Controllers\V2\Admin\PanelAccessController::class, 'index'])->name('panel-access.index');
        Route::put('panel-access', [\App\Http\Controllers\V2\Admin\PanelAccessController::class, 'update'])->middleware('throttle:30,1')->name('panel-access.update');
    });

/* W121 MIXXTUNE_WEBSITE_HOMEPAGE + MIXXTUNE_WEBSITE_JOIN: Website -> Homepage / Join Requests (Super Admin; checked in the controller) */
Route::middleware(['auth', 'verified'])
    ->prefix('admin')
    ->name('v2.admin.website.')
    ->group(function () {
        Route::get('website', [\App\Http\Controllers\V2\Admin\WebsiteController::class, 'homepage'])->name('homepage');
        Route::post('website', [\App\Http\Controllers\V2\Admin\WebsiteController::class, 'publish'])->middleware('throttle:20,1,website-publish')->name('publish');
        Route::get('join-requests', [\App\Http\Controllers\V2\Admin\WebsiteController::class, 'requests'])->name('join-requests');
        Route::post('join-requests/{joinRequest}', [\App\Http\Controllers\V2\Admin\WebsiteController::class, 'update'])->whereNumber('joinRequest')->middleware('throttle:60,1,join-update')->name('join-requests.update');
        Route::post('join-requests/{joinRequest}/notes', [\App\Http\Controllers\V2\Admin\WebsiteController::class, 'note'])->whereNumber('joinRequest')->middleware('throttle:60,1,join-note')->name('join-requests.note');
    });

/* W87 MIXXTUNE_BACKGROUND_WAV_UPLOAD: the WAV uploads while the track details are filled */
Route::middleware(['auth', 'verified'])
    ->post(
        '/releases/{release}/audio-uploads',
        [\App\Http\Controllers\V2\ReleaseTrackController::class, 'uploadAudio']
    )
    ->middleware('throttle:30,1')
    ->name('v2.release-tracks.audio-upload');

/*
| W92 MIXXTUNE_NO_V2_IN_URLS
| Addresses no longer contain /v2. Old links and bookmarks (/v2/...) still
| work: they are sent to the same address without /v2 (308 keeps POST data).
*/
Route::any('v2/{path?}', function (\Illuminate\Http\Request $request, ?string $path = null) {
    $target = '/'.ltrim((string) $path, '/');
    $query = $request->getQueryString();

    return redirect($target.($query ? '?'.$query : ''), $request->isMethod('GET') || $request->isMethod('HEAD') ? 301 : 308);
})->where('path', '.*')->name('legacy.v2-redirect');

/* W204 MIXXTUNE_PENDING_WORK: JSON behind the dashboard "Pending work" pop-up (Super Admin + Manager) */
Route::middleware(['auth', 'verified'])
    ->get('/admin/pending-work', [\App\Http\Controllers\V2\Admin\PendingWorkController::class, 'index'])
    ->name('v2.admin.pending-work');
/* W233: the Super Admin's on/off switch for that pop-up */
Route::middleware(['auth', 'verified', 'throttle:20,1'])
    ->post('/admin/pending-work/setting', [\App\Http\Controllers\V2\Admin\PendingWorkController::class, 'setting'])
    ->name('v2.admin.pending-work.setting');

/* W221: Distributors - Super Admin makes / lists / switches them; the distributor edits his own brand */
Route::middleware(['auth', 'verified', 'role:super_admin'])->prefix('super-admin')->group(function () {
    Route::get('/distributors', [\App\Http\Controllers\V2\Admin\DistributorAdminController::class, 'index'])->name('v2.admin.distributors.index');
    Route::post('/distributors', [\App\Http\Controllers\V2\Admin\DistributorAdminController::class, 'store'])->middleware('throttle:20,1,distributors')->name('v2.admin.distributors.store');
    Route::post('/distributors/{distributor}', [\App\Http\Controllers\V2\Admin\DistributorAdminController::class, 'update'])->whereNumber('distributor')->middleware('throttle:30,1,distributors')->name('v2.admin.distributors.update');
    /* W228: Super Admin's controls over one distributor */
    Route::post('/distributors/{distributor}/limits', [\App\Http\Controllers\V2\Admin\DistributorControlController::class, 'limits'])->whereNumber('distributor')->middleware('throttle:30,1,distributors')->name('v2.admin.distributors.limits');
    Route::post('/distributors/{distributor}/hold', [\App\Http\Controllers\V2\Admin\DistributorControlController::class, 'hold'])->whereNumber('distributor')->middleware('throttle:20,1,distributors')->name('v2.admin.distributors.hold');
    Route::post('/distributors/{distributor}/manager', [\App\Http\Controllers\V2\Admin\DistributorControlController::class, 'manager'])->whereNumber('distributor')->middleware('throttle:30,1,distributors')->name('v2.admin.distributors.manager');
    Route::post('/distributors/{distributor}/agreement', [\App\Http\Controllers\V2\Admin\DistributorControlController::class, 'agreement'])->whereNumber('distributor')->middleware('throttle:10,1,distributors')->name('v2.admin.distributors.agreement');
    Route::get('/distributors/{distributor}/agreement', [\App\Http\Controllers\V2\Admin\DistributorControlController::class, 'agreementDownload'])->whereNumber('distributor')->name('v2.admin.distributors.agreement.download');
});
Route::middleware(['auth', 'role:label'])->prefix('label')->group(function () {
    Route::get('/distributor/brand', [\App\Http\Controllers\V2\DistributorBrandController::class, 'show'])->name('v2.distributor.brand');
    Route::post('/distributor/brand', [\App\Http\Controllers\V2\DistributorBrandController::class, 'save'])->middleware('throttle:20,1,distributor-brand')->name('v2.distributor.brand.save');
    /* W223: the distributor's sub-labels (own login + share) */
    Route::get('/distributor/sub-labels', [\App\Http\Controllers\V2\DistributorSubLabelController::class, 'index'])->name('v2.distributor.sub-labels');
    Route::post('/distributor/sub-labels', [\App\Http\Controllers\V2\DistributorSubLabelController::class, 'store'])->middleware('throttle:15,1,distributor-sublabels')->name('v2.distributor.sub-labels.store');
    Route::post('/distributor/sub-labels/{label}/share', [\App\Http\Controllers\V2\DistributorSubLabelController::class, 'share'])->whereNumber('label')->middleware('throttle:20,1,distributor-sublabels')->name('v2.distributor.sub-labels.share');
    Route::post('/distributor/sub-labels/{label}/resend', [\App\Http\Controllers\V2\DistributorSubLabelController::class, 'resend'])->whereNumber('label')->middleware('throttle:6,1,distributor-sublabels-mail')->name('v2.distributor.sub-labels.resend');
    /* W224: the distributor approves his sub-labels' releases before Mixx Tune reviews them */
    Route::get('/distributor/review', [\App\Http\Controllers\V2\DistributorReviewController::class, 'index'])->name('v2.distributor.review');
    /* W226: money inside the tree - the distributor's payout register, the sub-label's own earnings */
    Route::get('/distributor/payouts', [\App\Http\Controllers\V2\DistributorPayoutController::class, 'index'])->name('v2.distributor.payouts');
    /* W229: the distributor's whole tree on one page + a notice to his sub-labels */
    Route::get('/distributor/network', [\App\Http\Controllers\V2\DistributorNetworkController::class, 'index'])->name('v2.distributor.network');
    /* W237: the distributor opens a sub-label's panel (view only) and comes back */
    Route::post('/distributor/sub-labels/{label}/view', [\App\Http\Controllers\V2\DistributorViewController::class, 'start'])->whereNumber('label')->middleware('throttle:20,1,distributor-view')->name('v2.distributor.view.start');
    Route::post('/distributor/view/stop', [\App\Http\Controllers\V2\DistributorViewController::class, 'stop'])->name('v2.distributor.view.stop');
    /* W234: the distributor's own support desk for his sub-labels */
    Route::get('/distributor/tickets', [\App\Http\Controllers\V2\DistributorTicketController::class, 'index'])->name('v2.distributor.tickets');
    Route::get('/distributor/tickets/{ticket}', [\App\Http\Controllers\V2\DistributorTicketController::class, 'show'])->whereNumber('ticket')->name('v2.distributor.tickets.show');
    Route::post('/distributor/tickets/{ticket}/reply', [\App\Http\Controllers\V2\DistributorTicketController::class, 'reply'])->whereNumber('ticket')->middleware('throttle:30,1,distributor-tickets')->name('v2.distributor.tickets.reply');
    Route::post('/distributor/network/notice', [\App\Http\Controllers\V2\DistributorNetworkController::class, 'notice'])->middleware('throttle:6,1,distributor-notice')->name('v2.distributor.network.notice');
    Route::post('/distributor/payouts', [\App\Http\Controllers\V2\DistributorPayoutController::class, 'store'])->middleware('throttle:30,1,distributor-payouts')->name('v2.distributor.payouts.store');
    Route::post('/distributor/payouts/{payment}/cancel', [\App\Http\Controllers\V2\DistributorPayoutController::class, 'cancel'])->whereNumber('payment')->middleware('throttle:30,1,distributor-payouts')->name('v2.distributor.payouts.cancel');
    Route::get('/my-earnings', [\App\Http\Controllers\V2\SubLabelEarningsController::class, 'index'])->name('v2.sub-label.earnings');
    Route::get('/my-earnings/export', [\App\Http\Controllers\V2\SubLabelEarningsController::class, 'export'])->middleware('throttle:20,1,sub-label-earnings')->name('v2.sub-label.earnings.export');
    Route::post('/distributor/review/{review}', [\App\Http\Controllers\V2\DistributorReviewController::class, 'decide'])->whereNumber('review')->middleware('throttle:60,1,distributor-review')->name('v2.distributor.review.decide');
});


/* W238 MIXXTUNE_PROMO_KIT: the public listen page of a live release (no login) */
Route::get('/r/{code}', [\App\Http\Controllers\V2\PublicShareController::class, 'show'])
    ->where('code', '[a-z0-9]{8,16}')->middleware('throttle:120,1')->name('v2.share.show');
Route::get('/r/{code}/poster', [\App\Http\Controllers\V2\PublicShareController::class, 'poster'])
    ->where('code', '[a-z0-9]{8,16}')->middleware('throttle:240,1')->name('v2.share.poster');
/* W238: the owner's "Promo kit" screen of a release */
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/releases/{release}/promo', [\App\Http\Controllers\V2\ReleasePromoController::class, 'show'])->whereNumber('release')->name('v2.releases.promo');
    Route::get('/releases/{release}/promo/poster', [\App\Http\Controllers\V2\ReleasePromoController::class, 'poster'])->whereNumber('release')->name('v2.releases.promo.poster');
    Route::post('/releases/{release}/promo', [\App\Http\Controllers\V2\ReleasePromoController::class, 'save'])->whereNumber('release')->middleware('throttle:30,1,release-promo')->name('v2.releases.promo.save');
});


/* W239 MIXXTUNE_LIVE_LINKS_AGENT: staff screen of the agent (role checked in the controller) */
Route::middleware(['auth', 'verified'])->prefix('admin/promo-agent')->group(function () {
    Route::get('/', [\App\Http\Controllers\V2\Admin\PromoAgentController::class, 'index'])->name('v2.admin.promo-agent');
    Route::post('/toggle', [\App\Http\Controllers\V2\Admin\PromoAgentController::class, 'toggle'])->middleware('throttle:20,1')->name('v2.admin.promo-agent.toggle');
    Route::post('/keys', [\App\Http\Controllers\V2\Admin\PromoAgentController::class, 'keys'])->middleware('throttle:20,1')->name('v2.admin.promo-agent.keys');
    Route::post('/older', [\App\Http\Controllers\V2\Admin\PromoAgentController::class, 'older'])->middleware('throttle:20,1')->name('v2.admin.promo-agent.older'); /* W245 */
    Route::post('/{release}/check', [\App\Http\Controllers\V2\Admin\PromoAgentController::class, 'check'])->whereNumber('release')->middleware('throttle:30,1,promo-agent-check')->name('v2.admin.promo-agent.check');
    Route::post('/{release}/sent', [\App\Http\Controllers\V2\Admin\PromoAgentController::class, 'sent'])->whereNumber('release')->name('v2.admin.promo-agent.sent');
});

/* W241 MIXXTUNE_PROMOTION: the Promotion menu (roles and circles are checked in the controller) */
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/promotion/promo-kit', [\App\Http\Controllers\V2\PromotionController::class, 'promoKit'])->name('v2.promotion.promo-kit');
    Route::get('/promotion/services', [\App\Http\Controllers\V2\PromotionController::class, 'services'])->name('v2.promotion.services');
    Route::post('/promotion/services/request', [\App\Http\Controllers\V2\PromotionController::class, 'send'])->middleware('throttle:10,1,promotion-request')->name('v2.promotion.services.request');
    Route::get('/admin/promotion/requests', [\App\Http\Controllers\V2\PromotionController::class, 'requests'])->name('v2.admin.promotion.requests');
    Route::post('/admin/promotion/requests/{promotionRequest}', [\App\Http\Controllers\V2\PromotionController::class, 'reply'])->whereNumber('promotionRequest')->middleware('throttle:60,1')->name('v2.admin.promotion.requests.reply');
    Route::get('/admin/promotion/packages', [\App\Http\Controllers\V2\PromotionController::class, 'packages'])->name('v2.admin.promotion.packages');
    Route::post('/admin/promotion/packages', [\App\Http\Controllers\V2\PromotionController::class, 'savePackage'])->middleware('throttle:60,1')->name('v2.admin.promotion.packages.save');
});

/* W247 MIXXTUNE_WORK_STATION: work.mixxtune.com (also /work here) - who may do what is checked in the controller */
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/work', [\App\Http\Controllers\V2\Work\WorkController::class, 'index'])->name('v2.work.index');
    Route::get('/work/fresh', [\App\Http\Controllers\V2\Work\WorkController::class, 'fresh'])->middleware('throttle:120,1,work-fresh')->name('v2.work.fresh');
    Route::post('/work/steps/{step}/done', [\App\Http\Controllers\V2\Work\WorkController::class, 'done'])->whereNumber('step')->middleware('throttle:120,1')->name('v2.work.steps.done');
    Route::post('/work/steps/{step}/pending', [\App\Http\Controllers\V2\Work\WorkController::class, 'pending'])->whereNumber('step')->middleware('throttle:120,1')->name('v2.work.steps.pending');
    Route::post('/work/steps/{step}/still-claimed', [\App\Http\Controllers\V2\Work\WorkController::class, 'stillClaimed'])->whereNumber('step')->middleware('throttle:120,1')->name('v2.work.steps.still-claimed');
    Route::get('/work/board', [\App\Http\Controllers\V2\Work\WorkController::class, 'board'])->name('v2.work.board');
    Route::post('/work/jobs', [\App\Http\Controllers\V2\Work\WorkController::class, 'storeJob'])->middleware('throttle:120,1')->name('v2.work.jobs.store');
    Route::post('/work/jobs/{job}/cancel', [\App\Http\Controllers\V2\Work\WorkController::class, 'cancelJob'])->whereNumber('job')->name('v2.work.jobs.cancel');
    Route::post('/work/jobs/{job}/claim-date', [\App\Http\Controllers\V2\Work\WorkController::class, 'claimDate'])->whereNumber('job')->name('v2.work.jobs.claim-date');
    Route::get('/work/channels', [\App\Http\Controllers\V2\Work\WorkController::class, 'channels'])->name('v2.work.channels');
    Route::post('/work/channels', [\App\Http\Controllers\V2\Work\WorkController::class, 'saveChannel'])->middleware('throttle:60,1')->name('v2.work.channels.save');
    Route::post('/work/channels/{channel}/staff', [\App\Http\Controllers\V2\Work\WorkController::class, 'addStaff'])->whereNumber('channel')->name('v2.work.channels.staff.add');
    Route::post('/work/channels/{channel}/staff/{seat}/remove', [\App\Http\Controllers\V2\Work\WorkController::class, 'removeStaff'])->whereNumber('channel')->whereNumber('seat')->name('v2.work.channels.staff.remove');
});

/* W249 MIXXTUNE_OFFICE_STAFF_REMOVE: Super Admin switches a staff member off / on, or deletes them from the office */
Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('/office/admin/staff/{user}/active', [\App\Http\Controllers\V2\Office\OfficeAdminController::class, 'setStaffActive'])->whereNumber('user')->middleware('throttle:60,1')->name('v2.office.admin.staff.active');
    Route::post('/office/admin/staff/{user}/remove', [\App\Http\Controllers\V2\Office\OfficeAdminController::class, 'removeStaff'])->whereNumber('user')->middleware('throttle:30,1')->name('v2.office.admin.staff.remove');
});

/* W250 MIXXTUNE_OFFICE_STAFF_INVITE: Super Admin e-mails a staff invitation, or changes name / e-mail / phone */
Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('/office/admin/staff/{user}/invite', [\App\Http\Controllers\V2\Office\OfficeAdminController::class, 'inviteStaff'])->whereNumber('user')->middleware('throttle:20,1,office-staff-invite')->name('v2.office.admin.staff.invite');
    Route::post('/office/admin/staff/{user}/update', [\App\Http\Controllers\V2\Office\OfficeAdminController::class, 'updateStaff'])->whereNumber('user')->middleware('throttle:60,1')->name('v2.office.admin.staff.update');
});

/* W251 MIXXTUNE_WORK_CLOCK: the staff work clock (beats from the open page) and the Super Admin's day view */
Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('/office/activity', [\App\Http\Controllers\V2\Office\WorkClockController::class, 'beat'])->middleware('throttle:240,1,office-activity')->name('v2.office.activity');
    Route::get('/office/admin/worktime', [\App\Http\Controllers\V2\Office\WorkClockController::class, 'index'])->name('v2.office.admin.worktime');
    Route::post('/office/admin/worktime/target', [\App\Http\Controllers\V2\Office\WorkClockController::class, 'target'])->middleware('throttle:30,1')->name('v2.office.admin.worktime.target');
});

/* W253 MIXXTUNE_WORK_CLOCK: the Super Admin sets the lunch break for everybody */
Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('/office/admin/worktime/lunch', [\App\Http\Controllers\V2\Office\WorkClockController::class, 'lunch'])->middleware('throttle:30,1')->name('v2.office.admin.worktime.lunch');
});

/* W254 MIXXTUNE_WORK_CLOCK: office hours for each day of the week */
Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('/office/admin/worktime/week', [\App\Http\Controllers\V2\Office\WorkClockController::class, 'week'])->middleware('throttle:30,1')->name('v2.office.admin.worktime.week');
});

/* W279 MIXXTUNE_PAYOUT_DESK: chosen office staff see approved payouts and enter the bank reference */
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/office/payouts', [\App\Http\Controllers\V2\Office\PayoutDeskController::class, 'index'])->name('v2.office.payouts.index');
    Route::post('/office/payouts/{withdrawal}/paid', [\App\Http\Controllers\V2\Office\PayoutDeskController::class, 'paid'])->whereNumber('withdrawal')->middleware('throttle:30,1,office-payout-paid')->name('v2.office.payouts.paid');
    Route::post('/office/admin/staff/{user}/payout-desk', [\App\Http\Controllers\V2\Office\OfficeAdminController::class, 'setPayoutDesk'])->whereNumber('user')->middleware('throttle:30,1')->name('v2.office.admin.staff.payout-desk');
});
