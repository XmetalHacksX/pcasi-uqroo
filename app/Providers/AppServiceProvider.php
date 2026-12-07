<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use App\Enums\RolesEnum;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Microsoft\MicrosoftExtendSocialite;
use DutchCodingCompany\FilamentSocialite\Events\Registered;
use App\Listeners\AssignDefaultRoleOnSocialiteLogin;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::before(function ($user, $ability, array $arguments = []) {
            // Nunca omitir TicketPolicy para tickets: garantiza el aislamiento estricto
            // de confidencialidad en expedientes de GÉNERO y la separación de roles.
            $target = $arguments[0] ?? null;
            if ($target instanceof \App\Models\Ticket || $target === \App\Models\Ticket::class) {
                return null;
            }

            return $user->hasRole(RolesEnum::SUPER_ADMIN->value) ? true : null;
        });

        Event::listen(
            SocialiteWasCalled::class,
            [MicrosoftExtendSocialite::class, 'handle']
        );

        Event::listen(
            Registered::class,
            AssignDefaultRoleOnSocialiteLogin::class,
        );
    }
}
