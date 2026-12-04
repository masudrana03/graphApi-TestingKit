<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

#[Signature('resend:test')]
#[Description('Send a read-only request to the Resend API to verify the API key')]
class ResendTest extends Command
{
    public function handle(): int
    {
        $apiKey = trim((string) config('services.resend.key'));

        if ($apiKey === '') {
            $this->components->error('Resend API key is missing.');
            $this->line('Add RESEND_API_KEY to your .env file, then run php artisan config:clear.');

            return self::FAILURE;
        }

        try {
            $response = Http::acceptJson()
                ->withToken($apiKey)
                ->connectTimeout(5)
                ->timeout(15)
                ->get('https://api.resend.com/domains');
        } catch (ConnectionException) {
            $this->components->error('Could not connect to the Resend API over HTTPS.');

            return self::FAILURE;
        }

        $responseData = $response->json();
        $output = $responseData === null
            ? $response->body()
            : json_encode($responseData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if (! is_string($output)) {
            $output = $response->body();
        }

        $output = str_replace($apiKey, '[REDACTED]', $output);

        if ($response->successful()) {
            $this->components->info("Resend API returned HTTP {$response->status()}.");
            $this->line($output);

            return self::SUCCESS;
        }

        $this->components->error("Resend API returned HTTP {$response->status()}.");
        $this->line($output);

        return self::FAILURE;
    }
}
