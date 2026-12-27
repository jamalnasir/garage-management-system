<?php

namespace App\Providers;

use App\Ai\Assistant;
use App\Ai\Providers;
use App\Messaging\TextMessenger;
use App\Messaging\TwilioMessenger;
use App\Models\BookingRequest;
use App\Models\Complaint;
use App\Models\Equipment;
use App\Models\JobCardItem;
use App\Models\Part;
use App\Models\User;
use App\Payments\PaymentGateway;
use App\Payments\StripeGateway;
use App\Support\GarageSettings;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PaymentGateway::class, StripeGateway::class);
        $this->app->bind(TextMessenger::class, TwilioMessenger::class);
        $this->app->bind(Assistant::class, fn ($app) => new Assistant($app->bound('ai.model') ? $app->make('ai.model') : Providers::make()));
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        GarageSettings::apply();

        if (filled(config('garage.trusted_proxies'))) {
            TrustProxies::at(config('garage.trusted_proxies') === '*' ? '*' : explode(',', config('garage.trusted_proxies')));
        }

        Gate::define('manage-records', fn (User $user) => $user->worksFrontDesk());
        Gate::define('manage-staff', fn (User $user) => $user->isOwner());
        Gate::define('manage-stock', fn (User $user) => $user->worksFrontDesk() || $user->isStorekeeper());
        Gate::define('view-reports', fn (User $user) => $user->isOwner() || ($user->worksFrontDesk() && $user->can_view_reports));

        Route::model('item', JobCardItem::class);

        View::composer(['components.layout.app', 'appointments._tabs'], function ($view) {
            $frontDesk = Gate::allows('manage-records');

            $view->with('lowStockCount', Gate::allows('manage-stock') ? Part::lowStock()->count() : 0);
            $view->with('bookingRequestCount', $frontDesk ? BookingRequest::pending()->count() : 0);
            $view->with('openComplaintCount', $frontDesk ? Complaint::open()->count() : 0);
            $view->with('equipmentDueCount', $frontDesk ? Equipment::due()->count() : 0);
        });

        Blade::directive('money', fn (string $amount) => '<?php echo e('.Money::class."::format({$amount})); ?>");
    }
}
