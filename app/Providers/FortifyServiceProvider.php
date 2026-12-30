<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Models\Team;
use App\Models\TeamInvite;
use App\Models\User;
use App\Support\SetupCode;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

class FortifyServiceProvider extends ServiceProvider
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
        Fortify::loginView(fn () => Inertia::render('Auth/Login', ['canRegister' => config('workspace.allow_registration') || User::count() === 0]));
        Fortify::registerView(function ($request) {
            $invite = $request->query('invite') ? TeamInvite::withoutGlobalScopes()->where('token', (string) $request->query('invite'))->with('team')->first() : null;

            return Inertia::render('Auth/Register', [
                'firstUser' => User::count() === 0,
                'mode' => config('workspace.mode'),
                'invite' => $invite ? ['token' => $invite->token, 'team' => $invite->team->name, 'usable' => $invite->isUsable()] : null,
                'needsApproval' => ! $invite && User::count() > 0 && config('workspace.mode') === 'selfhosted'
                    && (bool) Team::orderBy('id')->first()?->setting('signup.require_approval'),
                // The installer opens this page with ?setup=CODE, so the owner does not have to type it.
                'setupCodeRequired' => SetupCode::required(),
                'setupCode' => mb_substr((string) $request->query('setup', ''), 0, 20),
            ]);
        });
        Fortify::requestPasswordResetLinkView(fn () => Inertia::render('Auth/ForgotPassword'));
        Fortify::resetPasswordView(fn ($request) => Inertia::render('Auth/ResetPassword', ['token' => $request->route('token'), 'email' => $request->email]));
        Fortify::twoFactorChallengeView(fn () => Inertia::render('Auth/TwoFactorChallenge'));
        Fortify::confirmPasswordView(fn () => Inertia::render('Auth/ConfirmPassword'));
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(app(LoginRateLimiter::class)->throttleKeyFor($request));
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->input('credential.id');

            return Limit::perMinute(10)->by(
                ($credentialId ?: $request->session()->getId()).'|'.$request->ip()
            );
        });
    }
}
