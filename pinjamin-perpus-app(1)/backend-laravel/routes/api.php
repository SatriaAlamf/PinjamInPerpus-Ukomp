<?php

use Illuminate\Support\Facades\Route;

// Staff/Admin Controllers
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\MemberAuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\BookController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\BorrowingController;
use App\Http\Controllers\Api\ExtensionRequestController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\NotificationPreferenceController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\BannerController;
use App\Http\Controllers\Api\ConfirmationController;
use App\Http\Controllers\Api\UserManagementController;
use App\Http\Controllers\Api\MediaStorageController;
use App\Http\Controllers\Api\FineController;
use App\Http\Controllers\Api\PaymentWebhookController;

// Mobile Controllers
use App\Http\Controllers\Api\Mobile\HomeController as MobileHomeController;
use App\Http\Controllers\Api\Mobile\BorrowingController as MobileBorrowingController;
use App\Http\Controllers\Api\Mobile\CatalogController as MobileCatalogController;
use App\Http\Controllers\Api\Mobile\FavoriteController as MobileFavoriteController;
use App\Http\Controllers\Api\Mobile\FineController as MobileFineController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application.
|
*/

// ============================================================================
// PUBLIC ROUTES (No Authentication Required)
// ============================================================================

// Public Settings
Route::get('/library-info', [SettingController::class, 'libraryInfo']);
Route::get('/borrowing-rules', [SettingController::class, 'borrowingRules']);

// Public Banners
Route::get('/banners/active', [BannerController::class, 'active']);

// Public Categories
Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/categories/{category}', [CategoryController::class, 'show']);
Route::get('/categories/{category}/books', [CategoryController::class, 'books']);

// Public Books
Route::get('/books', [BookController::class, 'index']);
Route::get('/books/popular', [BookController::class, 'popular']);
Route::get('/books/new-arrivals', [BookController::class, 'newArrivals']);
Route::get('/books/{book}', [BookController::class, 'show']);
Route::get('/books/{book}/reviews', [BookController::class, 'reviews']);
Route::post('/books/find-by-qr', [BookController::class, 'findByQr']);

// Payment gateway callback
Route::post('/payments/midtrans/webhook', [PaymentWebhookController::class, 'midtrans']);

// ============================================================================
// CENTRAL / UNIFIED AUTHENTICATION
// ============================================================================

Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/register', [MemberAuthController::class, 'register']);
    Route::post('/google', [MemberAuthController::class, 'googleAuth']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'profile']);
        Route::get('/profile', [AuthController::class, 'profile']);
    });
});

// ============================================================================
// STAFF/ADMIN AUTHENTICATION
// ============================================================================

Route::prefix('staff')->group(function () {
    // Auth routes
    Route::post('/login', [AuthController::class, 'login']);
    
    // Protected staff routes
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/profile', [AuthController::class, 'profile']);
    });
});

// ============================================================================
// MEMBER (MOBILE) AUTHENTICATION
// ============================================================================

Route::prefix('member')->group(function () {
    // Auth routes
    Route::post('/register', [MemberAuthController::class, 'register']);
    Route::post('/login', [MemberAuthController::class, 'login']);
    Route::post('/google', [MemberAuthController::class, 'googleAuth']);
    
    // Protected member routes
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [MemberAuthController::class, 'logout']);
        Route::get('/profile', [MemberAuthController::class, 'profile']);
        Route::put('/profile', [MemberAuthController::class, 'updateProfile']);
        Route::post('/change-password', [MemberAuthController::class, 'changePassword']);
        Route::post('/request-membership', [MemberAuthController::class, 'requestMembership']);

        // FCM Token Management
        Route::post('/fcm-token', [NotificationController::class, 'updateFcmToken']);
        Route::delete('/fcm-token', [NotificationController::class, 'removeFcmToken']);

        // Notification preferences
        Route::get('/notification-preferences', [NotificationPreferenceController::class, 'show']);
        Route::put('/notification-preferences', [NotificationPreferenceController::class, 'update']);

        // Multi-device token management
        Route::post('/device-tokens', [NotificationPreferenceController::class, 'registerDeviceToken']);
        Route::delete('/device-tokens', [NotificationPreferenceController::class, 'removeDeviceToken']);
    });
});

// ============================================================================
// STAFF PROTECTED ROUTES
// ============================================================================

Route::middleware('auth:sanctum')->group(function () {
    
    // Dashboard
    Route::prefix('dashboard')->group(function () {
        Route::get('/', [DashboardController::class, 'index']);
        Route::get('/borrowing-chart', [DashboardController::class, 'borrowingChart']);
        Route::get('/popular-books', [DashboardController::class, 'popularBooks']);
        Route::get('/active-members', [DashboardController::class, 'activeMembers']);
        Route::get('/category-distribution', [DashboardController::class, 'categoryDistribution']);
        Route::get('/member-type-distribution', [DashboardController::class, 'memberTypeDistribution']);
        Route::get('/upcoming-due', [DashboardController::class, 'upcomingDue']);
        Route::get('/fines-summary', [DashboardController::class, 'finesSummary']);
    });

    // Confirmations Management (All pending items)
    Route::prefix('confirmations')->group(function () {
        Route::get('/', [ConfirmationController::class, 'index']);
        Route::get('/counts', [ConfirmationController::class, 'counts']);
        Route::get('/registrations', [ConfirmationController::class, 'pendingRegistrations']);
        Route::get('/borrowings', [ConfirmationController::class, 'pendingBorrowings']);
        Route::get('/returns', [ConfirmationController::class, 'pendingReturns']);
        Route::get('/extensions', [ConfirmationController::class, 'pendingExtensions']);
    });

    // Categories CRUD
    Route::apiResource('categories', CategoryController::class)->except(['index', 'show']);

    // Books CRUD
    Route::apiResource('books', BookController::class)->except(['index', 'show']);
    Route::get('/books/{book}/qr-code', [BookController::class, 'qrCode']);

    // Media Storage
    Route::prefix('media')->group(function () {
        Route::get('/folders', [MediaStorageController::class, 'folders']);
        Route::get('/assets', [MediaStorageController::class, 'index']);
        Route::post('/upload', [MediaStorageController::class, 'upload']);
        Route::post('/folders', [MediaStorageController::class, 'createFolder']);
        Route::patch('/folder/rename', [MediaStorageController::class, 'renameFolder']);
        Route::delete('/folder', [MediaStorageController::class, 'destroyFolder']);
        Route::post('/move', [MediaStorageController::class, 'move']);
        Route::patch('/file/rename', [MediaStorageController::class, 'renameFile']);
        Route::delete('/asset', [MediaStorageController::class, 'destroy']);
    });

    // Members Management
    Route::prefix('members')->group(function () {
        Route::get('/', [MemberController::class, 'index']);
        Route::post('/', [MemberController::class, 'store']);
        Route::get('/pending', [MemberController::class, 'pending']);
        Route::get('/{member}', [MemberController::class, 'show']);
        Route::put('/{member}', [MemberController::class, 'update']);
        Route::delete('/{member}', [MemberController::class, 'destroy']);
        Route::post('/{member}/toggle-status', [MemberController::class, 'toggleStatus']);
        Route::post('/{member}/approve', [MemberController::class, 'approve']);
        Route::post('/{member}/reject', [MemberController::class, 'reject']);
        Route::post('/{member}/pay-fines', [MemberController::class, 'payFines']);
        Route::get('/{member}/fine-details', [MemberController::class, 'fineDetails']);
        Route::post('/{member}/reset-password', [MemberController::class, 'resetPassword']);
        Route::get('/{member}/borrowings', [MemberController::class, 'borrowings']);
    });

    // Mobile Users Management (Guest + Member Accounts)
    Route::prefix('users')->group(function () {
        Route::get('/', [UserManagementController::class, 'index']);
        Route::get('/{user}', [UserManagementController::class, 'show']);
        Route::post('/{user}/status', [UserManagementController::class, 'updateStatus']);
    });

    // Borrowings Management
    Route::prefix('borrowings')->group(function () {
        Route::get('/', [BorrowingController::class, 'index']);
        Route::post('/', [BorrowingController::class, 'store']);
        Route::get('/active', [BorrowingController::class, 'active']);
        Route::get('/pending', [BorrowingController::class, 'pending']);
        Route::get('/waiting-return', [BorrowingController::class, 'waitingReturn']);
        Route::get('/overdue', [BorrowingController::class, 'overdue']);
        Route::get('/{borrowing}', [BorrowingController::class, 'show']);
        Route::post('/{borrowing}/confirm', [BorrowingController::class, 'confirm']);
        Route::post('/{borrowing}/reject', [BorrowingController::class, 'reject']);
        Route::post('/{borrowing}/return', [BorrowingController::class, 'returnBook']);
        Route::post('/{borrowing}/confirm-return', [BorrowingController::class, 'confirmReturn']);
        Route::post('/{borrowing}/reject-return', [BorrowingController::class, 'rejectReturn']);
        Route::post('/scan-borrow', [BorrowingController::class, 'scanBorrow']);
        Route::post('/scan-return', [BorrowingController::class, 'scanReturn']);
        Route::post('/update-overdue', [BorrowingController::class, 'updateOverdueStatus']);
    });

    // Extension Requests Management
    Route::prefix('extensions')->group(function () {
        Route::get('/', [ExtensionRequestController::class, 'index']);
        Route::get('/pending', [ExtensionRequestController::class, 'pending']);
        Route::get('/{extensionRequest}', [ExtensionRequestController::class, 'show']);
        Route::post('/{extensionRequest}/approve', [ExtensionRequestController::class, 'approve']);
        Route::post('/{extensionRequest}/reject', [ExtensionRequestController::class, 'reject']);
        Route::get('/borrowing/{borrowing}', [ExtensionRequestController::class, 'byBorrowing']);
    });

    // Reviews Management (Staff)
    Route::prefix('reviews')->group(function () {
        Route::get('/', [ReviewController::class, 'index']);
        Route::get('/reported', [ReviewController::class, 'reported']);
        Route::get('/statistics', [ReviewController::class, 'statistics']);
        Route::get('/{review}', [ReviewController::class, 'show']);
        Route::delete('/{review}', [ReviewController::class, 'destroy']);
        Route::post('/{review}/unreport', [ReviewController::class, 'unreport']);
        
        // Reply moderation (Staff)
        Route::get('/{review}/replies', [ReviewController::class, 'getReplies']);
    });
    
    // Review Replies Management (Staff)
    Route::prefix('review-replies')->group(function () {
        Route::get('/', [ReviewController::class, 'allReplies']);
        Route::post('/{reply}/hide', [ReviewController::class, 'hideReply']);
        Route::post('/{reply}/unhide', [ReviewController::class, 'unhideReply']);
        Route::delete('/{reply}', [ReviewController::class, 'destroyReply']);
    });

    // Notifications Management (Staff)
    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'staffIndex']);
        Route::get('/stats', [NotificationController::class, 'staffStats']);
        Route::post('/send', [NotificationController::class, 'send']);
        Route::post('/broadcast', [NotificationController::class, 'broadcast']);
        Route::delete('/{notification}', [NotificationController::class, 'staffDestroy']);
    });

    // Reports
    Route::prefix('reports')->group(function () {
        Route::get('/borrowings', [ReportController::class, 'borrowings']);
        Route::get('/members', [ReportController::class, 'members']);
        Route::get('/books', [ReportController::class, 'books']);
        Route::get('/fines', [ReportController::class, 'fines']);
        Route::get('/overdue', [ReportController::class, 'overdue']);
    });

    // Fine management
    Route::prefix('fines')->group(function () {
        Route::get('/', [FineController::class, 'index']);
        Route::post('/manual', [FineController::class, 'createManualFine']);
        Route::get('/{fineCase}', [FineController::class, 'show']);
        Route::post('/{fineCase}/pay-manual', [FineController::class, 'payManual']);
        Route::post('/{fineCase}/pay-midtrans', [FineController::class, 'createGatewayPayment']);
    });

    Route::get('/fine-payments/{fineTransaction}/invoice', [FineController::class, 'invoice']);

    // Settings Management
    Route::prefix('settings')->group(function () {
        Route::get('/', [SettingController::class, 'index']);
        Route::get('/{key}', [SettingController::class, 'show']);
        Route::put('/{key}', [SettingController::class, 'update']);
        Route::post('/bulk', [SettingController::class, 'bulkUpdate']);
        Route::post('/reset', [SettingController::class, 'resetToDefault']);
    });

    // Banners Management
    Route::prefix('banners')->group(function () {
        Route::get('/', [BannerController::class, 'index']);
        Route::post('/', [BannerController::class, 'store']);
        Route::get('/{banner}', [BannerController::class, 'show']);
        Route::put('/{banner}', [BannerController::class, 'update']);
        Route::delete('/{banner}', [BannerController::class, 'destroy']);
        Route::post('/{banner}/toggle-active', [BannerController::class, 'toggleActive']);
        Route::post('/reorder', [BannerController::class, 'reorder']);
    });
});

// ============================================================================
// MOBILE APP ROUTES
// ============================================================================

Route::prefix('mobile')->group(function () {
    
    // Public mobile routes
    Route::get('/home', [MobileHomeController::class, 'index']);
    Route::get('/library-info', [MobileHomeController::class, 'libraryInfo']);
    
    // Catalog (Public)
    Route::prefix('catalog')->group(function () {
        Route::get('/categories', [MobileCatalogController::class, 'categories']);
        Route::get('/categories/{category}/books', [MobileCatalogController::class, 'booksByCategory']);
        Route::get('/search', [MobileCatalogController::class, 'search']);
        Route::get('/books/{book}', [MobileCatalogController::class, 'bookDetail']);
        Route::get('/books/{book}/reviews', [MobileCatalogController::class, 'bookReviews']);
        Route::post('/find-by-qr', [MobileCatalogController::class, 'findByQr']);
        Route::get('/popular', [MobileCatalogController::class, 'popular']);
        Route::get('/new-arrivals', [MobileCatalogController::class, 'newArrivals']);
        Route::get('/sync-updates', [MobileCatalogController::class, 'syncUpdates']);
    });
    
    // Protected mobile routes
    Route::middleware('auth:sanctum')->group(function () {
        
        // Home with member stats
        Route::get('/home/authenticated', [MobileHomeController::class, 'index']);
        Route::get('/borrowing-rules', [MobileHomeController::class, 'borrowingRules']);
        
        // Recommendations (needs auth for personalization)
        Route::get('/catalog/recommendations', [MobileCatalogController::class, 'recommendations']);
        
        // Borrowings (member only)
        Route::middleware('active-member')->prefix('borrowings')->group(function () {
            Route::get('/', [MobileBorrowingController::class, 'index']);
            Route::get('/active', [MobileBorrowingController::class, 'active']);
            Route::get('/history', [MobileBorrowingController::class, 'history']);
            Route::get('/statistics', [MobileBorrowingController::class, 'statistics']);
            Route::get('/{borrowing}', [MobileBorrowingController::class, 'show']);
            Route::post('/request', [MobileBorrowingController::class, 'requestBorrow']);
            Route::post('/{borrowing}/extend', [MobileBorrowingController::class, 'requestExtension']);
            Route::post('/{borrowing}/request-return', [MobileBorrowingController::class, 'requestReturn']);
            Route::get('/{borrowing}/extensions', [MobileBorrowingController::class, 'extensionRequests']);
        });

        // Fines (member only)
        Route::middleware('active-member')->prefix('fines')->group(function () {
            Route::get('/', [MobileFineController::class, 'index']);
            Route::get('/{fineCase}', [MobileFineController::class, 'show']);
            Route::post('/{fineCase}/pay-midtrans', [MobileFineController::class, 'createPayment']);
        });
        
        // Reviews (member only)
        Route::middleware('active-member')->prefix('reviews')->group(function () {
            Route::post('/', [ReviewController::class, 'store']);
            Route::put('/{review}', [ReviewController::class, 'update']);
            Route::delete('/{review}', [ReviewController::class, 'destroy']);
            Route::post('/{review}/report', [ReviewController::class, 'report']);
            Route::get('/book/{book}/my-review', [ReviewController::class, 'memberReview']);
            
            // Like a review
            Route::post('/{review}/like', [ReviewController::class, 'toggleLike']);
            
            // Reply to a review
            Route::get('/{review}/replies', [ReviewController::class, 'getReplies']);
            Route::post('/{review}/replies', [ReviewController::class, 'storeReply']);
            Route::delete('/replies/{reply}', [ReviewController::class, 'deleteReply']);
        });
        
        // Favorites (member only)
        Route::middleware('active-member')->prefix('favorites')->group(function () {
            Route::get('/', [MobileFavoriteController::class, 'index']);
            Route::post('/{book}/toggle', [MobileFavoriteController::class, 'toggle']);
            Route::get('/{book}/check', [MobileFavoriteController::class, 'check']);
            Route::get('/ids', [MobileFavoriteController::class, 'ids']);
        });
        
        // Notifications (Member)
        Route::prefix('notifications')->group(function () {
            Route::get('/', [NotificationController::class, 'index']);
            Route::get('/unread-count', [NotificationController::class, 'unreadCount']);
            Route::post('/{notification}/read', [NotificationController::class, 'markAsRead']);
            Route::post('/read-all', [NotificationController::class, 'markAllAsRead']);
            Route::delete('/{notification}', [NotificationController::class, 'destroy']);
            Route::delete('/clear-read', [NotificationController::class, 'clearRead']);
        });
    });
});

// ============================================================================
// HEALTH CHECK
// ============================================================================

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'timestamp' => now()->toISOString(),
        'version' => '1.0.0',
    ]);
});
