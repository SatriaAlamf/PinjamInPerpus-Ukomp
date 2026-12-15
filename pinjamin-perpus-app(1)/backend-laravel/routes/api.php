<?php

use App\Http\Controllers\Api\AuthController;
// Application config (publik)
use App\Http\Controllers\Api\ApplicationConfigController;
// Staff/Admin Controllers
use App\Http\Controllers\Api\BannerController;
use App\Http\Controllers\Api\BookController;
use App\Http\Controllers\Api\BookCopyController;
use App\Http\Controllers\Api\CopyPrintController;
use App\Http\Controllers\Api\BorrowingController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ConfirmationController;
use App\Http\Controllers\Api\CopyEvidenceController;
use App\Http\Controllers\Api\CopyInspectionController;
use App\Http\Controllers\Api\CopyLabelController;
use App\Http\Controllers\Api\CopyMaintenanceController;
use App\Http\Controllers\Api\CopyReconciliationController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ExtensionRequestController;
use App\Http\Controllers\Api\FineController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\MediaStorageController;
use App\Http\Controllers\Api\MemberAuthController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\MembershipApplicationController;
use App\Http\Controllers\Api\MembershipTypeController;
use App\Http\Controllers\Api\Mobile\BorrowingController as MobileBorrowingController;
use App\Http\Controllers\Api\Mobile\CatalogController as MobileCatalogController;
use App\Http\Controllers\Api\Mobile\CopyController as MobileCopyController;
use App\Http\Controllers\Api\Mobile\FavoriteController as MobileFavoriteController;
use App\Http\Controllers\Api\Mobile\FineController as MobileFineController;
use App\Http\Controllers\Api\Mobile\HomeController as MobileHomeController;
use App\Http\Controllers\Api\Mobile\Social\BlockController as SocialBlockController;
use App\Http\Controllers\Api\Mobile\Social\FollowController as SocialFollowController;
use App\Http\Controllers\Api\Mobile\Social\MuteController as SocialMuteController;
use App\Http\Controllers\Api\Mobile\Social\NotificationPreferenceController as SocialNotificationPreferenceController;
use App\Http\Controllers\Api\Mobile\Social\AppealController as SocialAppealController;
use App\Http\Controllers\Api\Mobile\Social\ReportController as SocialReportController;
use App\Http\Controllers\Api\Mobile\Social\RestrictionController as SocialRestrictionController;
use App\Http\Controllers\Api\Community\CommunityAppealController;
use App\Http\Controllers\Api\Community\CommunityReportController;
use App\Http\Controllers\Api\Mobile\Social\ProfileController as SocialProfileController;
use App\Http\Controllers\Api\Mobile\Social\SocialHomeController;
use App\Http\Controllers\Api\Mobile\Social\CommentController;
use App\Http\Controllers\Api\Mobile\Social\RatingController;
use App\Http\Controllers\Api\Mobile\Social\ReadingCollectionController;
use App\Http\Controllers\Api\Mobile\Social\ReadingListController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\NotificationPreferenceController;
use App\Http\Controllers\Api\PaymentWebhookController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\SettingController;
// Mobile Controllers
use App\Http\Controllers\Api\StaffAccessController;
use App\Http\Controllers\Api\StaffActivityLogController;
use App\Http\Controllers\Api\StaffController;
use App\Http\Controllers\Api\StaffNotificationController;
use App\Http\Controllers\Api\UserManagementController;
use Illuminate\Support\Facades\Route;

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
Route::get('/membership-types', [MembershipTypeController::class, 'index']);

// Konfigurasi publik untuk klien (sitekey Turnstile, feature flag).
// Hanya data publik — tidak memuat secret key.
Route::get('/config/public', [ApplicationConfigController::class, 'publicConfig']);

// Protected Identity Document Streaming
Route::middleware('auth:sanctum')->get('/identities/{path}', [MembershipApplicationController::class, 'streamIdentityCard'])->where('path', '.*');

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
Route::post('/books/find-by-qr', [BookController::class, 'findByQr']);

// Payment gateway callback (Midtrans Snap, sandbox/production mengikuti config)
Route::post('/payments/midtrans/webhook', [PaymentWebhookController::class, 'midtrans']);

// ============================================================================
// CENTRAL / UNIFIED AUTHENTICATION
// ============================================================================

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->middleware(['throttle:auth-register', 'turnstile:register']);
    Route::post('/verify-email', [AuthController::class, 'verifyEmail'])->middleware('throttle:auth-otp');
    Route::post('/resend-verification', [AuthController::class, 'resendVerificationOtp'])->middleware('throttle:auth-otp');
    Route::post('/login', [AuthController::class, 'login'])->middleware(['throttle:auth-login', 'turnstile:login']);
    Route::post('/google', [AuthController::class, 'googleAuth'])->middleware('throttle:auth-login');
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware(['throttle:auth-otp', 'turnstile:password_reset']);
    Route::post('/verify-reset-otp', [AuthController::class, 'verifyResetOtp'])->middleware('throttle:auth-otp');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:auth-otp');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'profile']);
        Route::get('/profile', [AuthController::class, 'profile']);
        Route::post('/set-password', [AuthController::class, 'setPassword']);
    });
});

// ============================================================================
// STAFF/ADMIN AUTHENTICATION
// ============================================================================

Route::prefix('staff')->group(function () {
    // Auth routes
    // K-08: sebelumnya tanpa throttle sama sekali (brute force tak terbatas
    // pada akun staf/admin).
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware(['throttle:auth-login', 'turnstile:login']);

    // Protected staff routes
    Route::middleware(['auth:sanctum', 'staff-only'])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/profile', [AuthController::class, 'profile']);
        Route::get('/access', [StaffAccessController::class, 'show']);
        Route::post('/change-password', [AuthController::class, 'staffChangePassword']);

        // Staff management (admin-only permissions)
        Route::get('/', [StaffController::class, 'index'])->middleware('permission:staff.view');
        Route::post('/', [StaffController::class, 'store'])->middleware('permission:staff.manage');
        Route::get('/{user}', [StaffController::class, 'show'])->whereNumber('user')->middleware('permission:staff.view');
        Route::put('/{user}', [StaffController::class, 'update'])->whereNumber('user')->middleware('permission:staff.manage');
        Route::patch('/{user}/role', [StaffController::class, 'assignRole'])->whereNumber('user')->middleware('permission:staff.role.assign');
        Route::patch('/{user}/status', [StaffController::class, 'updateStatus'])->whereNumber('user')->middleware('permission:staff.manage');
        Route::post('/{user}/reset-password', [StaffController::class, 'resetPassword'])->whereNumber('user')->middleware('permission:staff.manage');
        Route::get('/{user}/activities', [StaffActivityLogController::class, 'forStaff'])->whereNumber('user')->middleware('permission:activity.view');
    });
});

// ============================================================================
// RBAC ROLE, PERMISSION & AUDIT LOG
// ============================================================================

Route::middleware(['auth:sanctum', 'staff-only'])->group(function () {
    Route::get('/roles', [RoleController::class, 'index'])->middleware('permission:roles.view');
    Route::post('/roles', [RoleController::class, 'store'])->middleware('permission:roles.manage');
    Route::get('/roles/{role}', [RoleController::class, 'show'])->whereNumber('role')->middleware('permission:roles.view');
    Route::put('/roles/{role}', [RoleController::class, 'update'])->whereNumber('role')->middleware('permission:roles.manage');
    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->whereNumber('role')->middleware('permission:roles.manage');

    Route::get('/permissions', [RoleController::class, 'permissions'])->middleware('permission:roles.view');

    Route::get('/activity-logs', [StaffActivityLogController::class, 'index'])->middleware('permission:activity.view');
    Route::get('/activity-logs/{log}', [StaffActivityLogController::class, 'show'])->whereNumber('log')->middleware('permission:activity.view');
});

// ============================================================================
// MEMBER (MOBILE) AUTHENTICATION (Aliased to Central Auth + Member Features)
// ============================================================================

Route::prefix('member')->group(function () {
    // Auth routes (Aliased to central AuthController)
    //
    // K-01: sebelumnya seluruh alias ini TANPA rate limiting, padahal aplikasi
    // Android memakai prefix ini (ApiService.kt). Akibatnya throttle di grup
    // /auth/* dapat dilewati sepenuhnya. Kedua alias kini memakai middleware
    // yang sama; jaga agar keduanya tidak pernah menyimpang.
    Route::post('/register', [AuthController::class, 'register'])->middleware(['throttle:auth-register', 'turnstile:register']);
    Route::post('/verify-email', [AuthController::class, 'verifyEmail'])->middleware('throttle:auth-otp');
    Route::post('/resend-verification', [AuthController::class, 'resendVerificationOtp'])->middleware('throttle:auth-otp');
    Route::post('/login', [AuthController::class, 'login'])->middleware(['throttle:auth-login', 'turnstile:login']);
    Route::post('/google', [AuthController::class, 'googleAuth'])->middleware('throttle:auth-login');
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware(['throttle:auth-otp', 'turnstile:password_reset']);
    Route::post('/verify-reset-otp', [AuthController::class, 'verifyResetOtp'])->middleware('throttle:auth-otp');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:auth-otp');

    // Protected member routes
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/profile', [MemberAuthController::class, 'profile']);
        Route::put('/profile', [MemberAuthController::class, 'updateProfile']);
        Route::post('/change-password', [MemberAuthController::class, 'changePassword']);
        Route::post('/request-membership', [MembershipApplicationController::class, 'apply']);
        Route::get('/membership-types', [MembershipTypeController::class, 'index']);
        Route::post('/apply-membership', [MembershipApplicationController::class, 'apply']);
        Route::get('/application-status', [MembershipApplicationController::class, 'myApplication']);
        Route::post('/application-revise', [MembershipApplicationController::class, 'revise']);

        // FCM Token Management
        Route::post('/fcm-token', [NotificationController::class, 'updateFcmToken']);
        Route::delete('/fcm-token', [NotificationController::class, 'removeFcmToken']);

        // Notification preferences (legacy member-level)
        Route::get('/notification-preferences', [NotificationPreferenceController::class, 'show']);
        Route::put('/notification-preferences', [NotificationPreferenceController::class, 'update']);

        // Multi-device token management
        Route::post('/device-tokens', [NotificationPreferenceController::class, 'registerDeviceToken']);
        Route::delete('/device-tokens', [NotificationPreferenceController::class, 'removeDeviceToken']);
    });
});

// ============================================================================
// UNIFIED MEMBERSHIP DOMAIN (Self-service user registration & status)
// ============================================================================

Route::prefix('membership')->middleware('auth:sanctum')->group(function () {
    Route::get('/types', [MembershipTypeController::class, 'index']);
    Route::post('/apply', [MembershipApplicationController::class, 'apply']);
    Route::get('/my-application', [MembershipApplicationController::class, 'myApplication']);
    Route::post('/my-application/revise', [MembershipApplicationController::class, 'revise']);
});

// ============================================================================
// STAFF PROTECTED ROUTES
// ============================================================================

Route::middleware(['auth:sanctum', 'staff-only'])->group(function () {

    // Dashboard
    Route::prefix('dashboard')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->middleware('permission:dashboard.view');
        Route::get('/borrowing-chart', [DashboardController::class, 'borrowingChart'])->middleware('permission:dashboard.view');
        Route::get('/popular-books', [DashboardController::class, 'popularBooks'])->middleware('permission:dashboard.view');
        Route::get('/active-members', [DashboardController::class, 'activeMembers'])->middleware('permission:dashboard.view');
        Route::get('/category-distribution', [DashboardController::class, 'categoryDistribution'])->middleware('permission:dashboard.view');
        Route::get('/member-type-distribution', [DashboardController::class, 'memberTypeDistribution'])->middleware('permission:dashboard.view');
        Route::get('/upcoming-due', [DashboardController::class, 'upcomingDue'])->middleware('permission:dashboard.view');
        Route::get('/fines-summary', [DashboardController::class, 'finesSummary'])->middleware('permission:dashboard.finance.view');
    });

    // Confirmations Management (All pending items)
    Route::prefix('confirmations')->group(function () {
        Route::get('/', [ConfirmationController::class, 'index'])->middleware('permission:confirmations.view');
        Route::get('/counts', [ConfirmationController::class, 'counts'])->middleware('permission:confirmations.view');
        Route::get('/registrations', [ConfirmationController::class, 'pendingRegistrations'])->middleware('permission:confirmations.view');
        Route::get('/borrowings', [ConfirmationController::class, 'pendingBorrowings'])->middleware('permission:confirmations.view');
        Route::get('/returns', [ConfirmationController::class, 'pendingReturns'])->middleware('permission:confirmations.view');
        Route::get('/extensions', [ConfirmationController::class, 'pendingExtensions'])->middleware('permission:confirmations.view');
    });

    // Categories CRUD
    Route::post('categories', [CategoryController::class, 'store'])->middleware('permission:categories.create');
    Route::put('categories/{category}', [CategoryController::class, 'update'])->middleware('permission:categories.update');
    Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->middleware('permission:categories.delete');

    // Books CRUD
    Route::post('books', [BookController::class, 'store'])->middleware('permission:books.create');
    Route::put('books/{book}', [BookController::class, 'update'])->middleware('permission:books.update');
    Route::delete('books/{book}', [BookController::class, 'destroy'])->middleware('permission:books.delete');
    Route::get('/books/{book}/qr-code', [BookController::class, 'qrCode'])->middleware('permission:books.qr');

    // Book Copies (Book Copy Management)
    Route::prefix('staff-notifications')->group(function () {
        Route::get('/', [StaffNotificationController::class, 'index'])->middleware('permission:copies.view');
        Route::post('/read-all', [StaffNotificationController::class, 'markAllRead'])->middleware('permission:copies.view');
        Route::post('/{staffNotification}/read', [StaffNotificationController::class, 'markRead'])
            ->whereNumber('staffNotification')->middleware('permission:copies.view');
    });

    Route::prefix('copies')->group(function () {
        Route::get('/', [BookCopyController::class, 'index'])->middleware('permission:copies.view');
        Route::get('/statistics', [BookCopyController::class, 'statistics'])->middleware('permission:copies.view');
        Route::get('/export', [BookCopyController::class, 'export'])->middleware('permission:copies.view');
        Route::post('/print/preview', [CopyPrintController::class, 'preview'])->middleware('permission:copies.label.print');
        Route::post('/print', [CopyPrintController::class, 'print'])->middleware('permission:copies.label.print');
        Route::post('/lookup', [BookCopyController::class, 'lookup'])->middleware('permission:copies.view');
        Route::post('/lookup/batch', [BookCopyController::class, 'lookupBatch'])->middleware('permission:copies.view');

        Route::post('/evidence', [CopyEvidenceController::class, 'store'])
            ->middleware('permission:copies.status.update');

        // Blueprint §8.3: rekonsiliasi jadi laporan read-only (D-Q2) —
        // aksi apply dihapus; index/summary dipindah ke grup laporan.
        Route::get('/reconciliation', [CopyReconciliationController::class, 'index'])
            ->middleware('permission:copies.reconcile');
        Route::get('/reconciliation/summary', [CopyReconciliationController::class, 'summary'])
            ->middleware('permission:copies.reconcile');
        Route::get('/activity', [BookCopyController::class, 'activity'])
            ->middleware('permission:copies.history.view');

        // Blueprint v1.0 §8.3 (Fase 10): endpoint label lama dihapus —
        // pencetakan QR kini dari daftar eksemplar (CopyPrintController).
        Route::post('/', [BookCopyController::class, 'store'])->middleware('permission:copies.create');
        Route::post('/bulk', [BookCopyController::class, 'bulkStore'])->middleware('permission:copies.create');

        Route::get('/{copy}', [BookCopyController::class, 'show'])->whereNumber('copy')
            ->middleware('permission:copies.view');
        Route::put('/{copy}', [BookCopyController::class, 'update'])->whereNumber('copy')
            ->middleware('permission:copies.update');
        Route::get('/{copy}/history', [BookCopyController::class, 'history'])->whereNumber('copy')
            ->middleware('permission:copies.history.view');
        Route::get('/{copy}/qr', [BookCopyController::class, 'qr'])->whereNumber('copy')
            ->middleware('permission:copies.qr.view');
        Route::post('/{copy}/condition', [BookCopyController::class, 'condition'])->whereNumber('copy')
            ->middleware('permission:copies.condition.update');
        Route::post('/{copy}/transition', [BookCopyController::class, 'transition'])->whereNumber('copy')
            ->middleware('permission:copies.status.update');
        Route::post('/{copy}/override', [BookCopyController::class, 'override'])->whereNumber('copy')
            ->middleware('permission:copies.override');
        Route::post('/{copy}/report-lost', [BookCopyController::class, 'reportLost'])->whereNumber('copy')
            ->middleware('permission:copies.lost.report');
        Route::post('/{copy}/resolve-found', [BookCopyController::class, 'resolveFound'])->whereNumber('copy')
            ->middleware('permission:copies.lost.resolve');
        // Blueprint §8.3: retire langsung dihapus — pengeluaran kini lewat
        // kasus pemeliharaan + persetujuan Admin (request-retirement →
        // approve-retirement).
        Route::post('/{copy}/print/reprint', [CopyPrintController::class, 'reprint'])->whereNumber('copy')
            ->middleware('permission:copies.label.print');
    });

    Route::get('/books/{book}/copies', [BookCopyController::class, 'byBook'])
        ->whereNumber('book')->middleware('permission:copies.view');
    Route::get('/books/{book}/availability', [BookCopyController::class, 'availability'])
        ->whereNumber('book')->middleware('permission:books.view');

    // Maintenance cases
    Route::prefix('maintenance')->group(function () {
        Route::get('/', [CopyMaintenanceController::class, 'index'])->middleware('permission:copies.maintenance.view');
        Route::post('/', [CopyMaintenanceController::class, 'store'])
            ->middleware('permission:copies.maintenance.manage,copies.maintenance.report');
        Route::put('/{copyMaintenance}', [CopyMaintenanceController::class, 'update'])
            ->whereNumber('copyMaintenance')->middleware('permission:copies.maintenance.manage');
        Route::post('/{copyMaintenance}/complete', [CopyMaintenanceController::class, 'complete'])
            ->whereNumber('copyMaintenance')->middleware('permission:copies.maintenance.manage');

        // Blueprint v1.0 §10 — alur approval Admin (K-4).
        Route::post('/{copyMaintenance}/submit', [CopyMaintenanceController::class, 'submit'])
            ->whereNumber('copyMaintenance')->middleware('permission:copies.maintenance.work');
        Route::post('/{copyMaintenance}/approve', [CopyMaintenanceController::class, 'approve'])
            ->whereNumber('copyMaintenance')->middleware('permission:copies.maintenance.approve');
        Route::post('/{copyMaintenance}/reject', [CopyMaintenanceController::class, 'reject'])
            ->whereNumber('copyMaintenance')->middleware('permission:copies.maintenance.approve');
        Route::post('/{copyMaintenance}/request-retirement', [CopyMaintenanceController::class, 'requestRetirement'])
            ->whereNumber('copyMaintenance')->middleware('permission:copies.retire.request');
        Route::post('/{copyMaintenance}/approve-retirement', [CopyMaintenanceController::class, 'approveRetirement'])
            ->whereNumber('copyMaintenance')->middleware('permission:copies.retire.approve');
        Route::post('/{copyMaintenance}/reject-retirement', [CopyMaintenanceController::class, 'rejectRetirement'])
            ->whereNumber('copyMaintenance')->middleware('permission:copies.retire.approve');
    });

    // Inspection sessions (stock opname)
    Route::prefix('inspection-sessions')->group(function () {
        Route::get('/', [CopyInspectionController::class, 'index'])->middleware('permission:copies.inspection.view');
        Route::post('/', [CopyInspectionController::class, 'store'])->middleware('permission:copies.inspection.manage');
        Route::get('/{inspectionSession}', [CopyInspectionController::class, 'show'])
            ->whereNumber('inspectionSession')->middleware('permission:copies.inspection.view');
        Route::post('/{inspectionSession}/start', [CopyInspectionController::class, 'start'])
            ->whereNumber('inspectionSession')->middleware('permission:copies.inspection.run');
        Route::post('/{inspectionSession}/scan', [CopyInspectionController::class, 'scan'])
            ->whereNumber('inspectionSession')->middleware('permission:copies.inspection.run');
        Route::post('/{inspectionSession}/complete', [CopyInspectionController::class, 'complete'])
            ->whereNumber('inspectionSession')->middleware('permission:copies.inspection.run');

        // Blueprint v1.0 §11 (K-3).
        Route::get('/{inspectionSession}/expected', [CopyInspectionController::class, 'expected'])
            ->whereNumber('inspectionSession')->middleware('permission:copies.inspection.view');
        Route::post('/{inspectionSession}/cancel', [CopyInspectionController::class, 'cancel'])
            ->whereNumber('inspectionSession')->middleware('permission:copies.inspection.manage');
        Route::get('/{inspectionSession}/report', [CopyInspectionController::class, 'report'])
            ->whereNumber('inspectionSession')->middleware('permission:copies.inspection.view');
    });

    // Locations (master rak)
    Route::prefix('locations')->group(function () {
        Route::get('/', [LocationController::class, 'index'])->middleware('permission:copies.view');
        Route::post('/', [LocationController::class, 'store'])->middleware('permission:copies.location.manage');
        Route::put('/{location}', [LocationController::class, 'update'])
            ->whereNumber('location')->middleware('permission:copies.location.manage');
    });

    // Media Storage
    Route::prefix('media')->group(function () {
        Route::get('/folders', [MediaStorageController::class, 'folders'])->middleware('permission:media.view');
        Route::get('/assets', [MediaStorageController::class, 'index'])->middleware('permission:media.view');
        Route::post('/upload', [MediaStorageController::class, 'upload'])->middleware('permission:media.manage');
        Route::post('/folders', [MediaStorageController::class, 'createFolder'])->middleware('permission:media.manage');
        Route::patch('/folder/rename', [MediaStorageController::class, 'renameFolder'])->middleware('permission:media.manage');
        Route::delete('/folder', [MediaStorageController::class, 'destroyFolder'])->middleware('permission:media.manage');
        Route::post('/move', [MediaStorageController::class, 'move'])->middleware('permission:media.manage');
        Route::patch('/file/rename', [MediaStorageController::class, 'renameFile'])->middleware('permission:media.manage');
        Route::delete('/asset', [MediaStorageController::class, 'destroy'])->middleware('permission:media.manage');
    });

    // Members Management
    Route::prefix('members')->group(function () {
        Route::get('/', [MemberController::class, 'index'])->middleware('permission:members.view');
        Route::post('/', [MemberController::class, 'store'])->middleware('permission:members.create');
        Route::get('/search', [MemberController::class, 'search'])->middleware('permission:members.view');
        Route::get('/lookup-user', [MemberController::class, 'lookupUser'])->middleware('permission:members.create');
        Route::get('/pending', [MemberController::class, 'pending'])->middleware('permission:members.view');
        Route::get('/{member}', [MemberController::class, 'show'])->middleware('permission:members.view');
        Route::put('/{member}', [MemberController::class, 'update'])->middleware('permission:members.update');
        Route::delete('/{member}', [MemberController::class, 'destroy'])->middleware('permission:members.delete');
        Route::post('/{member}/toggle-status', [MemberController::class, 'toggleStatus'])->middleware('permission:members.status');
        Route::post('/{member}/approve', [MemberController::class, 'approve'])->middleware('permission:members.approve');
        Route::post('/{member}/reject', [MemberController::class, 'reject'])->middleware('permission:members.reject');
        Route::post('/{member}/link-account', [MemberController::class, 'linkAccount'])->middleware('permission:members.create');
        Route::post('/{member}/verify-identity', [MemberController::class, 'verifyIdentity'])->middleware('permission:members.update');
        Route::post('/{member}/pay-fines', [MemberController::class, 'payFines'])->middleware('permission:members.fines.pay');
        Route::get('/{member}/fine-details', [MemberController::class, 'fineDetails'])->middleware('permission:members.fines.view');
        Route::post('/{member}/reset-password', [MemberController::class, 'resetPassword'])->middleware('permission:members.reset_password');
        Route::get('/{member}/borrowings', [MemberController::class, 'borrowings'])->middleware('permission:members.view');
        Route::get('/{member}/audit-logs', [MemberController::class, 'auditLogs'])->middleware('permission:members.view');
    });

    // Membership Types & Policies Management (Staff/Admin)
    Route::prefix('membership-types')->group(function () {
        Route::get('/', [MembershipTypeController::class, 'index'])->middleware('permission:membership_types.view');
        Route::post('/', [MembershipTypeController::class, 'store'])->middleware('permission:membership_types.manage');
        Route::get('/{membershipType}', [MembershipTypeController::class, 'show'])->middleware('permission:membership_types.view');
        Route::put('/{membershipType}', [MembershipTypeController::class, 'update'])->middleware('permission:membership_types.manage');
        Route::delete('/{membershipType}', [MembershipTypeController::class, 'destroy'])->middleware('permission:membership_types.manage');
    });

    // Membership Applications Review (Staff/Admin)
    Route::prefix('membership-applications')->group(function () {
        Route::get('/', [MembershipApplicationController::class, 'staffIndex'])->middleware('permission:membership_applications.view');
        Route::get('/{application}', [MembershipApplicationController::class, 'staffShow'])->middleware('permission:membership_applications.view');
        Route::post('/{application}/review', [MembershipApplicationController::class, 'staffReview'])->middleware('permission:membership_applications.review');
    });

    // Mobile Users Management (Guest + Member Accounts)
    Route::prefix('users')->group(function () {
        Route::get('/', [UserManagementController::class, 'index'])->middleware('permission:users.view');
        Route::get('/{user}', [UserManagementController::class, 'show'])->middleware('permission:users.view');
        Route::post('/{user}/status', [UserManagementController::class, 'updateStatus'])->middleware('permission:users.status');
    });

    // Borrowings Management
    Route::prefix('borrowings')->group(function () {
        Route::get('/', [BorrowingController::class, 'index'])->middleware('permission:borrowings.view');
        Route::post('/', [BorrowingController::class, 'store'])->middleware('permission:borrowings.create');
        Route::get('/quote', [BorrowingController::class, 'quote'])->middleware('permission:borrowings.view');
        Route::post('/checkout', [BorrowingController::class, 'checkoutBatch'])->middleware('permission:borrowings.create');
        Route::get('/active', [BorrowingController::class, 'active'])->middleware('permission:borrowings.view');
        Route::get('/pending', [BorrowingController::class, 'pending'])->middleware('permission:borrowings.view');
        Route::get('/waiting-return', [BorrowingController::class, 'waitingReturn'])->middleware('permission:borrowings.view');
        Route::get('/overdue', [BorrowingController::class, 'overdue'])->middleware('permission:borrowings.view');
        Route::get('/{borrowing}', [BorrowingController::class, 'show'])->middleware('permission:borrowings.view');
        Route::post('/{borrowing}/confirm', [BorrowingController::class, 'confirm'])->middleware('permission:borrowings.approve');
        Route::post('/{borrowing}/reject', [BorrowingController::class, 'reject'])->middleware('permission:borrowings.reject');
        Route::post('/{borrowing}/extend', [BorrowingController::class, 'extend'])->middleware('permission:borrowings.approve');
        Route::post('/{borrowing}/return', [BorrowingController::class, 'returnBook'])->middleware('permission:borrowings.return');
        Route::post('/{borrowing}/checkin', [BorrowingController::class, 'checkin'])->middleware('permission:borrowings.return');
        Route::post('/{borrowing}/confirm-return', [BorrowingController::class, 'confirmReturn'])->middleware('permission:borrowings.return.approve');
        Route::post('/{borrowing}/reject-return', [BorrowingController::class, 'rejectReturn'])->middleware('permission:borrowings.return.approve');
        Route::post('/scan-borrow', [BorrowingController::class, 'scanBorrow'])->middleware('permission:borrowings.scan');
        Route::post('/scan-return', [BorrowingController::class, 'scanReturn'])->middleware('permission:borrowings.scan');
        // Identifikasi peminjam dari QR eksemplar (tanpa memilih anggota dulu).
        Route::post('/lookup-copy', [BorrowingController::class, 'lookupCopy'])->middleware('permission:borrowings.view');
        Route::post('/update-overdue', [BorrowingController::class, 'updateOverdueStatus'])->middleware('permission:borrowings.overdue.update');
    });

    // Extension Requests Management
    Route::prefix('extensions')->group(function () {
        Route::get('/', [ExtensionRequestController::class, 'index'])->middleware('permission:borrowings.view');
        Route::get('/pending', [ExtensionRequestController::class, 'pending'])->middleware('permission:borrowings.view');
        Route::get('/{extensionRequest}', [ExtensionRequestController::class, 'show'])->middleware('permission:borrowings.view');
        Route::post('/{extensionRequest}/approve', [ExtensionRequestController::class, 'approve'])->middleware('permission:extensions.approve');
        Route::post('/{extensionRequest}/reject', [ExtensionRequestController::class, 'reject'])->middleware('permission:extensions.reject');
        Route::get('/borrowing/{borrowing}', [ExtensionRequestController::class, 'byBorrowing'])->middleware('permission:borrowings.view');
    });

    // ==================== MODERASI KONTEN ====================
    // Ulasan tertulis (reviews) dihapus per konsep Social Reading revisi.
    // Moderasi konten komunitas (komentar & balasan) memakai
    // ContentReport + ModerationCase pada prefix community di bawah.

    // Community Moderation (Staff) — Phase 5
    Route::prefix('community')->group(function () {
        Route::get('/overview', [CommunityReportController::class, 'overview'])
            ->middleware('permission:community.view');
        Route::get('/reports', [CommunityReportController::class, 'index'])
            ->middleware('permission:community.view');
        Route::get('/reports/{report}', [CommunityReportController::class, 'show'])
            ->whereNumber('report')
            ->middleware('permission:community.view');
        Route::post('/reports/{report}/resolve', [CommunityReportController::class, 'resolve'])
            ->whereNumber('report')
            ->middleware('permission:community.moderate');

        Route::get('/appeals', [CommunityAppealController::class, 'index'])
            ->middleware('permission:community.view');
        Route::post('/appeals/{appeal}/decide', [CommunityAppealController::class, 'decide'])
            ->whereNumber('appeal')
            ->middleware('permission:community.appeal');
    });

    // Notifications Management (Staff)
    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'staffIndex'])->middleware('permission:notifications.view');
        Route::get('/stats', [NotificationController::class, 'staffStats'])->middleware('permission:notifications.view');
        Route::post('/send', [NotificationController::class, 'send'])->middleware('permission:notifications.send');
        Route::post('/broadcast', [NotificationController::class, 'broadcast'])->middleware('permission:notifications.send');
        Route::delete('/{notification}', [NotificationController::class, 'staffDestroy'])->middleware('permission:notifications.send');
    });

    // Reports
    Route::prefix('reports')->group(function () {
        Route::get('/borrowings', [ReportController::class, 'borrowings'])->middleware('permission:reports.view');
        Route::get('/members', [ReportController::class, 'members'])->middleware('permission:reports.view');
        Route::get('/books', [ReportController::class, 'books'])->middleware('permission:reports.view');
        Route::get('/fines', [ReportController::class, 'fines'])->middleware('permission:reports.view');
        Route::get('/overdue', [ReportController::class, 'overdue'])->middleware('permission:reports.view');
    });

    // Fine management
    Route::prefix('fines')->group(function () {
        Route::get('/', [FineController::class, 'index'])->middleware('permission:fines.view');
        Route::post('/sync-gateway', [FineController::class, 'syncGateway'])->middleware('permission:fines.view');
        Route::post('/manual', [FineController::class, 'createManualFine'])->middleware('permission:fines.create');
        Route::get('/{fineCase}', [FineController::class, 'show'])->middleware('permission:fines.view');
        Route::post('/{fineCase}/pay-manual', [FineController::class, 'payManual'])->middleware('permission:fines.pay');
        Route::post('/{fineCase}/transactions/{fineTransaction}/void', [FineController::class, 'voidManualPayment'])->middleware('permission:fines.pay');
        Route::post('/{fineCase}/pay-midtrans', [FineController::class, 'createGatewayPayment'])->middleware('permission:fines.gateway');
    });

    Route::get('/fine-payments/{fineTransaction}/invoice', [FineController::class, 'invoice'])->middleware('permission:fines.view');

    // Settings Management
    Route::prefix('settings')->group(function () {
        Route::get('/', [SettingController::class, 'index'])->middleware('permission:settings.view');
        Route::get('/{key}', [SettingController::class, 'show'])->middleware('permission:settings.view');
        Route::put('/{key}', [SettingController::class, 'update'])->middleware('permission:settings.manage');
        Route::post('/bulk', [SettingController::class, 'bulkUpdate'])->middleware('permission:settings.manage');
        Route::post('/reset', [SettingController::class, 'resetToDefault'])->middleware('permission:settings.manage');
    });

    // Banners Management
    Route::prefix('banners')->group(function () {
        Route::get('/', [BannerController::class, 'index'])->middleware('permission:settings.view');
        Route::post('/', [BannerController::class, 'store'])->middleware('permission:settings.manage');
        Route::get('/{banner}', [BannerController::class, 'show'])->middleware('permission:settings.view');
        Route::put('/{banner}', [BannerController::class, 'update'])->middleware('permission:settings.manage');
        Route::delete('/{banner}', [BannerController::class, 'destroy'])->middleware('permission:settings.manage');
        Route::post('/{banner}/toggle-active', [BannerController::class, 'toggleActive'])->middleware('permission:settings.manage');
        Route::post('/reorder', [BannerController::class, 'reorder'])->middleware('permission:settings.manage');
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
        Route::post('/find-by-qr', [MobileCatalogController::class, 'findByQr']);
        Route::get('/popular', [MobileCatalogController::class, 'popular']);
        Route::get('/new-arrivals', [MobileCatalogController::class, 'newArrivals']);
        // Galeri "Jelajahi Buku Lainnya" (paginasi seluruh katalog)
        Route::get('/books', [MobileCatalogController::class, 'allBooks']);
        Route::get('/sync-updates', [MobileCatalogController::class, 'syncUpdates']);

        // Rating & komentar publik (status personal diisi bila token dikirim)
        Route::get('/books/{book}/ratings', [RatingController::class, 'summary'])
            ->middleware('throttle:social-read');
        Route::get('/books/{book}/comments', [CommentController::class, 'index'])
            ->middleware('throttle:social-read');
    });

    // Balasan komentar (publik, status personal bila token dikirim)
    Route::get('/comments/{comment}/replies', [CommentController::class, 'replies'])
        ->middleware('throttle:social-read');

    // Protected mobile routes
    Route::middleware('auth:sanctum')->group(function () {

        // Home with member stats
        Route::get('/home/authenticated', [MobileHomeController::class, 'index']);
        Route::get('/borrowing-rules', [MobileHomeController::class, 'borrowingRules']);

        // Cek kelayakan eksemplar (read-only, tanpa perubahan data)
        Route::middleware(['active-member', 'throttle:30,1'])
            ->post('/copies/eligibility', [MobileCopyController::class, 'eligibility']);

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
            Route::post('/{borrowing}/cancel', [MobileBorrowingController::class, 'cancel']);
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

        // ==================== RATING & KOMENTAR (PHASE 3) ====================
        Route::get('/books/{book}/my-rating-comments', [RatingController::class, 'mySummary']);

        Route::put('/ratings/{book}', [RatingController::class, 'upsert'])
            ->middleware(['social-member', 'throttle:social-follow']);
        Route::delete('/ratings/{book}', [RatingController::class, 'destroy'])
            ->middleware('social-member');

        Route::post('/catalog/books/{book}/comments', [CommentController::class, 'store'])
            ->middleware(['social-member', 'throttle:social-follow']);
        Route::post('/comments/{comment}/replies', [CommentController::class, 'storeReply'])
            ->middleware(['social-member', 'throttle:social-follow']);
        Route::patch('/comments/{comment}', [CommentController::class, 'update'])
            ->middleware('social-member');
        Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])
            ->middleware('social-member');
        Route::post('/comments/{comment}/like', [CommentController::class, 'like'])
            ->middleware(['social-member', 'throttle:social-follow']);
        Route::delete('/comments/{comment}/like', [CommentController::class, 'unlike'])
            ->middleware('social-member');
    });
});

// ============================================================================
// SOCIAL READING — PHASE 1 (profil, privasi, follow, block, mute)
// ============================================================================

Route::prefix('mobile/social')->middleware('social-enabled')->group(function () {
    // Profil publik (autentikasi opsional untuk relationship).
    Route::get('/profiles/{username}', [SocialProfileController::class, 'show'])
        ->middleware('throttle:social-read');

    // Tab profil: Buku Saya & Rating milik pemilik (privasi diperiksa di server;
    // `me` didukung untuk profil sendiri).
    Route::get('/profiles/{username}/collection', [SocialProfileController::class, 'collection'])
        ->middleware('throttle:social-read');
    Route::get('/profiles/{username}/ratings', [SocialProfileController::class, 'ratings'])
        ->middleware('throttle:social-read');

    // Beranda Social Reading: aktivitas terstruktur + penemuan buku.
    Route::get('/home', [SocialHomeController::class, 'index'])
        ->middleware('throttle:social-read');

    Route::middleware(['auth:sanctum'])->group(function () {
        Route::get('/profile/me', [SocialProfileController::class, 'me']);
        Route::put('/profile', [SocialProfileController::class, 'update']);
        Route::put('/profile/username', [SocialProfileController::class, 'changeUsername'])
            ->middleware('throttle:social-follow');
        Route::post('/profile/avatar', [SocialProfileController::class, 'uploadAvatar']);
        Route::delete('/profile/avatar', [SocialProfileController::class, 'deleteAvatar']);
        Route::get('/privacy', [SocialProfileController::class, 'privacy']);
        Route::put('/privacy', [SocialProfileController::class, 'updatePrivacy']);

        Route::get('/search/users', [SocialFollowController::class, 'search'])
            ->middleware('throttle:social-read');

        Route::get('/profiles/{username}/relationship', [SocialFollowController::class, 'relationship'])
            ->middleware('throttle:social-read');
        Route::post('/profiles/{username}/follow', [SocialFollowController::class, 'follow'])
            ->middleware('throttle:social-follow');
        Route::delete('/profiles/{username}/follow', [SocialFollowController::class, 'unfollow'])
            ->middleware('throttle:social-follow');
        Route::get('/profiles/{username}/followers', [SocialFollowController::class, 'followers'])
            ->middleware('throttle:social-read');
        Route::get('/profiles/{username}/following', [SocialFollowController::class, 'following'])
            ->middleware('throttle:social-read');
        Route::delete('/profiles/me/followers/{user}', [SocialFollowController::class, 'removeFollower'])
            ->whereNumber('user')
            ->middleware('throttle:social-follow');

        Route::get('/follow-requests', [SocialFollowController::class, 'requests'])
            ->middleware('throttle:social-read');
        Route::post('/follow-requests/{followRequest}/accept', [SocialFollowController::class, 'accept'])
            ->whereNumber('followRequest')
            ->middleware('throttle:social-follow');
        Route::post('/follow-requests/{followRequest}/reject', [SocialFollowController::class, 'reject'])
            ->whereNumber('followRequest')
            ->middleware('throttle:social-follow');
        Route::delete('/follow-requests/{followRequest}', [SocialFollowController::class, 'cancel'])
            ->whereNumber('followRequest')
            ->middleware('throttle:social-follow');

        Route::get('/blocks', [SocialBlockController::class, 'index']);
        Route::post('/blocks', [SocialBlockController::class, 'store'])
            ->middleware('throttle:social-follow');
        Route::delete('/blocks/{user}', [SocialBlockController::class, 'destroy'])
            ->whereNumber('user');

        Route::get('/mutes', [SocialMuteController::class, 'index']);
        Route::post('/mutes', [SocialMuteController::class, 'store'])
            ->middleware('throttle:social-follow');
        Route::delete('/mutes/{user}', [SocialMuteController::class, 'destroy'])
            ->whereNumber('user');

        // ==================== READING COLLECTION (C-01..C-04) ====================
        Route::get('/collection', [ReadingCollectionController::class, 'index'])
            ->middleware('throttle:social-read');
        Route::get('/collection/stats', [ReadingCollectionController::class, 'stats'])
            ->middleware('throttle:social-read');
        Route::put('/collection/{book}', [ReadingCollectionController::class, 'upsert'])
            ->whereNumber('book')
            ->middleware(['social-member', 'throttle:social-follow']);
        Route::delete('/collection/{book}', [ReadingCollectionController::class, 'destroy'])
            ->whereNumber('book')
            ->middleware('social-member');

        // ==================== READING LIST (L-01..L-15) ====================
        // follow/followers/copy koleksi dihapus per konsep Social Reading revisi:
        // profil orang lain hanya referensi bacaan, tanpa mekanisme sosial koleksi.
        Route::get('/lists/discover', [ReadingListController::class, 'discover'])
            ->middleware('throttle:social-read');

        Route::get('/lists', [ReadingListController::class, 'index'])
            ->middleware('throttle:social-read');
        Route::post('/lists', [ReadingListController::class, 'store'])
            ->middleware(['social-member', 'throttle:social-follow']);

        Route::put('/lists/{list}', [ReadingListController::class, 'update'])
            ->middleware(['social-member', 'throttle:social-follow']);
        Route::delete('/lists/{list}', [ReadingListController::class, 'destroy'])
            ->middleware('social-member');
        Route::post('/lists/{list}/cover', [ReadingListController::class, 'cover'])
            ->middleware('social-member');

        Route::post('/lists/{list}/books', [ReadingListController::class, 'addBooks'])
            ->middleware(['social-member', 'throttle:social-follow']);
        Route::delete('/lists/{list}/books/{book}', [ReadingListController::class, 'removeBook'])
            ->whereNumber('book')
            ->middleware('social-member');
        Route::put('/lists/{list}/books/order', [ReadingListController::class, 'reorder'])
            ->middleware('social-member');

        // Preferensi notifikasi per kategori (Phase 4)
        Route::get('/notification-preferences', [SocialNotificationPreferenceController::class, 'show']);
        Route::put('/notification-preferences', [SocialNotificationPreferenceController::class, 'update']);

        // ==================== MODERASI (S-01..S-05) ====================
        Route::get('/reports/reasons', [SocialReportController::class, 'reasons']);
        Route::post('/reports', [SocialReportController::class, 'store'])
            ->middleware(['social-member', 'throttle:social-follow']);

        Route::get('/restrictions/me', [SocialRestrictionController::class, 'index']);

        Route::get('/appeals', [SocialAppealController::class, 'index']);
        Route::post('/appeals', [SocialAppealController::class, 'store'])
            ->middleware(['social-member', 'throttle:social-follow']);
    });

    // L-03: detail list publik boleh dibaca tanpa login (visibility tetap dicek).
    Route::get('/lists/{list}', [ReadingListController::class, 'show'])
        ->middleware('throttle:social-read');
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
