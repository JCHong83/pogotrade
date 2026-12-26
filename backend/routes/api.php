<?php

use App\Http\Controllers\Account\AccountController;
use App\Http\Controllers\Auth\AccountSecurityController;
use App\Http\Controllers\Auth\CurrentUserController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\Billing\BillingController;
use App\Http\Controllers\Billing\PlansController;
use App\Http\Controllers\Companies\ClaimController;
use App\Http\Controllers\Companies\CompanyController;
use App\Http\Controllers\Companies\CompanyLogoController;
use App\Http\Controllers\Companies\DirectoryController;
use App\Http\Controllers\Companies\ProductController;
use App\Http\Controllers\Companies\ProductImageController;
use App\Http\Controllers\Companies\PublicCompanyController;
use App\Http\Controllers\Companies\RemovalRequestController;
use App\Http\Controllers\Companies\StatsController;
use App\Http\Controllers\Companies\TaxonomyController;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\Messaging\ChatRoomController;
use App\Http\Controllers\Messaging\ContactController;
use App\Http\Controllers\Messaging\ConversationController;
use App\Http\Controllers\Search\AiSearchController;
use App\Http\Controllers\Site\HomeController;
use App\Http\Controllers\Site\SitemapController;
use App\Http\Controllers\Team\InvitationController;
use App\Http\Controllers\Team\TeamController;
use Illuminate\Support\Facades\Route;

// For uptime monitors (see HealthController).
Route::get('/health', HealthController::class)->middleware('throttle:60,1,health');

// Every throttle:max,minutes,<name> has its own name: without one, all of them
// share a single counter per user (or per IP), whatever the route.
Route::prefix('v1')->group(function () {
    // Auth (cookie-based Sanctum SPA sessions)
    Route::group([], function () {
        Route::post('/register', RegisterController::class)->middleware('throttle:register');
        // Per IP; LoginRequest also limits failures per email (with and without the IP).
        Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:30,1,login');
        Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:5,1,forgot-password');
        Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1,reset-password');
    });

    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed:relative', 'throttle:10,1,verify-email'])
        ->name('verification.verify');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [SessionController::class, 'destroy']);
        Route::get('/user', [CurrentUserController::class, 'show']);
        Route::patch('/user', [CurrentUserController::class, 'update']);
        Route::get('/user/export', [AccountController::class, 'export'])->middleware('throttle:5,1,export');
        Route::get('/user/deletion', [AccountController::class, 'deletion']);
        Route::delete('/user', [AccountController::class, 'destroy'])->middleware('throttle:5,1,delete-account');
        // Both ask for the current password: limited like a login.
        Route::put('/user/email', [AccountSecurityController::class, 'changeEmail'])->middleware('throttle:5,1,change-email');
        Route::delete('/user/email', [AccountSecurityController::class, 'cancelEmailChange']);
        Route::put('/user/password', [AccountSecurityController::class, 'changePassword'])->middleware('throttle:5,1,change-password');
        Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
            ->middleware('throttle:6,1,verification-email');
    });

    // Public directory data, read mostly by the frontend server (see the public-read limiter)
    Route::middleware('throttle:public-read')->group(function () {
        Route::get('/taxonomy', TaxonomyController::class);
        Route::get('/plans', PlansController::class);
        Route::get('/home', HomeController::class);
        Route::get('/sitemap', [SitemapController::class, 'index']);
        Route::get('/sitemap/companies', [SitemapController::class, 'companies']);
        Route::get('/companies', DirectoryController::class);
        Route::get('/companies/{slug}', [PublicCompanyController::class, 'show']);
        Route::get('/companies/{slug}/products/{productSlug}', [PublicCompanyController::class, 'product']);
    });
    Route::get('/companies/{slug}/contact-details', [ContactController::class, 'details'])->middleware('throttle:20,1,contact-details');
    Route::post('/companies/{slug}/removal-request', [RemovalRequestController::class, 'store'])->middleware('throttle:5,60,removal-request');
    Route::get('/removal-requests/{removalRequest}/confirm', [RemovalRequestController::class, 'confirm'])
        ->middleware(['signed:relative', 'throttle:10,1,confirm-removal'])
        ->name('removal.confirm');

    // Sent by the browser once a public page has loaded, for company dashboards
    Route::post('/stats/views', [StatsController::class, 'view'])->middleware('throttle:60,1,stats-views');
    Route::post('/stats/appearances', [StatsController::class, 'appearances'])->middleware('throttle:60,1,stats-appearances');

    // Contact between companies (verified email required)
    Route::middleware(['auth:sanctum', 'verified'])->group(function () {
        Route::get('/companies/{slug}/contact', [ContactController::class, 'show']);
        Route::post('/companies/{slug}/contact', [ContactController::class, 'store'])->middleware('throttle:10,1,contact');

        // AI search (Pro), counted against the company's monthly allowance
        Route::post('/ai-search', AiSearchController::class)->middleware('throttle:10,1,ai-search');

        Route::get('/conversations', [ConversationController::class, 'index']);
        Route::get('/conversations/counts', [ConversationController::class, 'counts']);
        Route::get('/conversations/{conversation}', [ConversationController::class, 'show']);
        Route::post('/conversations/{conversation}/accept', [ConversationController::class, 'accept']);
        Route::post('/conversations/{conversation}/decline', [ConversationController::class, 'decline']);
        // Chat rooms of an accepted conversation, and their messages
        Route::post('/conversations/{conversation}/rooms', [ChatRoomController::class, 'store'])->middleware('throttle:20,1,chat-room');
        Route::patch('/conversations/{conversation}/rooms/{room}', [ChatRoomController::class, 'update'])->middleware('throttle:30,1,chat-room');
        Route::get('/conversations/{conversation}/rooms/{room}/messages', [ChatRoomController::class, 'messages']);
        Route::post('/conversations/{conversation}/rooms/{room}/messages', [ChatRoomController::class, 'send'])->middleware('throttle:60,1,message');
        Route::post('/conversations/{conversation}/rooms/{room}/read', [ChatRoomController::class, 'read'])->middleware('throttle:120,1,chat-read');
        Route::get('/conversations/{conversation}/messages/{message}', [ChatRoomController::class, 'message']);
        Route::post('/conversations/{conversation}/report', [ConversationController::class, 'report'])->middleware('throttle:10,1,report');
        Route::get('/conversations/{conversation}/attachments/{attachment}', [ConversationController::class, 'attachment']);
    });

    // The link sent to a claimant's company email: opened by whoever reads that inbox,
    // so no account is needed (the link is signed).
    Route::get('/claim-emails/{claim}/confirm', [ClaimController::class, 'confirmEmail'])
        ->middleware(['signed:relative', 'throttle:10,1,confirm-claim-email'])
        ->name('claim.confirm-email');

    // Taking over an imported company profile (verified email required)
    Route::middleware(['auth:sanctum', 'verified'])->prefix('claims')->group(function () {
        Route::get('/search', [ClaimController::class, 'search'])->middleware('throttle:60,1,claim-search');
        Route::get('/{slug}', [ClaimController::class, 'show']);
        Route::post('/{slug}', [ClaimController::class, 'store'])->middleware('throttle:5,1,claim');
        Route::post('/{slug}/documents', [ClaimController::class, 'storeWithDocuments'])->middleware('throttle:5,1,claim');
    });

    // Invitations to join a company's team, for the person invited (verified email required)
    Route::middleware(['auth:sanctum', 'verified'])->prefix('invitations')->group(function () {
        Route::get('/', [InvitationController::class, 'index']);
        Route::post('/{invitation}/accept', [InvitationController::class, 'accept']);
        Route::post('/{invitation}/decline', [InvitationController::class, 'decline']);
    });

    // Managing your own company (verified email required)
    Route::middleware(['auth:sanctum', 'verified'])->prefix('manage')->group(function () {
        Route::get('/companies', [CompanyController::class, 'index']);
        Route::post('/companies', [CompanyController::class, 'store'])->middleware('throttle:10,1,create-company');
        Route::get('/companies/{company}', [CompanyController::class, 'show']);
        Route::patch('/companies/{company}', [CompanyController::class, 'update'])->middleware('throttle:60,1,edit');
        Route::delete('/companies/{company}', [CompanyController::class, 'destroy']);
        Route::post('/companies/{company}/translate', [CompanyController::class, 'translate'])->middleware(['plan.feature:translation', 'throttle:3,60,translate']);
        Route::post('/companies/{company}/logo', [CompanyLogoController::class, 'store']);
        Route::delete('/companies/{company}/logo', [CompanyLogoController::class, 'destroy']);
        Route::get('/companies/{company}/dashboard', DashboardController::class);

        Route::get('/companies/{company}/billing', [BillingController::class, 'show']);
        Route::post('/companies/{company}/checkout', [BillingController::class, 'checkout'])->middleware('throttle:10,1,checkout');
        Route::post('/companies/{company}/billing-portal', [BillingController::class, 'portal'])->middleware('throttle:10,1,billing-portal');

        Route::get('/companies/{company}/team', [TeamController::class, 'show']);
        Route::post('/companies/{company}/invitations', [TeamController::class, 'invite'])->middleware('throttle:20,1,invite');
        Route::delete('/companies/{company}/invitations/{invitation}', [TeamController::class, 'cancel']);
        Route::patch('/companies/{company}/members/{member}', [TeamController::class, 'updateMember']);
        Route::delete('/companies/{company}/members/{member}', [TeamController::class, 'removeMember']);

        Route::post('/companies/{company}/products', [ProductController::class, 'store'])->middleware('throttle:60,1,edit');
        Route::get('/products/{product}', [ProductController::class, 'show']);
        Route::patch('/products/{product}', [ProductController::class, 'update'])->middleware('throttle:60,1,edit');
        Route::delete('/products/{product}', [ProductController::class, 'destroy']);
        Route::post('/products/{product}/images', [ProductImageController::class, 'store']);
        Route::delete('/product-images/{image}', [ProductImageController::class, 'destroy']);
    });
});
