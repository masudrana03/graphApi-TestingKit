<?php

namespace App\Console\Commands;

use App\Services\MetaGraphApiService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use InvalidArgumentException;
use RuntimeException;

#[Signature('instagram:graph-test {endpoint : Instagram Graph API path; use a real ID without angle brackets} {--fields=id,username : Comma-separated fields to request}')]
#[Description('Send a read-only GET request to the Instagram Graph API')]
class InstagramGraphTest extends Command
{
    public function handle(MetaGraphApiService $graphApi): int
    {
        $endpoint = trim((string) $this->argument('endpoint'), '/');
        $fields = trim((string) $this->option('fields'));
        $query = [];

        if ($fields !== '') {
            $query['fields'] = $fields;
        }

        try {
            $response = $graphApi->get('instagram', $endpoint, $query);
        } catch (ConnectionException) {
            $this->components->error('Could not connect to the Meta Graph API over HTTPS.');

            return self::FAILURE;
        } catch (InvalidArgumentException|RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $output = $graphApi->formatResponse($response, 'instagram');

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
