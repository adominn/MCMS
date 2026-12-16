<?php

use App\Modules\Curriculum\ProposalController;
use Illuminate\Support\Facades\Route;

Route::get('/proposals/{id}/print', [ProposalController::class, 'print'])->whereNumber('id')->middleware(['auth', 'role:lecturer,deputy_dean,ptj_authority,codl_admin,academic_authority,qa_officer'])->name('proposals.print');
Route::get('/proposals/{id}/evidence/{filename}', [ProposalController::class, 'evidence'])->whereNumber('id')->middleware(['auth', 'role:lecturer,reviewer,industry_expert,deputy_dean,ptj_authority,codl_admin,academic_authority,qa_officer'])->name('proposals.evidence');
Route::get('/proposals/{id}/industry-evidence/{doc}', [ProposalController::class, 'downloadIndustryEvidence'])->whereNumber(['id', 'doc'])->middleware(['auth', 'role:lecturer,reviewer,industry_expert,deputy_dean,ptj_authority,codl_admin,academic_authority,qa_officer'])->name('proposals.industry-evidence.file');

Route::middleware(['auth', 'role:lecturer'])->prefix('proposals')->group(function () {
    Route::get('/', function (\Illuminate\Http\Request $request) {
        if ($request->boolean('legacy')) {
            return app(ProposalController::class)->index($request);
        }

        return redirect()->route('mcs', ['status' => 'draft,returned,submitted,in_review,endorsed,codl_verified']);
    })->name('proposals');
    Route::get('/new', [ProposalController::class, 'wizard'])->name('proposals.new');
    Route::post('/', [ProposalController::class, 'create'])->name('proposals.create');
    Route::get('/{id}', [ProposalController::class, 'show'])->whereNumber('id')->name('proposals.show');
    Route::post('/{id}/submit', [ProposalController::class, 'submit'])->whereNumber('id')->name('proposals.submit');
    Route::post('/{id}/category', [ProposalController::class, 'updateCategory'])->whereNumber('id')->name('proposals.category');
    Route::post('/{id}/industry-evidence', [ProposalController::class, 'storeIndustryEvidence'])->whereNumber('id')->name('proposals.industry-evidence.store');
    Route::delete('/{id}/industry-evidence/{doc}', [ProposalController::class, 'destroyIndustryEvidence'])->whereNumber(['id', 'doc'])->name('proposals.industry-evidence.destroy');
    Route::post('/{id}/{tab}', [ProposalController::class, 'save'])->whereNumber('id')->name('proposals.save');
    Route::delete('/{id}', [ProposalController::class, 'destroy'])->whereNumber('id')->name('proposals.destroy');
});
