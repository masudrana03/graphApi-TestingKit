<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

#[Signature('instagram:graph-test {endpoint : Instagram Graph API path; use a real ID without angle brackets} {--fields=id,username : Comma-separated fields to request}')]
#[Description('Send a read-only GET request to the Instagram Graph API')]
class InstagramGraphTest extends Command
{
    public function handle(): int
    {
        $accessToken = trim((string) config('services.instagram.access_token'));

        if ($accessToken === '') {
            $this->components->error('Instagram Graph API access token is missing.');
            $this->line('Set INSTAGRAM_ACCESS_TOKEN or FACEBOOK_ACCESS_TOKEN in .env, then run php artisan config:clear.');

            return self::FAILURE;
        }

        $endpoint = trim((string) $this->argument('endpoint'), '/');

        if (! preg_match('/\A[a-zA-Z0-9_.:-]+(?:\/[a-zA-Z0-9_.:-]+)*\z/', $endpoint)) {
            $this->components->error('Use a Graph API path such as an IG user ID or MEDIA_ID/comments.');

            return self::FAILURE;
        }

        $graphVersion = trim((string) config('services.instagram.graph_version'), '/');

        if (! preg_match('/\Av\d+\.\d+\z/', $graphVersion)) {
            $this->components->error('INSTAGRAM_GRAPH_VERSION must use a version such as v27.0.');

            return self::FAILURE;
        }

        $query = [];
        $fields = trim((string) $this->option('fields'));

        if ($fields !== '') {
            $query['fields'] = $fields;
        }

        $appSecret = trim((string) config('services.instagram.app_secret'));

        if ($appSecret !== '') {
            $query['appsecret_proof'] = hash_hmac('sha256', $accessToken, $appSecret);
        }

        try {
            $response = Http::acceptJson()
                ->withToken($accessToken)
                ->connectTimeout(5)
                ->timeout(15)
                ->get("https://graph.facebook.com/{$graphVersion}/{$endpoint}", $query);
        } catch (ConnectionException) {
            $this->components->error('Could not connect to the Instagram Graph API over HTTPS.');

            return self::FAILURE;
        }

        $responseData = $response->json();
        $output = $responseData === null
            ? $response->body()
            : json_encode($responseData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if (! is_string($output)) {
            $output = $response->body();
        }

        $secrets = array_filter([$accessToken, $appSecret], fn (string $secret): bool => $secret !== '');
        $output = str_replace($secrets, '[REDACTED]', $output);

        if ($response->successful()) {
            $this->components->info("Graph API returned HTTP {$response->status()}.");
            $this->line($output);

            return self::SUCCESS;
        }

        $this->components->error("Graph API returned HTTP {$response->status()}.");
        $this->line($output);

        return self::FAILURE;
    }
}
