<?php

namespace App\Providers;

use App\CompanyContext;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\StockLocation;
use App\Models\User;
use App\Policies\FoundationPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(CompanyContext::class);
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach ([Membership::class, StockLocation::class, Invitation::class, Role::class] as $model) {
            Gate::policy($model, FoundationPolicy::class);
        }
        Gate::define('platform-admin', fn (User $user): bool => $user->hasPlatformAccess());
    }
}
