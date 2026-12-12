<?php

namespace App\Providers;

use App\Actions\Finance\DatabaseObligationSettlementGuard;
use App\Actions\Finance\FlagMemberAssessmentsForReview;
use App\Contracts\Finance\ObligationSettlementGuard;
use App\Contracts\Members\MemberClassificationChangeHook;
use App\Policies\CogsEligibilityPolicy;
use App\Policies\FinancialReportPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bindIf(
            ObligationSettlementGuard::class,
            DatabaseObligationSettlementGuard::class,
        );

        $this->app->bindIf(
            MemberClassificationChangeHook::class,
            FlagMemberAssessmentsForReview::class,
        );
    }

    public function boot(): void
    {
        Gate::define('viewFinancialReports', [FinancialReportPolicy::class, 'viewAny']);
        Gate::define('viewCogsEligibility', [CogsEligibilityPolicy::class, 'viewAny']);
    }
}
