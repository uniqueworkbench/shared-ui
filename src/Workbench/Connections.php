<?php

namespace UniqueWorkbench\SharedUi\Workbench;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Another app's shared data (App Connections): what this app declares in config/workbench.php
 * `uses` ("timetracker.service-codes") and an admin approved in the account app.
 *
 *   app(Connections::class)->get('timetracker', 'service-codes')        the provider's JSON, or null
 *   app(Connections::class)->get('timetracker', 'service-codes', ['ids' => 3], $organizationId)
 *   app(Connections::class)->available('timetracker', 'service-codes')
 *   app(Connections::class)->post('estimates', 'qbo-ids', 'estimates/12', ['qbo_id' => '345'], $organizationId)
 *   app(Connections::class)->put(…)                                      the same, with PUT
 *
 * The account app is only the broker: this app asks it (client credentials, scope `connections`)
 * for a short-lived connection token for one provider, share and organization, then calls the
 * provider directly with it; the provider checks it with the account app's public key
 * (VerifyConnectionToken). No app holds another's key.
 *
 * Answers are cached config('workbench.connections_cache_seconds') (300) per provider, share,
 * organization and query, and the last good answer is kept longer: when the provider or the account
 * app can't be reached it's returned instead (with a warning in the log). Not approved (403) or
 * unknown (404) answers null, remembered for a minute so pages don't keep asking. Without SSO
 * configured (locally) it answers null without calling anything. In a signed-in request the
 * organization defaults to workbench()'s.
 *
 * Writes (post / put) send to the provider's endpoint plus an optional path and return its raw Response — never
 * cached, so the caller reads 2xx JSON and 422 errors as they are. They need an answer, not a fallback: the account
 * app's refusal throws ConnectionRefused (its message), no SSO configured throws ConnectionException. A successful
 * write drops the cached answers of that share for the organization, so the next get() reads what it changed.
 */
class Connections
{
    /** How long a refusal from the account app (not approved, unknown share) is remembered */
    public const DENIED_SECONDS = 60;

    /** How long the last good answer is kept to fall back on */
    public const LAST_GOOD_SECONDS = 7 * 24 * 3600;

    public function get(string $provider, string $share, array $query = [], ?int $organizationId = null): ?array
    {
        $organizationId = $this->organization($organizationId);
        if (blank(config('sso.client_id'))) {
            return null;
        }

        $query = array_map(fn ($value) => is_array($value) ? implode(',', $value) : $value, $query);
        ksort($query);
        $base = $this->key('answer', $provider, $share, $organizationId) . '.' . md5(http_build_query($query));
        // The cached answer is per generation: a write moves the generation on, so answers from before it aren't used
        $key = $base . '.g' . $this->generation($provider, $share, $organizationId);

        if (is_array($answer = Cache::get($key))) {
            return $answer;
        }

        try {
            $answer = $this->call($provider, $share, $query, $organizationId);
        } catch (RequestException|ConnectionException $e) {
            Log::warning("App connection {$provider}.{$share} (organization {$organizationId}) failed: {$e->getMessage()}");

            return Cache::get($base . '.last-good');
        }

        if ($answer === null) {
            return null;
        }

        Cache::put($key, $answer, (int) config('workbench.connections_cache_seconds', 300));
        Cache::put($base . '.last-good', $answer, self::LAST_GOOD_SECONDS);

        return $answer;
    }

    /** POST $data to the provider's endpoint (+ $path) — the provider's raw Response; see the class notes */
    public function post(string $provider, string $share, string $path = '', array $data = [], ?int $organizationId = null): Response
    {
        return $this->write('post', $provider, $share, $path, $data, $organizationId);
    }

    /** PUT $data to the provider's endpoint (+ $path) — the provider's raw Response; see the class notes */
    public function put(string $provider, string $share, string $path = '', array $data = [], ?int $organizationId = null): Response
    {
        return $this->write('put', $provider, $share, $path, $data, $organizationId);
    }

    /** Whether this app may read the share for the organization now (approved, both apps there) */
    public function available(string $provider, string $share, ?int $organizationId = null): bool
    {
        $organizationId = $this->organization($organizationId);
        if (blank(config('sso.client_id'))) {
            return false;
        }

        try {
            return $this->token($provider, $share, $organizationId) !== null;
        } catch (RequestException|ConnectionException $e) {
            Log::warning("App connection {$provider}.{$share} (organization {$organizationId}): no token — {$e->getMessage()}");

            return false;
        }
    }

    /**
     * Why the share isn't available — the account app's own words ("Workbench App isn't active.",
     * "…use of timetracker.my-clock isn't approved.") — or null when it is. For telling someone who can
     * fix it (an owner, an admin), never for showing to everyone.
     */
    public function refusal(string $provider, string $share, ?int $organizationId = null): ?string
    {
        $organizationId = $this->organization($organizationId);
        if (blank(config('sso.client_id'))) {
            return 'Sign-in through Unique Workbench isn\'t set up here.';
        }

        try {
            if ($this->token($provider, $share, $organizationId) !== null) {
                return null;
            }
        } catch (RequestException|ConnectionException $e) {
            return "Unique Workbench couldn't be asked: {$e->getMessage()}";
        }

        $denied = Cache::get($this->key('denied', $provider, $share, $organizationId));

        return is_string($denied) && $denied !== '' ? $denied : "{$provider}.{$share} isn't available.";
    }

    /** Drop the cached connection token (e.g. after the provider refused it) */
    public function forgetToken(string $provider, string $share, int $organizationId): void
    {
        Cache::forget($this->key('token', $provider, $share, $organizationId));
        Cache::forget($this->key('denied', $provider, $share, $organizationId));
    }

    private function write(string $method, string $provider, string $share, string $path, array $data, ?int $organizationId, bool $retry = true): Response
    {
        $organizationId = $this->organization($organizationId);
        if (blank(config('sso.client_id'))) {
            throw new ConnectionException('SSO is not configured.');
        }

        $connection = $this->token($provider, $share, $organizationId)
            ?? throw new ConnectionRefused(Cache::get($this->key('denied', $provider, $share, $organizationId)) ?: "{$provider}.{$share} isn't available.");

        $url = rtrim($connection['url'], '/') . ($path !== '' ? '/' . ltrim($path, '/') : '');
        $response = Http::withToken($connection['token'])->acceptJson()->timeout(15)
            ->{$method}($url, $data + ['organization_id' => $organizationId]);

        // The provider refused the token (the account app's key rotated, it expired on the way): a new one, once
        if ($response->status() === 401 && $retry) {
            Cache::forget($this->key('token', $provider, $share, $organizationId));

            return $this->write($method, $provider, $share, $path, $data, $organizationId, false);
        }

        if ($response->successful()) {
            Cache::forever($this->key('generation', $provider, $share, $organizationId), $this->generation($provider, $share, $organizationId) + 1);
        }

        return $response;
    }

    /** Which generation of cached answers is current for the share and organization (moved on by each successful write) */
    private function generation(string $provider, string $share, int $organizationId): int
    {
        return (int) Cache::get($this->key('generation', $provider, $share, $organizationId), 0);
    }

    /** The provider's answer; null when the account app refuses the connection */
    private function call(string $provider, string $share, array $query, int $organizationId, bool $retry = true): ?array
    {
        if (! $connection = $this->token($provider, $share, $organizationId)) {
            return null;
        }

        try {
            return Http::withToken($connection['token'])->acceptJson()->timeout(10)
                ->get($connection['url'], $query + ['organization_id' => $organizationId])
                ->throw()->json();
        } catch (RequestException $e) {
            // The provider refused the token (e.g. the account app's key rotated): get a new one, once
            if ($retry && $e->response->status() === 401) {
                Cache::forget($this->key('token', $provider, $share, $organizationId));

                return $this->call($provider, $share, $query, $organizationId, false);
            }
            throw $e;
        }
    }

    /**
     * A connection token from the account app — ['token' => …, 'url' => the provider's endpoint] —
     * cached until shortly before it expires; null while the account app refuses it.
     */
    private function token(string $provider, string $share, int $organizationId, bool $retry = true): ?array
    {
        $key = $this->key('token', $provider, $share, $organizationId);
        if ($connection = Cache::get($key)) {
            return $connection;
        }
        if (Cache::has($this->key('denied', $provider, $share, $organizationId))) {
            return null;
        }

        $response = Http::withToken(ClientToken::get('connections'))->acceptJson()->timeout(10)
            ->post(config('sso.base_url') . '/api/connections/token', [
                'provider' => $provider,
                'share' => $share,
                'organization_id' => $organizationId,
            ]);

        if ($response->status() === 401 && $retry) {
            ClientToken::forget('connections');

            return $this->token($provider, $share, $organizationId, false);
        }
        if (in_array($response->status(), [403, 404], true)) {
            Log::warning("App connection {$provider}.{$share} (organization {$organizationId}) refused by the account app: " . ($response->json('message') ?? $response->status()));
            Cache::put($this->key('denied', $provider, $share, $organizationId), (string) ($response->json('message') ?: 'The account app refused it.'), self::DENIED_SECONDS);

            return null;
        }
        $response->throw();

        $connection = ['token' => $response->json('token'), 'url' => $response->json('url')];
        Cache::put($key, $connection, max(10, (int) $response->json('expires_in', 600) - 60));

        return $connection;
    }

    private function organization(?int $organizationId): int
    {
        $organizationId ??= workbench()->organizationId();
        if (! $organizationId) {
            throw new \LogicException('App connections need an organization: there is no signed-in organization here, so pass one.');
        }

        return $organizationId;
    }

    private function key(string $what, string $provider, string $share, int $organizationId): string
    {
        return "workbench.connections.{$what}.{$provider}.{$share}.{$organizationId}";
    }
}
