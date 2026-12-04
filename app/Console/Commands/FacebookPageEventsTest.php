<?php

namespace App\Console\Commands;

use App\Services\MetaGraphApiService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use InvalidArgumentException;
use RuntimeException;

#[Signature('facebook:page-events-test {page=me : Facebook Page ID or username} {--fields=id,name,start_time,end_time,description,place : Comma-separated fields to request} {--limit=25 : Maximum number of events to return}')]
#[Description('Send a read-only GET request to list events hosted by a Facebook Page')]
class FacebookPageEventsTest extends Command
{
    public function handle(MetaGraphApiService $graphApi): int
    {
        $page = trim((string) $this->argument('page'), '/');

        if (! preg_match('/\A[a-zA-Z0-9_.-]+\z/', $page)) {
            $this->components->error('Use a Facebook Page ID or username, such as 123456789012345.');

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

        try {
            $response = $graphApi->get('facebook', "{$page}/events", $query);
        } catch (ConnectionException) {
            $this->components->error('Could not connect to the Meta Graph API over HTTPS.');

            return self::FAILURE;
        } catch (InvalidArgumentException|RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $output = $graphApi->formatResponse($response, 'facebook');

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
