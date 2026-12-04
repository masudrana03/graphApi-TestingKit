<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

#[Signature('facebook:page-events-test {page=me : Facebook Page ID or username} {--fields=id,name,start_time,end_time,description,place : Comma-separated fields to request} {--limit=25 : Maximum number of events to return}')]
#[Description('Send a read-only GET request to list events hosted by a Facebook Page')]
class FacebookPageEventsTest extends Command
{
    public function handle(): int
    {
        $accessToken = trim((string) config('services.facebook.access_token'));

        if ($accessToken === '') {
            $this->components->error('Facebook access token is missing.');
            $this->line('Add FACEBOOK_ACCESS_TOKEN to your .env file, then run php artisan config:clear.');

            return self::FAILURE;
        }

        $page = trim((string) $this->argument('page'), '/');

        if (! preg_match('/\A[a-zA-Z0-9_.-]+\z/', $page)) {
            $this->components->error('Use a Facebook Page ID or username, such as 123456789012345.');

            return self::FAILURE;
        }

        $graphVersion = trim((string) config('services.facebook.graph_version'), '/');

        if (! preg_match('/\Av\d+\.\d+\z/', $graphVersion)) {
            $this->components->error('FACEBOOK_GRAPH_VERSION must use a version such as v27.0.');

            return self::FAILURE;
        }

        $limit = (int) $this->option('limit');

        if ($limit < 1 || $limit > 100) {
            $this->components->error('--limit must be between 1 and 100.');

            return self::FAILURE;
        }

        $query = ['limit' => $limit];
        $fields = trim((string) $this->option('fields'));

        if ($fields !== '') {
            $query['fields'] = $fields;
        }

        $appSecret = trim((string) config('services.facebook.app_secret'));

        if ($appSecret !== '') {
            $query['appsecret_proof'] = hash_hmac('sha256', $accessToken, $appSecret);
        }

        try {
            $response = Http::acceptJson()
                ->withToken($accessToken)
                ->connectTimeout(5)
                ->timeout(15)
                ->get("https://graph.facebook.com/{$graphVersion}/{$page}/events", $query);
        } catch (ConnectionException) {
            $this->components->error('Could not connect to the Facebook Graph API over HTTPS.');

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
