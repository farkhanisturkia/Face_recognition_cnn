<?php

use App\Http\Controllers\FaceController;
use Illuminate\Support\Facades\Route;

Route::get('/face', [FaceController::class, 'index'])->name('face.verification');
Route::post('/face', [FaceController::class, 'verify'])->name('face.verify');
Route::get('/face2', [FaceController::class, 'index2'])->name('face.verification_2');
Route::post('/face2', [FaceController::class, 'verify2'])->name('face.verify_2');
Route::get('/face2/run_verification_step', [FaceController::class, 'runVerificationStep'])->name('face2.run_verification_step');