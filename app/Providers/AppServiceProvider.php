<?php

namespace App\Providers;

use App\Actions\Members\NullMemberClassificationChangeHook;
use App\Contracts\Members\MemberClassificationChangeHook;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bindIf(
            MemberClassificationChangeHook::class,
            NullMemberClassificationChangeHook::class,
        );
    }

    public function boot(): void {}
}
