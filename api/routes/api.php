<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Access\AcademyStaffController;
use App\Http\Controllers\Api\V1\Access\AuditController;
use App\Http\Controllers\Api\V1\Access\BrandingController;
use App\Http\Controllers\Api\V1\Access\RoleController;
use App\Http\Controllers\Api\V1\Access\SupportSessionController;
use App\Http\Controllers\Api\V1\Access\TwoStepTeamController;
use App\Http\Controllers\Api\V1\Access\UserRoleController;
use App\Http\Controllers\Api\V1\Apply\ContractController;
use App\Http\Controllers\Api\V1\Apply\InterviewController;
use App\Http\Controllers\Api\V1\Apply\InterviewLinkController;
use App\Http\Controllers\Api\V1\Apply\SignLinkController;
use App\Http\Controllers\Api\V1\Assessment\AssessmentSettingsController;
use App\Http\Controllers\Api\V1\Assessment\AssessorController;
use App\Http\Controllers\Api\V1\Assessment\AssessorDeskController;
use App\Http\Controllers\Api\V1\Assessment\ModerationController;
use App\Http\Controllers\Api\V1\Assessment\PracticalReviewController;
use App\Http\Controllers\Api\V1\Assessment\ResultsController;
use App\Http\Controllers\Api\V1\Assessment\TestController;
use App\Http\Controllers\Api\V1\Assistant\AssistantController;
use App\Http\Controllers\Api\V1\Attendance\AttendanceController;
use App\Http\Controllers\Api\V1\Attendance\PhoneController;
use App\Http\Controllers\Api\V1\Attendance\PracticalController;
use App\Http\Controllers\Api\V1\Auth\AccountController;
use App\Http\Controllers\Api\V1\Auth\ConfirmIdentityController;
use App\Http\Controllers\Api\V1\Auth\InvitationController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\PasskeyController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Auth\SecureAccountController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\Auth\SignInMethodsController;
use App\Http\Controllers\Api\V1\Auth\TwoFactorController;
use App\Http\Controllers\Api\V1\Billing\BillingSettingsController;
use App\Http\Controllers\Api\V1\Billing\GatewaySettingsController;
use App\Http\Controllers\Api\V1\Billing\InvoiceController;
use App\Http\Controllers\Api\V1\Billing\LicenceController;
use App\Http\Controllers\Api\V1\Billing\OnlinePaymentController;
use App\Http\Controllers\Api\V1\Billing\PackageController;
use App\Http\Controllers\Api\V1\Billing\PlanController;
use App\Http\Controllers\Api\V1\Billing\PlatformBillingController;
use App\Http\Controllers\Api\V1\Billing\PriceListController;
use App\Http\Controllers\Api\V1\Billing\ShopController;
use App\Http\Controllers\Api\V1\Billing\SignupController;
use App\Http\Controllers\Api\V1\Centres\CentreController;
use App\Http\Controllers\Api\V1\Cohorts\CohortController;
use App\Http\Controllers\Api\V1\CurrentTenantController;
use App\Http\Controllers\Api\V1\Documents\AcceptanceLetterController;
use App\Http\Controllers\Api\V1\Documents\DocumentCheckController;
use App\Http\Controllers\Api\V1\Documents\DocumentController;
use App\Http\Controllers\Api\V1\Documents\InductionController;
use App\Http\Controllers\Api\V1\Documents\LetterheadController;
use App\Http\Controllers\Api\V1\Documents\SignatureTrailController;
use App\Http\Controllers\Api\V1\Documents\TemplateController;
use App\Http\Controllers\Api\V1\DomainAllowedController;
use App\Http\Controllers\Api\V1\Exit\ExitController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Learn\CourseAssessmentController;
use App\Http\Controllers\Api\V1\Learn\FlashcardController;
use App\Http\Controllers\Api\V1\Learn\LearnController;
use App\Http\Controllers\Api\V1\Learn\LearnListenController;
use App\Http\Controllers\Api\V1\Learn\MessageController;
use App\Http\Controllers\Api\V1\Learn\PathController;
use App\Http\Controllers\Api\V1\Learn\PracticalLogController;
use App\Http\Controllers\Api\V1\Learn\ShareController;
use App\Http\Controllers\Api\V1\Learn\WalletController;
use App\Http\Controllers\Api\V1\Learners\LearnerController;
use App\Http\Controllers\Api\V1\People\PhoneCheckController;
use App\Http\Controllers\Api\V1\Platform\AddressSettingsController;
use App\Http\Controllers\Api\V1\Platform\AiSettingsController;
use App\Http\Controllers\Api\V1\Platform\AvatarSettingsController;
use App\Http\Controllers\Api\V1\Platform\HqTeamController;
use App\Http\Controllers\Api\V1\Platform\MailSettingsController;
use App\Http\Controllers\Api\V1\Platform\PictureSettingsController;
use App\Http\Controllers\Api\V1\Platform\PresenterTrialController;
use App\Http\Controllers\Api\V1\Platform\SecurityController as PlatformSecurityController;
use App\Http\Controllers\Api\V1\Platform\SetupController;
use App\Http\Controllers\Api\V1\Platform\SpeechSettingsController;
use App\Http\Controllers\Api\V1\Platform\TestCodesController;
use App\Http\Controllers\Api\V1\Platform\TrainerPresenterAdminController;
use App\Http\Controllers\Api\V1\Platform\TwoStepSettingController;
use App\Http\Controllers\Api\V1\PresenterTrialReviewController;
use App\Http\Controllers\Api\V1\Programmes\CatalogueController;
use App\Http\Controllers\Api\V1\Programmes\CoverageController;
use App\Http\Controllers\Api\V1\Programmes\CrosswalkController;
use App\Http\Controllers\Api\V1\Programmes\PlatformProgrammeController;
use App\Http\Controllers\Api\V1\Programmes\ProductionController;
use App\Http\Controllers\Api\V1\Programmes\ProgrammeStudioController;
use App\Http\Controllers\Api\V1\Programmes\ProviderProgrammeController;
use App\Http\Controllers\Api\V1\Programmes\ReferencePageController;
use App\Http\Controllers\Api\V1\Programmes\ReviewQueueController;
use App\Http\Controllers\Api\V1\Programmes\SimulatorGalleryController;
use App\Http\Controllers\Api\V1\Programmes\SimulatorReviewController;
use App\Http\Controllers\Api\V1\Programmes\UnitStandardController;
use App\Http\Controllers\Api\V1\Projects\CompanyController;
use App\Http\Controllers\Api\V1\Projects\CompanyPortalController;
use App\Http\Controllers\Api\V1\Projects\ProjectController;
use App\Http\Controllers\Api\V1\Projects\ProjectReportController;
use App\Http\Controllers\Api\V1\Projects\StipendController;
use App\Http\Controllers\Api\V1\Providers\AcademyController;
use App\Http\Controllers\Api\V1\Providers\AddonController;
use App\Http\Controllers\Api\V1\Providers\LegalController;
use App\Http\Controllers\Api\V1\Providers\ProviderController;
use App\Http\Controllers\Api\V1\Providers\TrainerPresenterController;
use App\Http\Controllers\Api\V1\Qcto\QctoController;
use App\Http\Controllers\Api\V1\Quality\VerificationController;
use App\Http\Controllers\Api\V1\Quality\VerificationDocumentController;
use App\Http\Controllers\Api\V1\Reports\AttemptReportController;
use App\Http\Controllers\Api\V1\Reports\EnrolmentReportController;
use App\Http\Controllers\Api\V1\Reports\MictSheetController;
use App\Http\Controllers\Api\V1\Reports\PerformanceController;
use App\Http\Controllers\Api\V1\Reports\ReportsController;
use App\Http\Controllers\Api\V1\Sites\AcademyWebsitesController;
use App\Http\Controllers\Api\V1\Sites\ApplicationController;
use App\Http\Controllers\Api\V1\Sites\CentrePageController;
use App\Http\Controllers\Api\V1\Sites\OpeningController;
use App\Http\Controllers\Api\V1\Sites\PreviewSignupController;
use App\Http\Controllers\Api\V1\Sites\SiteAdminController;
use App\Http\Controllers\Api\V1\Sites\TasterController;
use App\Http\Controllers\Api\V1\Sites\WebsiteQuestionsController;
use App\Http\Controllers\Api\V1\Staff\StaffController;
use App\Http\Controllers\Api\V1\Studio\AssessmentPlanController;
use App\Http\Controllers\Api\V1\Studio\CodeRunController;
use App\Http\Controllers\Api\V1\Studio\FeedbackController;
use App\Http\Controllers\Api\V1\Studio\LessonStudioController;
use App\Http\Controllers\Api\V1\Studio\ProgrammeBuildController;
use App\Http\Controllers\Api\V1\Studio\ReadinessController;
use App\Http\Controllers\Api\V1\Studio\SimulatorHealthController;
use App\Http\Controllers\Api\V1\Testing\TestOutboxController;
use App\Http\Controllers\Api\V1\TrapController;
use App\Http\Controllers\Api\V1\Workplace\LogbookController;
use App\Http\Controllers\Api\V1\Workplace\MentorController;
use App\Models\ContentComment;
use Illuminate\Support\Facades\Route;

/*
| Versioned API. Every route lives under /api/v1 so future versions can run side by side.
*/

/** Sign-in and account routes, shared by training providers and HQ (each in its own context). */
$authRoutes = function (bool $platform): void {
    Route::middleware('throttle:auth')->group(function () use ($platform): void {
        if (! $platform) {
            Route::post('/auth/otp/request', [LoginController::class, 'requestCode'])->name('auth.otp.request');
            Route::post('/auth/otp/verify', [LoginController::class, 'verifyCode'])->name('auth.otp.verify');
        }
        Route::post('/auth/login', [LoginController::class, 'password'])->name('auth.login');
        Route::post('/auth/secure-account', SecureAccountController::class)->middleware('throttle:10,1')->name('auth.secure'); // SEC-1a
        Route::post('/auth/passkey/options', [PasskeyController::class, 'signInOptions'])->middleware('throttle:20,1')->name('auth.passkey.options'); // SEC-1c
        Route::post('/auth/passkey', [PasskeyController::class, 'signIn'])->middleware('throttle:10,1')->name('auth.passkey'); // SEC-1c
        Route::post('/auth/device-check', [LoginController::class, 'deviceCheck'])->middleware('throttle:10,1')->name('auth.device-check'); // SEC-1d option A
        Route::post('/auth/two-factor/challenge', [LoginController::class, 'twoFactor'])->name('auth.two-factor.challenge');
        Route::post('/auth/password/forgot', [PasswordResetController::class, 'forgot'])->name('auth.password.forgot');
        Route::post('/auth/password/reset', [PasswordResetController::class, 'reset'])->name('auth.password.reset');
    });

    $signedIn = $platform ? ['auth:sanctum', 'platform.staff', 'active'] : ['auth:sanctum', 'active'];

    Route::middleware($signedIn)->group(function (): void {
        Route::get('/session', SessionController::class)->name('session');
        Route::get('/auth/me', [AccountController::class, 'me'])->name('auth.me');
        Route::patch('/auth/preferences', [AccountController::class, 'preferences'])->name('auth.preferences');
        Route::post('/auth/logout', [AccountController::class, 'logout'])->name('auth.logout');
        Route::post('/auth/consents', [AccountController::class, 'consent'])->name('auth.consents');
        Route::get('/auth/sessions', [AccountController::class, 'sessions'])->name('auth.sessions');
        Route::get('/auth/sign-in-methods', [SignInMethodsController::class, 'show'])->name('auth.methods'); // OB-5c
        Route::put('/auth/password', [SignInMethodsController::class, 'password'])->middleware('throttle:10,1')->name('auth.password.set');
        Route::post('/auth/email/code', [SignInMethodsController::class, 'emailCode'])->middleware('throttle:6,1')->name('auth.email.code');
        Route::put('/auth/email', [SignInMethodsController::class, 'email'])->middleware(['throttle:10,1', 'confirmed'])->name('auth.email.set');
        Route::post('/auth/sessions/sign-out-others', [AccountController::class, 'signOutOthers'])->name('auth.sessions.others'); // SEC-1a
        Route::get('/auth/passkeys', [PasskeyController::class, 'index'])->name('auth.passkeys'); // SEC-1c
        Route::post('/auth/passkeys/options', [PasskeyController::class, 'options'])->middleware('throttle:10,1')->name('auth.passkeys.options');
        Route::post('/auth/passkeys', [PasskeyController::class, 'store'])->middleware(['throttle:10,1', 'confirmed'])->name('auth.passkeys.store');
        Route::delete('/auth/passkeys/{id}', [PasskeyController::class, 'destroy'])->middleware('confirmed')->name('auth.passkeys.destroy');
        Route::delete('/auth/sessions/{id}', [AccountController::class, 'revokeSession'])->name('auth.sessions.revoke');
        Route::post('/auth/two-factor', [TwoFactorController::class, 'enable'])->name('auth.two-factor.enable');
        Route::post('/auth/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('auth.two-factor.confirm');
        // SEC-3: "Confirm it's you" before risky actions (password, authenticator code or a code to the phone).
        Route::post('/auth/confirm/code', [ConfirmIdentityController::class, 'sendCode'])->middleware('throttle:5,1')->name('auth.confirm.code');
        Route::post('/auth/confirm', [ConfirmIdentityController::class, 'confirm'])->middleware('throttle:10,1')->name('auth.confirm');
        Route::delete('/auth/two-factor', [TwoFactorController::class, 'disable'])->middleware('confirmed')->name('auth.two-factor.disable');
    });
};

/** J3a: the Ask assistant, for every signed-in person (provider staff, learners and HQ). */
$assistantRoutes = function (): void {
    Route::get('/assistant', [AssistantController::class, 'show'])->name('assistant.show');
    Route::post('/assistant/ask', [AssistantController::class, 'ask'])->middleware('throttle:15,1')->name('assistant.ask');
    Route::post('/assistant/listen', [AssistantController::class, 'listen'])->middleware('throttle:12,1')->name('assistant.listen');
    Route::post('/assistant/speak', [AssistantController::class, 'speak'])->middleware('throttle:20,1')->name('assistant.speak');
};

/** Roles, permissions and people's roles (a provider's, or HQ's own when $platform). */
$accessRoutes = function (bool $platform): void {
    $manage = $platform ? 'permission:roles.manage_platform' : 'permission:roles.manage_tenant';
    $view = $platform ? 'permission:roles.manage_platform' : 'permission:roles.manage_tenant|staff.manage';

    Route::get('/permissions', [RoleController::class, 'permissions'])->middleware($view)->name('permissions.index');
    Route::get('/roles', [RoleController::class, 'index'])->middleware($view)->name('roles.index');
    Route::post('/roles', [RoleController::class, 'store'])->middleware([$manage, 'confirmed'])->name('roles.store');
    Route::patch('/roles/{role}', [RoleController::class, 'update'])->middleware([$manage, 'confirmed'])->name('roles.update');
    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->middleware([$manage, 'confirmed'])->name('roles.destroy');
    Route::get('/roles/{role}/preview', [RoleController::class, 'preview'])->middleware($view)->name('roles.preview');
    Route::get('/users/{user}/roles', [UserRoleController::class, 'show'])->middleware($view)->name('users.roles.show');
    Route::put('/users/{user}/roles', [UserRoleController::class, 'update'])->middleware([$platform ? $manage : 'permission:staff.manage', 'confirmed'])->name('users.roles.update');
    // SEC-1d: who still has to set up two-step sign-in, and the reset for a lost phone.
    Route::get('/two-step/team', [TwoStepTeamController::class, 'index'])->middleware($platform ? $manage : 'permission:staff.manage')->name('two-step.team');
    Route::post('/users/{user}/two-step/reset', [TwoStepTeamController::class, 'reset'])->whereUuid('user')->middleware([$platform ? $manage : 'permission:staff.manage', 'throttle:10,1'])->name('users.two-step.reset');
};

Route::prefix('v1')->name('api.v1.')->group(function () use ($authRoutes, $accessRoutes, $assistantRoutes): void {
    Route::get('/health', HealthController::class)->name('health');

    // SEC-4: the edge server sends well-known attack paths here; the address is blocked for a day.
    Route::any('/trap', TrapController::class)->name('trap');

    // Edge server asks this before issuing an HTTPS certificate for a host.
    Route::get('/internal/domain-allowed', DomainAllowedController::class)
        ->middleware('throttle:120,1')
        ->name('internal.domain-allowed');

    // Payment gateway notifications (public, signed by each gateway; see App\Billing\OnlinePayments).
    Route::post('/payments/{driver}/notify', [OnlinePaymentController::class, 'notify'])->whereAlpha('driver')->middleware('throttle:120,1')->name('payments.notify');

    // CP-3: "Set up your academy" (public when HQ allows it, or by HQ's link). No academy exists yet.
    Route::prefix('signup')->name('signup.')->group(function (): void {
        Route::get('/offer', [SignupController::class, 'offer'])->middleware('throttle:60,1')->name('offer');
        Route::post('/quote', [SignupController::class, 'quote'])->middleware('throttle:60,1')->name('quote');
        Route::post('/website-preview', [SignupController::class, 'websitePreview'])->middleware('throttle:60,1')->name('website-preview'); // WT-2
        Route::get('/address', [SignupController::class, 'address'])->middleware('throttle:40,1')->name('address'); // address suggestions while typing
        Route::post('/codes', [SignupController::class, 'codes'])->middleware('throttle:6,10')->name('codes'); // OB-1: confirm email and phone
        Route::post('/', [SignupController::class, 'store'])->middleware('throttle:10,10')->name('store');
        Route::get('/link/{token}', [SignupController::class, 'link'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:30,1')->name('link');
        Route::post('/link/{token}', [SignupController::class, 'storeLink'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:10,10')->name('link.store');
    });

    // A3: the prospect's blind presenter trial (HQ shares the link; no account, expires after 14 days).
    Route::middleware('throttle:30,1')->group(function (): void {
        Route::get('/presenter-trial/{token}', [PresenterTrialReviewController::class, 'show'])->name('presenter-trial.show');
        Route::post('/presenter-trial/{token}/{trial}', [PresenterTrialReviewController::class, 'choose'])->whereUuid('trial')->name('presenter-trial.choose');
    });

    // Training provider context (provider sub-domain, custom domain, or X-Tenant on platform hosts).
    Route::middleware(['tenant', 'support'])->group(function () use ($authRoutes, $accessRoutes, $assistantRoutes): void {
        Route::get('/tenant', CurrentTenantController::class)->name('tenant.current');
        Route::get('/site/taster', [TasterController::class, 'show'])->middleware('throttle:30,1')->name('site.taster'); // W6.2: public, no sign-in
        // C6b: free sign-up on the Try page (public, keyed by the visitor's private key).
        Route::post('/site/preview/signups', [PreviewSignupController::class, 'store'])->middleware('throttle:10,1,preview-signup')->name('site.preview.signup');
        Route::post('/site/preview/runs', [PreviewSignupController::class, 'run'])->middleware('throttle:30,1,preview-run')->name('site.preview.run');
        Route::post('/site/preview/confirm', [PreviewSignupController::class, 'confirm'])->middleware('throttle:10,1,preview-confirm')->name('site.preview.confirm');

        Route::middleware('throttle:auth')->group(function (): void {
            Route::get('/invitations/{token}', [InvitationController::class, 'show'])->name('invitations.show');
            Route::get('/checklists/{token}', [ShareController::class, 'show'])->name('checklists.show'); // read-only link a learner shared
            Route::get('/badges/{token}', [PathController::class, 'checkBadge'])->where('token', '[A-Za-z0-9]{32}')->name('badges.check'); // J2: a learner's shared unit badge
            Route::get('/verify/{code}', DocumentCheckController::class)->where('code', '[A-Za-z0-9]{24}')->name('documents.check'); // SF-3a: the QR check, no personal data
            Route::post('/verify/{code}/file', [DocumentCheckController::class, 'file'])->where('code', '[A-Za-z0-9]{24}')->middleware('throttle:20,1')->name('documents.check.file'); // 5c-S: check a copy
            // 5c-4: the registered phone checks in by itself (no sign-in): a challenge, then the phone's signed action.
            Route::post('/attend/{session}/challenge', [PhoneController::class, 'challenge'])->middleware('throttle:40,1')->name('attend.challenge');
            Route::post('/attend/{session}', [PhoneController::class, 'act'])->middleware('throttle:30,1')->name('attend.act');
            // PUSH-1: "Are you still here?" notifications with the page closed (web push, no app).
            Route::get('/push/key', [PhoneController::class, 'pushKey'])->middleware('throttle:60,1')->name('push.key');
            Route::post('/attend/{session}/push', [PhoneController::class, 'phonePush'])->middleware('throttle:20,1')->name('attend.push');
            Route::post('/attend/{session}/help', [PhoneController::class, 'phoneHelp'])->middleware('throttle:20,1')->name('attend.help'); // HELP-1
            // A workplace mentor's link: open, get a code on the mentor's phone, then confirm days (Sprint 5.3b).
            // U7-3c: a signer's link: code to their phone, read, type their name, share location, sign.
            Route::get('/sign/{token}', [SignLinkController::class, 'open'])->name('sign.open');
            Route::post('/sign/{token}/code', [SignLinkController::class, 'code'])->name('sign.code');
            Route::post('/sign/{token}/verify', [SignLinkController::class, 'verify'])->name('sign.verify');
            Route::get('/sign/{token}/view', [SignLinkController::class, 'view'])->name('sign.view');
            Route::get('/sign/{token}/documents/{document}', [SignLinkController::class, 'document'])->whereUuid('document')->name('sign.document');
            Route::post('/sign/{token}/sign', [SignLinkController::class, 'sign'])->name('sign.sign');
            // U7-3b: an applicant's invite-only interview link (a code goes to their own phone).
            Route::get('/interview/{token}', [InterviewLinkController::class, 'open'])->name('interview.open');
            Route::post('/interview/{token}/code', [InterviewLinkController::class, 'code'])->name('interview.code');
            Route::post('/interview/{token}/verify', [InterviewLinkController::class, 'verify'])->name('interview.verify');
            Route::get('/interview/{token}/view', [InterviewLinkController::class, 'view'])->name('interview.view');
            Route::post('/interview/{token}/book', [InterviewLinkController::class, 'book'])->name('interview.book');
            Route::get('/mentor/{token}', [MentorController::class, 'open'])->name('mentor.open');
            Route::post('/mentor/{token}/code', [MentorController::class, 'code'])->name('mentor.code');
            Route::post('/mentor/{token}/verify', [MentorController::class, 'verify'])->name('mentor.verify');
            Route::get('/mentor/{token}/days', [MentorController::class, 'linkDays'])->name('mentor.days');
            Route::post('/mentor/{token}/days', [MentorController::class, 'linkDecide'])->name('mentor.decide');
            Route::post('/mentor/{token}/statement', [MentorController::class, 'linkSign'])->name('mentor.statement'); // SF-4b
            Route::get('/learn/documents/file/{token}', [WalletController::class, 'file'])->middleware('throttle:30,1')->name('learn.documents.file'); // SF-4e-2: the app's one-time link
            Route::post('/invitations/{token}/code', [InvitationController::class, 'sendCode'])->name('invitations.code');
            Route::post('/invitations/{token}/accept', [InvitationController::class, 'accept'])->name('invitations.accept');
        });

        $authRoutes(false);

        Route::middleware(['auth:sanctum', 'active', 'consented', 'provider.open', 'two_step'])->group(function () use ($accessRoutes, $assistantRoutes): void {
            $accessRoutes(false);
            $assistantRoutes();
            Route::get('/audit', [AuditController::class, 'index'])->middleware('permission:audit.view_tenant')->name('audit.index');
            Route::middleware(['permission:stipends.manage', 'throttle:60,1'])->group(function (): void { // U7-4b: monthly stipend proof (finance)
                Route::get('/projects/{project}/stipends', [StipendController::class, 'index'])->whereUuid('project')->name('projects.stipends');
                Route::post('/projects/{project}/stipends', [StipendController::class, 'store'])->whereUuid('project')->name('projects.stipends.store');
                Route::get('/stipend-proofs/{proof}/{which}', [StipendController::class, 'file'])->whereUuid('proof')->whereIn('which', ['register', 'statement'])->name('stipends.file');
            });
            Route::get('/learners/{learner}/bank', [ContractController::class, 'bank'])->whereUuid('learner')->middleware(['permission:stipends.manage', 'throttle:30,1'])->name('learners.bank'); // U7-3c
            // U7-2a: SETA projects (contracts), tranches and the board.
            Route::middleware('permission:projects.view')->group(function (): void {
                Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
                Route::get('/projects/{project}', [ProjectController::class, 'show'])->whereUuid('project')->name('projects.show');
            });
            Route::middleware(['permission:projects.manage', 'throttle:30,1'])->group(function (): void {
                Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
                Route::patch('/projects/{project}', [ProjectController::class, 'update'])->whereUuid('project')->name('projects.update');
                Route::put('/projects/{project}/tranches', [ProjectController::class, 'tranches'])->whereUuid('project')->name('projects.tranches');
                Route::put('/cohorts/{cohort}/project', [ProjectController::class, 'assign'])->whereUuid('cohort')->name('cohorts.project');
                // U7-5a: monitoring reports from live data, and claim packs.
                Route::get('/projects/{project}/reports', [ProjectReportController::class, 'index'])->whereUuid('project')->name('projects.reports');
                Route::post('/projects/{project}/reports', [ProjectReportController::class, 'store'])->whereUuid('project')->name('projects.reports.store');
                Route::get('/projects/{project}/reports/{document}/file', [ProjectReportController::class, 'file'])->whereUuid(['project', 'document'])->name('projects.reports.file');
                Route::get('/projects/{project}/tranches/{tranche}/claim-pack', [ProjectReportController::class, 'claimPack'])->whereUuid(['project', 'tranche'])->middleware(['throttle:10,1', 'confirmed'])->name('projects.claim-pack'); // SEC-7: learners' documents
            });
            // U7-2b: contracting companies, their learners and their contacts' time-limited access.
            Route::middleware(['permission:projects.manage', 'throttle:30,1'])->group(function (): void {
                Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');
                Route::post('/companies', [CompanyController::class, 'store'])->name('companies.store');
                Route::patch('/companies/{company}', [CompanyController::class, 'update'])->whereUuid('company')->name('companies.update');
                Route::get('/projects/{project}/companies', [CompanyController::class, 'project'])->whereUuid('project')->name('projects.companies');
                Route::post('/projects/{project}/companies', [CompanyController::class, 'attach'])->whereUuid('project')->name('projects.companies.attach');
                Route::post('/projects/{project}/companies/{company}/access', [CompanyController::class, 'invite'])->whereUuid(['project', 'company'])->name('projects.companies.invite');
                Route::put('/enrolments/{enrolment}/company', [CompanyController::class, 'assign'])->whereUuid('enrolment')->name('enrolments.company');
                Route::patch('/company-access/{access}', [CompanyController::class, 'extend'])->whereUuid('access')->name('company-access.extend');
                Route::delete('/company-access/{access}', [CompanyController::class, 'end'])->whereUuid('access')->name('company-access.end');
            });
            Route::middleware('permission:company.portal')->prefix('/company')->name('company.')->group(function (): void {
                Route::get('/', [CompanyPortalController::class, 'index'])->name('index');
                Route::get('/projects/{project}', [CompanyPortalController::class, 'show'])->whereUuid('project')->name('show');
                Route::get('/projects/{project}/stipends', [StipendController::class, 'companyIndex'])->whereUuid('project')->name('stipends'); // U7-4b
                Route::post('/projects/{project}/stipends', [StipendController::class, 'companyStore'])->whereUuid('project')->middleware('throttle:30,1')->name('stipends.store');
                Route::get('/projects/{project}/interviews', [InterviewController::class, 'companyBoard'])->whereUuid('project')->name('interviews'); // U7-3b
                Route::post('/projects/{project}/slots', [InterviewController::class, 'companyAddSlot'])->whereUuid('project')->middleware('throttle:60,1')->name('slots.store');
                Route::delete('/projects/{project}/slots/{slot}', [InterviewController::class, 'companyRemoveSlot'])->whereUuid(['project', 'slot'])->name('slots.destroy');
                Route::post('/projects/{project}/interviews/{interview}/outcome', [InterviewController::class, 'companyOutcome'])->whereUuid(['project', 'interview'])->name('interviews.outcome');
                Route::get('/projects/{project}/interviews/{interview}/cv', [InterviewController::class, 'companyCv'])->whereUuid(['project', 'interview'])->middleware('throttle:30,1')->name('interviews.cv'); // OB-7: only with the applicant's consent
                Route::post('/projects/{project}/interviews/{interview}/notes', [InterviewController::class, 'companyNote'])->whereUuid(['project', 'interview'])->middleware('throttle:60,1')->name('interviews.notes'); // OB-5
                Route::put('/projects/{project}/learners/{enrolment}/placement', [CompanyPortalController::class, 'place'])->whereUuid(['project', 'enrolment'])->middleware('throttle:60,1')->name('place');
            });
            // U7-5b: exit by route, the exit verification application and the SETA query tracker.
            Route::middleware('permission:classes.view')->group(function (): void {
                Route::get('/cohorts/{cohort}/exit', [ExitController::class, 'cohort'])->whereUuid('cohort')->name('cohorts.exit');
                Route::get('/seta-queries', [ExitController::class, 'queries'])->name('seta-queries.index');
                // SF-4d: moderation and verification readiness
                Route::get('/cohorts/{cohort}/verification', [VerificationController::class, 'show'])->whereUuid('cohort')->name('cohorts.verification');
                Route::get('/cohorts/{cohort}/verification.pdf', [VerificationController::class, 'pdf'])->whereUuid('cohort')->middleware('throttle:20,1')->name('cohorts.verification.pdf');
                // SF-4e-1: signature trail
                Route::get('/cohorts/{cohort}/signatures', [SignatureTrailController::class, 'show'])->whereUuid('cohort')->name('cohorts.signatures');
                Route::get('/cohorts/{cohort}/signatures.pdf', [SignatureTrailController::class, 'pdf'])->whereUuid('cohort')->middleware('throttle:20,1')->name('cohorts.signatures.pdf');
            });
            Route::middleware(['permission:learners.manage', 'throttle:60,1'])->group(function (): void {
                Route::put('/enrolments/{enrolment}/exit-steps/{key}', [ExitController::class, 'step'])->whereUuid('enrolment')->whereIn('key', ['sowe', 'eisa_registration', 'eisa_result', 'certificate', 'exit_verification', 'seta_outcome', 'sor'])->name('enrolments.exit-step');
                Route::post('/cohorts/{cohort}/exit/verification', [ExitController::class, 'verification'])->whereUuid('cohort')->name('cohorts.exit.verification');
                Route::put('/cohorts/{cohort}/verification/{key}', [VerificationController::class, 'tick'])->whereUuid('cohort')->where('key', '[a-z_]+')->name('cohorts.verification.tick'); // SF-4d
                Route::post('/cohorts/{cohort}/signatures/remind', [SignatureTrailController::class, 'remind'])->whereUuid('cohort')->middleware('throttle:30,1')->name('cohorts.signatures.remind'); // SF-4e-1
                Route::post('/seta-queries', [ExitController::class, 'openQuery'])->name('seta-queries.store');
                Route::post('/seta-queries/{query}/close', [ExitController::class, 'closeQuery'])->whereUuid('query')->name('seta-queries.close');
                Route::get('/seta-queries/{query}/evidence', [ExitController::class, 'evidence'])->whereUuid('query')->name('seta-queries.evidence');
            });
            // U7-1b: a learner's documents filled from the template in force.
            Route::middleware('permission:learners.manage')->prefix('/documents')->name('documents.')->group(function (): void {
                Route::get('/', [DocumentController::class, 'index'])->name('index');
                Route::post('/', [DocumentController::class, 'store'])->middleware('throttle:30,1')->name('store');
                Route::get('/{document}/file', [DocumentController::class, 'download'])->middleware('throttle:60,1')->name('download');
            });
            // U7-1a: document templates (official SETA/QCTO forms and the provider's own).
            Route::middleware('permission:documents.manage')->prefix('/templates')->name('templates.')->group(function (): void {
                Route::get('/', [TemplateController::class, 'index'])->name('index');
                Route::post('/', [TemplateController::class, 'store'])->middleware('throttle:20,1')->name('store');
                Route::post('/{template}/versions', [TemplateController::class, 'version'])->middleware('throttle:20,1')->name('version');
                Route::post('/{template}/versions/{version}/publish', [TemplateController::class, 'publish'])->name('publish');
                Route::get('/{template}/versions/{version}/file', [TemplateController::class, 'download'])->middleware('throttle:60,1')->name('download');
                Route::get('/{template}/versions/{version}/fields', [TemplateController::class, 'fields'])->name('fields');
                Route::put('/{template}/versions/{version}/fields', [TemplateController::class, 'confirmFields'])->name('fields.confirm');
                Route::get('/{template}/versions/{version}/pages/{page}', [TemplateController::class, 'page'])->whereNumber('page')->middleware('throttle:120,1')->name('page'); // SF-2
                Route::get('/{template}/versions/{version}/preview', [TemplateController::class, 'preview'])->middleware('throttle:20,1')->name('preview');
                Route::post('/{template}/retire', [TemplateController::class, 'retire'])->name('retire');
                Route::post('/{template}/copy', [TemplateController::class, 'copy'])->name('copy');
                Route::post('/{template}/suggest', [TemplateController::class, 'suggest'])->name('suggest');
            });
            Route::get('/staff/today', [StaffController::class, 'today'])->name('staff.today');
            Route::get('/nav/counts', [StaffController::class, 'counts'])->middleware('throttle:120,1')->name('nav.counts'); // 20 Dec 2026
            Route::get('/staff/alerts', [StaffController::class, 'alerts'])->middleware('throttle:120,1')->name('staff.alerts'); // OB-17: the staff bell
            Route::get('/test-outbox', [TestOutboxController::class, 'index'])->middleware('throttle:120,1')->name('test-outbox'); // test servers only
            // CS-1: the academy's staff (invite with a role in every centre or chosen centres; change later).
            Route::middleware('permission:staff.manage')->group(function (): void {
                Route::get('/team', [AcademyStaffController::class, 'index'])->name('academy-team.index');
                Route::post('/team', [AcademyStaffController::class, 'store'])->middleware(['throttle:20,1', 'confirmed'])->name('academy-team.store');
                Route::put('/team/{user}', [AcademyStaffController::class, 'update'])->whereUuid('user')->middleware('confirmed')->name('academy-team.update');
                Route::post('/team/invitations/{invitation}/resend', [AcademyStaffController::class, 'resend'])->whereUuid('invitation')->middleware('throttle:10,1')->name('academy-team.resend');
            });
            Route::post('/staff/today/nudge-quiet', [StaffController::class, 'nudgeQuiet'])->middleware(['permission:learners.manage', 'throttle:5,1'])->name('staff.today.nudge'); // U3-1
            Route::get('/reports/provider', [ReportsController::class, 'provider'])->middleware('permission:reports.view')->name('reports.provider');
            Route::get('/reports/provider.csv', [ReportsController::class, 'providerCsv'])->middleware(['permission:reports.export', 'throttle:20,1'])->name('reports.provider.csv');
            Route::middleware('permission:reports.view|review_pack.view')->group(function (): void {
                Route::get('/enrolments/{enrolment}/report', [PerformanceController::class, 'learner'])->whereUuid('enrolment')->name('reports.learner');
                Route::get('/cohorts/{cohort}/report', [PerformanceController::class, 'cohort'])->whereUuid('cohort')->name('reports.cohort');
                // U3-2: every try and assessment attempt, the consolidated mark, the class marks book.
                Route::get('/enrolments/{enrolment}/attempts', [AttemptReportController::class, 'learner'])->whereUuid('enrolment')->name('reports.learner.attempts');
                Route::get('/enrolments/{enrolment}/course-assessments/{assessment}', [AttemptReportController::class, 'paper'])->whereUuid(['enrolment', 'assessment'])->name('reports.learner.paper'); // U5-4a
                Route::get('/cohorts/{cohort}/consolidated', [AttemptReportController::class, 'consolidated'])->whereUuid('cohort')->name('reports.cohort.consolidated'); // U5-4b
                Route::get('/cohorts/{cohort}/marks', [AttemptReportController::class, 'cohort'])->whereUuid('cohort')->name('reports.cohort.marks');
            });
            Route::get('/enrolments/{enrolment}/attempts.csv', [AttemptReportController::class, 'learnerCsv'])->whereUuid('enrolment')->middleware(['permission:reports.export', 'throttle:20,1'])->name('reports.learner.attempts.csv'); // U3-2
            Route::get('/cohorts/{cohort}/marks.csv', [AttemptReportController::class, 'cohortCsv'])->whereUuid('cohort')->middleware(['permission:reports.export', 'throttle:20,1', 'confirmed'])->name('reports.cohort.marks.csv'); // U3-2
            Route::get('/cohorts/{cohort}/enrolment-report', EnrolmentReportController::class)->whereUuid('cohort')->middleware(['permission:reports.export', 'throttle:20,1'])->name('reports.cohort.enrolment'); // SF-4c: PDF or ?format=xlsx
            // SF-4a-2: MICT SETA's SoR and transcript sheets (exit verification).
            Route::get('/cohorts/{cohort}/mict', [MictSheetController::class, 'summary'])->whereUuid('cohort')->middleware('permission:reports.export')->name('reports.cohort.mict');
            Route::get('/cohorts/{cohort}/mict/sor.xlsx', [MictSheetController::class, 'sor'])->whereUuid('cohort')->middleware(['permission:reports.export', 'throttle:20,1', 'confirmed'])->name('reports.cohort.mict.sor');
            Route::get('/cohorts/{cohort}/mict/transcript.xlsx', [MictSheetController::class, 'transcript'])->whereUuid('cohort')->middleware(['permission:reports.export', 'throttle:20,1', 'confirmed'])->name('reports.cohort.mict.transcript');
            Route::get('/cohorts/{cohort}/mict/nlrd.xlsx', [MictSheetController::class, 'nlrd'])->whereUuid('cohort')->middleware(['permission:reports.export', 'throttle:20,1', 'confirmed'])->name('reports.cohort.mict.nlrd');
            Route::get('/cohorts/{cohort}/mict/verification-report.docx', [MictSheetController::class, 'report'])->whereUuid('cohort')->middleware(['permission:reports.export', 'throttle:20,1'])->name('reports.cohort.mict.report');
            Route::get('/cohorts/{cohort}/assessment-report.pdf', [MictSheetController::class, 'assessmentReport'])->whereUuid('cohort')->middleware(['permission:reports.export', 'throttle:20,1'])->name('reports.cohort.assessment-report');
            Route::get('/cohorts/{cohort}/moderation-report.pdf', [MictSheetController::class, 'moderationReport'])->whereUuid('cohort')->middleware(['permission:reports.export', 'throttle:20,1'])->name('reports.cohort.moderation-report');
            Route::get('/cohorts/{cohort}/mict/pack', [MictSheetController::class, 'pack'])->whereUuid('cohort')->middleware('permission:reports.export')->name('reports.cohort.mict.pack');
            Route::put('/cohorts/{cohort}/mict/pack', [MictSheetController::class, 'setRequested'])->whereUuid('cohort')->middleware(['permission:reports.export', 'throttle:30,1'])->name('reports.cohort.mict.pack.requested');
            Route::get('/cohorts/{cohort}/mict/pack.zip', [MictSheetController::class, 'packZip'])->whereUuid('cohort')->middleware(['permission:reports.export', 'throttle:10,1', 'confirmed'])->name('reports.cohort.mict.pack.zip');
            Route::get('/enrolments/{enrolment}/report.pdf', [PerformanceController::class, 'pdf'])->whereUuid('enrolment')->middleware('throttle:20,1')->name('reports.learner.pdf');
            Route::patch('/branding', [BrandingController::class, 'update'])->middleware('permission:branding.manage')->name('branding.update');
            Route::middleware('permission:branding.manage')->group(function (): void { // Sprint 10.2: the website builder
                Route::get('/site', [SiteAdminController::class, 'show'])->name('site.show');
                Route::put('/site', [SiteAdminController::class, 'update'])->middleware('throttle:60,1')->name('site.update');
                Route::post('/site/publish', [SiteAdminController::class, 'publish'])->middleware('throttle:20,1')->name('site.publish');
                Route::post('/site/images', [SiteAdminController::class, 'image'])->middleware('throttle:20,1')->name('site.images');
                Route::get('/site/preview', [SiteAdminController::class, 'preview'])->middleware('throttle:120,1')->name('site.preview');
            });
            Route::middleware('permission:learners.manage')->group(function (): void { // Sprint 10.3: applications from the website
                Route::get('/applications', [ApplicationController::class, 'index'])->name('applications.index');
                Route::get('/phone-check', [PhoneCheckController::class, 'index'])->name('phone-check.index'); // OPS-2
                Route::post('/phone-check/fix-formats', [PhoneCheckController::class, 'fixFormats'])->middleware('throttle:10,1')->name('phone-check.fix-formats');
                Route::put('/phone-check/{type}/{id}', [PhoneCheckController::class, 'update'])->where('type', 'learner|applicant|mentor')->whereUuid('id')->middleware('throttle:60,1')->name('phone-check.update');
                Route::get('/openings', [OpeningController::class, 'index'])->name('openings.index'); // OB-7: learnership openings
                Route::post('/openings', [OpeningController::class, 'store'])->middleware('throttle:30,1')->name('openings.store');
                Route::patch('/openings/{opening}', [OpeningController::class, 'update'])->whereUuid('opening')->middleware('throttle:60,1')->name('openings.update');
                Route::get('/preview-signups', [PreviewSignupController::class, 'index'])->name('preview-signups.index'); // C6b: free sign-ups from the Try page
                Route::get('/applications.csv', [ApplicationController::class, 'csv'])->middleware(['throttle:20,1', 'confirmed'])->name('applications.csv');
                Route::patch('/applications/{application}', [ApplicationController::class, 'update'])->whereUuid('application')->name('applications.update');
                Route::post('/enrolments/{enrolment}/contract', [ContractController::class, 'start'])->whereUuid('enrolment')->middleware('throttle:30,1')->name('enrolments.contract'); // U7-3c
                Route::post('/enrolments/{enrolment}/replace', [ContractController::class, 'replace'])->whereUuid('enrolment')->middleware('throttle:30,1')->name('enrolments.replace');
                Route::get('/projects/{project}/contracts', [ContractController::class, 'project'])->whereUuid('project')->name('projects.contracts');
                Route::post('/signature-requests/{signature}/resend', [ContractController::class, 'resend'])->whereUuid('signature')->middleware('throttle:20,1')->name('signatures.resend');
                Route::post('/signature-requests/{signature}/in-person/code', [ContractController::class, 'inPersonCode'])->whereUuid('signature')->middleware('throttle:10,1')->name('signatures.in-person.code');
                Route::post('/signature-requests/{signature}/in-person', [ContractController::class, 'inPerson'])->whereUuid('signature')->middleware('throttle:20,1')->name('signatures.in-person');
                Route::post('/applications/{application}/interview', [InterviewController::class, 'invite'])->whereUuid('application')->middleware('throttle:30,1')->name('applications.interview'); // U7-3b
                Route::get('/projects/{project}/interviews', [InterviewController::class, 'project'])->whereUuid('project')->name('projects.interviews');
                Route::get('/interviews', [InterviewController::class, 'academy'])->name('interviews.academy'); // OB-5: admission interviews
                Route::post('/interview-slots', [InterviewController::class, 'addSlot'])->middleware('throttle:60,1')->name('interview-slots.store');
                Route::delete('/interview-slots/{slot}', [InterviewController::class, 'removeSlot'])->whereUuid('slot')->name('interview-slots.destroy');
                Route::post('/interviews/{interview}/outcome', [InterviewController::class, 'outcome'])->whereUuid('interview')->name('interviews.outcome');
                Route::post('/interviews/{interview}/notes', [InterviewController::class, 'addNote'])->whereUuid('interview')->middleware('throttle:60,1')->name('interviews.notes'); // OB-5
                Route::patch('/interview-notes/{note}', [InterviewController::class, 'shareNote'])->whereUuid('note')->name('interview-notes.share');
                Route::get('/applications/{application}/documents/{which}', [ApplicationController::class, 'document'])->whereUuid('application')->whereIn('which', ['id', 'certified', 'cv'])->middleware(['permission:learners.reveal_id', 'throttle:30,1'])->name('applications.document'); // U7-3a
                Route::post('/applications/{application}/accept', [ApplicationController::class, 'accept'])->whereUuid('application')->middleware('throttle:30,1')->name('applications.accept');
            });
            Route::middleware('permission:licences.manage')->group(function (): void {
                Route::get('/shop', [ShopController::class, 'index'])->name('shop.index');
                Route::get('/shop/{package}/quote', [ShopController::class, 'quote'])->name('shop.quote');
                Route::get('/licences', [LicenceController::class, 'index'])->name('licences.index');
                Route::post('/orders', [LicenceController::class, 'order'])->name('orders.store');
                Route::post('/plan/quote', [PriceListController::class, 'quote'])->name('plan.quote'); // CP-2
                // CP-4: Plan & seats
                Route::get('/plan', [PlanController::class, 'show'])->name('plan.show');
                Route::post('/plan/orders', [PlanController::class, 'order'])->middleware('throttle:20,1')->name('plan.orders');
                Route::match(['get', 'post'], '/plan/renewal/quote', [PlanController::class, 'renewal'])->name('plan.renewal.quote'); // CP-5
                Route::post('/plan/renewal', [PlanController::class, 'renew'])->middleware('throttle:10,1')->name('plan.renewal');
                Route::post('/plan/move', [PlanController::class, 'move'])->middleware('throttle:30,1')->name('plan.move');
                Route::patch('/plan/centres/{centre}', [PlanController::class, 'centre'])->whereUuid('centre')->name('plan.centres.update');
                Route::patch('/licences/{pool}', [LicenceController::class, 'update'])->whereUuid('pool')->name('licences.update');
                Route::post('/licences/{pool}/cancel', [LicenceController::class, 'cancel'])->whereUuid('pool')->name('licences.cancel');
            });
            Route::middleware('permission:billing.tenant|licences.manage')->group(function (): void {
                Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
                Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->whereUuid('invoice')->name('invoices.show');
                Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->whereUuid('invoice')->name('invoices.pdf');
                Route::get('/invoices/{invoice}/credit-note.pdf', [InvoiceController::class, 'creditNotePdf'])->whereUuid('invoice')->name('invoices.credit-note');
                Route::get('/payment-options', [OnlinePaymentController::class, 'options'])->name('payment-options');
                Route::post('/invoices/{invoice}/proof', [InvoiceController::class, 'proof'])->whereUuid('invoice')->middleware('throttle:10,1')->name('invoices.proof'); // OB-4
                Route::get('/invoices/{invoice}/proof', [InvoiceController::class, 'showProof'])->whereUuid('invoice')->middleware('throttle:60,1')->name('invoices.proof.show');
                Route::post('/invoices/{invoice}/pay', [OnlinePaymentController::class, 'pay'])->whereUuid('invoice')->middleware('throttle:20,1')->name('invoices.pay');
                Route::get('/payment-attempts/{attempt}', [OnlinePaymentController::class, 'attempt'])->whereUuid('attempt')->middleware('throttle:60,1')->name('payment-attempts.show');
            });
            Route::middleware('permission:learners.view')->group(function (): void {
                Route::get('/learners', [LearnerController::class, 'index'])->name('learners.index');
                Route::get('/learners/{learner}', [LearnerController::class, 'show'])->whereUuid('learner')->name('learners.show');
                Route::post('/learners/{learner}/new-phone-code', [LearnerController::class, 'newPhoneCode'])->whereUuid('learner')->middleware(['permission:learners.manage|attendance.mark', 'throttle:20,1'])->name('learners.new-phone-code'); // SEC-1d
                Route::get('/enrolments/{enrolment}/logbook', [LogbookController::class, 'show'])->whereUuid('enrolment')->name('enrolments.logbook');
            });
            Route::get('/mentor-days', [MentorController::class, 'accountDays'])->middleware('permission:attendance.confirm_workplace')->name('mentor-days.index');
            Route::post('/mentor-days', [MentorController::class, 'accountDecide'])->middleware(['permission:attendance.confirm_workplace', 'throttle:60,1'])->name('mentor-days.decide');
            Route::post('/mentor-days/statement', [MentorController::class, 'accountSign'])->middleware(['permission:attendance.confirm_workplace', 'throttle:20,1'])->name('mentor-days.statement'); // SF-4b
            Route::get('/enrolments/{enrolment}/work-experience', [LogbookController::class, 'statement'])->whereUuid('enrolment')->middleware('throttle:20,1')->name('enrolments.work-experience'); // staff, or the learner
            // SF-3b: the letter of registration and acceptance (staff, or the learner); staff can reissue it.
            Route::get('/enrolments/{enrolment}/acceptance-letter', [AcceptanceLetterController::class, 'show'])->whereUuid('enrolment')->middleware('throttle:20,1')->name('enrolments.acceptance');
            Route::post('/enrolments/{enrolment}/acceptance-letter', [AcceptanceLetterController::class, 'reissue'])->whereUuid('enrolment')->middleware(['permission:learners.manage', 'throttle:20,1'])->name('enrolments.acceptance.reissue');
            Route::post('/enrolments/{enrolment}/induction/waive', [InductionController::class, 'waive'])->whereUuid('enrolment')->middleware(['permission:learners.manage', 'throttle:30,1'])->name('enrolments.induction.waive'); // 5c-3
            Route::post('/enrolments/{enrolment}/induction/countersign', [InductionController::class, 'countersign'])->whereUuid('enrolment')->middleware(['permission:learners.manage', 'throttle:30,1'])->name('enrolments.induction.countersign'); // SF-3c
            Route::get('/enrolments/{enrolment}/induction.pdf', [InductionController::class, 'pdf'])->whereUuid('enrolment')->middleware('throttle:20,1')->name('enrolments.induction.pdf'); // staff, or the learner
            Route::middleware('permission:eisa.manage')->group(function (): void {
                Route::get('/cohorts/{cohort}/readiness', [ResultsController::class, 'cohort'])->whereUuid('cohort')->name('cohorts.readiness');
                Route::get('/enrolments/{enrolment}/readiness', [ResultsController::class, 'show'])->whereUuid('enrolment')->name('enrolments.readiness');
                Route::get('/enrolments/{enrolment}/portfolio', [ResultsController::class, 'portfolio'])->whereUuid('enrolment')->middleware('throttle:20,1')->name('enrolments.portfolio');
                Route::get('/exports/{id}', [ResultsController::class, 'export'])->name('exports.show');
                Route::get('/cohorts/{cohort}/portfolio', [ResultsController::class, 'cohortPortfolio'])->whereUuid('cohort')->middleware('throttle:5,1')->name('cohorts.portfolio');
                Route::post('/enrolments/{enrolment}/statement-of-results', [ResultsController::class, 'issue'])->whereUuid('enrolment')->middleware('throttle:60,1')->name('enrolments.sor.issue');
            });
            Route::get('/enrolments/{enrolment}/statement-of-results', [ResultsController::class, 'pdf'])->whereUuid('enrolment')->middleware('throttle:30,1')->name('enrolments.sor'); // eisa.manage, or the learner
            Route::get('/logbook/{entry}/photo', [LogbookController::class, 'showPhoto'])->whereUuid('entry')->name('logbook.photo'); // staff with learners.view, or the learner
            Route::middleware('permission:learners.manage')->group(function (): void {
                Route::post('/learners', [LearnerController::class, 'store'])->name('learners.store');
                Route::post('/learners/import', [LearnerController::class, 'import'])->middleware('throttle:20,1')->name('learners.import');
                Route::patch('/learners/{learner}', [LearnerController::class, 'update'])->whereUuid('learner')->name('learners.update');
                Route::post('/learners/{learner}/invite', [LearnerController::class, 'invite'])->whereUuid('learner')->middleware('throttle:30,1')->name('learners.invite');
                Route::post('/name-requests/{nameRequest}/decide', [LearnerController::class, 'decideName'])->whereUuid('nameRequest')->middleware('throttle:30,1')->name('name-requests.decide'); // 5c-3
                Route::post('/learners/{learner}/password-link', [LearnerController::class, 'passwordLink'])->whereUuid('learner')->middleware('throttle:10,1')->name('learners.password-link'); // OB-5c
                Route::post('/learners/{learner}/status', [LearnerController::class, 'status'])->whereUuid('learner')->name('learners.status');
            });
            Route::middleware('permission:classes.view')->group(function (): void {
                Route::get('/cohorts', [CohortController::class, 'index'])->name('cohorts.index');
                Route::get('/cohorts/options', [CohortController::class, 'options'])->name('cohorts.options');
                Route::get('/cohorts/{cohort}', [CohortController::class, 'show'])->whereUuid('cohort')->name('cohorts.show');
                Route::get('/cohorts/{cohort}/progress', [CohortController::class, 'progress'])->whereUuid('cohort')->name('cohorts.progress');
                Route::get('/teach/classes', [CohortController::class, 'mine'])->name('teach.classes'); // J3b: My classes
                Route::get('/cohorts/{cohort}/path', [CohortController::class, 'path'])->whereUuid('cohort')->name('cohorts.path'); // J1: learners per unit, quiet ones
                Route::get('/cohorts/{cohort}/mastery', [CohortController::class, 'mastery'])->whereUuid('cohort')->name('cohorts.mastery'); // P5-2
                Route::get('/cohorts/{cohort}/pilot', [CohortController::class, 'pilot'])->whereUuid('cohort')->name('cohorts.pilot');
                Route::get('/cohorts/{cohort}/class', [CohortController::class, 'liveClass'])->whereUuid('cohort')->middleware('throttle:120,1')->name('cohorts.class');
                Route::get('/sittings/{sitting}', [TestController::class, 'review'])->whereUuid('sitting')->middleware('permission:assessments.review')->name('sittings.review');
                Route::middleware('permission:moderation.perform')->group(function (): void {
                    Route::get('/moderation', [ModerationController::class, 'index'])->name('moderation.index');
                    Route::get('/moderation/report', [ModerationController::class, 'report'])->middleware('throttle:30,1')->name('moderation.report');
                    Route::get('/cohorts/{cohort}/moderation/coverage', [ModerationController::class, 'coverage'])->whereUuid('cohort')->name('moderation.coverage'); // U7-4a
                    Route::post('/cohorts/{cohort}/moderation/top-up', [ModerationController::class, 'topUp'])->whereUuid('cohort')->middleware('throttle:20,1')->name('moderation.top-up');
                    Route::post('/cohorts/{cohort}/moderation/report-document', [ModerationController::class, 'reportDocument'])->whereUuid('cohort')->middleware('throttle:20,1')->name('moderation.report-document');
                    Route::get('/moderation/{moderation}', [ModerationController::class, 'show'])->whereUuid('moderation')->name('moderation.show');
                    Route::post('/moderation/{moderation}', [ModerationController::class, 'decide'])->whereUuid('moderation')->name('moderation.decide');
                });
                Route::get('/assess/queue', [AssessorController::class, 'queue'])->middleware('permission:assessments.review')->name('assess.queue');
                // PE-1b: practical work from class, reviewed a class at a time (who may sign off is an academy setting).
                Route::get('/assess/practical', [PracticalReviewController::class, 'index'])->name('assess.practical');
                Route::post('/assess/practical/decisions', [PracticalReviewController::class, 'decide'])->middleware('throttle:30,1')->name('assess.practical.decide');
                Route::get('/assess/practical-photos/{photo}', [PracticalReviewController::class, 'photo'])->whereUuid('photo')->name('assess.practical.photo');
                Route::get('/assess/attempts/{attempt}', [AssessorController::class, 'attempt'])->whereUuid('attempt')->middleware('permission:assessments.review')->name('assess.attempt');
                Route::get('/assess/enrolments/{enrolment}/tasks/{task}', [AssessorController::class, 'task'])->whereUuid(['enrolment', 'task'])->middleware('permission:assessments.review')->name('assess.task');
                Route::get('/assess/enrolments/{enrolment}/accommodations', [AssessorController::class, 'accommodations'])->whereUuid('enrolment')->middleware('permission:assessments.review')->name('assess.accommodations');
                Route::put('/assess/enrolments/{enrolment}/accommodations', [AssessorController::class, 'setAccommodations'])->whereUuid('enrolment')->middleware('permission:assessments.signoff')->name('assess.accommodations.update');
                Route::get('/assess/enrolments/{enrolment}/send-back', [AssessorDeskController::class, 'days'])->whereUuid('enrolment')->middleware('permission:assessments.signoff')->name('assess.send-back.days'); // U7-4c
                Route::post('/assess/enrolments/{enrolment}/send-back', [AssessorDeskController::class, 'sendBack'])->whereUuid('enrolment')->middleware(['permission:assessments.signoff', 'throttle:30,1'])->name('assess.send-back');
                Route::post('/assess/enrolments/{enrolment}/ask', [AssessorDeskController::class, 'ask'])->whereUuid('enrolment')->middleware(['permission:assessments.review', 'throttle:20,1'])->name('assess.ask');
                Route::post('/assess/enrolments/{enrolment}/tasks/{task}/decisions', [AssessorController::class, 'decide'])->whereUuid(['enrolment', 'task'])->middleware(['permission:assessments.signoff', 'throttle:60,1'])->name('assess.decide');
                Route::get('/sittings/{sitting}/photos/{photo}', [TestController::class, 'showPhoto'])->whereUuid(['sitting', 'photo'])->middleware('permission:assessments.review')->name('sittings.photos.show');
                Route::post('/sittings/{sitting}/mark', [TestController::class, 'mark'])->whereUuid('sitting')->middleware('permission:assessments.review')->name('sittings.mark');
                Route::get('/enrolments/{enrolment}/checklist', [CohortController::class, 'checklist'])->whereUuid('enrolment')->name('enrolments.checklist');
            });
            Route::middleware('permission:attendance.mark')->group(function (): void {
                Route::get('/attendance/today', [AttendanceController::class, 'today'])->name('attendance.today');
                Route::post('/cohorts/{cohort}/attendance-sessions', [AttendanceController::class, 'open'])->whereUuid('cohort')->middleware('throttle:30,1')->name('attendance.open');
                Route::get('/attendance-sessions/{session}', [AttendanceController::class, 'show'])->whereUuid('session')->name('attendance.show');
                Route::post('/attendance-sessions/{session}/marks', [AttendanceController::class, 'mark'])->whereUuid('session')->middleware('throttle:120,1')->name('attendance.mark');
                Route::post('/attendance-sessions/{session}/close', [AttendanceController::class, 'close'])->whereUuid('session')->name('attendance.close');
                Route::get('/cohorts/{cohort}/attendance.csv', [AttendanceController::class, 'csv'])->whereUuid('cohort')->middleware(['throttle:20,1', 'confirmed'])->name('attendance.csv');
                Route::get('/attendance-sessions/{session}/register.pdf', [AttendanceController::class, 'pdf'])->whereUuid('session')->middleware('throttle:20,1')->name('attendance.pdf');
                Route::get('/attendance-marks/{mark}/selfie', [AttendanceController::class, 'selfie'])->whereUuid('mark')->name('attendance.selfie');
                // 5c-4: "I'm still here" checks, the headcount, and approving learners' check-in phones.
                Route::post('/attendance-sessions/{session}/ping', [PhoneController::class, 'ping'])->whereUuid('session')->middleware('throttle:20,1')->name('attendance.ping');
                Route::post('/attendance-sessions/{session}/help/{mark}/done', [PhoneController::class, 'helped'])->whereUuid(['session', 'mark'])->middleware('throttle:120,1')->name('attendance.helped'); // HELP-1
                Route::post('/attendance-sessions/{session}/headcount', [PhoneController::class, 'headcount'])->whereUuid('session')->middleware('throttle:30,1')->name('attendance.headcount');
                Route::get('/cohorts/{cohort}/phones', [PhoneController::class, 'cohort'])->whereUuid('cohort')->name('attendance.phones');
                // PE-1a: practical evidence from the live class (the Practical tab of a register).
                Route::get('/attendance-sessions/{session}/practical', [PracticalController::class, 'show'])->whereUuid('session')->name('practical.show');
                Route::put('/attendance-sessions/{session}/practical/task', [PracticalController::class, 'task'])->whereUuid('session')->middleware('throttle:60,1')->name('practical.task');
                Route::post('/attendance-sessions/{session}/practical/photos', [PracticalController::class, 'photo'])->whereUuid('session')->middleware('throttle:240,1')->name('practical.photo');
                Route::post('/attendance-sessions/{session}/practical/records', [PracticalController::class, 'record'])->whereUuid('session')->middleware('throttle:240,1')->name('practical.record');
                Route::post('/practical-records/{record}/withdraw', [PracticalController::class, 'withdraw'])->whereUuid('record')->middleware('throttle:60,1')->name('practical.withdraw');
                Route::get('/practical-photos/{photo}', [PracticalController::class, 'photoFile'])->whereUuid('photo')->name('practical.photo.show');
                Route::post('/attendance-sessions/{session}/practical/items', [PracticalController::class, 'addItem'])->whereUuid('session')->middleware('throttle:30,1')->name('practical.item.add'); // PE-2b
                Route::delete('/attendance-sessions/{session}/practical/items/{item}', [PracticalController::class, 'removeItem'])->whereUuid(['session', 'item'])->middleware('throttle:30,1')->name('practical.item.remove');
                Route::post('/attendance-sessions/{session}/practical/tasks', [PracticalController::class, 'addTask'])->whereUuid('session')->middleware('throttle:20,1')->name('practical.task.add'); // PE-2c
                Route::patch('/attendance-sessions/{session}/practical/tasks/{task}', [PracticalController::class, 'editTask'])->whereUuid(['session', 'task'])->middleware('throttle:30,1')->name('practical.task.edit'); // PE-2c
                Route::post('/attendance-sessions/{session}/practical/practice', [PracticalController::class, 'practice'])->whereUuid('session')->middleware('throttle:30,1')->name('practical.practice'); // PE-1b
                Route::get('/practical/patterns', [PracticalController::class, 'patterns'])->name('practical.patterns');
                Route::post('/practical-records/{record}/replies', [PracticalController::class, 'reply'])->whereUuid('record')->middleware('throttle:60,1')->name('practical.reply'); // PE-1b
                Route::get('/practical-replies/{reply}/photo', [PracticalController::class, 'replyPhoto'])->whereUuid('reply')->name('practical.reply.photo');
                Route::post('/attendance-devices/{device}/decide', [PhoneController::class, 'decide'])->whereUuid('device')->middleware('throttle:60,1')->name('attendance.phones.decide');
            });
            Route::middleware('permission:live_classroom.run')->group(function (): void {
                Route::post('/cohorts/{cohort}/class', [CohortController::class, 'startClass'])->whereUuid('cohort')->name('cohorts.class.start');
                Route::post('/class-sessions/{session}/end', [CohortController::class, 'endClass'])->whereUuid('session')->name('class-sessions.end');
            });
            Route::middleware('permission:classes.manage')->group(function (): void {
                Route::post('/cohorts', [CohortController::class, 'store'])->name('cohorts.store');
                Route::patch('/cohorts/{cohort}', [CohortController::class, 'update'])->whereUuid('cohort')->name('cohorts.update');
                Route::post('/cohorts/{cohort}/join-code', [CohortController::class, 'newCode'])->whereUuid('cohort')->name('cohorts.join-code');
                Route::post('/cohorts/{cohort}/archive', [CohortController::class, 'archive'])->whereUuid('cohort')->name('cohorts.archive');
            });
            // Story run (29 Dec 2026): facilitators see Nudge on the progress board, so they may send it (as with messages).
            Route::post('/enrolments/{enrolment}/nudge', [ShareController::class, 'nudge'])->whereUuid('enrolment')->middleware(['permission:learners.manage|classes.manage', 'throttle:30,1'])->name('enrolments.nudge');
            Route::post('/enrolments/{enrolment}/messages', [MessageController::class, 'send'])->whereUuid('enrolment')->middleware(['permission:learners.manage|classes.manage', 'throttle:30,1'])->name('enrolments.messages'); // U5-1b: facilitators too
            Route::middleware('permission:learners.manage')->group(function (): void {
                Route::post('/cohorts/{cohort}/enrolments', [CohortController::class, 'enrol'])->whereUuid('cohort')->name('cohorts.enrol');
                Route::post('/enrolments/{enrolment}/withdraw', [CohortController::class, 'withdraw'])->whereUuid('enrolment')->name('enrolments.withdraw');
                Route::post('/enrolments/{enrolment}/transfer', [CohortController::class, 'transfer'])->whereUuid('enrolment')->name('enrolments.transfer');
                Route::put('/enrolments/{enrolment}/workplace', [LogbookController::class, 'place'])->whereUuid('enrolment')->name('enrolments.workplace');
                Route::post('/enrolments/{enrolment}/workplace/mentor-link', [MentorController::class, 'sendLink'])->whereUuid('enrolment')->middleware('throttle:10,1')->name('enrolments.workplace.mentor-link');
            });
            Route::get('/learners/{learner}/qcto', [QctoController::class, 'show'])->whereUuid('learner')->middleware('permission:learners.view')->name('learners.qcto');
            Route::patch('/learners/{learner}/qcto', [QctoController::class, 'update'])->whereUuid('learner')->middleware('permission:learners.manage')->name('learners.qcto.update');
            Route::get('/cohorts/{cohort}/qcto-check', [QctoController::class, 'check'])->whereUuid('cohort')->middleware('permission:classes.view')->name('cohorts.qcto-check');
            Route::get('/cohorts/{cohort}/qcto-register', [QctoController::class, 'register'])->whereUuid('cohort')
                ->middleware(['permission:learners.reveal_id', 'throttle:20,1'])->name('cohorts.qcto-register');
            Route::middleware('permission:learning.use')->group(function (): void {
                Route::get('/learn/home', [LearnController::class, 'home'])->name('learn.home');
                Route::post('/learn/enrolments/{enrolment}/start', [LearnController::class, 'start'])->whereUuid('enrolment')->name('learn.start');
                Route::get('/learn/enrolments/{enrolment}/activities', [LearnController::class, 'activities'])->whereUuid('enrolment')->name('learn.activities');
                // J1: the learning path (units, practice tests, recaps, Today, the coach).
                Route::get('/learn/enrolments/{enrolment}/path', [PathController::class, 'path'])->whereUuid('enrolment')->name('learn.path');
                Route::get('/learn/enrolments/{enrolment}/today', [PathController::class, 'today'])->whereUuid('enrolment')->name('learn.today');
                Route::get('/learn/enrolments/{enrolment}/practice/{kind}/{number}', [PathController::class, 'questions'])->whereUuid('enrolment')->whereIn('kind', ['practice', 'recap', 'mock'])->whereNumber('number')->middleware('throttle:60,1')->name('learn.practice');
                Route::post('/learn/enrolments/{enrolment}/practice/{kind}/{number}', [PathController::class, 'submit'])->whereUuid('enrolment')->whereIn('kind', ['practice', 'recap', 'mock'])->whereNumber('number')->middleware('throttle:30,1')->name('learn.practice.submit');
                Route::get('/learn/enrolments/{enrolment}/mastery', [PathController::class, 'mastery'])->whereUuid('enrolment')->middleware('throttle:60,1')->name('learn.mastery'); // P5-1
                Route::get('/learn/enrolments/{enrolment}/mastery/{code}', [PathController::class, 'masteryQuestions'])->whereUuid('enrolment')->where('code', '[A-Za-z0-9.\-]{2,20}')->middleware('throttle:60,1')->name('learn.mastery.quiz');
                Route::post('/learn/enrolments/{enrolment}/mastery/{code}', [PathController::class, 'masterySubmit'])->whereUuid('enrolment')->where('code', '[A-Za-z0-9.\-]{2,20}')->middleware('throttle:30,1')->name('learn.mastery.submit');
                Route::put('/learn/enrolments/{enrolment}/mastery/{code}/confidence', [PathController::class, 'masteryConfidence'])->whereUuid('enrolment')->where('code', '[A-Za-z0-9.\-]{2,20}')->middleware('throttle:60,1')->name('learn.mastery.confidence'); // P5-2
                // U2-2: the mid-course and final assessments.
                Route::get('/learn/messages', [MessageController::class, 'index'])->name('learn.messages'); // U5-1b
                Route::get('/learn/documents', [WalletController::class, 'index'])->name('learn.documents'); // SF-4e-2
                Route::post('/learn/documents/link', [WalletController::class, 'link'])->middleware('throttle:30,1')->name('learn.documents.link');
                Route::post('/learn/messages/read', [MessageController::class, 'read'])->name('learn.messages.read');
                Route::get('/learn/enrolments/{enrolment}/course-assessments', [CourseAssessmentController::class, 'index'])->whereUuid('enrolment')->name('learn.course-assessments');
                Route::post('/learn/enrolments/{enrolment}/course-assessments/{stage}', [CourseAssessmentController::class, 'start'])->whereUuid('enrolment')->whereIn('stage', ['mid', 'final'])->middleware('throttle:10,1')->name('learn.course-assessments.start');
                Route::get('/learn/enrolments/{enrolment}/course-assessments/attempts/{assessment}', [CourseAssessmentController::class, 'show'])->whereUuid(['enrolment', 'assessment'])->name('learn.course-assessments.show');
                Route::post('/learn/enrolments/{enrolment}/course-assessments/attempts/{assessment}/part-a', [CourseAssessmentController::class, 'submit'])->whereUuid(['enrolment', 'assessment'])->middleware('throttle:10,1')->name('learn.course-assessments.part-a');
                Route::get('/learn/enrolments/{enrolment}/feedback', [FeedbackController::class, 'mine'])->whereUuid('enrolment')->name('learn.feedback.mine'); // U5-4c
                Route::post('/learn/enrolments/{enrolment}/feedback', [FeedbackController::class, 'store'])->whereUuid('enrolment')->middleware('throttle:30,1')->name('learn.feedback'); // U2-3b
                Route::get('/learn/enrolments/{enrolment}/badges', [PathController::class, 'badges'])->whereUuid('enrolment')->name('learn.badges'); // J2
                Route::patch('/learn/enrolments/{enrolment}/badges/{badge}', [PathController::class, 'shareBadge'])->whereUuid(['enrolment', 'badge'])->name('learn.badges.share');
                Route::post('/learn/enrolments/{enrolment}/ask', [PathController::class, 'coach'])->whereUuid('enrolment')->middleware('throttle:10,1')->name('learn.ask');
                Route::get('/learn/enrolments/{enrolment}/lessons/{activity}', [LearnController::class, 'lesson'])->whereUuid(['enrolment', 'activity'])->name('learn.lesson');
                Route::get('/learn/enrolments/{enrolment}/assessments', [TestController::class, 'index'])->whereUuid('enrolment')->name('learn.assessments');
                Route::get('/learn/enrolments/{enrolment}/readiness', [ResultsController::class, 'mine'])->whereUuid('enrolment')->name('learn.readiness');
                Route::post('/learn/appeals', [ModerationController::class, 'appeal'])->middleware('throttle:10,1')->name('learn.appeals');
                // SF-3c: the learner's induction checklist.
                Route::get('/learn/inductions', [InductionController::class, 'pending'])->name('learn.inductions');
                Route::get('/learn/enrolments/{enrolment}/induction', [InductionController::class, 'show'])->whereUuid('enrolment')->name('learn.induction');
                Route::post('/learn/enrolments/{enrolment}/induction', [InductionController::class, 'sign'])->whereUuid('enrolment')->middleware('throttle:10,1')->name('learn.induction.sign');
                Route::get('/learn/enrolments/{enrolment}/logbook', [LogbookController::class, 'mine'])->whereUuid('enrolment')->name('learn.logbook');
                Route::post('/learn/enrolments/{enrolment}/logbook', [LogbookController::class, 'checkIn'])->whereUuid('enrolment')->middleware('throttle:60,1')->name('learn.logbook.check-in');
                Route::post('/learn/logbook/{entry}/photo', [LogbookController::class, 'photo'])->whereUuid('entry')->middleware('throttle:30,1')->name('learn.logbook.photo');
                Route::post('/learn/logbook/{entry}/resend', [LogbookController::class, 'resend'])->whereUuid('entry')->middleware('throttle:30,1')->name('learn.logbook.resend');
                Route::post('/learn/enrolments/{enrolment}/tests/{task}/start', [TestController::class, 'start'])->whereUuid(['enrolment', 'task'])->middleware('throttle:10,1')->name('learn.tests.start');
                Route::get('/learn/sittings/{sitting}', [TestController::class, 'show'])->whereUuid('sitting')->name('learn.sittings.show');
                Route::post('/learn/sittings/{sitting}/photos', [TestController::class, 'photo'])->whereUuid('sitting')->middleware('throttle:20,1')->name('learn.sittings.photos');
                Route::put('/learn/sittings/{sitting}', [TestController::class, 'save'])->whereUuid('sitting')->middleware('throttle:120,1')->name('learn.sittings.save');
                Route::get('/learn/enrolments/{enrolment}/pack', [LearnController::class, 'pack'])->whereUuid('enrolment')->middleware('throttle:20,1')->name('learn.pack');
                Route::post('/learn/attendance/check-in', [AttendanceController::class, 'checkIn'])->middleware('throttle:20,1')->name('learn.attendance.check-in');
                Route::get('/learn/attendance/phone', [PhoneController::class, 'mine'])->name('learn.attendance.phone'); // 5c-4
                Route::get('/learn/attendance/still-here', [PhoneController::class, 'stillHere'])->middleware('throttle:120,1')->name('learn.attendance.still-here'); // Varad 25 Dec
                Route::post('/learn/attendance-sessions/{session}/still-here', [PhoneController::class, 'answerStillHere'])->whereUuid('session')->middleware('throttle:30,1')->name('learn.attendance.still-here.answer');
                Route::post('/learn/push', [PhoneController::class, 'learnerPush'])->middleware('throttle:20,1')->name('learn.push'); // PUSH-1
                Route::post('/learn/attendance-sessions/{session}/help', [PhoneController::class, 'learnerHelp'])->whereUuid('session')->middleware('throttle:20,1')->name('learn.attendance.help'); // HELP-1
                // PE-1b: the learner's practical work from class, its photos and their replies.
                Route::get('/learn/practical', [PracticalLogController::class, 'index'])->name('learn.practical');
                Route::post('/learn/practical-records/{record}/replies', [PracticalLogController::class, 'reply'])->whereUuid('record')->middleware('throttle:30,1')->name('learn.practical.reply');
                Route::get('/learn/practical-photos/{photo}', [PracticalLogController::class, 'photo'])->whereUuid('photo')->name('learn.practical.photo');
                Route::get('/learn/practical-replies/{reply}/photo', [PracticalLogController::class, 'replyPhoto'])->whereUuid('reply')->name('learn.practical.reply.photo');
                Route::post('/learn/attendance/phone', [PhoneController::class, 'register'])->middleware('throttle:10,1')->name('learn.attendance.phone.register');
                Route::get('/learn/enrolments/{enrolment}/cards', [FlashcardController::class, 'session'])->whereUuid('enrolment')->name('learn.cards');
                Route::post('/learn/enrolments/{enrolment}/cards/reviews', [FlashcardController::class, 'review'])->whereUuid('enrolment')->middleware('throttle:60,1')->name('learn.cards.review');
                Route::get('/learn/enrolments/{enrolment}/recap', [FlashcardController::class, 'recap'])->whereUuid('enrolment')->name('learn.recap');
                Route::get('/learn/enrolments/{enrolment}/report', [PerformanceController::class, 'mine'])->whereUuid('enrolment')->name('learn.report');
                Route::get('/learn/enrolments/{enrolment}/attendance', [AttendanceController::class, 'mine'])->whereUuid('enrolment')->name('learn.attendance');
                Route::get('/learn/enrolments/{enrolment}/league', [LearnController::class, 'league'])->whereUuid('enrolment')->name('learn.league');
                Route::post('/learn/enrolments/{enrolment}/rush', [LearnController::class, 'rush'])->whereUuid('enrolment')->middleware('throttle:30,1')->name('learn.rush');
                Route::put('/learn/me/league', [LearnController::class, 'joinLeague'])->middleware('throttle:20,1')->name('learn.league.join');
                Route::get('/learn/enrolments/{enrolment}/rewards', [LearnController::class, 'rewards'])->whereUuid('enrolment')->name('learn.rewards');
                Route::get('/learn/enrolments/{enrolment}/weak-spots', [LearnController::class, 'weakSpots'])->whereUuid('enrolment')->middleware('throttle:30,1')->name('learn.weak-spots'); // P2d-2
                Route::get('/learn/enrolments/{enrolment}/checklist', [LearnController::class, 'checklist'])->whereUuid('enrolment')->name('learn.checklist');
                Route::get('/learn/enrolments/{enrolment}/shares', [ShareController::class, 'index'])->whereUuid('enrolment')->name('learn.shares');
                Route::post('/learn/enrolments/{enrolment}/shares', [ShareController::class, 'store'])->whereUuid('enrolment')->middleware('throttle:10,1')->name('learn.shares.store');
                Route::delete('/learn/shares/{share}', [ShareController::class, 'destroy'])->whereUuid('share')->name('learn.shares.destroy');
                Route::patch('/learn/me/reminders', [ShareController::class, 'reminders'])->name('learn.reminders');
                Route::post('/learn/enrolments/{enrolment}/scenarios/{activity}/rating', [LearnController::class, 'rate'])->whereUuid(['enrolment', 'activity'])->middleware('throttle:20,1')->name('learn.rating');
                Route::post('/learn/enrolments/{enrolment}/scenarios/{activity}/roleplay', [LearnController::class, 'roleplay'])->whereUuid(['enrolment', 'activity'])->middleware('throttle:30,1')->name('learn.roleplay');
                Route::post('/learn/enrolments/{enrolment}/scenarios/{activity}/coach', [LearnController::class, 'coach'])->whereUuid(['enrolment', 'activity'])->middleware('throttle:20,1')->name('learn.coach');
                Route::post('/learn/enrolments/{enrolment}/scenarios/{activity}/run', [LearnController::class, 'run'])->whereUuid(['enrolment', 'activity'])->middleware('throttle:30,1')->name('learn.run'); // P2c
                Route::post('/learn/enrolments/{enrolment}/scenarios/{activity}/practice-job', [LearnController::class, 'practiceJob'])->whereUuid(['enrolment', 'activity'])->middleware('throttle:12,60')->name('learn.practice-job'); // P2d
                Route::get('/learn/enrolments/{enrolment}/scenarios/{activity}', [LearnController::class, 'scenario'])->whereUuid(['enrolment', 'activity'])->name('learn.scenario');
                Route::post('/learn/attempts/sync', [LearnController::class, 'sync'])->middleware('throttle:60,1')->name('learn.sync');
                Route::post('/learn/listen', LearnListenController::class)->middleware('throttle:20,1')->name('learn.listen'); // M1: say a reply in the app
                Route::get('/learn/me/qcto', [LearnController::class, 'qcto'])->name('learn.qcto');
                Route::get('/learn/me/name', [LearnController::class, 'nameRequest'])->name('learn.name'); // 5c-3
                Route::post('/learn/me/name', [LearnController::class, 'askName'])->middleware('throttle:5,10')->name('learn.name.ask');
                Route::patch('/learn/me/qcto', [LearnController::class, 'updateQcto'])->middleware('throttle:30,1')->name('learn.qcto.update');
            });
            Route::post('/cohorts/join', [CohortController::class, 'join'])->middleware(['permission:learning.use', 'throttle:10,1'])->name('cohorts.join');
            Route::post('/learners/{learner}/reveal-id', [LearnerController::class, 'revealId'])->whereUuid('learner')
                ->middleware(['permission:learners.reveal_id', 'throttle:30,1'])->name('learners.reveal-id');
            Route::get('/academy', [AcademyController::class, 'show'])->middleware('permission:academy.manage')->name('academy.show');
            // SF-4a-1: verification documents (accreditation letter; assessors' and moderators' SETA registrations and SLAs)
            Route::middleware('permission:academy.manage')->group(function (): void {
                Route::get('/verification/documents', [VerificationDocumentController::class, 'index'])->name('verification.documents');
                Route::put('/attendance/still-here-fallback', [PhoneController::class, 'fallback'])->middleware('throttle:20,1')->name('attendance.still-here-fallback'); // PUSH-1
                Route::patch('/verification/accreditation', [VerificationDocumentController::class, 'scope'])->middleware('throttle:30,1')->name('verification.accreditation');
                Route::post('/verification/accreditation/letter', [VerificationDocumentController::class, 'uploadLetter'])->middleware('throttle:20,1')->name('verification.accreditation.upload');
                Route::get('/verification/accreditation/letter', [VerificationDocumentController::class, 'letter'])->middleware('throttle:30,1')->name('verification.accreditation.letter');
                Route::put('/verification/registrations/{user}/{role}', [VerificationDocumentController::class, 'save'])->whereIn('role', ['assessor', 'moderator'])->middleware('throttle:30,1')->name('verification.registration');
                Route::post('/verification/registrations/{user}/{role}/{kind}', [VerificationDocumentController::class, 'upload'])->whereIn('role', ['assessor', 'moderator'])->whereIn('kind', ['letter', 'sla'])->middleware('throttle:20,1')->name('verification.registration.upload');
                Route::get('/verification/registrations/{user}/{role}/{kind}', [VerificationDocumentController::class, 'download'])->whereIn('role', ['assessor', 'moderator'])->whereIn('kind', ['letter', 'sla'])->middleware('throttle:30,1')->name('verification.registration.file');
            });
            Route::get('/academy/addons', [AddonController::class, 'show'])->middleware('permission:academy.manage')->name('academy.addons'); // U7-3c
            Route::put('/academy/addons', [AddonController::class, 'update'])->middleware(['permission:academy.manage', 'throttle:20,1'])->name('academy.addons.update');
            // The Centres page: every training centre's details (adding a centre is a purchase in Plan & seats).
            Route::middleware('permission:centres.manage')->group(function (): void {
                Route::get('/centres/directory', [CentreController::class, 'index'])->name('centres.directory');
                Route::patch('/centres/{centre}', [CentreController::class, 'update'])->whereUuid('centre')->middleware('throttle:30,1')->name('centres.update');
            });
            // WT-4: each centre's page on the academy website (a centre manager edits only their own).
            Route::middleware('permission:centres.page')->group(function (): void {
                Route::get('/centre-pages', [CentrePageController::class, 'index'])->name('centre-pages.index');
                Route::put('/centre-pages/{centre}', [CentrePageController::class, 'update'])->whereUuid('centre')->middleware('throttle:30,1')->name('centre-pages.update');
                Route::post('/centre-pages/{centre}/photo', [CentrePageController::class, 'photo'])->whereUuid('centre')->middleware('throttle:20,1')->name('centre-pages.photo');
            });
            // SF-3a: the academy letterhead and its issued documents.
            Route::middleware('permission:academy.manage')->group(function (): void {
                Route::get('/letterhead', [LetterheadController::class, 'show'])->name('letterhead.show');
                Route::put('/letterhead', [LetterheadController::class, 'update'])->middleware('throttle:30,1')->name('letterhead.update');
                Route::get('/letterhead/preview', [LetterheadController::class, 'preview'])->middleware('throttle:20,1')->name('letterhead.preview');
                Route::post('/letterhead/images/{which}', [LetterheadController::class, 'upload'])->whereIn('which', ['logo', 'signature'])->middleware('throttle:10,1')->name('letterhead.upload');
                Route::get('/letterhead/images/{which}', [LetterheadController::class, 'image'])->whereIn('which', ['logo', 'signature'])->name('letterhead.image');
                Route::delete('/letterhead/images/{which}', [LetterheadController::class, 'removeImage'])->whereIn('which', ['logo', 'signature'])->name('letterhead.remove');
                Route::put('/letterhead/induction-items', [LetterheadController::class, 'inductionItems'])->middleware('throttle:20,1')->name('letterhead.induction'); // SF-3c
                Route::put('/letterhead/centres/{centre}', [LetterheadController::class, 'centre'])->whereUuid('centre')->name('letterhead.centre');
                Route::post('/documents/issued/{document}/withdraw', [LetterheadController::class, 'withdraw'])->whereUuid('document')->middleware('throttle:20,1')->name('documents.withdraw');
            });
            // A4: the academy's own trainers as lesson presenters (with their signed consent).
            Route::middleware('permission:academy.manage')->group(function (): void {
                Route::get('/academy/presenters', [TrainerPresenterController::class, 'index'])->name('academy.presenters');
                Route::post('/academy/presenters', [TrainerPresenterController::class, 'store'])->middleware('throttle:10,1')->name('academy.presenters.store');
                Route::get('/academy/presenters/{presenter}/consent', [TrainerPresenterController::class, 'consent'])->whereUuid('presenter')->name('academy.presenters.consent');
                Route::post('/academy/presenters/{presenter}/withdraw', [TrainerPresenterController::class, 'withdraw'])->whereUuid('presenter')->name('academy.presenters.withdraw');
                Route::put('/academy/presenter-programmes/{programme}', [TrainerPresenterController::class, 'assign'])->where('programme', '[a-z0-9-]{2,60}')->middleware('throttle:10,1')->name('academy.presenters.assign');
            });
            Route::patch('/academy', [AcademyController::class, 'update'])->middleware('permission:academy.manage')->name('academy.update');
            Route::get('/academy/legal', [LegalController::class, 'show'])->middleware('permission:academy.manage')->name('academy.legal'); // OB-5b
            Route::put('/academy/legal/{doc}', [LegalController::class, 'update'])->whereIn('doc', ['terms', 'privacy'])->middleware(['permission:academy.manage', 'throttle:20,1'])->name('academy.legal.update');
            Route::get('/academy/assessment', [AssessmentSettingsController::class, 'show'])->middleware('permission:academy.manage')->name('academy.assessment');
            Route::patch('/academy/assessment', [AssessmentSettingsController::class, 'update'])->middleware('permission:academy.manage')->name('academy.assessment.update');
            Route::get('/academy/practical', [PracticalReviewController::class, 'settings'])->middleware('permission:academy.manage')->name('academy.practical'); // PE-1 decisions
            Route::patch('/academy/practical', [PracticalReviewController::class, 'updateSettings'])->middleware(['permission:academy.manage', 'throttle:20,1'])->name('academy.practical.update');
            Route::get('/academy/attendance', [AttendanceController::class, 'settings'])->middleware('permission:academy.manage')->name('academy.attendance');
            Route::patch('/academy/attendance', [AttendanceController::class, 'updateSettings'])->middleware('permission:academy.manage')->name('academy.attendance.update');
            Route::put('/academy/moderation', [ModerationController::class, 'rate'])->middleware('permission:academy.manage')->name('academy.moderation');

            Route::middleware('permission:catalogue.view')->group(function (): void {
                Route::get('/programmes', [CatalogueController::class, 'index'])->name('programmes.index');
                Route::get('/programmes/{programme}', [CatalogueController::class, 'show'])->name('programmes.show');
                Route::get('/simulators', [SimulatorGalleryController::class, 'index'])->name('simulators.index');
                Route::get('/simulators/{activity}', [SimulatorGalleryController::class, 'show'])->whereUuid('activity')->name('simulators.show');
                Route::post('/simulators/{activity}/run', [SimulatorGalleryController::class, 'run'])->whereUuid('activity')->middleware('throttle:30,1')->name('simulators.run'); // P2c
                Route::get('/reference-pages', [ReferencePageController::class, 'index'])->name('reference-pages.index');
                Route::get('/reference-pages/{page}', [ReferencePageController::class, 'show'])->name('reference-pages.show');
            });
            // The provider's "to confirm" answers and own additions (additions also need HQ's switch).
            Route::prefix('/programmes/{programme}')->name('programmes.')->middleware('permission:catalogue.manage')->group(function (): void {
                Route::put('/checks/{key}', [ProviderProgrammeController::class, 'answer'])->where('key', '[0-9a-f]{40}')->name('checks.answer');
                Route::post('/additions/outcomes', [ProviderProgrammeController::class, 'addOutcome'])->name('additions.outcomes.store');
                Route::patch('/additions/outcomes/{id}', [ProviderProgrammeController::class, 'updateOutcome'])->whereUuid('id')->name('additions.outcomes.update');
                Route::delete('/additions/outcomes/{id}', [ProviderProgrammeController::class, 'removeOutcome'])->whereUuid('id')->name('additions.outcomes.destroy');
                Route::post('/additions/evidence', [ProviderProgrammeController::class, 'addEvidence'])->name('additions.evidence.store');
                Route::patch('/additions/evidence/{id}', [ProviderProgrammeController::class, 'updateEvidence'])->whereUuid('id')->name('additions.evidence.update');
                Route::delete('/additions/evidence/{id}', [ProviderProgrammeController::class, 'removeEvidence'])->whereUuid('id')->name('additions.evidence.destroy');
            });
            Route::get('/support-sessions', [SupportSessionController::class, 'index'])->middleware('permission:audit.view_tenant')->name('support-sessions.index');
            Route::delete('/support-sessions/{session}', [SupportSessionController::class, 'destroy'])->middleware('permission:audit.view_tenant')->name('support-sessions.destroy');
        });
    });

    // HQ (Super Admin and platform team) on platform hosts only.
    Route::prefix('platform')->name('platform.')->middleware('platform')->group(function () use ($authRoutes, $accessRoutes, $assistantRoutes): void {
        $authRoutes(true);

        Route::middleware(['auth:sanctum', 'platform.staff', 'active', 'two_step'])->group(function () use ($accessRoutes, $assistantRoutes): void {
            $accessRoutes(true);
            $assistantRoutes();
            Route::get('/audit', [AuditController::class, 'index'])->middleware('permission:audit.view_all')->name('audit.index');
            // U7-1a: document templates (official SETA/QCTO forms and the provider's own).
            Route::middleware('permission:templates.manage')->prefix('/templates')->name('templates.')->group(function (): void {
                Route::get('/', [TemplateController::class, 'index'])->name('index');
                Route::post('/', [TemplateController::class, 'store'])->middleware('throttle:20,1')->name('store');
                Route::post('/{template}/versions', [TemplateController::class, 'version'])->middleware('throttle:20,1')->name('version');
                Route::post('/{template}/versions/{version}/publish', [TemplateController::class, 'publish'])->name('publish');
                Route::get('/{template}/versions/{version}/file', [TemplateController::class, 'download'])->middleware('throttle:60,1')->name('download');
                Route::get('/{template}/versions/{version}/fields', [TemplateController::class, 'fields'])->name('fields');
                Route::put('/{template}/versions/{version}/fields', [TemplateController::class, 'confirmFields'])->name('fields.confirm');
                Route::get('/{template}/versions/{version}/pages/{page}', [TemplateController::class, 'page'])->whereNumber('page')->middleware('throttle:120,1')->name('page'); // SF-2
                Route::get('/{template}/versions/{version}/preview', [TemplateController::class, 'preview'])->middleware('throttle:20,1')->name('preview');
                Route::post('/{template}/retire', [TemplateController::class, 'retire'])->name('retire');
                Route::post('/{template}/accept', [TemplateController::class, 'accept'])->name('accept');
                Route::post('/{template}/decline', [TemplateController::class, 'decline'])->name('decline');
            });
            // V1b: the HQ team, and inviting people to it by email (they choose their own password).
            Route::middleware('permission:roles.manage_platform')->group(function (): void {
                Route::get('/team', [HqTeamController::class, 'index'])->name('team.index');
                Route::post('/team', [HqTeamController::class, 'invite'])->middleware(['throttle:20,1', 'confirmed'])->name('team.invite');
                Route::post('/team/{user}/resend', [HqTeamController::class, 'resend'])->whereUuid('user')->middleware('throttle:10,1')->name('team.resend');
                // SEC-4: what the attack watch saw; lift a block early.
                Route::get('/security', [PlatformSecurityController::class, 'show'])->middleware('throttle:60,1')->name('security.show');
                Route::post('/security/blocks/{ip}/lift', [PlatformSecurityController::class, 'lift'])->where('ip', '[0-9A-Fa-f:.]+')->middleware(['throttle:30,1', 'confirmed'])->name('security.lift');
            });
            // HQ reports (Sprint 9.3): counts across providers and content analytics, never learner names.
            Route::middleware('permission:providers.view')->group(function (): void {
                Route::get('/reports', [ReportsController::class, 'hq'])->name('reports.index');
                Route::get('/reports.csv', [ReportsController::class, 'hqCsv'])->middleware('throttle:20,1')->name('reports.csv');
                Route::get('/reports/programmes/{programme}', [ReportsController::class, 'hqSimulators'])->name('reports.programme');
            });
            // HQ settings: the AI provider key, stored encrypted (Sprint 6.5a).
            Route::middleware('permission:settings.manage')->group(function (): void {
                Route::get('/settings/ai', [AiSettingsController::class, 'show'])->name('settings.ai.show');
                Route::put('/simulator-health/editing', [SimulatorHealthController::class, 'editing'])->middleware('throttle:10,1')->name('simulator-health.editing'); // SC-1
                Route::put('/settings/ai', [AiSettingsController::class, 'update'])->middleware(['throttle:10,1', 'confirmed'])->name('settings.ai.update');
                Route::post('/settings/ai/test', [AiSettingsController::class, 'test'])->middleware('throttle:5,1')->name('settings.ai.test');
                Route::get('/settings/email', [MailSettingsController::class, 'show'])->name('settings.email.show'); // W11
                Route::put('/settings/email', [MailSettingsController::class, 'update'])->middleware(['throttle:10,1', 'confirmed'])->name('settings.email.update');
                Route::post('/settings/email/test', [MailSettingsController::class, 'test'])->middleware('throttle:5,1')->name('settings.email.test');
                Route::get('/setup', [SetupController::class, 'index'])->name('setup'); // W11: HQ setup checklist
                Route::get('/settings/avatar', [AvatarSettingsController::class, 'show'])->name('settings.avatar.show');
                Route::put('/settings/avatar', [AvatarSettingsController::class, 'update'])->middleware(['throttle:10,1', 'confirmed'])->name('settings.avatar.update');
                Route::get('/settings/avatar/catalogue', [AvatarSettingsController::class, 'catalogue'])->middleware('throttle:20,1')->name('settings.avatar.catalogue'); // A5
                Route::post('/settings/avatar/catalogue/refresh', [AvatarSettingsController::class, 'refreshOwn'])->middleware('throttle:10,1')->name('settings.avatar.catalogue.refresh'); // P6
                // A3: presenter trial, HeyGen and Synthesia side by side.
                Route::get('/presenter-trials', [PresenterTrialController::class, 'index'])->name('presenter-trials.index');
                // A4: academies' trainer presenters (HQ checks consent and makes each copy).
                Route::get('/trainer-presenters', [TrainerPresenterAdminController::class, 'index'])->name('trainer-presenters.index');
                Route::put('/trainer-presenters/{presenter}', [TrainerPresenterAdminController::class, 'activate'])->whereUuid('presenter')->name('trainer-presenters.activate');
                Route::post('/trainer-presenters/{presenter}/copy-deleted', [TrainerPresenterAdminController::class, 'copyDeleted'])->whereUuid('presenter')->name('trainer-presenters.copy-deleted');
                Route::get('/trainer-presenters/{presenter}/consent', [TrainerPresenterAdminController::class, 'consent'])->whereUuid('presenter')->name('trainer-presenters.consent');
                Route::post('/presenter-trials', [PresenterTrialController::class, 'store'])->middleware('throttle:5,1')->name('presenter-trials.store');
                Route::post('/presenter-trials/link', [PresenterTrialController::class, 'link'])->middleware('throttle:10,1')->name('presenter-trials.link');
                Route::post('/presenter-trials/{trial}/upload', [PresenterTrialController::class, 'upload'])->whereUuid('trial')->middleware('throttle:20,1')->name('presenter-trials.upload');
                Route::delete('/presenter-trials/{trial}', [PresenterTrialController::class, 'destroy'])->whereUuid('trial')->name('presenter-trials.destroy');
                Route::get('/settings/two-step', [TwoStepSettingController::class, 'show'])->name('settings.two-step.show'); // SEC-1d
                Route::put('/settings/two-step', [TwoStepSettingController::class, 'update'])->middleware(['throttle:10,1', 'confirmed'])->name('settings.two-step.update');
                Route::get('/settings/test-codes', [TestCodesController::class, 'show'])->name('settings.test-codes.show'); // OPS-1
                Route::put('/settings/test-codes', [TestCodesController::class, 'update'])->middleware(['throttle:10,1', 'confirmed'])->name('settings.test-codes.update');
                Route::get('/settings/address', [AddressSettingsController::class, 'show'])->name('settings.address.show'); // address lookup
                Route::put('/settings/address', [AddressSettingsController::class, 'update'])->middleware(['throttle:10,1', 'confirmed'])->name('settings.address.update');
                Route::get('/settings/pictures', [PictureSettingsController::class, 'show'])->name('settings.pictures.show'); // V-3
                Route::put('/settings/pictures', [PictureSettingsController::class, 'update'])->middleware(['throttle:10,1', 'confirmed'])->name('settings.pictures.update');
                Route::get('/settings/voices', [SpeechSettingsController::class, 'show'])->name('settings.voices.show');
                Route::put('/settings/voices', [SpeechSettingsController::class, 'update'])->middleware(['throttle:10,1', 'confirmed'])->name('settings.voices.update');
                Route::post('/settings/voices/test', [SpeechSettingsController::class, 'test'])->middleware('throttle:10,1')->name('settings.voices.test');
                Route::post('/settings/voices/make', [SpeechSettingsController::class, 'makeAll'])->middleware('throttle:3,1')->name('settings.voices.make');
            });

            Route::middleware('permission:programmes.view')->group(function (): void {
                Route::get('/programmes', [PlatformProgrammeController::class, 'index'])->name('programmes.index');
                Route::get('/programmes/{programme}', [PlatformProgrammeController::class, 'show'])->name('programmes.show');
                Route::get('/programmes/{programme}/versions/{number}', [PlatformProgrammeController::class, 'version'])->whereNumber('number')->name('programmes.version');
                Route::get('/programmes/{programme}/compare', [ProgrammeStudioController::class, 'compare'])->name('programmes.compare');
                Route::get('/coverage', [CoverageController::class, 'index'])->name('coverage.index');
                Route::get('/simulators', [SimulatorGalleryController::class, 'index'])->name('simulators.index');
                Route::get('/simulators/{activity}', [SimulatorGalleryController::class, 'show'])->whereUuid('activity')->name('simulators.show');
                Route::post('/simulators/{activity}/run', [SimulatorGalleryController::class, 'run'])->whereUuid('activity')->middleware('throttle:30,1')->name('simulators.run'); // P2c
                Route::get('/programmes/{programme}/coverage', [CoverageController::class, 'show'])->name('programmes.coverage');
                Route::get('/programmes/{programme}/teaching', [CoverageController::class, 'teaching'])->name('programmes.teaching'); // P3-2
                Route::get('/programmes/{programme}/crosswalk', [CrosswalkController::class, 'show'])->name('programmes.crosswalk'); // C6c
                Route::get('/reference-pages', [ReferencePageController::class, 'index'])->name('reference-pages.index');
                Route::get('/reference-pages/{page}', [ReferencePageController::class, 'show'])->name('reference-pages.show');
            });
            // Course Studio (Sprint 4.2).
            Route::middleware('permission:content.author|content.review|content.publish')->group(function (): void {
                Route::get('/programmes/{programme}/activities', [LessonStudioController::class, 'index'])->name('programmes.activities');
                Route::get('/programmes/{programme}/simulator-check', [LessonStudioController::class, 'simulatorCheck'])->middleware('throttle:20,1')->name('programmes.simulator-check');
                Route::get('/simulator-health', [SimulatorHealthController::class, 'show'])->middleware('throttle:90,1')->name('simulator-health'); // SC-1; SC-2: 90 a minute, since walking through simulators one by one (and the CI check) reads it per simulator
                Route::get('/activities', [LessonStudioController::class, 'all'])->name('activities.index');
                Route::get('/programmes/{programme}/production', [ProductionController::class, 'show'])->name('programmes.production');
                // SME review queue and comments (Sprint 6.4c).
                Route::get('/review-queue', [ReviewQueueController::class, 'index'])->name('review-queue');
                Route::get('/feedback', [FeedbackController::class, 'index'])->name('feedback.index'); // U2-3b
                Route::patch('/feedback/{feedback}', [FeedbackController::class, 'resolve'])->whereUuid('feedback')->name('feedback.resolve');
                Route::get('/content-comments/{type}/{id}', [ReviewQueueController::class, 'comments'])->whereIn('type', ContentComment::SUBJECTS)->whereUuid('id')->name('content-comments.index');
                Route::post('/content-comments', [ReviewQueueController::class, 'store'])->middleware('throttle:60,1')->name('content-comments.store');
                Route::patch('/content-comments/{comment}', [ReviewQueueController::class, 'resolve'])->whereUuid('comment')->name('content-comments.resolve');
                Route::get('/activities/{activity}', [LessonStudioController::class, 'show'])->whereUuid('activity')->name('activities.show');
                Route::get('/activities/{activity}/material', [LessonStudioController::class, 'material'])->whereUuid('activity')->middleware('throttle:60,1')->name('activities.material'); // SS-2
                // V1: experts validate published simulators from the gallery.
                Route::get('/simulators/{activity}/review', [SimulatorReviewController::class, 'show'])->whereUuid('activity')->name('simulators.review');
                Route::post('/simulators/{activity}/reports', [SimulatorReviewController::class, 'report'])->whereUuid('activity')->middleware('throttle:30,1')->name('simulators.reports');
                Route::get('/review-shots/{comment}', [SimulatorReviewController::class, 'shot'])->whereUuid('comment')->name('review-shots.show');
            });
            Route::middleware('permission:content.review')->group(function (): void {
                Route::post('/simulators/{activity}/validate', [SimulatorReviewController::class, 'approve'])->whereUuid('activity')->middleware('throttle:30,1')->name('simulators.validate');
                Route::post('/simulators/{activity}/request-changes', [SimulatorReviewController::class, 'requestChanges'])->whereUuid('activity')->middleware('throttle:30,1')->name('simulators.request-changes');
            });
            // C6a: which validated simulators the academies' websites may offer before enrolment.
            Route::put('/simulators/{activity}/preview', [SimulatorReviewController::class, 'setPreview'])->whereUuid('activity')->middleware(['permission:content.publish', 'throttle:30,1'])->name('simulators.preview');
            Route::middleware('permission:content.author')->group(function (): void {
                Route::post('/programmes/{programme}/activities', [LessonStudioController::class, 'store'])->name('programmes.activities.store');
                Route::put('/programmes/{programme}/activities/order', [LessonStudioController::class, 'order'])->middleware('throttle:60,1')->name('programmes.activities.order');
                // V-2: classroom videos for every lesson of a programme (state, totals and balance; write all; make all)
                Route::get('/programmes/{programme}/classroom-videos', [LessonStudioController::class, 'classroomAll'])->middleware('throttle:30,1')->name('programmes.classroom-videos');
                Route::post('/programmes/{programme}/classroom-videos/scripts', [LessonStudioController::class, 'classroomWriteAll'])->middleware('throttle:10,1')->name('programmes.classroom-videos.scripts');
                Route::post('/programmes/{programme}/classroom-videos', [LessonStudioController::class, 'classroomMakeAll'])->middleware('throttle:10,1')->name('programmes.classroom-videos.make');
                Route::patch('/activities/{activity}', [LessonStudioController::class, 'update'])->whereUuid('activity')->name('activities.update');
                Route::post('/code/run', [CodeRunController::class, 'author'])->middleware('throttle:60,1')->name('code.run'); // P2c: "Check this job" for C++
                Route::post('/code/suggest-data', [CodeRunController::class, 'suggestData'])->middleware('throttle:10,1')->name('code.suggest-data'); // P2d-2
                Route::get('/simulators/{activity}/practice-jobs', [CodeRunController::class, 'practiceJobs'])->whereUuid('activity')->name('simulators.practice-jobs'); // P2d-2
                Route::post('/practice-jobs/{job}/retire', [CodeRunController::class, 'retirePracticeJob'])->whereUuid('job')->middleware('throttle:60,1')->name('practice-jobs.retire'); // P2d-2
                Route::post('/programmes/{programme}/production/draft', [ProductionController::class, 'draft'])->middleware('throttle:10,1')->name('programmes.production.draft');
                Route::post('/activities/{activity}/avatar', [LessonStudioController::class, 'avatar'])->whereUuid('activity')->middleware('throttle:10,1')->name('activities.avatar');
                Route::post('/activities/{activity}/avatar-script', [LessonStudioController::class, 'avatarScript'])->whereUuid('activity')->middleware('throttle:20,1')->name('activities.avatar-script');
                // V-1: classroom videos (script by AI, estimate with HeyGen's balance, then make)
                Route::post('/activities/{activity}/classroom-script', [LessonStudioController::class, 'classroomScript'])->whereUuid('activity')->middleware('throttle:10,1')->name('activities.classroom-script');
                Route::get('/activities/{activity}/classroom-video', [LessonStudioController::class, 'classroomEstimate'])->whereUuid('activity')->middleware('throttle:30,1')->name('activities.classroom-estimate');
                Route::post('/activities/{activity}/classroom-video', [LessonStudioController::class, 'classroomVideo'])->whereUuid('activity')->middleware('throttle:10,1')->name('activities.classroom-video');
                Route::post('/activities/{activity}/ai-draft', [LessonStudioController::class, 'aiDraft'])->whereUuid('activity')->middleware('throttle:10,1')->name('activities.ai-draft');
                Route::post('/programmes/{programme}/simulators/describe', [LessonStudioController::class, 'describe'])->middleware('throttle:10,1')->name('programmes.simulators.describe'); // W11
                Route::post('/activities/{activity}/ai-improve', [LessonStudioController::class, 'improve'])->whereUuid('activity')->middleware('throttle:10,1')->name('activities.ai-improve'); // W11
                Route::post('/activities/{activity}/translate', [LessonStudioController::class, 'translate'])->whereUuid('activity')->middleware('throttle:10,1')->name('activities.translate');
                Route::post('/content-assets', [LessonStudioController::class, 'upload'])->middleware('throttle:60,1')->name('content-assets.store');
            });
            Route::post('/activities/{activity}/review', [LessonStudioController::class, 'review'])->whereUuid('activity')->middleware('permission:content.review')->name('activities.review');
            Route::post('/activities/{activity}/publish', [LessonStudioController::class, 'publish'])->whereUuid('activity')->middleware('permission:content.publish')->name('activities.publish');
            // B1: build a programme in one go: curriculum import, generate everything, review and publish on one page.
            Route::get('/programmes/{programme}/build', [ProgrammeBuildController::class, 'show'])->middleware('permission:content.author|content.review|content.publish')->name('programmes.build');
            Route::post('/programmes/{programme}/curriculum/read', [ProgrammeBuildController::class, 'read'])->middleware(['permission:programmes.manage', 'throttle:6,1'])->name('programmes.curriculum.read');
            Route::post('/programmes/{programme}/module-pack', [ProgrammeBuildController::class, 'pack'])->middleware(['permission:programmes.manage', 'throttle:6,1'])->name('programmes.module_pack');
            Route::get('/programmes/{programme}/module-pack', [ProgrammeBuildController::class, 'packStatus'])->middleware('permission:programmes.manage')->name('programmes.module_pack.status'); // 16 Dec: the background import
            Route::post('/programmes/{programme}/module-pack/diff', [ProgrammeBuildController::class, 'packDiff'])->middleware(['permission:programmes.manage', 'throttle:6,1'])->name('programmes.module_pack.diff'); // U4-3
            Route::post('/programmes/{programme}/curriculum', [ProgrammeBuildController::class, 'apply'])->middleware('permission:programmes.manage')->name('programmes.curriculum.apply');
            // U4-1: readiness per programme and topic, the cost of generating what is missing, the monthly AI budget.
            Route::get('/readiness', [ReadinessController::class, 'index'])->middleware('permission:content.author|content.review|content.publish')->name('readiness');
            Route::get('/programmes/{programme}/build/estimate', [ReadinessController::class, 'estimate'])->middleware('permission:content.author')->name('programmes.build.estimate');
            Route::get('/programmes/{programme}/topics', [ReadinessController::class, 'topics'])->middleware('permission:content.author|content.review|content.publish')->name('programmes.topics'); // U4-2
            Route::put('/readiness/budget', [ReadinessController::class, 'budget'])->middleware('permission:settings.manage')->name('readiness.budget');
            Route::post('/programmes/{programme}/build', [ProgrammeBuildController::class, 'start'])->middleware(['permission:content.author', 'throttle:6,1'])->name('programmes.build.start');
            Route::get('/programmes/{programme}/plan', [ProgrammeBuildController::class, 'plan'])->middleware('permission:content.author|content.review|content.publish')->name('programmes.plan');
            Route::get('/programmes/{programme}/pack-check', [ProgrammeBuildController::class, 'packCheck'])->middleware('permission:content.author|content.review|content.publish')->name('programmes.pack.check');
            Route::post('/programmes/{programme}/sources', [ProgrammeBuildController::class, 'addSource'])->middleware(['permission:content.author', 'throttle:30,1'])->name('programmes.sources.add');
            Route::post('/programmes/{programme}/build/{action}', [ProgrammeBuildController::class, 'control'])->whereIn('action', ['pause', 'resume', 'stop'])->middleware(['permission:content.author', 'throttle:20,1'])->name('programmes.build.control');
            Route::post('/programmes/{programme}/build/publish', [ProgrammeBuildController::class, 'publish'])->middleware('permission:content.publish')->name('programmes.build.publish');
            // Assessment plan and question banks (Sprint 5.1a).
            Route::middleware('permission:content.author|content.review|content.publish')->group(function (): void {
                Route::get('/programmes/{programme}/assessment', [AssessmentPlanController::class, 'index'])->name('programmes.assessment');
                Route::get('/assessment-tasks/{task}', [AssessmentPlanController::class, 'show'])->whereUuid('task')->name('assessment-tasks.show');
            });
            Route::middleware('permission:content.author')->group(function (): void {
                Route::post('/programmes/{programme}/assessment-tasks', [AssessmentPlanController::class, 'store'])->name('programmes.assessment-tasks.store');
                Route::post('/programmes/{programme}/final-practical', [AssessmentPlanController::class, 'finalPractical'])->middleware('throttle:5,1')->name('programmes.final-practical');
                Route::patch('/assessment-tasks/{task}', [AssessmentPlanController::class, 'update'])->whereUuid('task')->name('assessment-tasks.update');
                Route::post('/assessment-tasks/{task}/ai-draft', [AssessmentPlanController::class, 'aiDraft'])->whereUuid('task')->middleware('throttle:10,1')->name('assessment-tasks.ai-draft');
                Route::post('/assessment-tasks/{task}/translate', [AssessmentPlanController::class, 'translate'])->whereUuid('task')->middleware('throttle:10,1')->name('assessment-tasks.translate');
            });
            Route::post('/assessment-tasks/{task}/review', [AssessmentPlanController::class, 'review'])->whereUuid('task')->middleware('permission:content.review')->name('assessment-tasks.review');
            Route::post('/assessment-tasks/{task}/publish', [AssessmentPlanController::class, 'publish'])->whereUuid('task')->middleware('permission:content.publish')->name('assessment-tasks.publish');
            Route::put('/programmes/{programme}/coverage/{code}', [CoverageController::class, 'update'])
                ->middleware('permission:programmes.manage|content.author')->name('programmes.coverage.update');
            // Pilot go-live (13 Dec 2026): a platform admin puts a programme's content live before the experts' review.
            Route::get('/programmes/{programme}/launch', [PlatformProgrammeController::class, 'launchState'])->middleware('permission:roles.manage_platform')->name('programmes.launch.state');
            Route::post('/programmes/{programme}/launch', [PlatformProgrammeController::class, 'launch'])->middleware(['permission:roles.manage_platform', 'throttle:5,1'])->name('programmes.launch');
            Route::post('/programmes', [PlatformProgrammeController::class, 'store'])->middleware(['permission:programmes.manage', 'throttle:10,1'])->name('programmes.store'); // U5-3
            Route::put('/programmes/{programme}/route', [PlatformProgrammeController::class, 'route'])->middleware(['permission:programmes.manage', 'throttle:20,1'])->name('programmes.route');
            // SF-4a-2: a legacy programme's unit standards (SAQA ID, title, level, credits) for the SETA's SoR and transcript.
            Route::get('/programmes/{programme}/unit-standards', [UnitStandardController::class, 'show'])->middleware('permission:programmes.view')->name('programmes.unit-standards');
            Route::put('/programmes/{programme}/unit-standards', [UnitStandardController::class, 'update'])->middleware(['permission:programmes.manage', 'throttle:20,1'])->name('programmes.unit-standards.update');
            Route::post('/unit-standards/parse', [UnitStandardController::class, 'parse'])->middleware(['permission:programmes.manage', 'throttle:30,1'])->name('unit-standards.parse');
            Route::put('/programmes/{programme}/status', [PlatformProgrammeController::class, 'status'])->middleware(['permission:roles.manage_platform', 'throttle:20,1'])->name('programmes.status');
            Route::put('/programmes/{programme}/pilot', [PlatformProgrammeController::class, 'pilot'])->middleware(['permission:roles.manage_platform', 'throttle:10,1'])->name('programmes.pilot');
            // C6c: the AI proposes crosswalk links; only an expert's own click confirms or rejects one.
            Route::post('/programmes/{programme}/crosswalk/propose', [CrosswalkController::class, 'propose'])
                ->middleware(['permission:programmes.manage|content.publish', 'throttle:5,1'])->name('programmes.crosswalk.propose');
            Route::post('/programmes/{programme}/crosswalk/confirm-all', [CrosswalkController::class, 'confirmAll'])->middleware(['permission:content.review', 'throttle:10,1'])->name('programmes.crosswalk.confirm-all');
            Route::put('/programmes/{programme}/crosswalk', [CrosswalkController::class, 'confirm'])->middleware(['permission:content.review', 'throttle:120,1'])->name('programmes.crosswalk.confirm');
            Route::delete('/programmes/{programme}/crosswalk', [CrosswalkController::class, 'reject'])->middleware(['permission:content.review', 'throttle:120,1'])->name('programmes.crosswalk.reject');

            Route::middleware('permission:billing.view')->prefix('/billing')->name('billing.')->group(function (): void {
                Route::get('/summary', [PlatformBillingController::class, 'summary'])->name('summary');
                Route::get('/invoices', [PlatformBillingController::class, 'invoices'])->name('invoices.index');
                Route::get('/invoices/{invoice}', [PlatformBillingController::class, 'show'])->whereUuid('invoice')->name('invoices.show');
                Route::get('/invoices/{invoice}/pdf', [PlatformBillingController::class, 'pdf'])->whereUuid('invoice')->name('invoices.pdf');
                Route::get('/invoices/{invoice}/credit-note.pdf', [PlatformBillingController::class, 'creditNotePdf'])->whereUuid('invoice')->name('invoices.credit-note');
                Route::get('/invoices/{invoice}/proof', [PlatformBillingController::class, 'proof'])->whereUuid('invoice')->name('invoices.proof'); // OB-4
            });
            Route::middleware('permission:billing.manage')->prefix('/billing')->name('billing.')->group(function (): void {
                Route::post('/invoices/{invoice}/payments', [PlatformBillingController::class, 'recordPayment'])->whereUuid('invoice')->name('invoices.payments');
                Route::post('/invoices/{invoice}/credit', [PlatformBillingController::class, 'credit'])->whereUuid('invoice')->name('invoices.credit');
                Route::post('/invoices/{invoice}/proof/confirm', [PlatformBillingController::class, 'confirmProof'])->whereUuid('invoice')->name('invoices.proof.confirm'); // OB-4
                Route::post('/invoices/{invoice}/proof/reject', [PlatformBillingController::class, 'rejectProof'])->whereUuid('invoice')->name('invoices.proof.reject');
            });
            Route::middleware('permission:billing.settings')->group(function (): void {
                Route::get('/billing/gateways', [GatewaySettingsController::class, 'index'])->name('billing.gateways');
                Route::patch('/billing/gateways/{driver}', [GatewaySettingsController::class, 'update'])->whereAlpha('driver')->middleware('confirmed')->name('billing.gateways.update');
                Route::post('/billing/gateways/{driver}/test', [GatewaySettingsController::class, 'test'])->whereAlpha('driver')->middleware('throttle:10,1')->name('billing.gateways.test');
                Route::get('/billing/settings', [BillingSettingsController::class, 'show'])->name('billing.settings');
                Route::patch('/billing/settings', [BillingSettingsController::class, 'update'])->middleware('confirmed')->name('billing.settings.update');
            });

            Route::middleware('permission:packages.manage|billing.view')->group(function (): void {
                Route::get('/packages', [PackageController::class, 'index'])->name('packages.index');
                Route::get('/packages/{package}', [PackageController::class, 'show'])->name('packages.show');
            });
            Route::middleware('permission:packages.manage')->group(function (): void {
                // CP-2: the one-page price list (centre plan, seats per programme, bundles, public sign-up).
                Route::get('/price-list', [PriceListController::class, 'show'])->name('price-list');
                Route::put('/price-list', [PriceListController::class, 'update'])->name('price-list.update');
                Route::put('/price-list/programmes/{code}', [PriceListController::class, 'seats'])->where('code', '[a-z0-9-]+')->name('price-list.seats');
                Route::post('/packages', [PackageController::class, 'store'])->name('packages.store');
                Route::patch('/packages/{package}', [PackageController::class, 'update'])->name('packages.update');
                Route::delete('/packages/{package}', [PackageController::class, 'destroy'])->name('packages.destroy');
                Route::put('/packages/{package}/prices', [PackageController::class, 'prices'])->name('packages.prices');
                Route::post('/packages/{package}/publish', [PackageController::class, 'publish'])->name('packages.publish');
                Route::post('/packages/{package}/retire', [PackageController::class, 'retire'])->name('packages.retire');
                Route::post('/packages/{package}/duplicate', [PackageController::class, 'duplicate'])->name('packages.duplicate');
            });

            Route::middleware('permission:providers.manage')->group(function (): void { // CP-3: onboarding
                Route::get('/signups', [SignupController::class, 'index'])->name('signups.index');
                Route::get('/demo-requests', [SignupController::class, 'demos'])->name('demo-requests.index'); // OB-1
                Route::patch('/demo-requests/{demo}', [SignupController::class, 'demoStatus'])->whereUuid('demo')->name('demo-requests.status');
                Route::post('/signups', [SignupController::class, 'invite'])->middleware('throttle:30,1')->name('signups.invite');
                Route::post('/signups/{signup}/approve', [SignupController::class, 'approve'])->whereUuid('signup')->name('signups.approve');
                Route::post('/signups/{signup}/reject', [SignupController::class, 'reject'])->whereUuid('signup')->name('signups.reject');
            });
            Route::get('/providers', [ProviderController::class, 'index'])->middleware('permission:providers.view')->name('providers.index');
            Route::get('/websites', [AcademyWebsitesController::class, 'index'])->middleware('permission:providers.view')->name('websites.index'); // WT-4
            Route::get('/website-questions', [WebsiteQuestionsController::class, 'index'])->middleware('permission:providers.view')->name('website-questions.index'); // LP-2
            Route::get('/phone-check', [PhoneCheckController::class, 'summary'])->middleware('permission:providers.view')->name('phone-check.summary'); // OPS-2: counts only
            Route::get('/providers/{provider}', [ProviderController::class, 'show'])->whereUuid('provider')->middleware('permission:providers.view')->name('providers.show');
            Route::middleware('permission:providers.manage')->group(function (): void {
                Route::post('/providers', [ProviderController::class, 'store'])->name('providers.store');
                Route::patch('/providers/{provider}', [ProviderController::class, 'update'])->whereUuid('provider')->name('providers.update');
                Route::post('/providers/{provider}/status', [ProviderController::class, 'status'])->whereUuid('provider')->name('providers.status');
                Route::post('/providers/{provider}/invitations', [ProviderController::class, 'invite'])->whereUuid('provider')->name('providers.invite');
                Route::put('/providers/{provider}/people/{user}/email', [ProviderController::class, 'correctPersonEmail'])->whereUuid(['provider', 'user'])->middleware('throttle:20,1')->name('providers.people.email'); // OPS-3
                Route::put('/providers/{provider}/invitations/{invitation}/email', [ProviderController::class, 'correctInvitationEmail'])->whereUuid(['provider', 'invitation'])->middleware('throttle:20,1')->name('providers.invitations.email');
                Route::post('/providers/{provider}/trial', [ProviderController::class, 'trial'])->whereUuid('provider')->middleware('throttle:20,1')->name('providers.trial'); // HQ starts a free trial
            });
            Route::patch('/providers/{provider}/programme-additions', [ProviderController::class, 'programmeAdditions'])
                ->whereUuid('provider')->middleware('permission:providers.manage')->name('providers.programme-additions');
            Route::patch('/providers/{provider}/apply-exit', [ProviderController::class, 'applyExit']) // U7-6
                ->whereUuid('provider')->middleware('permission:providers.manage')->name('providers.apply-exit');

            Route::get('/support-sessions', [SupportSessionController::class, 'index'])->middleware('permission:support.login')->name('support-sessions.index');
            Route::post('/support-sessions', [SupportSessionController::class, 'store'])->middleware('permission:support.login')->name('support-sessions.store');
            Route::delete('/support-sessions/{session}', [SupportSessionController::class, 'destroy'])->middleware('permission:support.login')->name('support-sessions.destroy');

            // Programme Studio: authors edit drafts, reviewers approve or send back, publishers publish.
            Route::prefix('/programmes/{programme}/draft')->name('programmes.draft.')->group(function (): void {
                Route::middleware('permission:programmes.manage|content.author')->group(function (): void {
                    Route::post('/', [ProgrammeStudioController::class, 'start'])->name('start');
                    Route::patch('/', [ProgrammeStudioController::class, 'update'])->name('update');
                    Route::delete('/', [ProgrammeStudioController::class, 'discard'])->name('discard');
                    Route::post('/duty-areas', [ProgrammeStudioController::class, 'addDutyArea'])->name('duty-areas.store');
                    Route::patch('/duty-areas/{number}', [ProgrammeStudioController::class, 'updateDutyArea'])->whereNumber('number')->name('duty-areas.update');
                    Route::delete('/duty-areas/{number}', [ProgrammeStudioController::class, 'removeDutyArea'])->whereNumber('number')->name('duty-areas.destroy');
                    Route::post('/duty-areas/{number}/outcomes', [ProgrammeStudioController::class, 'addOutcome'])->whereNumber('number')->name('outcomes.store');
                    Route::patch('/outcomes/{code}', [ProgrammeStudioController::class, 'updateOutcome'])->name('outcomes.update');
                    Route::delete('/outcomes/{code}', [ProgrammeStudioController::class, 'removeOutcome'])->name('outcomes.destroy');
                    Route::post('/duty-areas/{number}/evidence', [ProgrammeStudioController::class, 'addEvidence'])->whereNumber('number')->name('evidence.store');
                    Route::patch('/evidence/{id}', [ProgrammeStudioController::class, 'updateEvidence'])->whereUuid('id')->name('evidence.update');
                    Route::delete('/evidence/{id}', [ProgrammeStudioController::class, 'removeEvidence'])->whereUuid('id')->name('evidence.destroy');
                    Route::post('/submit', [ProgrammeStudioController::class, 'submit'])->name('submit');
                });
                Route::post('/approve', [ProgrammeStudioController::class, 'approve'])->middleware('permission:content.review')->name('approve');
                Route::post('/request-changes', [ProgrammeStudioController::class, 'requestChanges'])->middleware('permission:content.review')->name('request-changes');
                Route::post('/publish', [ProgrammeStudioController::class, 'publish'])->middleware('permission:content.publish')->name('publish');
            });
        });
    });
});
