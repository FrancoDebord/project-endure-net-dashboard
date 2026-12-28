<?php

use App\Http\Controllers\AcceptabiliteController;
use App\Http\Controllers\AccumulationMiiController;
use App\Http\Controllers\AdverseEventsSelectionController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CohortBSelectionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GpsExportController;
use App\Http\Controllers\InspectionController;
use App\Http\Controllers\QueriesController;
use App\Http\Controllers\RapportAgentsController;
use App\Http\Controllers\RapportBrasController;
use App\Http\Controllers\SuiviCohorteController;
use Illuminate\Support\Facades\Route;

// Auth routes (guest only)
Route::middleware('guest')->group(function () {
    Route::get('/login',          [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login',         [AuthController::class, 'login']);
    Route::get('/auth/microsoft', [AuthController::class, 'redirectToMicrosoft'])->name('auth.microsoft');
    Route::get('/auth/microsoft/callback', [AuthController::class, 'handleMicrosoftCallback'])->name('auth.microsoft.callback');
    Route::get('/forgot-password',[AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password',[AuthController::class, 'sendResetLink'])->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password',[AuthController::class, 'resetPassword'])->name('password.update');
});

Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Protected routes
Route::middleware('auth')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/tableau/{slug}', [DashboardController::class, 'index'])->name('dashboard.page');
    Route::post('/dashboard/warm', [DashboardController::class, 'warmCache'])->name('dashboard.warm');
    Route::get('/dashboard/section/{tab}', [DashboardController::class, 'section'])->name('dashboard.section');
    Route::post('/cache/clear', [DashboardController::class, 'clearCache'])->name('cache.clear');
    Route::get('/queries', [QueriesController::class, 'index'])->name('queries');
    Route::post('/queries/refresh', [QueriesController::class, 'refresh'])->name('queries.refresh');
    Route::get('/queries/pdf', [QueriesController::class, 'exportPdf'])->name('queries.pdf');
    Route::get('/distribution/pdf', [DashboardController::class, 'exportDistributionPdf'])->name('distribution.pdf');
    Route::get('/baseline/old-nets/csv', [DashboardController::class, 'exportOldNetsHouseholdsCsv'])->name('baseline.oldnets.csv');
    Route::get('/baseline/no-old-nets/csv', [DashboardController::class, 'exportNoOldNetsHouseholdsCsv'])->name('baseline.nooldnets.csv');
    Route::get('/dashboard/flow-diagram', [DashboardController::class, 'downloadFlowDiagram'])->name('dashboard.flow');
    Route::get('/distribution/resume/pdf', [DashboardController::class, 'exportDistributionResumePdf'])->name('distribution.resume.pdf');
    Route::get('/rapport/pdf', [DashboardController::class, 'exportRapportPdf'])->name('rapport.pdf');
    Route::post('/performance/pdf', [DashboardController::class, 'exportPerformancePdf'])->name('performance.pdf');
    Route::get('/gps-export',  [GpsExportController::class, 'index'])->name('gps.export');
    Route::post('/gps-export', [GpsExportController::class, 'export'])->name('gps.export.download');

    // Suivi Cohortes A et B : suivi individuel des ménages + listes PDF par DAG
    Route::get('/suivi-a/menages',     [SuiviCohorteController::class, 'index'])->defaults('cohort', 'a')->name('suivi-a.menages');
    Route::get('/suivi-a/menages/pdf', [SuiviCohorteController::class, 'pdf'])->defaults('cohort', 'a')->name('suivi-a.menages.pdf');
    Route::get('/suivi-a/graphiques',  [SuiviCohorteController::class, 'charts'])->defaults('cohort', 'a')->name('suivi-a.graphiques');
    Route::get('/suivi-b/menages',     [SuiviCohorteController::class, 'index'])->defaults('cohort', 'b')->name('suivi-b.menages');
    Route::get('/suivi-b/menages/pdf', [SuiviCohorteController::class, 'pdf'])->defaults('cohort', 'b')->name('suivi-b.menages.pdf');
    Route::get('/suivi-b/graphiques',  [SuiviCohorteController::class, 'charts'])->defaults('cohort', 'b')->name('suivi-b.graphiques');

    // Cohorte B — sélection aléatoire des ménages pour le prélèvement des moustiquaires
    Route::get('/cohorte-b/selection',                    [CohortBSelectionController::class, 'index'])->name('cb.selection.index');
    Route::get('/cohorte-b/selection/pdf',                [CohortBSelectionController::class, 'pdf'])->name('cb.selection.pdf');
    Route::get('/cohorte-b/selection/retirees',           [CohortBSelectionController::class, 'withdrawn'])->name('cb.selection.withdrawn');
    Route::get('/cohorte-b/selection/print',              [CohortBSelectionController::class, 'print'])->name('cb.selection.print');
    Route::post('/cohorte-b/selection/draw',              [CohortBSelectionController::class, 'draw'])->name('cb.selection.draw');
    Route::post('/cohorte-b/selection/targeted',          [CohortBSelectionController::class, 'drawTargeted'])->name('cb.selection.targeted');
    Route::post('/cohorte-b/selection/attach',            [CohortBSelectionController::class, 'attach'])->name('cb.selection.attach');
    Route::post('/cohorte-b/selection/complete',         [CohortBSelectionController::class, 'complete'])->name('cb.selection.complete');
    Route::post('/cohorte-b/selection/release',           [CohortBSelectionController::class, 'release'])->name('cb.selection.release');
    Route::post('/cohorte-b/selection/lock',              [CohortBSelectionController::class, 'lock'])->name('cb.selection.lock');
    Route::post('/cohorte-b/selection/reset',             [CohortBSelectionController::class, 'reset'])->name('cb.selection.reset');
    Route::get('/cohorte-b/selection/draws/{draw}/csv',     [CohortBSelectionController::class, 'exportDraw'])->whereNumber('draw')->name('cb.selection.draw-csv');
    Route::post('/cohorte-b/selection/{row}/release',     [CohortBSelectionController::class, 'releaseOne'])->whereNumber('row')->name('cb.selection.release-one');
    Route::post('/cohorte-b/selection/{row}/replace',     [CohortBSelectionController::class, 'replaceOne'])->whereNumber('row')->name('cb.selection.replace-one');

    // Suivi 6 mois — rapport d'activité des agents de terrain (journalier ou par période)
    Route::get('/suivi-6-mois/rapport-agents', [RapportAgentsController::class, 'show'])->name('suivi6.rapport-agents');
    // Suivis A et B — rapport d'activité journalier par binôme (tablette), PDF par tablette
    Route::get('/suivis/rapport-tablettes',        [\App\Http\Controllers\RapportTablettesController::class, 'index'])->name('suivis.rapport-tablettes');
    Route::get('/suivis/rapport-tablettes/pdf',    [\App\Http\Controllers\RapportTablettesController::class, 'pdf'])->name('suivis.rapport-tablettes.pdf');
    Route::get('/suivi-6-mois/rapport-synthese', [RapportAgentsController::class, 'synthese'])->name('suivi6.rapport-synthese');

    // Suivi 6 mois — formulaire Kobo « Accumulation, stockage et utilisation des MII »
    Route::get('/accumulation-mii',                          [AccumulationMiiController::class, 'index'])->name('accumulation.index');
    Route::get('/accumulation-mii/verbatims',                [AccumulationMiiController::class, 'verbatims'])->name('accumulation.verbatims');
    Route::get('/accumulation-mii/ouvertes/question',        [AccumulationMiiController::class, 'openQuestion'])->name('accumulation.open-question');
    Route::get('/accumulation-mii/ouvertes/recherche',       [AccumulationMiiController::class, 'openSearch'])->name('accumulation.open-search');
    Route::get('/accumulation-mii/pdf',                      [AccumulationMiiController::class, 'pdf'])->name('accumulation.pdf');
    Route::get('/accumulation-mii/photo/{submission}/{field}', [AccumulationMiiController::class, 'photo'])
        ->whereNumber('submission')->name('accumulation.photo');

    // Rapport par bras
    Route::get('/rapport/bras',     [RapportBrasController::class, 'index'])->name('rapport.bras');
    Route::get('/rapport/bras/pdf', [RapportBrasController::class, 'pdf'])->name('rapport.bras.pdf');

    // Inspections KoboToolbox
    Route::get('/inspections',                    [InspectionController::class, 'index'])->name('inspections');
    Route::get('/inspections/export',             [InspectionController::class, 'export'])->name('inspections.export');
    Route::get('/inspections/charts/excel',       [InspectionController::class, 'exportChartsExcel'])->name('inspections.charts.excel');
    Route::post('/inspections/refresh',           [InspectionController::class, 'clearCache'])->name('inspections.refresh');

    // Documentation
    Route::get('/docs', fn() => view('docs'))->name('docs');

    // Acceptabilité (Cohorte A — UA + AE tracking)
    Route::get('/acceptabilite',                    [AcceptabiliteController::class, 'index'])->name('acceptabilite.index');
    Route::get('/acceptabilite/pdf',                [AcceptabiliteController::class, 'pdf'])->name('acceptabilite.pdf');
    Route::get('/acceptabilite/rapport-journalier', [AcceptabiliteController::class, 'rapportJournalierPdf'])->name('acceptabilite.rapport.pdf');

    // Sélection AE (tirage aléatoire stratifié)
    Route::get('/adverse-events/selection',              [AdverseEventsSelectionController::class, 'index'])->name('ae.selection.index');
    Route::post('/adverse-events/selection/select',      [AdverseEventsSelectionController::class, 'select'])->name('ae.selection.select');
    Route::post('/adverse-events/selection/add-more',    [AdverseEventsSelectionController::class, 'addMore'])->name('ae.selection.add-more');
    Route::post('/adverse-events/selection/reset',       [AdverseEventsSelectionController::class, 'reset'])->name('ae.selection.reset');
    Route::post('/adverse-events/selection/{id}/toggle', [AdverseEventsSelectionController::class, 'toggleCompleted'])->name('ae.selection.toggle');
    Route::get('/adverse-events/selection/excel',        [AdverseEventsSelectionController::class, 'exportExcel'])->name('ae.selection.excel');
    Route::get('/adverse-events/selection/pdf',          [AdverseEventsSelectionController::class, 'exportPdf'])->name('ae.selection.pdf');
});
