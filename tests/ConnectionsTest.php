<?php

namespace UniqueWorkbench\SharedUi\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\ConnectionException;
use UniqueWorkbench\SharedUi\Workbench\ConnectionRefused;
use UniqueWorkbench\SharedUi\Workbench\Connections;

class ConnectionsTest extends TestCase
{
    private const TOKEN_URL = 'https://account.test/api/connections/token';

    private const PROVIDER_URL = 'https://timetracker.test/api/features/service-codes';

    private function connections(): Connections
    {
        return app(Connections::class);
    }

    private function codes(): array
    {
        return ['data' => [['id' => 1, 'code' => '100', 'name' => 'Cleaning', 'is_active' => true]]];
    }

    private function tokenAnswer(string $token = 'conn-1'): array
    {
        return ['token' => $token, 'expires_in' => 600, 'url' => self::PROVIDER_URL];
    }

    public function test_it_gets_a_token_then_calls_the_provider_directly(): void
    {
        Http::fake([
            'account.test/oauth/token' => Http::response(['access_token' => 'cc', 'expires_in' => 3600]),
            self::TOKEN_URL => Http::response($this->tokenAnswer()),
            'timetracker.test/*' => Http::response($this->codes()),
        ]);

        $this->assertSame($this->codes(), $this->connections()->get('timetracker', 'service-codes', [], 7));

        Http::assertSent(fn (Request $r) => $r->url() === self::TOKEN_URL
            && $r->hasHeader('Authorization', 'Bearer cc')
            && $r['provider'] === 'timetracker' && $r['share'] === 'service-codes' && $r['organization_id'] === 7);
        Http::assertSent(fn (Request $r) => $r->url() === self::PROVIDER_URL . '?organization_id=7'
            && $r->hasHeader('Authorization', 'Bearer conn-1'));
    }

    public function test_answers_and_tokens_are_cached(): void
    {
        Http::fake([
            'account.test/oauth/token' => Http::response(['access_token' => 'cc', 'expires_in' => 3600]),
            self::TOKEN_URL => Http::response($this->tokenAnswer()),
            'timetracker.test/*' => Http::response($this->codes()),
        ]);

        $this->connections()->get('timetracker', 'service-codes', [], 7);
        $this->connections()->get('timetracker', 'service-codes', [], 7);
        // Another query asks the provider again, with the same connection token
        $this->connections()->get('timetracker', 'service-codes', ['ids' => [1, 2]], 7);

        Http::assertSentCount(4); // client token, connection token, two provider calls
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), self::PROVIDER_URL) && ($r->data()['ids'] ?? null) === '1,2');
    }

    public function test_the_last_good_answer_is_returned_when_the_provider_fails(): void
    {
        config(['workbench.connections_cache_seconds' => 0]);
        Http::fake([
            'account.test/oauth/token' => Http::response(['access_token' => 'cc', 'expires_in' => 3600]),
            self::TOKEN_URL => Http::response($this->tokenAnswer()),
            'timetracker.test/*' => Http::sequence()->push($this->codes())->push(['message' => 'down'], 500),
        ]);

        $this->assertSame($this->codes(), $this->connections()->get('timetracker', 'service-codes', [], 7));
        $this->assertSame($this->codes(), $this->connections()->get('timetracker', 'service-codes', [], 7));
    }

    public function test_nothing_to_fall_back_on_answers_null(): void
    {
        Http::fake([
            'account.test/oauth/token' => Http::response(['access_token' => 'cc', 'expires_in' => 3600]),
            self::TOKEN_URL => Http::response(['message' => 'down'], 503),
        ]);

        $this->assertNull($this->connections()->get('timetracker', 'service-codes', [], 7));
    }

    public function test_a_refused_client_token_is_dropped_and_asked_for_again(): void
    {
        Http::fake([
            'account.test/oauth/token' => Http::sequence()
                ->push(['access_token' => 'old', 'expires_in' => 3600])
                ->push(['access_token' => 'new', 'expires_in' => 3600]),
            self::TOKEN_URL => function (Request $r) {
                return $r->hasHeader('Authorization', 'Bearer old')
                    ? Http::response(['message' => 'Unauthenticated.'], 401)
                    : Http::response($this->tokenAnswer());
            },
            'timetracker.test/*' => Http::response($this->codes()),
        ]);

        $this->assertSame($this->codes(), $this->connections()->get('timetracker', 'service-codes', [], 7));
    }

    public function test_a_connection_token_the_provider_refuses_is_replaced_once(): void
    {
        Http::fake([
            'account.test/oauth/token' => Http::response(['access_token' => 'cc', 'expires_in' => 3600]),
            self::TOKEN_URL => Http::sequence()->push($this->tokenAnswer('conn-1'))->push($this->tokenAnswer('conn-2')),
            'timetracker.test/*' => function (Request $r) {
                return $r->hasHeader('Authorization', 'Bearer conn-1')
                    ? Http::response(['message' => 'Invalid connection token.'], 401)
                    : Http::response($this->codes());
            },
        ]);

        $this->assertSame($this->codes(), $this->connections()->get('timetracker', 'service-codes', [], 7));
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer conn-2'));
    }

    public function test_not_approved_answers_null_and_is_remembered_for_a_minute(): void
    {
        Http::fake([
            'account.test/oauth/token' => Http::response(['access_token' => 'cc', 'expires_in' => 3600]),
            self::TOKEN_URL => Http::response(['message' => 'Not approved.'], 403),
        ]);

        $this->assertNull($this->connections()->get('timetracker', 'service-codes', [], 7));
        $this->assertNull($this->connections()->get('timetracker', 'service-codes', [], 7));
        $this->assertFalse($this->connections()->available('timetracker', 'service-codes', 7));

        Http::assertSentCount(2); // client token, one refusal
    }

    public function test_the_refusal_says_why_in_the_account_apps_words(): void
    {
        Http::fake([
            'account.test/oauth/token' => Http::response(['access_token' => 'cc', 'expires_in' => 3600]),
            self::TOKEN_URL => Http::response(['message' => "Workbench App isn't active."], 403),
        ]);

        $this->assertSame("Workbench App isn't active.", $this->connections()->refusal('timetracker', 'service-codes', 7));
        $this->assertSame("Workbench App isn't active.", $this->connections()->refusal('timetracker', 'service-codes', 7)); // remembered, not asked again
        Http::assertSentCount(2);
    }

    public function test_no_refusal_when_a_token_is_issued(): void
    {
        Http::fake([
            'account.test/oauth/token' => Http::response(['access_token' => 'cc', 'expires_in' => 3600]),
            self::TOKEN_URL => Http::response($this->tokenAnswer()),
        ]);

        $this->assertNull($this->connections()->refusal('timetracker', 'service-codes', 7));
    }

    public function test_available_when_a_token_is_issued(): void
    {
        Http::fake([
            'account.test/oauth/token' => Http::response(['access_token' => 'cc', 'expires_in' => 3600]),
            self::TOKEN_URL => Http::response($this->tokenAnswer()),
        ]);

        $this->assertTrue($this->connections()->available('timetracker', 'service-codes', 7));
    }

    public function test_without_sso_nothing_is_called(): void
    {
        config(['sso.client_id' => null]);
        Http::fake();

        $this->assertNull($this->connections()->get('timetracker', 'service-codes', [], 7));
        $this->assertFalse($this->connections()->available('timetracker', 'service-codes', 7));
        Http::assertNothingSent();
    }

    private function fakeWrites(mixed $provider): void
    {
        Http::fake([
            'account.test/oauth/token' => Http::response(['access_token' => 'cc', 'expires_in' => 3600]),
            self::TOKEN_URL => Http::response($this->tokenAnswer()),
            'timetracker.test/*' => $provider,
        ]);
    }

    public function test_post_and_put_send_to_the_provider_with_the_organization(): void
    {
        $this->fakeWrites(Http::response(['ok' => true]));

        $this->assertTrue($this->connections()->post('timetracker', 'service-codes', 'codes/12', ['qbo_id' => '345'], 7)->json('ok'));
        $this->connections()->put('timetracker', 'service-codes', '/codes/12', ['qbo_id' => '346'], 7);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === self::PROVIDER_URL . '/codes/12'
            && $r->hasHeader('Authorization', 'Bearer conn-1') && $r['qbo_id'] === '345' && $r['organization_id'] === 7);
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === self::PROVIDER_URL . '/codes/12' && $r['qbo_id'] === '346');
        Http::assertSentCount(4); // client token, one connection token for both, two writes
    }

    public function test_a_write_with_no_path_goes_to_the_endpoint(): void
    {
        $this->fakeWrites(Http::response(['ok' => true]));

        $this->connections()->post('timetracker', 'service-codes', '', ['x' => 1], 7);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === self::PROVIDER_URL);
    }

    public function test_a_writes_validation_errors_come_back_as_they_are(): void
    {
        $this->fakeWrites(Http::response(['message' => 'The qbo id is taken.', 'errors' => ['qbo_id' => ['The qbo id is taken.']]], 422));

        $response = $this->connections()->post('timetracker', 'service-codes', 'codes/12', ['qbo_id' => '345'], 7);

        $this->assertSame(422, $response->status());
        $this->assertSame(['The qbo id is taken.'], $response->json('errors.qbo_id'));
    }

    public function test_a_write_the_provider_refuses_gets_a_new_token_once(): void
    {
        Http::fake([
            'account.test/oauth/token' => Http::response(['access_token' => 'cc', 'expires_in' => 3600]),
            self::TOKEN_URL => Http::sequence()->push($this->tokenAnswer('conn-1'))->push($this->tokenAnswer('conn-2')),
            'timetracker.test/*' => Http::sequence()->push(['message' => 'Invalid connection token.'], 401)->push(['ok' => true]),
        ]);

        $this->assertTrue($this->connections()->post('timetracker', 'service-codes', 'codes/12', [], 7)->json('ok'));
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->hasHeader('Authorization', 'Bearer conn-2'));
    }

    public function test_a_write_the_account_app_refuses_throws_its_reason(): void
    {
        Http::fake([
            'account.test/oauth/token' => Http::response(['access_token' => 'cc', 'expires_in' => 3600]),
            self::TOKEN_URL => Http::response(['message' => "Genesys's use of timetracker.service-codes isn't approved."], 403),
        ]);

        try {
            $this->connections()->post('timetracker', 'service-codes', 'codes/12', [], 7);
            $this->fail('No ConnectionRefused');
        } catch (ConnectionRefused $e) {
            $this->assertSame("Genesys's use of timetracker.service-codes isn't approved.", $e->getMessage());
        }
        Http::assertNotSent(fn (Request $r) => str_starts_with($r->url(), self::PROVIDER_URL));
    }

    public function test_a_write_without_sso_throws(): void
    {
        config(['sso.client_id' => null]);
        Http::fake();

        $this->expectException(ConnectionException::class);
        $this->connections()->put('timetracker', 'service-codes', 'codes/12', [], 7);
    }

    public function test_a_successful_write_drops_the_cached_answers(): void
    {
        $this->fakeWrites(Http::sequence()->push(['data' => ['before']])->push(['ok' => true])->push(['data' => ['after']]));

        $this->assertSame(['data' => ['before']], $this->connections()->get('timetracker', 'service-codes', [], 7));
        $this->connections()->post('timetracker', 'service-codes', 'codes/12', [], 7);
        $this->assertSame(['data' => ['after']], $this->connections()->get('timetracker', 'service-codes', [], 7));
    }

    public function test_a_failed_write_keeps_the_cached_answers(): void
    {
        $this->fakeWrites(Http::sequence()->push(['data' => ['before']])->push(['message' => 'Nope'], 422));

        $this->connections()->get('timetracker', 'service-codes', [], 7);
        $this->connections()->post('timetracker', 'service-codes', 'codes/12', [], 7);
        $this->assertSame(['data' => ['before']], $this->connections()->get('timetracker', 'service-codes', [], 7));
        Http::assertSentCount(4); // client token, connection token, the read, the write â€” the second read is cached
    }
}
