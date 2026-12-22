<?php

use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Catalog\CatalogController;
use App\Http\Controllers\Api\V1\Chat\ChatController;
use App\Http\Controllers\Api\V1\Explore\ExploreController;
use App\Http\Controllers\Api\V1\Leaderboard\LeaderboardController;
use App\Http\Controllers\Api\V1\Notification\NotificationController;
use App\Http\Controllers\Api\V1\Order\InvoiceController;
use App\Http\Controllers\Api\V1\Order\OrderController;
use App\Http\Controllers\Api\V1\Order\ReviewController;
use App\Http\Controllers\Api\V1\Payment\GatewayPaymentController;
use App\Http\Controllers\Api\V1\Payment\ManualPaymentController;
use App\Http\Controllers\Api\V1\Payment\MidtransWebhookController;
use App\Http\Controllers\Api\V1\Profile\DeviceTokenController;
use App\Http\Controllers\Api\V1\Profile\ProfileController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes (prefix /api)
|--------------------------------------------------------------------------
| Versi 1 memakai prefix v1: /api/v1/...
*/

Route::prefix('v1')->group(function () {
    // Webhook Midtrans: tanpa auth, diverifikasi lewat signature SHA-512
    Route::post('payments/midtrans/webhook', MidtransWebhookController::class);

    Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1,register');
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1,login');

    Route::post('auth/email/verify', [AuthController::class, 'verifyEmail'])->middleware('throttle:10,1,verify');
    Route::post('auth/email/resend', [AuthController::class, 'resendVerification'])->middleware('throttle:5,1,resend');
    Route::post('auth/password/forgot', [PasswordResetController::class, 'forgot'])->middleware('throttle:5,1,forgot');
    Route::post('auth/password/reset', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1,reset');

    // Nama di akhir throttle memisahkan hitungan tiap rute. Tanpa itu semua rute berbagi satu hitungan.
    Route::middleware(['auth:sanctum', 'not.banned', 'throttle:180,1,api'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);

        Route::get('me', [ProfileController::class, 'show']);
        Route::patch('me', [ProfileController::class, 'update']);
        Route::post('me/avatar', [ProfileController::class, 'avatar'])->middleware('throttle:10,1,avatar');
        Route::put('me/leaderboard', [LeaderboardController::class, 'visibility']);
        Route::put('me/password', [ProfileController::class, 'password']);
        Route::post('me/device-tokens', [DeviceTokenController::class, 'store']);
        Route::delete('me/device-tokens/{token}', [DeviceTokenController::class, 'destroy']);

        Route::get('chat/messages', [ChatController::class, 'index']);
        Route::post('chat/messages', [ChatController::class, 'store'])->middleware('throttle:30,1,chat');
        Route::post('chat/read', [ChatController::class, 'markRead']);
        Route::get('chat/unread-count', [ChatController::class, 'unreadCount']);

        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::post('notifications/{id}/read', [NotificationController::class, 'markRead']);
        Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount']);

        Route::get('payments/manual-info', [ManualPaymentController::class, 'info']);
        Route::post('orders/{orderNo}/payments/manual', [ManualPaymentController::class, 'store']);
        Route::post('orders/{orderNo}/payments/gateway', [GatewayPaymentController::class, 'store']);
        Route::get('orders/{orderNo}/payment', [GatewayPaymentController::class, 'status']);

        Route::get('explore/regions', [ExploreController::class, 'regions']);
        Route::post('orders/explore', [ExploreController::class, 'store'])->middleware('throttle:10,1,order');

        Route::get('leaderboard', [LeaderboardController::class, 'index']);

        Route::get('orders', [OrderController::class, 'index']);
        Route::post('orders', [OrderController::class, 'store']);
        Route::get('orders/{orderNo}/queue', [OrderController::class, 'queueInfo']);
        Route::post('orders/{orderNo}/review', [ReviewController::class, 'store']);
        Route::get('orders/{orderNo}/invoice-link', [InvoiceController::class, 'link']);
        Route::get('orders/{orderNo}', [OrderController::class, 'show']);

        Route::get('categories', [CatalogController::class, 'categories']);
        Route::get('categories/{slug}/packages', [CatalogController::class, 'packages']);
        Route::get('packages/{id}', [CatalogController::class, 'package'])->whereNumber('id');
    });
});

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');
