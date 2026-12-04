<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

#[Signature('postmark:test')]
#[Description('Send a read-only request to the Postmark API to verify the server token')]
class PostmarkTest extends Command
{
    public function handle(): int
    {
        $serverToken = trim((string) config('services.postmark.key'));

        if ($serverToken === '') {
            $this->components->error('Postmark server token is missing.');
            $this->line('Add POSTMARK_API_KEY to your .env file, then run php artisan config:clear.');

            return self::FAILURE;
        }

        try {
            $response = Http::acceptJson()
                ->withHeaders(['X-Postmark-Server-Token' => $serverToken])
                ->connectTimeout(5)
                ->timeout(15)
                ->get('https://api.postmarkapp.com/server');
        } catch (ConnectionException) {
            $this->components->error('Could not connect to the Postmark API over HTTPS.');

            return self::FAILURE;
        }

        $responseData = $response->json();
        $output = $responseData === null
            ? $response->body()
            : json_encode($responseData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if (! is_string($output)) {
            $output = $response->body();
        }

        $output = str_replace($serverToken, '[REDACTED]', $output);

        if ($response->successful()) {
            $this->components->info("Postmark API returned HTTP {$response->status()}.");
            $this->line($output);

            return self::SUCCESS;
        }

        $this->components->error("Postmark API returned HTTP {$response->status()}.");
        $this->line($output);

        return self::FAILURE;
    }
}
