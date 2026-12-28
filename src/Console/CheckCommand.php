<?php

declare(strict_types=1);

namespace IAlert\Laravel\Console;

use IAlert\Laravel\Client;
use IAlert\Laravel\Exceptions\IAlertException;
use IAlert\Laravel\Exceptions\MissingConfiguration;
use IAlert\Laravel\PushMessage;
use Illuminate\Console\Command;

final class CheckCommand extends Command
{
    protected $signature = 'ialert:check {--user= : Also send a test notification to this user id}';

    protected $description = 'Check the iAlert configuration and optionally send a test notification';

    public function handle(Client $client): int
    {
        try {
            $this->components->info('Connected to the iAlert app "'.$client->app()['name'].'".');
            $this->report('Public key for the web SDK', filled(config('ialert.public_key')));
            $this->report('Identity secret for verified users', filled(config('ialert.identity_secret')));
            $this->report('Webhook secret', filled(config('ialert.webhook.secret')));

            $user = $this->option('user');

            if (is_string($user) && $user !== '') {
                $sent = $client->send(PushMessage::make('Test from '.config('app.name'), 'iAlert is set up.')->toUsers($user));
                $this->components->info("Test notification {$sent->id()} was handed to iAlert. The panel shows whether it arrives.");
            }
        } catch (IAlertException|MissingConfiguration $error) {
            $this->components->error($error->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function report(string $what, bool $isSet): void
    {
        $this->components->twoColumnDetail($what, $isSet ? '<fg=green>set</>' : '<fg=yellow>not set (optional)</>');
    }
}
