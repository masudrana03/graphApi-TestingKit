<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

#[Signature('slack:test')]
#[Description('Send a read-only request to the Slack API to verify the bot token')]
class SlackTest extends Command
{
    public function handle(): int
    {
        $botToken = trim((string) config('services.slack.notifications.bot_user_oauth_token'));

        if ($botToken === '') {
            $this->components->error('Slack bot user OAuth token is missing.');
            $this->line('Add SLACK_BOT_USER_OAUTH_TOKEN to your .env file, then run php artisan config:clear.');

            return self::FAILURE;
        }

        try {
            $response = Http::acceptJson()
                ->withToken($botToken)
                ->connectTimeout(5)
                ->timeout(15)
                ->get('https://slack.com/api/auth.test');
        } catch (ConnectionException) {
            $this->components->error('Could not connect to the Slack API over HTTPS.');

            return self::FAILURE;
        }

        $responseData = $response->json();
        $output = $responseData === null
            ? $response->body()
            : json_encode($responseData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if (! is_string($output)) {
            $output = $response->body();
        }

        $output = str_replace($botToken, '[REDACTED]', $output);

        if ($response->successful() && ($responseData['ok'] ?? false) === true) {
            $this->components->info("Slack API returned HTTP {$response->status()}.");
            $this->line($output);

            return self::SUCCESS;
        }

        $this->components->error("Slack API returned HTTP {$response->status()}.");
        $this->line($output);

        return self::FAILURE;
    }
}
