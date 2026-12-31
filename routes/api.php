<?php

use App\Http\Controllers\Api\BillingController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\TryTokenController;
use App\Http\Controllers\Api\WidgetFeedbackController;
use Illuminate\Support\Facades\Route;

Route::post('/try-token', [TryTokenController::class, 'store']);

// A site's feedback widget, from whoever is looking at the site.
Route::post('/widget/{key}', [WidgetFeedbackController::class, 'store'])->where('key', 'w_[A-Za-z0-9]{24}');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/billing', [BillingController::class, 'show']);
    Route::post('/billing/checkout', [BillingController::class, 'checkout']);
    Route::post('/billing/portal', [BillingController::class, 'portal']);

    Route::get('/reviews', [ReviewController::class, 'index']);
    Route::post('/reviews', [ReviewController::class, 'store']);
    Route::get('/reviews/{publicId}', [ReviewController::class, 'show']);
    Route::get('/reviews/{publicId}/wait', [ReviewController::class, 'wait']);
    Route::post('/reviews/{publicId}/screenshots', [ReviewController::class, 'addScreenshot']);
    Route::post('/reviews/{publicId}/findings', [ReviewController::class, 'addFindings']);
    Route::post('/reviews/{publicId}/marks/resolve', [ReviewController::class, 'resolveMarks']);
    Route::post('/reviews/{publicId}/marks/reply', [ReviewController::class, 'replyToMarks']);
    Route::post('/reviews/{publicId}/second-opinion', [ReviewController::class, 'requestSecondOpinion']);
});
