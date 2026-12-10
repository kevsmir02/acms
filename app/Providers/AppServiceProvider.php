<?php

namespace App\Providers;

use App\Actions\Finance\FlagMemberAssessmentsForReview;
use App\Actions\Finance\NullObligationSettlementGuard;
use App\Contracts\Finance\ObligationSettlementGuard;
use App\Contracts\Members\MemberClassificationChangeHook;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bindIf(
            ObligationSettlementGuard::class,
            NullObligationSettlementGuard::class,
        );

        $this->app->bindIf(
            MemberClassificationChangeHook::class,
            FlagMemberAssessmentsForReview::class,
        );
    }

    public function boot(): void {}
}
