<?php

use App\Modules\Assessment\ResultsController;
use App\Modules\Learning\UcredsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:codl_admin'])->prefix('admin/ucreds')->group(function () {
    Route::get('/courses', [UcredsController::class, 'courses'])->name('ucreds.courses');
    Route::get('/', [UcredsController::class, 'index']);
    Route::get('/export/{offering}', [UcredsController::class, 'export'])->whereNumber('offering');
    Route::get('/export/{offering}/manifest', [UcredsController::class, 'exportManifest'])->whereNumber('offering');
    Route::post('/check', [UcredsController::class, 'check']);
    Route::get('/imports/{id}', [UcredsController::class, 'report'])->whereNumber('id');
    Route::post('/imports/{id}/stage', [UcredsController::class, 'stage'])->whereNumber('id');
    Route::get('/imports/{id}/errors.csv', [UcredsController::class, 'errors'])->whereNumber('id');
});

Route::middleware(['auth', 'role:lecturer,codl_admin'])->prefix('ucreds')->group(function () {
    Route::get('/', [UcredsController::class, 'index'])->name('ucreds');
    Route::get('/export/{offering}', [UcredsController::class, 'export'])->whereNumber('offering')->name('ucreds.export');
    Route::get('/export/{offering}/manifest', [UcredsController::class, 'exportManifest'])->whereNumber('offering')->name('ucreds.export.manifest');
    Route::post('/check', [UcredsController::class, 'check'])->name('ucreds.check');
    Route::get('/imports/{id}', [UcredsController::class, 'report'])->whereNumber('id')->name('ucreds.report');
    Route::post('/imports/{id}/stage', [UcredsController::class, 'stage'])->whereNumber('id')->name('ucreds.stage');
    Route::get('/imports/{id}/errors.csv', [UcredsController::class, 'errors'])->whereNumber('id')->name('ucreds.errors');
});

Route::middleware(['auth', 'role:lecturer,codl_admin'])->group(function () {
    Route::post('/results/{result}/change', [ResultsController::class, 'requestChange'])->whereNumber('result')->name('results.change');
});

Route::middleware(['auth', 'role:deputy_dean,ptj_authority'])->prefix('results')->group(function () {
    Route::get('/', [ResultsController::class, 'index'])->name('results');
    Route::get('/{id}', fn (int $id) => redirect()->route('offerings.marks', $id))->whereNumber('id')->name('results.verify');
    Route::post('/{id}/cases/{case}/resolve', [ResultsController::class, 'resolveCase'])->whereNumber(['id', 'case'])->name('results.case');
    Route::post('/{id}/changes/{change}', [ResultsController::class, 'decideChange'])->whereNumber(['id', 'change'])->name('results.decide');
});

Route::middleware(['auth', 'role:student'])->prefix('my-results')->group(function () {
    Route::get('/', fn () => redirect()->route('my-learning', ['status' => 'in_progress,awaiting_marks,results_received']))->name('results.mine');
    Route::get('/{id}', function (\Illuminate\Http\Request $request, int $id) {
        $owner = \Illuminate\Support\Facades\DB::table('enrolments')->where('id', $id)->value('user_id');
        abort_unless($owner !== null, 404);
        abort_unless((int) $owner === (int) $request->user()->id, 403);

        return redirect()->route('my-learning.show', ['enrolment' => $id, 'tab' => 'results']);
    })->whereNumber('id')->name('results.mine.show');
});
