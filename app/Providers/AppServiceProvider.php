<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RunOverdueCheck;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
        // Owner and manager edit rooms, room types and rates.
        Gate::define('manage-property', fn (User $user): bool => $user->canManageProperty());

        // Owner and manager may let a guest check out with an unpaid balance.
        Gate::define('approve-unpaid-checkout', fn (User $user): bool => $user->canApproveCheckout());

        // Desk staff (owner, manager, receptionist) may book rooms for guests.
        Gate::define('manage-bookings', fn (User $user): bool => $user->canManageBookings());
        // Only the owner changes tax settings (VAT, service charge, TIN).
        Gate::define('manage-settings', fn (User $user): bool => $user->role === UserRole::Owner);

        // Settings saved by the owner in the admin screens replace the values in config/tax.php and .env.
        $this->app->make(SettingsService::class)->applyToConfig();

        Route::pushMiddlewareToGroup('web', EnsureUserIsActive::class);

        // Tell the front desk about overdue guests even when the scheduler (cron) is not running.
        Route::pushMiddlewareToGroup('web', RunOverdueCheck::class);

        // Show the site in the language the visitor picked (English, Amharic or Afaan Oromoo).
        Route::pushMiddlewareToGroup('web', SetLocale::class);

        // A generous cap on every page of the site, on top of the stricter limits below.
        Route::pushMiddlewareToGroup('web', 'throttle:site');

        $this->configureRateLimiting();
    }

    /**
     * Define the named rate limiters. They are attached to routes with "throttle:<name>" in the routes files.
     * A limit that is reached answers with HTTP 429 and a Retry-After header.
     */
    private function configureRateLimiting(): void
    {
        // Every web request: signed-in users are counted per account, visitors per IP address.
        RateLimiter::for('site', fn (Request $request) => $request->user()
            ? Limit::perMinute(240)->by('user:'.$request->user()->getAuthIdentifier())
            : Limit::perMinute(120)->by('ip:'.$request->ip()));

        // Sign in. LoginRequest already stops 5 wrong passwords for one email from one IP. These two stop
        // an attacker who tries many emails from one IP, or one email from many IPs.
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(20)->by('ip:'.$request->ip()),
            Limit::perMinute(30)->by('email:'.Str::transliterate(Str::lower($request->string('email')->toString()))),
        ]);

        // Creating accounts: stops bots from filling the users table.
        RateLimiter::for('register', fn (Request $request) => [
            Limit::perMinute(10)->by('ip:'.$request->ip()),
            Limit::perHour(40)->by('ip:'.$request->ip()),
        ]);

        // Password reset link and reset form: stops mail flooding and guessing of reset tokens.
        RateLimiter::for('password-reset', fn (Request $request) => [
            Limit::perMinute(5)->by('ip:'.$request->ip()),
            Limit::perHour(10)->by('email:'.Str::lower($request->string('email')->toString())),
        ]);

        // Screens that ask a signed-in user for their current password: stops guessing it.
        RateLimiter::for('password-check', fn (Request $request) => Limit::perMinute(6)
            ->by('user:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Making bookings and sending payment slips or refund requests (file uploads, e-mails to staff).
        RateLimiter::for('bookings', fn (Request $request) => Limit::perMinute(10)
            ->by('user:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Calls from Chapa's servers (webhook and callback).
        RateLimiter::for('chapa-hook', fn (Request $request) => Limit::perMinute(120)->by('ip:'.$request->ip()));

        // The guest's browser coming back from Chapa. It is public and every call asks Chapa to verify a payment.
        RateLimiter::for('chapa-return', fn (Request $request) => Limit::perMinute(30)->by('ip:'.$request->ip()));
    }
}
