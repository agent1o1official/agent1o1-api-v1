<?php

declare(strict_types=1);

use App\Http\Controllers\Api\SuperAdmin\V1\Growth\AnnouncementController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\AnnouncementPublishController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\AudiencePreviewController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\CampaignCancelController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\CampaignController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\CampaignPreviewController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\CampaignRecallController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\CampaignRecipientController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\CampaignRetryController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\CampaignStartController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\CampaignTestController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\ChangelogArchiveController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\ChangelogAreaController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\ChangelogEntryController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\ChangelogPreviewController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\ChangelogPublishController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\ReferralBlockedDomainController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\ReferralCodeController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\ReferralProgramController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\ReferralProgramCopyController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\ReferralProgramDefaultController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\ReferralReviewController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\ReferralRewardController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\ReferralRuleController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\ReferralRuleOrderController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\ReferralRuleToggleController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\ReferralSimulationController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\ReferralStatsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Growth
|--------------------------------------------------------------------------
|
| In-app announcements, email campaigns, the changelog, and the referral
| program with its codes, rules, rewards and blocked domains.
|
*/

/** @var list<string> $full */
Route::middleware($full)->group(function (): void {
    Route::prefix('announcements')->as('announcements.')->group(function (): void {
        Route::get('/', [AnnouncementController::class, 'index'])->middleware('super-admin.can:broadcasts.view')->name('index');

        Route::get('{announcement}', [AnnouncementController::class, 'show'])->whereUuid('announcement')->middleware('super-admin.can:broadcasts.view')->name('show');
        Route::middleware('super-admin.can:broadcasts.manage')->group(function (): void {
            Route::post('/', [AnnouncementController::class, 'store'])->name('store');
            Route::patch('{announcement}', [AnnouncementController::class, 'update'])->whereUuid('announcement')->name('update');
            Route::delete('{announcement}', [AnnouncementController::class, 'destroy'])->whereUuid('announcement')->name('destroy');
            Route::post('{announcement}/publish', [AnnouncementPublishController::class, 'store'])->whereUuid('announcement')->name('publish');
            Route::post('{announcement}/end', [AnnouncementPublishController::class, 'destroy'])->whereUuid('announcement')->name('end');
        });
    });

    Route::prefix('broadcasts')->as('broadcasts.')->group(function (): void {
        Route::middleware('super-admin.can:broadcasts.view')->group(function (): void {
            Route::get('/', [CampaignController::class, 'index'])->name('index');
            Route::get('{campaign}', [CampaignController::class, 'show'])->whereUuid('campaign')->name('show');
            Route::get('{campaign}/recipients', [CampaignRecipientController::class, 'index'])->whereUuid('campaign')->name('recipients');
            Route::get('{campaign}/preview', [CampaignPreviewController::class, 'index'])->whereUuid('campaign')->name('preview');
        });

        Route::middleware('super-admin.can:broadcasts.manage')->group(function (): void {
            Route::post('audience/preview', [AudiencePreviewController::class, 'store'])->name('audience.preview');
            Route::post('{campaign}/cancel', [CampaignCancelController::class, 'store'])->whereUuid('campaign')->middleware('throttle:super-admin-sensitive')->name('cancel');
            Route::post('{campaign}/recall', [CampaignRecallController::class, 'store'])->whereUuid('campaign')->middleware('throttle:super-admin-sensitive')->name('recall');
            Route::post('{campaign}/retry-failed', [CampaignRetryController::class, 'store'])->whereUuid('campaign')->middleware(['throttle:super-admin-sensitive', 'super-admin.idempotent'])->name('retry-failed');
            Route::post('/', [CampaignController::class, 'store'])->name('store');
            Route::patch('{campaign}', [CampaignController::class, 'update'])->whereUuid('campaign')->name('update');
            Route::delete('{campaign}', [CampaignController::class, 'destroy'])->whereUuid('campaign')->name('destroy');
            Route::post('{campaign}/test', [CampaignTestController::class, 'store'])->whereUuid('campaign')->middleware('throttle:super-admin-sensitive')->name('test');
            Route::post('{campaign}/start', [CampaignStartController::class, 'store'])->whereUuid('campaign')->middleware(['throttle:super-admin-sensitive', 'super-admin.idempotent'])->name('start');
        });
    });

    Route::prefix('changelog')->as('changelog.')->group(function (): void {
        Route::middleware('super-admin.can:changelog.view')->group(function (): void {
            Route::get('/', [ChangelogEntryController::class, 'index'])->name('index');
            Route::get('areas', [ChangelogAreaController::class, 'index'])->name('areas');
            Route::get('{entry}', [ChangelogEntryController::class, 'show'])->whereUuid('entry')->name('show');
        });

        Route::middleware('super-admin.can:changelog.manage')->group(function (): void {
            Route::post('preview', [ChangelogPreviewController::class, 'store'])->name('preview');
            Route::post('{entry}/archive', [ChangelogArchiveController::class, 'store'])->whereUuid('entry')->name('archive');
            Route::post('{entry}/unarchive', [ChangelogArchiveController::class, 'destroy'])->whereUuid('entry')->name('unarchive');
            Route::post('/', [ChangelogEntryController::class, 'store'])->name('store');
            Route::patch('{entry}', [ChangelogEntryController::class, 'update'])->whereUuid('entry')->name('update');
            Route::delete('{entry}', [ChangelogEntryController::class, 'destroy'])->whereUuid('entry')->name('destroy');
            Route::post('{entry}/publish', [ChangelogPublishController::class, 'store'])->whereUuid('entry')->name('publish');
            Route::post('{entry}/unpublish', [ChangelogPublishController::class, 'destroy'])->whereUuid('entry')->name('unpublish');
        });
    });

    Route::prefix('referrals')->as('referrals.')->middleware('super-admin.can:referrals.manage')->group(function (): void {
        Route::get('/', [ReferralReviewController::class, 'index'])->name('index');
        Route::get('stats', [ReferralStatsController::class, 'index'])->name('stats');
        Route::get('{referral}', [ReferralReviewController::class, 'show'])->whereUuid('referral')->name('show');
        Route::get('programs/{program}', [ReferralProgramController::class, 'show'])->whereUuid('program')->name('programs.show');
        Route::post('programs/{program}/make-default', [ReferralProgramDefaultController::class, 'store'])->whereUuid('program')->name('programs.make-default');
        Route::post('programs/{program}/rules/reorder', [ReferralRuleOrderController::class, 'update'])->whereUuid('program')->name('rules.reorder');
        Route::post('rules/{rule}/toggle', [ReferralRuleToggleController::class, 'store'])->whereUuid('rule')->name('rules.toggle');
        Route::post('{referral}/reject', [ReferralReviewController::class, 'destroy'])->whereUuid('referral')->name('reject');
        Route::post('{referral}/restore', [ReferralReviewController::class, 'update'])->whereUuid('referral')->name('restore');
        Route::get('blocked-domains', [ReferralBlockedDomainController::class, 'index'])->name('blocked-domains.index');
        Route::post('blocked-domains', [ReferralBlockedDomainController::class, 'store'])->name('blocked-domains.store');
        Route::delete('blocked-domains/{domain}', [ReferralBlockedDomainController::class, 'destroy'])->whereUuid('domain')->name('blocked-domains.destroy');
        Route::post('programs/{program}/simulate', [ReferralSimulationController::class, 'store'])->whereUuid('program')->name('programs.simulate');
        Route::get('codes', [ReferralCodeController::class, 'index'])->name('codes.index');
        Route::patch('codes/{code}', [ReferralCodeController::class, 'update'])->whereUuid('code')->name('codes.update');
        Route::post('programs/{program}/duplicate', [ReferralProgramCopyController::class, 'store'])->whereUuid('program')->name('programs.duplicate');
        Route::get('programs', [ReferralProgramController::class, 'index'])->name('programs.index');
        Route::post('programs', [ReferralProgramController::class, 'store'])->name('programs.store');
        Route::patch('programs/{program}', [ReferralProgramController::class, 'update'])->whereUuid('program')->name('programs.update');
        Route::delete('programs/{program}', [ReferralProgramController::class, 'destroy'])->whereUuid('program')->name('programs.destroy');
        Route::post('programs/{program}/rules', [ReferralRuleController::class, 'store'])->whereUuid('program')->name('rules.store');
        Route::patch('rules/{rule}', [ReferralRuleController::class, 'update'])->whereUuid('rule')->name('rules.update');
        Route::delete('rules/{rule}', [ReferralRuleController::class, 'destroy'])->whereUuid('rule')->name('rules.destroy');
        Route::get('rewards', [ReferralRewardController::class, 'index'])->name('rewards.index');
        Route::post('rewards', [ReferralRewardController::class, 'store'])->middleware(['throttle:super-admin-sensitive', 'super-admin.idempotent'])->name('rewards.store');
        Route::post('rewards/{reward}/approve', [ReferralRewardController::class, 'update'])->whereUuid('reward')->middleware('throttle:super-admin-sensitive')->name('rewards.approve');
        Route::post('rewards/{reward}/grant-now', [ReferralRewardController::class, 'update'])->whereUuid('reward')->middleware('throttle:super-admin-sensitive')->name('rewards.grant-now');
        Route::post('rewards/{reward}/revoke', [ReferralRewardController::class, 'destroy'])->whereUuid('reward')->middleware('throttle:super-admin-sensitive')->name('rewards.revoke');
    });
});
