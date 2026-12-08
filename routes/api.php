<?php

use App\Http\Controllers\Geography\GeoApiController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:api')->group(function (): void {
    Route::get('states', [GeoApiController::class, 'states'])->name('api.states');
    Route::get('lgas', [GeoApiController::class, 'lgas'])->name('api.lgas');
    Route::get('wards', [GeoApiController::class, 'wards'])->name('api.wards');
    Route::get('polling-units', [GeoApiController::class, 'pollingUnits'])->name('api.polling-units');
    Route::get('elections', [GeoApiController::class, 'elections'])->name('api.elections');
    Route::get('elections/{election}/candidates', [GeoApiController::class, 'electionCandidates'])->name('api.elections.candidates');
});
