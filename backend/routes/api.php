<?php

use App\Http\Controllers\Api\AcademicCatalogController;
use App\Http\Controllers\Api\AdminCatalogController;
use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\AdminListingModerationController;
use App\Http\Controllers\Api\AdminManagementController;
use App\Http\Controllers\Api\AdminNoticeController;
use App\Http\Controllers\Api\AdminPlatformController;
use App\Http\Controllers\Api\AdminReportController;
use App\Http\Controllers\Api\AdminReviewController;
use App\Http\Controllers\Api\AdminStudentController;
use App\Http\Controllers\Api\AdminVerificationController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ConversationController;
use App\Http\Controllers\Api\DiscoveryController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\ListingController;
use App\Http\Controllers\Api\NavigationSummaryController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ProfilePhotoController;
use App\Http\Controllers\Api\PublicUserController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SessionController;
use App\Http\Controllers\Api\TransactionCancellationController;
use App\Http\Controllers\Api\TransactionDisputeController;
use App\Http\Controllers\Api\TransactionProgressController;
use App\Http\Controllers\Api\TransactionPurchaseController;
use App\Http\Controllers\Api\TransactionReadController;
use App\Http\Controllers\Api\TransactionReviewController;
use App\Http\Controllers\Api\VerificationController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->name('health');
Route::get('/academic-catalog', AcademicCatalogController::class)->name('academic-catalog')->middleware('throttle:120,1,academic-catalog');
Route::get('/users/{user}', [PublicUserController::class, 'show'])->whereNumber('user')->middleware('throttle:120,1,users-user');
Route::get('/categories', [ListingController::class, 'categories'])->middleware('throttle:120,1,categories');
Route::get('/campus-locations', [ListingController::class, 'campusLocations'])->middleware('throttle:120,1,campus-locations-public');
Route::get('/listings', [ListingController::class, 'index'])->middleware('throttle:120,1,listings-index');
Route::get('/listings/{listing}', [ListingController::class, 'show'])->whereNumber('listing')->middleware('throttle:120,1,listings-show');

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1,register');
    Route::post('/login', [AuthController::class, 'login'])->middleware(['throttle:login', 'throttle:login-account']);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1,forgot-password');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1,reset-password');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/password', [AuthController::class, 'changePassword'])->middleware('throttle:5,1,password');
        Route::patch('/profile', [AuthController::class, 'updateProfile'])->middleware('throttle:10,1,profile');
        Route::get('/notification-preferences', [AuthController::class, 'notificationPreferences']);
        Route::patch('/notification-preferences', [AuthController::class, 'updateNotificationPreferences'])
            ->middleware('throttle:10,1,notification-preferences');
        Route::get('/sessions', [SessionController::class, 'index']);
        Route::get('/sessions/heartbeat', [SessionController::class, 'heartbeat']);
        Route::patch('/sessions/settings', [SessionController::class, 'updateSettings'])->middleware('throttle:10,1,sessions-settings');
        Route::delete('/sessions/{session}', [SessionController::class, 'destroy'])->middleware('throttle:10,1,sessions-session');
        Route::post('/email/verification-code', [AuthController::class, 'sendVerificationCode'])
            ->middleware('throttle:3,1,email-verification-code');
        Route::post('/email/verify-code', [AuthController::class, 'verifyEmailCode'])
            ->middleware('throttle:10,1,email-verify-code');
        Route::post('/profile/photo', [ProfilePhotoController::class, 'update'])
            ->middleware('throttle:10,1,profile-photo');
        Route::delete('/profile/photo', [ProfilePhotoController::class, 'destroy'])
            ->middleware('throttle:10,1,profile-photo');

        Route::middleware('student.account')->group(function () {
            Route::get('/navigation-summary', NavigationSummaryController::class);
            Route::get('/campus-meetup-locations', [ListingController::class, 'campusLocations']);
            Route::get('/verification/status', [VerificationController::class, 'status']);
            Route::get('/verification/history', [VerificationController::class, 'history']);
            Route::get('/listings', [ListingController::class, 'mine']);
            Route::get('/favorites', [DiscoveryController::class, 'favorites']);
            Route::get('/recommendations', [DiscoveryController::class, 'recommendations']);
            Route::post('/favorites/{listing}', [DiscoveryController::class, 'addFavorite'])
                ->whereNumber('listing')
                ->middleware('throttle:30,1,favorites-listing');
            Route::delete('/favorites/{listing}', [DiscoveryController::class, 'removeFavorite'])
                ->whereNumber('listing')
                ->middleware('throttle:30,1,favorites-listing');
            Route::get('/saved-searches', [DiscoveryController::class, 'savedSearches']);
            Route::post('/saved-searches', [DiscoveryController::class, 'storeSavedSearch'])
                ->middleware('throttle:10,1,saved-searches');
            Route::delete('/saved-searches/{savedSearch}', [DiscoveryController::class, 'deleteSavedSearch'])
                ->whereNumber('savedSearch');
            Route::post('/reports', [ReportController::class, 'store'])->middleware('throttle:5,1,reports');
            Route::get('/reports', [ReportController::class, 'index']);
            Route::get('/listings/{listing}', [ListingController::class, 'mineShow'])->whereNumber('listing');
            Route::middleware('verified.student')->group(function () {
                Route::post('/listings', [ListingController::class, 'store'])->middleware('throttle:10,1,listings');
                Route::post('/listings/{listing}/purchase', [TransactionPurchaseController::class, 'purchaseListing'])
                    ->whereNumber('listing')
                    ->middleware('throttle:10,1,listings-listing-purchase');
                Route::patch('/listings/{listing}', [ListingController::class, 'update'])->whereNumber('listing')->middleware('throttle:10,1,listings-listing-update');
                Route::delete('/listings/{listing}', [ListingController::class, 'archive'])->whereNumber('listing')->middleware('throttle:10,1,listings-listing-archive');
                Route::post('/listings/{listing}/relist', [ListingController::class, 'relist'])->whereNumber('listing')->middleware('throttle:10,1,listings-listing-relist');
            });
            Route::get('/conversations', [ConversationController::class, 'index']);
            Route::get('/notifications', [NotificationController::class, 'index']);
            Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])
                ->middleware('throttle:10,1,notifications-read-all');
            Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markRead'])
                ->whereNumber('notification')
                ->middleware('throttle:30,1,notifications-notification-read');
            Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])
                ->whereNumber('notification')
                ->middleware('throttle:30,1,notifications-notification');
            Route::get('/conversations/{conversation}', [ConversationController::class, 'show'])->whereNumber('conversation');
            Route::get('/conversations/{conversation}/messages', [ConversationController::class, 'olderMessages'])
                ->whereNumber('conversation');
            Route::post('/conversations/{conversation}/block', [ConversationController::class, 'block'])
                ->whereNumber('conversation')
                ->middleware('throttle:10,1,conversations-conversation-block');
            Route::delete('/conversations/{conversation}/block', [ConversationController::class, 'unblock'])
                ->whereNumber('conversation')
                ->middleware('throttle:10,1,conversations-conversation-block');
            Route::post('/conversations/{conversation}/messages', [ConversationController::class, 'send'])
                ->whereNumber('conversation')
                ->middleware('throttle:30,1,conversations-conversation-messages');
            Route::middleware('verified.student')->group(function () {
                Route::post('/conversations', [ConversationController::class, 'store'])->middleware('throttle:20,1,conversations');
                Route::post('/conversations/{conversation}/transactions', [TransactionPurchaseController::class, 'createFromConversation'])
                    ->whereNumber('conversation')
                    ->middleware('throttle:10,1,conversations-conversation-transactions');
            });
            Route::get('/transactions', [TransactionReadController::class, 'index']);
            Route::get('/transactions/{transaction}', [TransactionReadController::class, 'show'])->whereNumber('transaction');
            Route::post('/transactions/{transaction}/hide-from-history', [TransactionReadController::class, 'hideFromHistory'])
                ->whereNumber('transaction')
                ->middleware('throttle:10,1,transactions-transaction-hide-from-history');
            Route::post('/transactions/{transaction}/reviews', [TransactionReviewController::class, 'submitReview'])
                ->whereNumber('transaction')
                ->middleware('throttle:10,1,transactions-transaction-reviews');
            Route::post('/transactions/{transaction}/meetup', [TransactionProgressController::class, 'proposeMeetup'])
                ->whereNumber('transaction')
                ->middleware('throttle:20,1,transactions-transaction-meetup');
            Route::post('/transactions/{transaction}/complete', [TransactionProgressController::class, 'confirmCompletion'])
                ->whereNumber('transaction')
                ->middleware('throttle:20,1,transactions-transaction-complete');
            Route::post('/transactions/{transaction}/payment-method', [TransactionProgressController::class, 'confirmPaymentMethod'])
                ->whereNumber('transaction')
                ->middleware('throttle:10,1,transactions-transaction-payment-method');
            Route::post('/transactions/{transaction}/payment-confirmation', [TransactionProgressController::class, 'confirmPayment'])
                ->whereNumber('transaction')
                ->middleware('throttle:10,1,transactions-transaction-payment-confirmation');
            Route::post('/transactions/{transaction}/unlock-request', [TransactionCancellationController::class, 'requestUnlock'])
                ->whereNumber('transaction')
                ->middleware('throttle:10,1,transactions-transaction-unlock-request');
            Route::post('/transactions/{transaction}/unlock-response', [TransactionCancellationController::class, 'respondToUnlock'])
                ->whereNumber('transaction')
                ->middleware('throttle:10,1,transactions-transaction-unlock-response');
            Route::post('/transactions/{transaction}/dispute', [TransactionDisputeController::class, 'dispute'])
                ->whereNumber('transaction')
                ->middleware('throttle:5,1,transactions-transaction-dispute');
            Route::get('/transactions/{transaction}/dispute/evidence', [TransactionDisputeController::class, 'disputeEvidence'])
                ->whereNumber('transaction');
            Route::post('/transactions/{transaction}/cancel', [TransactionCancellationController::class, 'cancel'])
                ->whereNumber('transaction')
                ->middleware('throttle:10,1,transactions-transaction-cancel');
            Route::post('/transactions/{transaction}/cancel-response', [TransactionCancellationController::class, 'respondToCancellation'])
                ->whereNumber('transaction')
                ->middleware('throttle:10,1,transactions-transaction-cancel-response');
            Route::post('/verification/cor', [VerificationController::class, 'submit'])
                ->middleware(['verified', 'throttle:5,1,verification-cor']);
        });
        Route::get('/verification-attempts/{attempt}/file', [VerificationController::class, 'file'])
            ->whereNumber('attempt');
        Route::get('/reports/{report}/evidence', [ReportController::class, 'evidence'])->whereNumber('report');

        Route::prefix('admin')
            ->middleware('verification.admin')
            ->group(function () {
                Route::get('/dashboard', [AdminDashboardController::class, 'overview']);
                Route::get('/verifications', [AdminVerificationController::class, 'index']);
                Route::post('/verifications/{verification}/attempts/{attempt}/review', [AdminVerificationController::class, 'review'])
                    ->whereNumber(['verification', 'attempt']);

                Route::get('/reports', [AdminReportController::class, 'reports']);
                Route::get('/reports/{report}/evidence', [ReportController::class, 'adminEvidence'])->whereNumber('report');
                Route::patch('/reports/{report}', [AdminReportController::class, 'updateReport'])
                    ->whereNumber('report');
                Route::get('/disputes', [AdminReportController::class, 'disputes']);
                Route::get('/reviews', [AdminReviewController::class, 'reviews']);
                Route::patch('/reviews/{review}', [AdminReviewController::class, 'moderateReview'])
                    ->whereNumber('review');
                Route::get('/reviews/{review}/history', [AdminReviewController::class, 'reviewModerationHistory'])
                    ->whereNumber('review');
                Route::get('/listings', [AdminListingModerationController::class, 'listings']);
                Route::patch('/listings/{listing}/archive', [AdminListingModerationController::class, 'archiveListing'])
                    ->whereNumber('listing');
                Route::patch('/reports/{report}/delete-listing-content', [AdminReportController::class, 'deleteReportedListingContent'])
                    ->whereNumber('report');
                Route::patch('/listings/{listing}/restore', [AdminListingModerationController::class, 'restoreListing'])
                    ->whereNumber('listing');

                Route::get('/notice-recipients', [AdminNoticeController::class, 'recipients']);
                Route::get('/notices', [AdminNoticeController::class, 'index']);
                Route::post('/notices', [AdminNoticeController::class, 'store'])->middleware('throttle:10,1,notices');

                Route::middleware('super.admin')->group(function () {
                    Route::get('/campus-locations', [AdminPlatformController::class, 'campusLocations']);
                    Route::post('/campus-locations', [AdminPlatformController::class, 'storeCampusLocation'])
                        ->middleware('throttle:10,1,campus-locations');
                    Route::patch('/campus-locations/{location}', [AdminPlatformController::class, 'updateCampusLocation'])
                        ->whereNumber('location');

                    Route::get('/academic-years', [AdminCatalogController::class, 'academicYears']);
                    Route::post('/academic-years', [AdminCatalogController::class, 'storeAcademicYear']);
                    Route::patch('/academic-years/{academicYear}', [AdminCatalogController::class, 'updateAcademicYear'])
                        ->whereNumber('academicYear');
                    Route::delete('/academic-years/{academicYear}', [AdminCatalogController::class, 'destroyAcademicYear'])
                        ->whereNumber('academicYear');

                    Route::get('/categories', [AdminCatalogController::class, 'categories']);
                    Route::get('/subcategories', [AdminCatalogController::class, 'subcategories']);
                    Route::post('/categories', [AdminCatalogController::class, 'storeCategory']);
                    Route::patch('/categories/{category}', [AdminCatalogController::class, 'updateCategory'])
                        ->whereNumber('category');
                    Route::delete('/categories/{category}', [AdminCatalogController::class, 'destroyCategory'])
                        ->whereNumber('category');
                    Route::post('/subcategories', [AdminCatalogController::class, 'storeSubcategory']);
                    Route::patch('/subcategories/{subcategory}', [AdminCatalogController::class, 'updateSubcategory'])
                        ->whereNumber('subcategory');
                    Route::delete('/subcategories/{subcategory}', [AdminCatalogController::class, 'destroySubcategory'])
                        ->whereNumber('subcategory');

                    Route::get('/students', [AdminStudentController::class, 'students']);
                    Route::patch('/students/{user}', [AdminStudentController::class, 'updateStudent'])
                        ->whereNumber('user');
                    Route::delete('/students/{user}', [AdminStudentController::class, 'destroyStudent'])
                        ->whereNumber('user');

                    Route::get('/admins', [AdminManagementController::class, 'admins']);
                    Route::post('/admins', [AdminManagementController::class, 'storeAdmin']);
                    Route::patch('/admins/{admin}', [AdminManagementController::class, 'updateAdmin'])
                        ->whereNumber('admin');

                    Route::get('/platform-settings', [AdminPlatformController::class, 'platformSettings']);
                    Route::patch('/platform-settings', [AdminPlatformController::class, 'updatePlatformSettings']);

                    Route::get('/audit-logs', [AdminPlatformController::class, 'auditLogs']);
                });
            });
    });
});
