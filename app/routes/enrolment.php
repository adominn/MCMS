<?php

use App\Modules\Enrolment\EnrolmentController;
use App\Modules\Enrolment\LearnerMcController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:student'])->group(function () {
    Route::get('/my-learning', [LearnerMcController::class, 'index'])->name('my-learning');
    Route::get('/my-learning/{enrolment}', [LearnerMcController::class, 'show'])->whereNumber('enrolment')->name('my-learning.show');

    Route::get('/register/{offering}', [EnrolmentController::class, 'wizard'])->whereNumber('offering')->name('register');
    Route::post('/register/{offering}/eligibility', [EnrolmentController::class, 'eligibility'])->whereNumber('offering')->name('register.eligibility');
    Route::post('/register/{offering}/acknowledge', [EnrolmentController::class, 'acknowledge'])->whereNumber('offering')->name('register.acknowledge');
    Route::post('/register/{offering}/pay', [EnrolmentController::class, 'pay'])->whereNumber('offering')->name('register.pay');

    Route::get('/enrolments', fn () => redirect()->route('my-learning'))->name('enrolments');
    Route::get('/enrolments/{id}', function (\Illuminate\Http\Request $request, int $id) {
        $owner = \Illuminate\Support\Facades\DB::table('enrolments')->where('id', $id)->value('user_id');
        abort_unless($owner !== null, 404);
        abort_unless((int) $owner === (int) $request->user()->id, 403);

        return redirect()->route('my-learning.show', ['enrolment' => $id, 'tab' => 'overview']);
    })->whereNumber('id')->name('enrolments.show');
    Route::post('/enrolments/{id}/withdraw', [EnrolmentController::class, 'withdraw'])->whereNumber('id')->name('enrolments.withdraw');
    Route::get('/enrolments/{id}/receipt', [EnrolmentController::class, 'receipt'])->whereNumber('id')->name('enrolments.receipt');
    Route::get('/enrolments/{id}/confirmation', [EnrolmentController::class, 'confirmation'])->whereNumber('id')->name('enrolments.confirmation');
});
