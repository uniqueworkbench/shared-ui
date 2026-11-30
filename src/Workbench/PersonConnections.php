<?php

namespace UniqueWorkbench\SharedUi\Workbench;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Another app's share used **as one person** (App Connections) — what the person could do there
 * themselves, done from this app: clock in, take a shift.
 *
 *   app(PersonConnections::class)->get($user, 'timetracker', 'my-clock')
 *   app(PersonConnections::class)->post($user, 'timetracker', 'my-clock', 'in', ['location_id' => 12, …])
 *
 * It asks the account app for a person connection token (POST /api/connections/person-token) with the
 * person's own sign-in token (AccountApi: refreshed when needed; SignInAgain when that fails), for the
 * organization they're working in here (workbench()). The account app issues it only when this app's
 * use of the share is approved (Admin → Connections, as for Connections) and the person belongs to the
 * organization and has the provider app there; the token names them, and the provider's
 * `workbench.person` middleware signs them in for the request. Tokens are cached per person until
 * shortly before they expire; one the provider refuses (401) is replaced, once.
 *
 * Answers are the provider's raw responses (never cached): the caller reads 2xx JSON and shows 422
 * errors as they are. When the account app refuses the token, PersonConnectionRefused carries its
 * message; without SSO configured, ConnectionException.
 */
class PersonConnections
{
    public function get(Authenticatable $user, string $provider, string $share, string $path = '', array $query = []): Response
    {
        return $this->send($user, 'get', $provider, $share, $path, $query);
    }

    public function post(Authenticatable $user, string $provider, string $share, string $path = '', array $data = []): Response
    {
        return $this->send($user, 'post', $provider, $share, $path, $data);
    }

    /** Drop the person's cached tokens (e.g. at sign-out) */
    public function forget(Authenticatable $user, string $provider, string $share, int $organizationId): void
    {
        Cache::forget($this->key($user, $provider, $share, $organizationId));
    }

    private function send(Authenticatable $user, string $method, string $provider, string $share, string $path, array $data, bool $retry = true): Response
    {
        if (blank(config('sso.client_id'))) {
            throw new ConnectionException('SSO is not configured.');
        }
        $organizationId = workbench()->organizationId() ?? throw new \LogicException('A person connection needs the organization they are working in.');
        $connection = $this->token($user, $provider, $share, $organizationId);

        $url = rtrim($connection['url'], '/') . ($path !== '' ? '/' . ltrim($path, '/') : '');
        $data += ['organization_id' => $organizationId];
        $response = Http::withToken($connection['token'])->acceptJson()->timeout(15)->{$method}($url, $data);

        // The provider refused the token (the account app's key rotated, it expired on the way): a new one, once
        if ($response->status() === 401 && $retry) {
            $this->forget($user, $provider, $share, $organizationId);

            return $this->send($user, $method, $provider, $share, $path, $data, false);
        }

        return $response;
    }

    /** ['token' => …, 'url' => the provider's endpoint], cached until shortly before it expires */
    private function token(Authenticatable $user, string $provider, string $share, int $organizationId): array
    {
        $key = $this->key($user, $provider, $share, $organizationId);
        if (is_array($connection = Cache::get($key))) {
            return $connection;
        }

        $response = AccountApi::for($user)->post('connections/person-token', [
            'provider' => $provider,
            'share' => $share,
            'organization_id' => $organizationId,
        ]);
        if (in_array($response->status(), [403, 404, 422], true)) {
            throw new PersonConnectionRefused($response->json('message') ?: "{$provider}.{$share} isn't available.");
        }
        $response->throw();

        $connection = ['token' => (string) $response->json('token'), 'url' => (string) $response->json('url')];
        Cache::put($key, $connection, max(30, (int) $response->json('expires_in', 600) - 60));

        return $connection;
    }

    private function key(Authenticatable $user, string $provider, string $share, int $organizationId): string
    {
        return "workbench.person-connections.{$user->getAuthIdentifier()}.{$organizationId}.{$provider}.{$share}";
    }
}
