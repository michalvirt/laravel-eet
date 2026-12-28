<?php

use App\Http\Controllers\AuditController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CompanySelectionController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentSeriesController;
use App\Http\Controllers\DocumentTemplateController;
use App\Http\Controllers\EetCertificateController;
use App\Http\Controllers\EetQueueController;
use App\Http\Controllers\EetTransactionController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\NoAccessController;
use App\Http\Controllers\PasswordChangeController;
use App\Http\Controllers\TwoFactorSetupController;
use App\Models\AccountingExport;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/documents');

Route::middleware(['auth', 'session.limits'])->group(function (): void {
    Route::get('/password/change', [PasswordChangeController::class, 'show'])->name('password.change');
    Route::post('/password/change', [PasswordChangeController::class, 'store'])->name('password.change.store');
    Route::get('/no-access', NoAccessController::class)->name('no-access');
});

Route::middleware(['auth', 'admin.2fa', 'session.limits'])->group(function (): void {
    if (config('fortify.two_factor_enabled')) {
        Route::get('/two-factor/setup', TwoFactorSetupController::class)->name('two-factor.setup');
    }
    Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');
    Route::get('/companies/create', [CompanyController::class, 'create'])->name('companies.create');
    Route::get('/companies/select', [CompanySelectionController::class, 'index'])->name('companies.select');
    Route::post('/companies/{company}/default', [CompanySelectionController::class, 'setDefault'])->name('companies.default');
    Route::post('/companies', [CompanyController::class, 'store'])->name('companies.store');
    Route::post('/companies/ares-lookup', [CompanyController::class, 'ares'])->middleware('throttle:ares')->name('companies.ares');
    Route::post('/companies/{company}/switch', [CompanyController::class, 'switch'])->name('companies.switch');
    Route::post('/companies/{company}/archive', [CompanyController::class, 'archive'])->name('companies.archive');
    Route::delete('/companies/{company}', [CompanyController::class, 'destroy'])->name('companies.destroy');
});

Route::middleware(['auth', 'admin.2fa', 'company', 'session.limits'])->group(function (): void {
    Route::get('/documents', [DocumentController::class, 'index'])->name('documents.index');
    Route::get('/documents/create', [DocumentController::class, 'create'])->name('documents.create');
    Route::post('/document-templates', [DocumentTemplateController::class, 'store'])->name('document-templates.store');
    Route::put('/document-templates/{template}', [DocumentTemplateController::class, 'update'])->name('document-templates.update');
    Route::delete('/document-templates/{template}', [DocumentTemplateController::class, 'destroy'])->name('document-templates.destroy');
    Route::post('/documents/preview', [DocumentController::class, 'preview'])->name('documents.preview');
    Route::post('/documents', [DocumentController::class, 'store'])->name('documents.store');
    Route::get('/documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
    Route::post('/documents/{document}/send', [DocumentController::class, 'sendOne'])->name('documents.send');
    Route::post('/documents/{document}/present-qr', [DocumentController::class, 'presentQr'])->name('documents.present-qr');
    Route::post('/documents/{document}/confirm-payment', [DocumentController::class, 'confirm'])->name('documents.confirm');
    Route::post('/documents/{document}/storno', [DocumentController::class, 'storno'])->name('documents.storno');
    Route::get('/documents/{document}/pdf', [DocumentController::class, 'pdf'])->name('documents.pdf');
    Route::post('/documents/{document}/email', [DocumentController::class, 'email'])->middleware('throttle:document-email')->name('documents.email');
    Route::get('/exports', [ExportController::class, 'index'])->name('exports.index');
    Route::post('/exports', [ExportController::class, 'store'])->middleware('throttle:exports')->name('exports.store');
    Route::get('/exports/{export}', [ExportController::class, 'download'])->name('exports.download');
    Route::get('/audit', [AuditController::class, 'index'])->name('audit.index');
    Route::get('/eet/queue', [EetQueueController::class, 'index'])->name('eet.queue.index');
    Route::post('/eet/queue/send', [EetQueueController::class, 'send'])->name('eet.queue.send');
    Route::post('/eet/sending', [EetQueueController::class, 'toggle'])->name('eet.sending.toggle');
    Route::get('/eet/transactions', [EetTransactionController::class, 'index'])->name('eet.transactions.index');
    Route::get('/eet/transactions/{transaction}', [EetTransactionController::class, 'show'])->name('eet.transactions.show');
    Route::get('/settings/users', [MemberController::class, 'index'])->name('users.index');
    Route::post('/settings/users', [MemberController::class, 'store'])->middleware('throttle:invitations')->name('users.store');
    Route::put('/settings/users/{member}', [MemberController::class, 'update'])->name('users.update');
    Route::delete('/settings/users/{member}', [MemberController::class, 'destroy'])->name('users.destroy');
    Route::post('/settings/users/{member}/resend', [MemberController::class, 'resend'])->middleware('throttle:invitations')->name('users.resend');
    Route::get('/settings/certificates', [EetCertificateController::class, 'index'])->name('certificates.index');
    Route::post('/settings/certificates', [EetCertificateController::class, 'store'])->name('certificates.store');
    Route::post('/settings/certificates/{certificate}/revoke', [EetCertificateController::class, 'revoke'])->name('certificates.revoke');
    Route::delete('/settings/certificates/{certificate}', [EetCertificateController::class, 'destroy'])->name('certificates.destroy');
    Route::get('/settings/company', [CompanyController::class, 'edit'])->name('company.edit');
    Route::put('/settings/company', [CompanyController::class, 'update'])->name('company.update');
    Route::get('/settings/series', [DocumentSeriesController::class, 'index'])->name('series.index');
    Route::post('/settings/series', [DocumentSeriesController::class, 'store'])->name('series.store');
    Route::post('/settings/series/{series}/active', [DocumentSeriesController::class, 'deactivate'])->name('series.active');
    Route::post('/settings/units', [DocumentSeriesController::class, 'storeUnit'])->name('units.store');
    Route::post('/settings/devices', [DocumentSeriesController::class, 'storeDevice'])->name('devices.store');
});

Route::bind('export', fn (string $id): AccountingExport => AccountingExport::query()->whereKey($id)->firstOrFail());
