<?php

use App\Http\Controllers\AuditController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentSeriesController;
use App\Http\Controllers\DocumentTemplateController;
use App\Http\Controllers\EetCertificateController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\TwoFactorSetupController;
use App\Models\MoneyS3Export;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/documents');

Route::middleware(['auth', 'owner.2fa', 'session.limits'])->group(function (): void {
    Route::get('/two-factor/setup', TwoFactorSetupController::class)->name('two-factor.setup');
    Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');
    Route::get('/companies/create', [CompanyController::class, 'create'])->name('companies.create');
    Route::post('/companies', [CompanyController::class, 'store'])->name('companies.store');
    Route::post('/companies/ares-lookup', [CompanyController::class, 'ares'])->middleware('throttle:ares')->name('companies.ares');
    Route::post('/companies/{company}/switch', [CompanyController::class, 'switch'])->name('companies.switch');
    Route::post('/companies/{company}/archive', [CompanyController::class, 'archive'])->name('companies.archive');
    Route::delete('/companies/{company}', [CompanyController::class, 'destroy'])->name('companies.destroy');
});

Route::middleware(['auth', 'owner.2fa', 'company', 'session.limits'])->group(function (): void {
    Route::get('/documents', [DocumentController::class, 'index'])->name('documents.index');
    Route::post('/documents/send-pending', [DocumentController::class, 'sendPending'])->name('documents.send-pending');
    Route::get('/documents/create', [DocumentController::class, 'create'])->name('documents.create');
    Route::post('/document-templates', [DocumentTemplateController::class, 'store'])->name('document-templates.store');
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
    Route::get('/settings/certificates', [EetCertificateController::class, 'index'])->name('certificates.index');
    Route::post('/settings/certificates', [EetCertificateController::class, 'store'])->name('certificates.store');
    Route::get('/settings/company', [CompanyController::class, 'edit'])->name('company.edit');
    Route::put('/settings/company', [CompanyController::class, 'update'])->name('company.update');
    Route::get('/settings/series', [DocumentSeriesController::class, 'index'])->name('series.index');
    Route::post('/settings/series', [DocumentSeriesController::class, 'store'])->name('series.store');
    Route::post('/settings/series/{series}/active', [DocumentSeriesController::class, 'deactivate'])->name('series.active');
    Route::post('/settings/units', [DocumentSeriesController::class, 'storeUnit'])->name('units.store');
    Route::post('/settings/devices', [DocumentSeriesController::class, 'storeDevice'])->name('devices.store');
});

Route::bind('export', fn (string $id): MoneyS3Export => MoneyS3Export::query()->whereKey($id)->firstOrFail());
