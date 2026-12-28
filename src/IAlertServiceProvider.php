<?php

declare(strict_types=1);

namespace IAlert\Laravel;

use IAlert\Laravel\Channels\IAlertChannel;
use IAlert\Laravel\Console\CheckCommand;
use IAlert\Laravel\Http\VerifyWebhookSignature;
use IAlert\Laravel\Http\WebhookController;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class IAlertServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/ialert.php', 'ialert');

        $this->app->scoped(Client::class, fn (Application $app): Client => new Client(
            http: $app->make(Factory::class),
            secretKey: config('ialert.secret_key'),
            baseUrl: (string) config('ialert.base_url'),
            timeout: (int) config('ialert.timeout'),
            retries: (int) config('ialert.retries'),
            identitySecret: config('ialert.identity_secret'),
            publicKey: config('ialert.public_key'),
        ));

        Notification::resolved(fn (ChannelManager $channels) => $channels->extend('ialert', fn (Application $app) => $app->make(IAlertChannel::class)));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/ialert.php' => config_path('ialert.php')], 'ialert-config');
            $this->commands([CheckCommand::class]);
        }

        if (filled(config('ialert.webhook.secret')) && ! $this->app->routesAreCached()) {
            Route::post((string) config('ialert.webhook.path'), WebhookController::class)
                ->middleware([...(array) config('ialert.webhook.middleware'), VerifyWebhookSignature::class])
                ->name('ialert.webhook');
        }
    }
}
