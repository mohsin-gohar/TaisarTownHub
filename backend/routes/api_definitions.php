<?php

/*
|--------------------------------------------------------------------------
| Shared API route definitions (registered twice by routes/api.php)
|--------------------------------------------------------------------------
| This file is required once at the bare `/api` prefix (legacy contract used
| by the current frontend) and once inside the `/api/v1` prefix (versioned
| contract for future/public consumers). Controllers are shared; route names
| under v1 are prefixed `v1.` so both registrations coexist safely.
*/

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AdminAgencyController;
use App\Http\Controllers\Api\AdminAgencyOversightController;
use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\AdminFeaturedAgencyController;
use App\Http\Controllers\Api\AdminSystemController;
use App\Http\Controllers\Api\AdminUserController;
use App\Http\Controllers\Api\AgencyController;
use App\Http\Controllers\Api\AgencyStaffController;
use App\Http\Controllers\Api\AgencyVideoController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ClerkIdentityController;
use App\Http\Controllers\Api\ClerkWebhookController;
use App\Http\Controllers\Api\DealerController;
use App\Http\Controllers\Api\DealerFilesController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\FavoriteController;
use App\Http\Controllers\Api\FeaturedAgencyController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\InquiryController;
use App\Http\Controllers\Api\LeadController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\MapController;
use App\Http\Controllers\Api\MediaController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\PropertyController;
use App\Http\Controllers\Api\SavedSearchController;
use App\Http\Controllers\Api\SubscriptionController;
use App\Http\Controllers\Api\SupportController;
use App\Http\Controllers\Api\TransactionController;
use App\Http\Controllers\Api\WorkspaceController;

/*
|--------------------------------------------------------------------------
| Public / guest routes
|--------------------------------------------------------------------------
*/
Route::get('/catalog', [WorkspaceController::class, 'catalog'])->middleware('throttle:api.public');
Route::post('/subscribers', [WorkspaceController::class, 'subscribe'])->middleware('throttle:10,1');

Route::get('/health', [HealthController::class, 'index']);

/*
|--------------------------------------------------------------------------
| Authentication (Sanctum)
|--------------------------------------------------------------------------
*/
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:api.auth');
Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:api.auth');
Route::get('/auth/google/redirect', [AuthController::class, 'googleRedirect'])->middleware('throttle:api.auth');
Route::get('/auth/google/callback', [AuthController::class, 'googleCallback'])->middleware('throttle:api.auth');
Route::post('/auth/google/exchange', [AuthController::class, 'googleExchange'])->middleware('throttle:api.auth');
Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:api.auth');
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:api.auth');
Route::match(['get', 'post'], '/auth/email/verify', [AuthController::class, 'verifyEmail'])->middleware('throttle:api.auth');
// Phase 6 — second factor. Completes a pending sign-in (no token is issued
// before the code is verified); strictly rate limited.
Route::post('/auth/mfa/verify', [AuthController::class, 'mfaVerify'])->middleware('throttle:api.auth');
Route::post('/agency/register', [AgencyController::class, 'register'])->middleware('throttle:api.auth');
Route::post('/agency/invitations/accept', [AgencyStaffController::class, 'acceptInvitation'])->middleware('throttle:api.auth');

// Public directory of verified agencies. The featured roster must be
// registered before the `{id}` wildcard so it is never treated as an id.
Route::get('/agencies/featured', [FeaturedAgencyController::class, 'index'])->middleware('throttle:api.public');
Route::get('/agencies', [AgencyController::class, 'index'])->middleware('throttle:api.public');
Route::get('/agencies/{id}', [AgencyController::class, 'show'])->middleware('throttle:api.public');

// Public reads
Route::get('properties', [PropertyController::class, 'index'])->middleware('throttle:api.public');
Route::get('properties/{id}', [PropertyController::class, 'show'])->middleware('throttle:api.public');
Route::get('dealers', [DealerController::class, 'index'])->middleware('throttle:api.public');
Route::get('dealers/{id}', [DealerController::class, 'show'])->middleware('throttle:api.public');
Route::get('videos', [AgencyVideoController::class, 'index'])->middleware('throttle:api.public');
Route::get('videos/{id}', [AgencyVideoController::class, 'show'])->middleware('throttle:api.public');
Route::get('projects', [ProjectController::class, 'index'])->middleware('throttle:api.public');
Route::get('projects/{id}', [ProjectController::class, 'show'])->middleware('throttle:api.public');
Route::get('/plans', [SubscriptionController::class, 'plans'])->middleware('throttle:api.public');
Route::get('/locations', [LocationController::class, 'index'])->middleware('throttle:api.public');

  // Public maps
  Route::get('/maps', [MapController::class, 'publicIndex'])->middleware('throttle:api.public');
  Route::get('/maps/{slug}', [MapController::class, 'publicShow'])->middleware('throttle:api.public');
Route::get('/media/{id}/file', [MediaController::class, 'publicFile'])->middleware('throttle:api.public');

// G-10: public share links — the URL token is a capability; hashed lookup,
// expiry/revocation/download-cap enforced server-side, no auth.
Route::get('/shares/{token}/download', [DocumentController::class, 'sharedDownload'])->middleware('throttle:30,1');

// Payment gateway webhooks MUST stay public: the gateways call them without a
// Sanctum token. Authenticity is enforced inside the controller (Stripe
// signature verification / Flutterwave verif-hash) and both are throttled.
// Registering them inside the auth group made every real delivery a 401.
Route::post('/payments/webhook/stripe', [PaymentController::class, 'stripeWebhook'])->middleware(['throttle:60,1', 'payments.enabled']);
Route::post('/payments/webhook/flutterwave', [PaymentController::class, 'flutterwaveWebhook'])->middleware(['throttle:60,1', 'payments.enabled']);

// Clerk webhook: public, signature-verified by ClerkWebhookVerifier.
// Idempotent on svix_id; duplicate deliveries return success without reprocessing.
Route::post('/clerk/webhook', [ClerkWebhookController::class, 'handle'])->middleware('throttle:60,1');

// Public lead capture (property-scoped leads get agency-attached server-side).
// G-11 bot protection: submissions must first solve a signed, single-use,
// expiring math challenge issued by the endpoint below — no third-party
// captcha tracker is loaded into visitors' browsers.
Route::get('inquiries/captcha', [InquiryController::class, 'captcha'])->middleware('throttle:api.public');
Route::post('inquiries', [InquiryController::class, 'store'])->middleware('throttle:api.write');

/*
|--------------------------------------------------------------------------
| Authenticated — every route below requires a Sanctum token.
| The AgencyContext middleware (appended in bootstrap/app.php) resolves the
| acting agency from the user's OWN memberships on each request.
|--------------------------------------------------------------------------
*/
Route::middleware([\App\Http\Middleware\AuthenticateClerkOrSanctum::class, \App\Http\Middleware\EnsureMfaVerified::class])->group(function () {

    /* ---------- Auth ---------- */
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/logout-all', [AuthController::class, 'logoutAll']);
    Route::post('/auth/email/resend', [AuthController::class, 'resendEmailVerification'])->middleware('throttle:3,1');
    // Phase 6 — MFA enrolment, deactivation and sign-in history.
    Route::get('/auth/mfa/status', [AuthController::class, 'mfaStatus']);
    Route::post('/auth/mfa/setup', [AuthController::class, 'mfaSetup'])->middleware('throttle:5,1');
    Route::post('/auth/mfa/enable', [AuthController::class, 'mfaEnable'])->middleware('throttle:10,1');
    Route::post('/auth/mfa/disable', [AuthController::class, 'mfaDisable'])->middleware('throttle:10,1');
    // Clerk dual-auth: verify MFA for a verified Clerk session (sid). Never
    // issues a Sanctum token; requires Clerk authentication middleware.
    Route::post('/auth/mfa/verify-clerk-session', [AuthController::class, 'mfaVerifyClerkSession'])->middleware(\App\Http\Middleware\AuthenticateClerkOrSanctum::class);
    Route::get('/auth/login-history', [AuthController::class, 'loginHistory']);

    /* ---------- Legacy workspace sync (hardened) ---------- */
    Route::get('/workspace', [WorkspaceController::class, 'show']);
    Route::put('/workspace', [WorkspaceController::class, 'save']);

    /* ---------- Agency profile ---------- */
    Route::get('/agency/profile', [AgencyController::class, 'current']);
    Route::match(['put', 'patch'], '/agency/profile', [AgencyController::class, 'updateCurrent']);

    /* ---------- Agency staff, invitations & roles (auth required) ---------- */
    Route::get('/agency/members', [AgencyStaffController::class, 'members']);
    Route::post('/agency/members/invite', [AgencyStaffController::class, 'invite']);
    Route::match(['put', 'patch'], '/agency/members/{id}', [AgencyStaffController::class, 'updateMember']);
    Route::delete('/agency/members/{id}', [AgencyStaffController::class, 'removeMember']);
    Route::get('/agency/invitations', [AgencyStaffController::class, 'invitations']);
    Route::delete('/agency/invitations/{id}', [AgencyStaffController::class, 'revokeInvitation']);
    Route::get('/agency/roles', [AgencyStaffController::class, 'roles']);
    Route::post('/agency/roles', [AgencyStaffController::class, 'storeRole']);
    Route::match(['put', 'patch'], '/agency/roles/{id}', [AgencyStaffController::class, 'updateRole']);
    Route::delete('/agency/roles/{id}', [AgencyStaffController::class, 'destroyRole']);

    /* ---------- Property lifecycle (auth required) ---------- */
    Route::post('properties', [PropertyController::class, 'store']);
    Route::match(['put', 'patch'], 'properties/{id}', [PropertyController::class, 'update']);
    Route::delete('properties/{id}', [PropertyController::class, 'destroy']);
    Route::post('properties/{id}/submit', [PropertyController::class, 'submit']);
    Route::post('properties/{id}/approve', [PropertyController::class, 'approve']);
    Route::post('properties/{id}/reject', [PropertyController::class, 'reject']);
    Route::post('properties/{id}/feature', [PropertyController::class, 'feature']);
    Route::post('properties/{id}/visibility', [PropertyController::class, 'setMarketplaceVisibility']);
    Route::post('properties/{id}/restore', [PropertyController::class, 'restore']);
    Route::get('/moderation/queue', [PropertyController::class, 'moderationQueue']);

    /* ---------- Dealers (legacy CRUD, auth required) ---------- */
    Route::post('dealers', [DealerController::class, 'store']);
    Route::match(['put', 'patch'], 'dealers/{id}', [DealerController::class, 'update']);
    Route::delete('dealers/{id}', [DealerController::class, 'destroy']);

    /* ---------- Dealer files & sales attribution (auth required) ---------- */
    Route::get('dealer-files', [DealerFilesController::class, 'index']);
    Route::post('dealer-files', [DealerFilesController::class, 'store']);
    Route::post('dealer-files/{id}/sell', [DealerFilesController::class, 'sell']);
    Route::get('dealers/{dealerId}/sales-report', [DealerFilesController::class, 'salesReport']);
    Route::get('sales-report', [DealerFilesController::class, 'allSalesReport']);

    /* ---------- Video engagement (auth required — no impersonation) ---------- */
    Route::post('videos', [AgencyVideoController::class, 'store'])->middleware('throttle:10,1');
    Route::post('videos/{id}/like', [AgencyVideoController::class, 'like'])->middleware('throttle:30,1');
    Route::post('videos/{id}/comments', [AgencyVideoController::class, 'comment'])->middleware('throttle:10,1');

    /* ---------- Legacy inquiries (auth required) ---------- */
    Route::get('inquiries', [InquiryController::class, 'index']);
    Route::patch('inquiries/{id}/status', [InquiryController::class, 'updateStatus']);
    Route::patch('inquiries/{id}/notes', [InquiryController::class, 'updateNotes']);
    Route::delete('inquiries/{id}', [InquiryController::class, 'destroy']);

    /* ---------- CRM pipeline (agency leads, auth required) ---------- */
    Route::get('/agency/leads', [LeadController::class, 'index']);
    Route::get('/agency/leads/export', [LeadController::class, 'export']);
    Route::post('/agency/leads', [LeadController::class, 'store']);
    Route::get('/agency/leads/{id}', [LeadController::class, 'show']);
    Route::match(['put', 'patch'], '/agency/leads/{id}', [LeadController::class, 'update']);
    Route::post('/agency/leads/{id}/assign', [LeadController::class, 'assign']);
    Route::post('/agency/leads/{id}/activities', [LeadController::class, 'storeActivity']);
    Route::delete('/agency/leads/{id}', [LeadController::class, 'destroy']);

    /* ---------- Document vault (private disk streaming, auth required) ---------- */
    Route::get('/agency/documents', [DocumentController::class, 'index']);
    // Upload endpoints get their own limiter so bulk-abusive clients cannot
    // ride the general 60/min API budget (per-file limits still apply).
    Route::post('/agency/documents', [DocumentController::class, 'store'])->middleware('throttle:20,1');
    Route::match(['put', 'patch'], '/agency/documents/{id}', [DocumentController::class, 'update']);
    Route::delete('/agency/documents/{id}', [DocumentController::class, 'destroy']);
    Route::post('/agency/documents/{id}/versions', [DocumentController::class, 'storeVersion'])->middleware('throttle:20,1');
    Route::get('/agency/documents/{id}/versions', [DocumentController::class, 'versions']);
    Route::get('/agency/documents/{id}/download', [DocumentController::class, 'download']);
    Route::get('/agency/documents/{id}/preview', [DocumentController::class, 'preview']);
    Route::get('/agency/documents/{id}/shares', [DocumentController::class, 'sharesIndex']);
    Route::post('/agency/documents/{id}/shares', [DocumentController::class, 'sharesStore']);
    Route::delete('/agency/documents/{id}/shares/{shareId}', [DocumentController::class, 'sharesRevoke']);
    Route::post('/agency/documents/{id}/restore', [DocumentController::class, 'restore']);
    Route::delete('/agency/documents/{id}/permanent', [DocumentController::class, 'forceDestroy']);
    Route::get('/agency/documents/{id}/access-logs', [DocumentController::class, 'accessLogs']);
    // Scan lifecycle: quarantine visibility + rescan + storage usage.
    Route::get('/agency/documents-quarantine', [DocumentController::class, 'quarantineIndex']);
    Route::post('/agency/documents/{id}/rescan', [DocumentController::class, 'rescan']);
    Route::get('/agency/documents/storage-usage', [DocumentController::class, 'usage']);
    Route::get('/agency/documents-activity', [DocumentController::class, 'activity']);
    Route::get('/agency/document-folders', [DocumentController::class, 'folders']);
    Route::post('/agency/document-folders', [DocumentController::class, 'storeFolder']);
    Route::delete('/agency/document-folders/{id}', [DocumentController::class, 'destroyFolder']);

    /* ---------- Media studio (auth required) ---------- */
    Route::get('/agency/media', [MediaController::class, 'index']);
    Route::post('/agency/media', [MediaController::class, 'store'])->middleware('throttle:20,1');
    Route::match(['put', 'patch'], '/agency/media/{id}', [MediaController::class, 'update']);
    Route::delete('/agency/media/{id}', [MediaController::class, 'destroy']);
    Route::post('/agency/media/{id}/sell', [MediaController::class, 'sell']);
    Route::get('/agency/media/{id}/file', [MediaController::class, 'file']);

    /* ---------- Finance: deals, payments, schedules, commissions (auth required) ---------- */
    Route::get('/agency/transactions', [FinanceController::class, 'index']);
    Route::post('/agency/transactions', [FinanceController::class, 'store']);
    Route::get('/agency/transactions/{id}', [FinanceController::class, 'show']);
    Route::match(['put', 'patch'], '/agency/transactions/{id}', [FinanceController::class, 'update']);
    Route::post('/agency/transactions/{id}/void', [FinanceController::class, 'void']);
    Route::post('/agency/transactions/{id}/approve', [FinanceController::class, 'approve']);
    Route::get('/agency/transactions/{id}/payments', [FinanceController::class, 'payments']);
    Route::post('/agency/transactions/{id}/payments', [FinanceController::class, 'storePayment']);
    Route::post('/agency/transactions/{id}/schedules', [FinanceController::class, 'storeSchedules']);
    Route::post('/agency/transactions/{id}/commissions', [FinanceController::class, 'storeCommission']);
    Route::delete('/agency/payments/{id}', [FinanceController::class, 'destroyPayment']);
    Route::get('/agency/commissions', [FinanceController::class, 'commissions']);
    Route::match(['put', 'patch'], '/agency/commissions/{id}', [FinanceController::class, 'updateCommission']);

    /* ---------- Legacy transactions (auth required) ---------- */
    Route::get('transactions', [TransactionController::class, 'index']);
    Route::post('transactions', [TransactionController::class, 'store']);

    /* ---------- Notifications (auth required) ---------- */
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead']);

    /* ---------- Favorites (per-account, auth required) ---------- */
    Route::get('/favorites', [FavoriteController::class, 'index']);
    Route::post('/favorites/{propertyId}', [FavoriteController::class, 'toggle']);
    Route::delete('/favorites/{propertyId}', [FavoriteController::class, 'destroy']);

    /* ---------- Saved searches + email alerts (per-account) ---------- */
    Route::get('/saved-searches', [SavedSearchController::class, 'index']);
    Route::post('/saved-searches', [SavedSearchController::class, 'store'])->middleware('throttle:30,1');
    Route::match(['put', 'patch'], '/saved-searches/{id}', [SavedSearchController::class, 'update'])->middleware('throttle:30,1');
    Route::delete('/saved-searches/{id}', [SavedSearchController::class, 'destroy']);

    /* ---------- Locations & categories (reads public above) ---------- */
    Route::get('/locations/admin', [LocationController::class, 'adminIndex']);
    Route::post('/locations/sectors', [LocationController::class, 'storeSector']);
    Route::match(['put', 'patch'], '/locations/sectors/{id}', [LocationController::class, 'updateSector']);
    Route::post('/locations/blocks', [LocationController::class, 'storeBlock']);
    Route::post('/locations/categories', [LocationController::class, 'storeCategory']);

    /* ---------- Subscriptions (agency view, auth required) ---------- */
    Route::get('/agency/subscription', [SubscriptionController::class, 'current']);
    Route::get('/agency/subscription/invoices', [SubscriptionController::class, 'invoices']);

    /* ---------- Agency expenses (auth required) ---------- */
    Route::get('/agency/expenses', [FinanceController::class, 'expensesIndex']);
    Route::post('/agency/expenses', [FinanceController::class, 'expensesStore']);
    Route::delete('/agency/expenses/{id}', [FinanceController::class, 'expensesDestroy']);

    /* ---------- Agency financial report (date-filtered, auth required) ---------- */
    Route::get('/agency/reports', [FinanceController::class, 'reports']);

    /* ---------- Support desk (self-service, auth required) ---------- */
    Route::get('/support/tickets', [SupportController::class, 'index']);
    Route::post('/support/tickets', [SupportController::class, 'store']);
    Route::get('/support/tickets/{id}', [SupportController::class, 'show']);
    Route::post('/support/tickets/{id}/messages', [SupportController::class, 'storeMessage']);
    Route::post('/support/tickets/{id}/status', [SupportController::class, 'updateStatus']);

    /* ---------- Payments (Stripe / Flutterwave) ---------- */
    // Webhooks are registered in the public section above (gateways have no token).
    Route::post('/payments/subscription/checkout', [PaymentController::class, 'subscriptionCheckout'])->middleware(['throttle:10,1', 'payments.enabled']);
    Route::get('/payments/flutterwave/verify/{tx_ref}', [PaymentController::class, 'flutterwaveVerify'])->middleware(['throttle:30,1', 'payments.enabled']);
    Route::post('/payments/invoices/stripe', [PaymentController::class, 'stripeIssueInvoice'])->middleware(['throttle:10,1', 'payments.enabled']);
    Route::get('/payments/invoices/stripe/{invoice}', [PaymentController::class, 'stripeInvoiceStatus'])->middleware('throttle:30,1');

    /* ---------- Admin: dashboard analytics (auth required) ---------- */
    Route::get('/admin/dashboard', [AdminDashboardController::class, 'index']);
    Route::get('/admin/reports', [AdminDashboardController::class, 'reports']);

    /* ---------- Admin: agencies (auth required) ---------- */
    Route::get('/admin/agencies', [AdminAgencyController::class, 'index']);
    Route::get('/admin/agencies/{id}', [AdminAgencyController::class, 'show']);
    Route::match(['put', 'patch'], '/admin/agencies/{id}/verify', [AdminAgencyController::class, 'verify']);
    Route::match(['put', 'patch'], '/admin/agencies/{id}/status', [AdminAgencyController::class, 'status']);
    Route::match(['put', 'patch'], '/admin/agencies/{id}/storage-quota', [AdminAgencyController::class, 'updateStorageQuota']);
    Route::get('/admin/plans', [AdminAgencyController::class, 'plans']);
    Route::post('/admin/plans', [AdminAgencyController::class, 'storePlan']);
    Route::match(['put', 'patch'], '/admin/plans/{id}', [AdminAgencyController::class, 'updatePlan']);
    Route::put('/admin/agencies/{id}/subscription', [AdminAgencyController::class, 'assignSubscription']);

    /* ---------- Admin: featured-agency placements (auth required) ---------- */
    // Static segments are registered before the `{id}` route.
    Route::get('/admin/featured-agencies', [AdminFeaturedAgencyController::class, 'index']);
    Route::post('/admin/featured-agencies', [AdminFeaturedAgencyController::class, 'store']);
    Route::put('/admin/featured-agencies/order', [AdminFeaturedAgencyController::class, 'reorder']);
    Route::put('/admin/featured-agencies/settings', [AdminFeaturedAgencyController::class, 'updateSettings']);
    Route::post('/admin/featured-agencies/packages', [AdminFeaturedAgencyController::class, 'storePackage']);
    Route::put('/admin/featured-agencies/packages/{id}', [AdminFeaturedAgencyController::class, 'updatePackage']);
    Route::match(['put', 'patch'], '/admin/featured-agencies/{id}', [AdminFeaturedAgencyController::class, 'update']);
    Route::post('/admin/featured-agencies/{id}/cancel', [AdminFeaturedAgencyController::class, 'cancel']);

  /* ---------- Admin: map management (super admin only) ---------- */
  Route::get('/admin/maps', [MapController::class, 'adminIndex']);
  Route::post('/admin/maps', [MapController::class, 'store']);
  Route::post('/admin/maps/bulk', [MapController::class, 'bulk']);
  Route::put('/admin/maps/reorder', [MapController::class, 'reorder']);
  Route::post('/admin/maps/{id}/replace-image', [MapController::class, 'replaceImage']);
  Route::post('/admin/maps/{id}/toggle', [MapController::class, 'toggle']);
  Route::post('/admin/maps/{id}/feature', [MapController::class, 'feature']);
  Route::match(['put', 'patch'], '/admin/maps/{id}', [MapController::class, 'update']);
  Route::delete('/admin/maps/{id}', [MapController::class, 'destroy']);

    /* ---------- Admin: agency storage oversight (auth required) ---------- */
    Route::get('/admin/agencies-oversight', [AdminAgencyOversightController::class, 'index']);
    Route::get('/admin/agencies-oversight/{id}', [AdminAgencyOversightController::class, 'show']);

    /* ---------- Admin: subscription invoices (auth required) ---------- */
    Route::get('/admin/subscription-invoices', [AdminAgencyController::class, 'invoicesIndex']);
    Route::post('/admin/subscription-invoices', [AdminAgencyController::class, 'invoicesStore']);
    Route::post('/admin/subscription-invoices/{id}/verify', [AdminAgencyController::class, 'invoiceVerify']);

    /* ---------- Admin: support desk (auth required) ---------- */
    Route::get('/admin/support-tickets', [SupportController::class, 'adminIndex']);
    Route::get('/admin/support-tickets/assignable-staff', [SupportController::class, 'assignableStaff']);
    Route::post('/admin/support-tickets/{id}/assign', [SupportController::class, 'adminAssign']);

    /* ---------- Admin: users & roles (auth required) ---------- */
    Route::get('/admin/users', [AdminUserController::class, 'index']);
    Route::post('/admin/users', [AdminUserController::class, 'store']);
    Route::match(['put', 'patch'], '/admin/users/{id}', [AdminUserController::class, 'update']);
    Route::post('/admin/users/{id}/unlock', [AdminUserController::class, 'unlock']);
    Route::post('/admin/users/{id}/revoke-tokens', [AdminUserController::class, 'revokeTokens']);
    Route::get('/admin/roles', [AdminUserController::class, 'roles']);

    /* ---------- Admin: Clerk identity review queue (auth required) ---------- */
    Route::get('/admin/clerk-identities', [ClerkIdentityController::class, 'index']);
    Route::get('/admin/clerk-identities/candidates', [ClerkIdentityController::class, 'candidates']);
    Route::post('/admin/clerk-identities/link', [ClerkIdentityController::class, 'link']);
    Route::post('/admin/clerk-identities/revoke', [ClerkIdentityController::class, 'revoke']);

    /* ---------- Admin: audit trail & system settings (auth required) ---------- */
    Route::get('/admin/audit-logs', [AdminSystemController::class, 'auditLogs']);
    Route::get('/admin/settings', [AdminSystemController::class, 'settings']);
    Route::match(['put', 'patch'], '/admin/settings', [AdminSystemController::class, 'updateSetting']);
});
