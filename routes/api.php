<?php

declare(strict_types=1);

use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\ExtractController;
use App\Http\Controllers\Api\PdfController;
use App\Http\Controllers\Api\PreviewController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\TemplateController;
use Illuminate\Support\Facades\Route;

Route::post('/documents', [DocumentController::class, 'store'])->name('documents.store');
Route::post('/documents/{id}/extract', ExtractController::class)->name('documents.extract');
Route::get('/documents/{id}/candidates', [ReviewController::class, 'candidates'])->name('documents.candidates');
Route::post('/documents/{id}/confirm', [ReviewController::class, 'confirm'])->name('documents.confirm');
Route::get('/documents/{id}/confirmed', [ReviewController::class, 'confirmed'])->name('documents.confirmed');
Route::post('/documents/{id}/emit', [TemplateController::class, 'emit'])->name('documents.emit');
Route::get('/templates/{templateId}', [TemplateController::class, 'show'])->name('templates.show');
Route::post('/templates/{templateId}/preview', [PreviewController::class, 'preview'])->name('templates.preview');
Route::post('/templates/{templateId}/pdf', [PdfController::class, 'pdf'])->name('templates.pdf');
