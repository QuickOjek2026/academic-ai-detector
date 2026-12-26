<?php

use App\Http\Controllers\DetectorController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DetectorController::class, 'index'])->name('detector.index');
Route::post('/scan/text', [DetectorController::class, 'scanText'])->name('detector.scan.text');
Route::post('/scan/image', [DetectorController::class, 'scanImage'])->name('detector.scan.image');
Route::get('/report/{uuid}', [DetectorController::class, 'report'])->name('detector.report');
Route::get('/report/{uuid}/pdf', [DetectorController::class, 'streamPdf'])->name('detector.report.pdf');
Route::delete('/report/{uuid}', [DetectorController::class, 'destroy'])->name('detector.destroy');
Route::post('/settings/gemini', [DetectorController::class, 'saveGeminiKey'])->name('detector.gemini.save');
