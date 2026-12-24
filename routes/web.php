<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\ClosureController;
use App\Http\Controllers\Admin\FineWaiverController;
use App\Http\Controllers\Admin\MemberTypeController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\CatalogueController;
use App\Http\Controllers\HoldController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LoanRenewalController;
use App\Http\Controllers\Member\NoticeController;
use App\Http\Controllers\Member\PortalController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\Staff\AccountController;
use App\Http\Controllers\Staff\CopyController;
use App\Http\Controllers\Staff\DeskController;
use App\Http\Controllers\Staff\FinePaymentController;
use App\Http\Controllers\Staff\HoldShelfController;
use App\Http\Controllers\Staff\MemberController;
use App\Http\Controllers\Staff\OverdueController;
use App\Http\Controllers\Staff\OverviewController;
use App\Http\Controllers\Staff\TitleController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'welcome'])->name('home');

Route::middleware(['auth', 'throttle:changes'])->group(function () {
    Route::get('dashboard', [HomeController::class, 'dashboard'])->name('dashboard');

    // Everyone signed in: the catalogue, renewals and holds (services check whose they are).
    Route::get('search', SearchController::class)->name('search');
    Route::get('catalogue', [CatalogueController::class, 'index'])->name('catalogue.index');
    Route::get('catalogue/{title}', [CatalogueController::class, 'show'])->name('catalogue.show');
    Route::post('loans/{loan}/renew', LoanRenewalController::class)->name('loans.renew');
    Route::post('catalogue/{title}/holds', [HoldController::class, 'store'])->name('holds.store');
    Route::delete('holds/{hold}', [HoldController::class, 'destroy'])->name('holds.destroy');

    Route::middleware('role:member')->group(function () {
        Route::get('my-library', [PortalController::class, 'index'])->name('portal');
        Route::post('notices/read', [NoticeController::class, 'markRead'])->name('notices.read');
    });

    Route::middleware('role:staff')->group(function () {
        Route::get('overview', OverviewController::class)->name('overview');
        Route::get('desk', [DeskController::class, 'index'])->name('desk');
        Route::post('desk/checkout', [DeskController::class, 'checkout'])->name('desk.checkout');
        Route::post('desk/checkin', [DeskController::class, 'checkin'])->name('desk.checkin');

        Route::get('members', [MemberController::class, 'index'])->name('members.index');
        Route::get('members/new', [MemberController::class, 'create'])->name('members.create');
        Route::post('members', [MemberController::class, 'store'])->name('members.store');
        Route::get('members/{member}', [MemberController::class, 'show'])->name('members.show');

        Route::patch('accounts/{user}/status', [AccountController::class, 'status'])->name('accounts.status');
        Route::post('accounts/{user}/password', [AccountController::class, 'password'])->name('accounts.password');

        Route::post('fines/{fine}/payments', FinePaymentController::class)->name('fines.payments.store');

        Route::get('hold-shelf', HoldShelfController::class)->name('hold-shelf');
        Route::get('overdue', OverdueController::class)->name('overdue');

        Route::get('titles/new', [TitleController::class, 'create'])->name('titles.create');
        Route::post('titles', [TitleController::class, 'store'])->name('titles.store');
        Route::get('titles/{title}/edit', [TitleController::class, 'edit'])->name('titles.edit');
        Route::put('titles/{title}', [TitleController::class, 'update'])->name('titles.update');
        Route::post('titles/{title}/copies', [CopyController::class, 'store'])->name('copies.store');
        Route::patch('copies/{copy}', [CopyController::class, 'update'])->name('copies.update');
    });

    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
        Route::post('staff', [StaffController::class, 'store'])->name('staff.store');
        Route::patch('staff/{user}/role', [StaffController::class, 'role'])->name('staff.role');
        Route::post('fines/{fine}/waivers', FineWaiverController::class)->name('fines.waivers.store');
        Route::get('rules', [MemberTypeController::class, 'index'])->name('rules.index');
        Route::put('rules/{memberType}', [MemberTypeController::class, 'update'])->name('rules.update');
        Route::get('closures', [ClosureController::class, 'index'])->name('closures.index');
        Route::post('closures', [ClosureController::class, 'store'])->name('closures.store');
        Route::delete('closures/{date}', [ClosureController::class, 'destroy'])->name('closures.destroy')
            ->where('date', '\d{4}-\d{2}-\d{2}');
        Route::get('audit', AuditLogController::class)->name('audit');
    });
});

require __DIR__.'/settings.php';
