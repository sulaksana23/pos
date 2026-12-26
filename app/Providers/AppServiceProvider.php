<?php

namespace App\Providers;

use App\Models\Branch;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped('pos.timezone', fn (): string => Branch::current()->localTimezone());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Blade::directive('rupiah', fn (string $expression) => "<?php echo e(\\App\\Support\\Money::rupiah({$expression})); ?>");
        Blade::directive('angka', fn (string $expression) => "<?php echo e(\\App\\Support\\Money::number({$expression})); ?>");
        Blade::directive('waktu', fn (string $expression) => "<?php echo e(\\App\\Support\\StoreClock::format({$expression})); ?>");

        RateLimiter::for('login', function (Request $request): array {
            $email = strtolower((string) $request->input('email'));

            return [
                Limit::perMinute(5)->by($email.'|'.$request->ip()),
                Limit::perMinute(20)->by($request->ip()),
            ];
        });

        RateLimiter::for('self-order', function (Request $request): Limit {
            return Limit::perMinute(10)->by($request->route('token').'|'.$request->ip());
        });
    }
}
