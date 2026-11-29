<?php

use App\Http\Controllers\AprioriController;
use App\Http\Controllers\CompareController;
use Illuminate\Support\Facades\Route;

Route::get('/', [CompareController::class, 'index'])->name('compare.index');
Route::post('/compare', [CompareController::class, 'compare'])->name('compare.run');
Route::post('/crawl', [CompareController::class, 'crawl'])->name('crawl.run');
Route::post('/match', [CompareController::class, 'match'])->name('match.run');
Route::get('/jobs/{jobId}', [CompareController::class, 'jobStatus'])->name('jobs.status');
Route::post('/compare-stored', [CompareController::class, 'compareStored'])->name('compare.stored');

Route::get('/apriori', [AprioriController::class, 'index'])->name('apriori.index');
Route::post('/apriori', [AprioriController::class, 'run'])->name('apriori.run');
