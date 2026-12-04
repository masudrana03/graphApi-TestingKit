<?php

namespace App\Console\Commands;

use App\Services\MetaGraphApiService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use InvalidArgumentException;
use RuntimeException;

#[Signature('meta:refresh-token {platform? : facebook or instagram; omit to check every configured System User token}')]
#[Description('Refresh configured expiring Meta System User access tokens')]
class MetaGraphRefreshToken extends Command
{
    public function handle(MetaGraphApiService $graphApi): int
    {
        $requestedPlatform = $this->argument('platform');
        $platforms = $requestedPlatform === null
            ? $graphApi->refreshablePlatforms()
            : [(string) $requestedPlatform];

        if ($platforms === []) {
            $this->components->info('No System User tokens are configured for refresh. Current User Tokens are not refreshable by this command.');

            return self::SUCCESS;
        }

        $failed = false;

        foreach ($platforms as $platform) {
            try {
                $refreshed = $graphApi->refreshSystemUserToken($platform);
            } catch (ConnectionException) {
                $this->components->error("Could not connect to Meta while refreshing the {$platform} token.");
                $failed = true;

                continue;
            } catch (InvalidArgumentException|RuntimeException $exception) {
                $this->components->error($exception->getMessage());
                $failed = true;

                continue;
            }

            if ($refreshed) {
                $this->components->info("The {$platform} System User token was refreshed and saved securely.");
            } else {
                $this->components->info("The {$platform} System User token is not due for refresh yet.");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
