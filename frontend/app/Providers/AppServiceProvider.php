<?php

namespace App\Providers;

use App\Services\NodeApiClient;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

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
    }
}
