<?php

namespace App\Providers;

use App\Services\NodeApiClient;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->app->singleton(NodeApiClient::class);
    }

    public function boot()
    {
        Schema::defaultStringLength(191);
        $throttleRate = config('mail.throttleToMessagesPerMin');
        if ($throttleRate) {
            $throttlerPlugin = new \Swift_Plugins_ThrottlerPlugin(
                $throttleRate,
                \Swift_Plugins_ThrottlerPlugin::MESSAGES_PER_MINUTE
            );
            Mail::getSwiftMailer()->registerPlugin($throttlerPlugin);
        }

        View::composer('layouts.navbar', function ($view) {
            try {
                $categories = app(NodeApiClient::class)->getCategories();
            } catch (RuntimeException $exception) {
                $categories = collect();
            }
            $view->with('navbarCategories', $categories);
        });
    }
}
