<?php

namespace App\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use JsonException;
use RuntimeException;
use Throwable;

final class MetaGraphApiService
{
    private const PLATFORMS = ['facebook', 'instagram'];

    public function get(string $platform, string $endpoint, array $query = []): Response
    {
        $configuration = $this->platformConfiguration($platform);
        $graphVersion = $this->graphVersion($platform, $configuration);
        $endpoint = trim($endpoint, '/');

        if (! preg_match('/\A[a-zA-Z0-9_.:-]+(?:\/[a-zA-Z0-9_.:-]+)*\z/', $endpoint)) {
            throw new InvalidArgumentException('Use a valid Meta Graph API path.');
        }

        $accessToken = $this->accessToken($platform, $configuration);

        if ($accessToken === '') {
            throw new RuntimeException("The {$platform} Graph API access token is missing. Configure its access token in .env.");
        }

        $appSecret = $this->configurationValue($configuration, 'app_secret');

        unset($query['access_token'], $query['appsecret_proof']);

        if ($appSecret !== '') {
            $query['appsecret_proof'] = hash_hmac('sha256', $accessToken, $appSecret);
        }

        return Http::acceptJson()
            ->withToken($accessToken)
            ->connectTimeout(5)
            ->timeout(15)
            ->get("https://graph.facebook.com/{$graphVersion}/{$endpoint}", $query);
    }

    public function refreshablePlatforms(): array
    {
        $platforms = [];

        foreach (self::PLATFORMS as $platform) {
            $configuration = $this->platformConfiguration($platform);

            if (
                $this->configurationValue($configuration, 'access_token_type') === 'system_user'
                && $this->accessToken($platform, $configuration) !== ''
            ) {
                $platforms[] = $platform;
            }
        }

        return $platforms;
    }

    public function refreshSystemUserToken(string $platform): bool
    {
        $configuration = $this->platformConfiguration($platform);

        if ($this->configurationValue($configuration, 'access_token_type') !== 'system_user') {
            throw new RuntimeException(
                "The {$platform} token is not configured as a System User token. Set its ACCESS_TOKEN_TYPE to system_user and provide an expiring System User token."
            );
        }

        $accessToken = $this->accessToken($platform, $configuration);

        if ($accessToken === '') {
            throw new RuntimeException("The {$platform} Graph API access token is missing.");
        }

        $appId = $this->configurationValue($configuration, 'app_id');
        $appSecret = $this->configurationValue($configuration, 'app_secret');

        if ($appId === '' || $appSecret === '') {
            throw new RuntimeException("Configure the {$platform} app ID and app secret before refreshing its System User token.");
        }

        $storedTokens = $this->storedTokens();
        $expiresAt = $storedTokens[$platform]['expires_at'] ?? null;

        if (is_string($expiresAt) && $expiresAt !== '') {
            try {
                $expiry = Carbon::parse($expiresAt);
            } catch (Throwable) {
                $expiry = null;
            }

            $refreshMarginDays = max(0, (int) config('services.meta_graph.refresh_margin_days', 7));

            if ($expiry !== null && $expiry->isAfter(now()->addDays($refreshMarginDays))) {
                return false;
            }
        }

        $graphVersion = $this->graphVersion($platform, $configuration);

        $response = Http::acceptJson()
            ->connectTimeout(5)
            ->timeout(15)
            ->get("https://graph.facebook.com/{$graphVersion}/oauth/access_token", [
                'grant_type' => 'fb_exchange_token',
                'client_id' => $appId,
                'client_secret' => $appSecret,
                'set_token_expires_in_60_days' => 'true',
                'fb_exchange_token' => $accessToken,
            ]);

        if (! $response->successful()) {
            $errorMessage = $response->json('error.message');

            if (! is_string($errorMessage) || $errorMessage === '') {
                $errorMessage = "Meta returned HTTP {$response->status()}.";
            }

            $errorMessage = $this->redact($errorMessage, [$accessToken, $appSecret]);

            throw new RuntimeException("Could not refresh the {$platform} System User token: {$errorMessage}");
        }

        $refreshedToken = $response->json('access_token');
        $expiresIn = (int) $response->json('expires_in');

        if (! is_string($refreshedToken) || trim($refreshedToken) === '' || $expiresIn < 1) {
            throw new RuntimeException("Meta returned an invalid {$platform} token refresh response.");
        }

        $storedTokens[$platform] = [
            'access_token' => trim($refreshedToken),
            'expires_at' => now()->addSeconds($expiresIn)->toIso8601String(),
            'updated_at' => now()->toIso8601String(),
        ];

        $this->storeTokens($storedTokens);

        return true;
    }

    public function formatResponse(Response $response, string $platform): string
    {
        $configuration = $this->platformConfiguration($platform);
        $responseData = $response->json();
        $output = $responseData === null
            ? $response->body()
            : json_encode($responseData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if (! is_string($output)) {
            $output = $response->body();
        }

        $accessToken = $this->accessToken($platform, $configuration);
        $appSecret = $this->configurationValue($configuration, 'app_secret');
        $appSecretProof = $appSecret !== ''
            ? hash_hmac('sha256', $accessToken, $appSecret)
            : '';

        return $this->redact($output, [$accessToken, $appSecret, $appSecretProof]);
    }

    private function platformConfiguration(string $platform): array
    {
        if (! in_array($platform, self::PLATFORMS, true)) {
            throw new InvalidArgumentException('Choose facebook or instagram as the Graph API platform.');
        }

        $configuration = config("services.{$platform}");

        if (! is_array($configuration)) {
            throw new RuntimeException("The {$platform} Graph API configuration is missing.");
        }

        return $configuration;
    }

    private function graphVersion(string $platform, array $configuration): string
    {
        $version = trim($this->configurationValue($configuration, 'graph_version'), '/');

        if (! preg_match('/\Av\d+\.\d+\z/', $version)) {
            throw new RuntimeException("Configure a valid {$platform} Graph API version, such as v27.0.");
        }

        return $version;
    }

    private function accessToken(string $platform, array $configuration): string
    {
        $storedToken = $this->storedTokens()[$platform]['access_token'] ?? null;

        if (is_string($storedToken) && trim($storedToken) !== '') {
            return trim($storedToken);
        }

        return $this->configurationValue($configuration, 'access_token');
    }

    private function configurationValue(array $configuration, string $key): string
    {
        $value = $configuration[$key] ?? null;

        return is_string($value) ? trim($value) : '';
    }

    private function storedTokens(): array
    {
        $storage = Storage::disk('local');
        $path = (string) config('services.meta_graph.token_store_path', 'meta-graph/access-tokens.enc');

        if (! $storage->exists($path)) {
            return [];
        }

        $encryptedTokens = $storage->get($path);

        if (! is_string($encryptedTokens) || $encryptedTokens === '') {
            throw new RuntimeException('The encrypted Meta token store could not be read.');
        }

        try {
            $tokens = json_decode(
                Crypt::decryptString($encryptedTokens),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );
        } catch (DecryptException|JsonException $exception) {
            throw new RuntimeException(
                'The encrypted Meta token store could not be opened. Check APP_KEY or remove the store and configure the token in .env.',
                previous: $exception,
            );
        }

        if (! is_array($tokens)) {
            throw new RuntimeException('The encrypted Meta token store has an invalid format.');
        }

        return $tokens;
    }

    private function storeTokens(array $tokens): void
    {
        $path = (string) config('services.meta_graph.token_store_path', 'meta-graph/access-tokens.enc');

        try {
            $encryptedTokens = Crypt::encryptString(json_encode($tokens, JSON_THROW_ON_ERROR));
            $stored = Storage::disk('local')->put($path, $encryptedTokens, ['visibility' => 'private']);
        } catch (Throwable $exception) {
            throw new RuntimeException(
                'Could not securely save the refreshed Meta token. Check APP_KEY and private storage permissions.',
                previous: $exception,
            );
        }

        if (! $stored) {
            throw new RuntimeException('Could not securely save the refreshed Meta token to private storage.');
        }
    }

    private function redact(string $value, array $secrets): string
    {
        $secrets = array_values(array_filter(
            $secrets,
            static fn (mixed $secret): bool => is_string($secret) && $secret !== '',
        ));

        return $secrets === [] ? $value : str_replace($secrets, '[REDACTED]', $value);
    }
}
