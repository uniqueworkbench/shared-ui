<?php

namespace UniqueWorkbench\SharedUi\Workbench;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * The account app's API as the signed-in person: their own SSO access token
 * (users.sso_access_token), not the app's client token. A token that has
 * expired (or that the account app turns down) is refreshed once with their
 * refresh token; when that fails too they must sign in again (SignInAgain).
 *
 * Any app that acts for a person in the account app (its user model has the template's
 * sso_access_token, sso_refresh_token and sso_token_expires_at) uses it; PersonConnections too.
 */
class AccountApi
{
    public function __construct(private Authenticatable $user)
    {
    }

    public static function for(Authenticatable $user): self
    {
        return new self($user);
    }

    public function get(string $path, array $query = []): Response
    {
        return $this->send('get', $path, $query);
    }

    public function patch(string $path, array $data = []): Response
    {
        return $this->send('patch', $path, $data);
    }

    public function post(string $path, array $data = []): Response
    {
        return $this->send('post', $path, $data);
    }

    /**
     * @throws SignInAgain when they have no token that works
     * @throws ConnectionException when the account app can't be reached
     */
    private function send(string $method, string $path, array $data): Response
    {
        // Locally without SSO (the Local Developer) there's no account app to ask
        if (blank(config('sso.client_id'))) {
            throw new ConnectionException('SSO is not configured.');
        }
        if ($this->user->sso_token_expires_at?->isPast()) {
            $this->refreshOrSignIn();
        }
        if (! $this->user->sso_access_token) {
            throw new SignInAgain;
        }

        $response = $this->request($method, $path, $data);
        if ($response->status() === 401) {
            $this->refreshOrSignIn();
            $response = $this->request($method, $path, $data);
            if ($response->status() === 401) {
                throw new SignInAgain;
            }
        }

        return $response;
    }

    private function request(string $method, string $path, array $data): Response
    {
        return Http::withToken($this->user->sso_access_token)->acceptJson()->timeout(15)
            ->{$method}(rtrim((string) config('sso.base_url'), '/') . '/api/' . ltrim($path, '/'), $data);
    }

    private function refreshOrSignIn(): void
    {
        try {
            self::refresh($this->user);
        } catch (RequestException|ConnectionException) {
            throw new SignInAgain;
        }
    }

    /**
     * Swap their refresh token for new tokens (also sso:refresh-tokens, ahead of time).
     *
     * @throws RequestException|ConnectionException
     */
    public static function refresh(Authenticatable $user): void
    {
        if (! $user->sso_refresh_token) {
            throw new ConnectionException('No refresh token.');
        }

        $tokens = Http::asForm()->timeout(10)->post(rtrim((string) config('sso.base_url'), '/') . '/oauth/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $user->sso_refresh_token,
            'client_id' => config('sso.client_id'),
            'client_secret' => config('sso.client_secret'),
            // No `scope`: the new token keeps the original ones (an empty scope would issue it with none)
        ])->throw()->json();

        $user->update([
            'sso_access_token' => $tokens['access_token'],
            'sso_refresh_token' => $tokens['refresh_token'] ?? $user->sso_refresh_token,
            'sso_token_expires_at' => isset($tokens['expires_in']) ? now()->addSeconds($tokens['expires_in']) : null,
        ]);
    }
}
