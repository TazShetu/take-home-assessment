<?php

namespace App\Providers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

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
        $this->configureDefaults();
        $this->configureAuthorization();
        $this->configureRateLimiting();
        $this->configureDevCommands();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Define abilities that are not tied to a model.
     */
    protected function configureAuthorization(): void
    {
        Gate::define('viewAdminReport', fn (User $user): bool => $user->is_admin);
    }

    /**
     * Configure the rate limiters for generating images.
     */
    protected function configureRateLimiting(): void
    {
        // Pixelforge's limits (60 requests a minute, 3 at once, 500 a day) are
        // shared by every user, so no single user may use them all up.
        RateLimiter::for('generations', fn (Request $request) => Limit::perMinute(10)
            ->by((string) $request->user()?->id)
            ->response(function () {
                Inertia::flash('toast', [
                    'type' => 'error',
                    'message' => __('You are generating very quickly. Please wait a minute and try again.'),
                ]);

                return back();
            }));

        // Purchases are fake, but each one still writes a ledger row.
        RateLimiter::for('credit-purchases', fn (Request $request) => Limit::perMinute(10)
            ->by((string) $request->user()?->id)
            ->response(function () {
                Inertia::flash('toast', [
                    'type' => 'error',
                    'message' => __('Too many purchases at once. Please wait a minute and try again.'),
                ]);

                return back();
            }));

        // The Generate page asks for a fresh estimate as the user types.
        RateLimiter::for('generation-estimates', fn (Request $request) => Limit::perMinute(120)
            ->by((string) $request->user()?->id));
    }

    /**
     * Add the scheduler to `php artisan dev`.
     *
     * Locally there is no tunnel for Pixelforge's webhooks, so the scheduled
     * pixelforge:reconcile command is what moves generations to their final
     * status.
     */
    protected function configureDevCommands(): void
    {
        DevCommands::artisan('schedule:work', 'scheduler');
    }
}
