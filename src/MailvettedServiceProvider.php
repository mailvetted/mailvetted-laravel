<?php

declare(strict_types=1);

namespace Mailvetted\Laravel;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Validator;
use Mailvetted\Laravel\Rules\Deliverable;
use Mailvetted\Mailvetted;

final class MailvettedServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/mailvetted.php', 'mailvetted');

        $this->app->singleton(Mailvetted::class, function ($app) {
            $cfg = $app['config']['mailvetted'];
            return new Mailvetted($cfg['key'] ?: null, array_filter([
                'timeout' => (int) ($cfg['timeout'] ?? 10),
                'base_url' => $cfg['base_url'] ?? null,
                'max_retries' => 0, // a form can't wait for retries
            ], static fn ($v) => $v !== null && $v !== ''));
        });
        $this->app->singleton(EmailChecker::class, fn ($app) => new EmailChecker(
            fn () => $app->make(Mailvetted::class),
            $app['cache']->store(),
            fn () => (array) $app['config']['mailvetted'],
            $app['log'],
        ));
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__ . '/../lang', 'mailvetted');
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/mailvetted.php' => config_path('mailvetted.php')], 'mailvetted-config');
            $this->publishes([__DIR__ . '/../lang' => $this->app->langPath('vendor/mailvetted')], 'mailvetted-lang');
        }

        // String form: 'email' => 'required|email|mailvetted' or 'mailvetted:role,catch_all' to also reject those.
        Validator::extend('mailvetted', function ($attribute, $value, $parameters, $validator) {
            $rule = Deliverable::fromParameters($parameters);
            $message = null;
            $rule->validate($attribute, $value, function ($m) use (&$message) { $message = $m; });
            if ($message !== null) {
                $validator->setCustomMessages([$attribute . '.mailvetted' => $message] + $validator->customMessages);
                return false;
            }
            return true;
        });
    }
}
