<?php

namespace WindingDuke77\DutcStatus\Providers;

use App\Filament\Admin\Resources\Users\UserResource;
use App\Models\Role;
use App\Models\Subuser;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use WindingDuke77\DutcStatus\Checker;
use WindingDuke77\DutcStatus\Domains;
use WindingDuke77\DutcStatus\Filament\Admin\Resources\Users\StatusPagesRelationManager;
use WindingDuke77\DutcStatus\Http\OwnDomain;
use WindingDuke77\DutcStatus\Http\StatusController;
use WindingDuke77\DutcStatus\Jobs\Heartbeat;
use WindingDuke77\DutcStatus\Models\Page;

class DutcStatusPluginProvider extends ServiceProvider
{
    public function register(): void
    {
        Role::registerCustomDefaultPermissions('dutc_status');
        Role::registerCustomModelIcon('dutc_status', 'tabler-heartbeat');
        // Lets a subuser put someone else's server on their own page (Access::SHOW).
        Subuser::registerCustomPermissions('dutc_status', ['show'], 'dutc-status::permissions', 'tabler-heartbeat');
        UserResource::registerCustomRelations(StatusPagesRelationManager::class);
        User::resolveRelationUsing('dutcStatusPages', fn (User $user) => $user->hasMany(Page::class));
    }

    public function boot(): void
    {
        $this->app->make(Kernel::class)->prependMiddleware(OwnDomain::class);

        // Only encrypted cookies: no session, so a visitor never gets a panel session.
        Route::middleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, 'throttle:120,1'])->prefix('status')->group(function (): void {
            $routes = function (): void {
                foreach (['app.js', 'app.css', 'light.css'] as $file) {
                    Route::get($file, [StatusController::class, 'asset']);
                }
                Route::get('theme.css', [StatusController::class, 'theme']);
                Route::get('logo', [StatusController::class, 'image']);
                Route::get('icon', [StatusController::class, 'image']);
                Route::get('api/status', [StatusController::class, 'data']);
                Route::get('api/here', [StatusController::class, 'here']);
                Route::post('api/unlock', [StatusController::class, 'unlock']);
                Route::get('badge.svg', [StatusController::class, 'badge']);
                Route::get('feed.xml', [StatusController::class, 'feed']);
            };
            Route::get('/', [StatusController::class, 'page'])->name('dutc-status');
            Route::get('ask', [StatusController::class, 'ask']);
            $routes();
            Route::prefix('{slug}')->where(['slug' => Page::SLUG])->group(function () use ($routes): void {
                Route::get('/', [StatusController::class, 'page'])->name('dutc-status.page');
                $routes();
            });
            Route::any('{any}', [StatusController::class, 'nothing'])->where('any', '.*');
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => app(Checker::class)->run())
                ->everyMinute()
                ->name('dutc-status-check')
                // The lock lapses after 5 minutes, so a killed run cannot stop the checks for long.
                ->withoutOverlapping(5);
            // Two hours, not the default day: a killed recheck must not block the next day's.
            $schedule->call(fn () => Domains::recheck())->dailyAt('04:17')->name('dutc-status-domains')->withoutOverlapping(120);
        });

        // Another add-on's long job holds the only worker and delays the heartbeat; this lets Judge::jobs tell busy from stopped.
        Event::listen(JobProcessing::class, fn () => cache()->put(Heartbeat::BUSY, time(), 7200));
        Event::listen([JobProcessed::class, JobFailed::class, JobExceptionOccurred::class], fn () => cache()->forget(Heartbeat::BUSY));
    }
}
