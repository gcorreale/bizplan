<?php

declare(strict_types=1);

use App\Controllers\Admin\BannerController as AdminBanners;
use App\Controllers\Admin\CookieController as AdminCookies;
use App\Controllers\Admin\DashboardController as AdminDashboard;
use App\Controllers\Admin\PageController as AdminPages;
use App\Controllers\Admin\NewsletterController as AdminNewsletters;
use App\Controllers\Admin\ProfileController as AdminProfile;
use App\Controllers\Admin\SettingsController as AdminSettings;
use App\Controllers\Admin\StatsController as AdminStats;
use App\Controllers\Admin\SurveyController as AdminSurveys;
use App\Controllers\Admin\TemplateController as AdminTemplates;
use App\Controllers\Admin\UserController as AdminUsers;
use App\Controllers\Admin\VisitController as AdminVisits;
use App\Controllers\App\AccountController;
use App\Controllers\App\BudgetController;
use App\Controllers\App\DashboardController;
use App\Controllers\App\EventController;
use App\Controllers\App\MemberController;
use App\Controllers\App\ProfileController;
use App\Controllers\App\SurveyController as AppSurveys;
use App\Controllers\App\TransactionController;
use App\Controllers\BannerController;
use App\Controllers\AuthController;
use App\Controllers\InviteController;
use App\Controllers\CookieController;
use App\Controllers\HomeController;
use App\Core\Router;
use App\Middleware\AdminMiddleware;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\GuestMiddleware;

/** @var Router $router */

$router->get('/', [HomeController::class, 'index']);
$router->get('/cookie', [CookieController::class, 'show']);
$router->get('/b/{id}', [BannerController::class, 'click']);
$router->get('/invito', [InviteController::class, 'open']);
$router->get('/robots.txt', [HomeController::class, 'robots']);
$router->get('/manifest.webmanifest', [HomeController::class, 'manifest']);
$router->get('/sitemap.xml', [HomeController::class, 'sitemap']);

$router->group('', [GuestMiddleware::class], function (Router $router): void {
    $router->get('/login', [AuthController::class, 'showLogin']);
    $router->post('/login', [AuthController::class, 'login']);
    $router->get('/login/2fa', [AuthController::class, 'showTwoFactor']);
    $router->post('/login/2fa', [AuthController::class, 'verifyTwoFactor']);
    $router->get('/register', [AuthController::class, 'showRegister']);
    $router->post('/register', [AuthController::class, 'register']);
    $router->get('/password-dimenticata', [AuthController::class, 'showForgot']);
    $router->post('/password-dimenticata', [AuthController::class, 'sendForgot']);
    $router->get('/password/reimposta', [AuthController::class, 'showReset']);
    $router->post('/password/reimposta', [AuthController::class, 'resetPassword']);
});

$router->group('', [CsrfMiddleware::class], function (Router $router): void {
    $router->post('/logout', [AuthController::class, 'logout']);
    $router->post('/cookie', [CookieController::class, 'save']);
});

$router->group('', [CsrfMiddleware::class], function (Router $router): void {
    $router->get('/admin/login', [AuthController::class, 'showAdminLogin']);
    $router->post('/admin/login', [AuthController::class, 'adminLogin']);
    $router->get('/admin/login/2fa', [AuthController::class, 'showAdminTwoFactor']);
    $router->post('/admin/login/2fa', [AuthController::class, 'verifyAdminTwoFactor']);
    $router->post('/admin/logout', [AuthController::class, 'adminLogout']);
});

$router->group('/app', [AuthMiddleware::class], function (Router $router): void {
    $router->get('/', [DashboardController::class, 'index']);
    $router->get('/conti', [AccountController::class, 'index']);
    $router->get('/conti/nuovo', [AccountController::class, 'create']);
    $router->post('/conti', [AccountController::class, 'store']);
    $router->get('/conti/{id}', [AccountController::class, 'edit']);
    $router->post('/conti/{id}', [AccountController::class, 'update']);
    $router->post('/conti/{id}/elimina', [AccountController::class, 'destroy']);
    $router->get('/movimenti', [TransactionController::class, 'index']);
    $router->get('/movimenti/nuovo', [TransactionController::class, 'create']);
    $router->post('/movimenti', [TransactionController::class, 'store']);
    $router->get('/movimenti/{id}', [TransactionController::class, 'edit']);
    $router->post('/movimenti/{id}', [TransactionController::class, 'update']);
    $router->post('/movimenti/{id}/elimina', [TransactionController::class, 'destroy']);
    $router->get('/categorie', [TransactionController::class, 'categories']);
    $router->get('/categorie/nuovo', [TransactionController::class, 'createCategory']);
    $router->post('/categorie', [TransactionController::class, 'storeCategory']);
    $router->get('/categorie/{id}', [TransactionController::class, 'editCategory']);
    $router->post('/categorie/{id}', [TransactionController::class, 'updateCategory']);
    $router->post('/categorie/{id}/elimina', [TransactionController::class, 'destroyCategory']);
    $router->get('/budget', [BudgetController::class, 'index']);
    $router->post('/budget', [BudgetController::class, 'store']);
    $router->post('/budget/{id}/elimina', [BudgetController::class, 'destroy']);
    $router->get('/avvenimenti', [EventController::class, 'index']);
    $router->post('/avvenimenti', [EventController::class, 'store']);
    $router->get('/avvenimenti/{id}', [EventController::class, 'edit']);
    $router->post('/avvenimenti/{id}', [EventController::class, 'update']);
    $router->post('/avvenimenti/{id}/elimina', [EventController::class, 'destroy']);
    $router->get('/famiglia', [MemberController::class, 'index']);
    $router->get('/famiglia/nuovo', [MemberController::class, 'create']);
    $router->get('/famiglia/invito', [MemberController::class, 'showInvite']);
    $router->post('/famiglia/invito/accetta', [MemberController::class, 'accept']);
    $router->post('/famiglia/invito/rifiuta', [MemberController::class, 'decline']);
    $router->post('/famiglia', [MemberController::class, 'store']);
    $router->post('/famiglia/inviti/{id}/annulla', [MemberController::class, 'cancel']);
    $router->post('/famiglia/{id}/elimina', [MemberController::class, 'destroy']);
    $router->get('/about', [ProfileController::class, 'about']);
    $router->get('/profilo', [ProfileController::class, 'show']);
    $router->post('/profilo', [ProfileController::class, 'update']);
    $router->post('/profilo/condividi', [ProfileController::class, 'addMember']);
    $router->post('/profilo/condividi/{id}/rimuovi', [ProfileController::class, 'removeMember']);
    $router->get('/sicurezza', [ProfileController::class, 'security']);
    $router->post('/sicurezza/2fa', [ProfileController::class, 'enableTwoFactor']);
    $router->post('/sicurezza/2fa/conferma', [ProfileController::class, 'confirmTwoFactor']);
    $router->post('/sicurezza/2fa/disattiva', [ProfileController::class, 'disableTwoFactor']);
    $router->post('/sondaggio', [AppSurveys::class, 'store']);
    $router->post('/sondaggio/dopo', [AppSurveys::class, 'later']);
});

$router->group('/admin', [AdminMiddleware::class], function (Router $router): void {
    $router->get('/', [AdminDashboard::class, 'index']);
    $router->get('/statistiche', [AdminStats::class, 'index']);
    $router->get('/impostazioni', [AdminSettings::class, 'general']);
    $router->post('/impostazioni', [AdminSettings::class, 'saveGeneral']);
    $router->get('/aspetto', [AdminSettings::class, 'appearance']);
    $router->post('/aspetto', [AdminSettings::class, 'saveAppearance']);
    $router->get('/seo', [AdminSettings::class, 'seo']);
    $router->post('/seo', [AdminSettings::class, 'saveSeo']);
    $router->get('/smtp', [AdminSettings::class, 'smtp']);
    $router->post('/smtp', [AdminSettings::class, 'saveSmtp']);
    $router->post('/smtp/test', [AdminSettings::class, 'testSmtp']);
    $router->get('/newsletter', [AdminNewsletters::class, 'index']);
    $router->get('/newsletter/{id}', [AdminNewsletters::class, 'show']);
    $router->post('/newsletter', [AdminNewsletters::class, 'send']);
    $router->post('/newsletter/{id}/continua', [AdminNewsletters::class, 'continueSend']);
    $router->post('/newsletter/{id}/riprova', [AdminNewsletters::class, 'retry']);
    $router->post('/media', [AdminPages::class, 'upload']);
    $router->get('/pagine', [AdminPages::class, 'index']);
    $router->get('/pagine/nuovo', [AdminPages::class, 'create']);
    $router->post('/pagine', [AdminPages::class, 'store']);
    $router->get('/pagine/{id}', [AdminPages::class, 'edit']);
    $router->post('/pagine/{id}', [AdminPages::class, 'update']);
    $router->post('/pagine/{id}/elimina', [AdminPages::class, 'destroy']);
    $router->get('/template', [AdminTemplates::class, 'index']);
    $router->get('/template/nuovo', [AdminTemplates::class, 'create']);
    $router->post('/template', [AdminTemplates::class, 'store']);
    $router->get('/template/{id}', [AdminTemplates::class, 'edit']);
    $router->post('/template/{id}', [AdminTemplates::class, 'update']);
    $router->post('/template/{id}/elimina', [AdminTemplates::class, 'destroy']);
    $router->get('/utenti', [AdminUsers::class, 'index']);
    $router->get('/utenti/nuovo', [AdminUsers::class, 'create']);
    $router->post('/utenti', [AdminUsers::class, 'store']);
    $router->get('/utenti/{id}', [AdminUsers::class, 'edit']);
    $router->post('/utenti/{id}', [AdminUsers::class, 'update']);
    $router->post('/utenti/{id}/stato', [AdminUsers::class, 'toggle']);
    $router->get('/banner', [AdminBanners::class, 'index']);
    $router->get('/banner/nuovo', [AdminBanners::class, 'create']);
    $router->post('/banner', [AdminBanners::class, 'store']);
    $router->get('/banner/{id}', [AdminBanners::class, 'edit']);
    $router->post('/banner/{id}', [AdminBanners::class, 'update']);
    $router->post('/banner/{id}/elimina', [AdminBanners::class, 'destroy']);
    $router->get('/visite', [AdminVisits::class, 'index']);
    $router->get('/sondaggi', [AdminSurveys::class, 'index']);
    $router->get('/sondaggi/nuovo', [AdminSurveys::class, 'create']);
    $router->post('/sondaggi', [AdminSurveys::class, 'store']);
    $router->get('/sondaggi/{id}', [AdminSurveys::class, 'edit']);
    $router->post('/sondaggi/{id}', [AdminSurveys::class, 'update']);
    $router->post('/sondaggi/{id}/elimina', [AdminSurveys::class, 'destroy']);
    $router->get('/cookie', [AdminCookies::class, 'edit']);
    $router->post('/cookie', [AdminCookies::class, 'save']);
    $router->get('/account', [AdminProfile::class, 'show']);
    $router->post('/account', [AdminProfile::class, 'update']);
    $router->post('/account/2fa', [AdminProfile::class, 'enableTwoFactor']);
    $router->post('/account/2fa/conferma', [AdminProfile::class, 'confirmTwoFactor']);
});

$router->get('/{slug}', [HomeController::class, 'show']);
