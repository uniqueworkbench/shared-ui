<?php

namespace UniqueWorkbench\SharedUi\Tests;

use Firebase\JWT\JWT;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use UniqueWorkbench\SharedUi\Workbench\PersonConnectionRefused;
use UniqueWorkbench\SharedUi\Workbench\PersonConnections;
use UniqueWorkbench\SharedUi\Workbench\Workbench;

/**
 * Acting for one person in another app: the subscriber's PersonConnections (a person connection token
 * from the account app, with the person's own sign-in) and the provider's `workbench.person`
 * (that person signed in, with their workbench(), for the request).
 */
class PersonConnectionsTest extends TestCase
{
    private static array $keys;

    private const PERSON_TOKEN_URL = 'account.test/api/connections/person-token';

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('auth.providers.users.model', PersonTestUser::class);
        $app['config']->set('workbench.permissions', ['time.clock' => ['label' => 'Clock in', 'default' => true]]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        self::$keys ??= self::keyPair();
        Schema::create('users', function ($table) {
            $table->id();
            $table->string('sso_id')->nullable();
            $table->string('name')->nullable();
            $table->text('sso_access_token')->nullable();
            $table->text('sso_refresh_token')->nullable();
            $table->timestamp('sso_token_expires_at')->nullable();
            $table->timestamps();
        });
    }

    private function ada(array $attributes = []): PersonTestUser
    {
        return PersonTestUser::create($attributes + [
            'sso_id' => '42', 'name' => 'Ada Lovelace', 'sso_access_token' => 'ada-token',
            'sso_refresh_token' => 'ada-refresh', 'sso_token_expires_at' => now()->addHour(),
        ]);
    }

    /** Working in organization 7, as the subscriber's signed-in pages are */
    private function inOrganization(int $id = 7): void
    {
        app(Workbench::class)->set(Workbench::fromSsoUser(['organization_id' => $id]));
    }

    private function token(array $claims = []): string
    {
        return JWT::encode($claims + [
            'iss' => 'https://account.test', 'sub' => 'workbench-app', 'aud' => 'client-tt', 'share' => 'my-clock',
            'org' => 7, 'iat' => time(), 'exp' => time() + 600, 'jti' => (string) Str::uuid(),
            'person' => [
                'user_id' => 42, 'name' => 'Ada Lovelace', 'organization_name' => 'Acme Pools', 'organization_role' => 'user',
                'contact_id' => 101, 'contact_type' => 'employee', 'is_workforce' => true,
                'location_scope' => 'limited', 'location_ids' => [12], 'permissions' => ['time.clock'],
                'app_settings' => ['timezone' => 'America/Chicago'],
            ],
        ], self::$keys[0], 'RS256');
    }

    // ---- Subscriber: PersonConnections ----

    public function test_it_asks_for_a_person_token_with_their_own_sign_in_then_calls_the_provider(): void
    {
        Http::fake([
            self::PERSON_TOKEN_URL => Http::response(['token' => 'person-1', 'expires_in' => 600, 'url' => 'https://timetracker.test/api/features/my-clock']),
            'timetracker.test/*' => Http::response(['ok' => true]),
        ]);
        $ada = $this->ada();
        $this->inOrganization();

        $connections = app(PersonConnections::class);
        $this->assertTrue($connections->get($ada, 'timetracker', 'my-clock')->json('ok'));
        $connections->post($ada, 'timetracker', 'my-clock', 'in', ['location_id' => 12]);

        Http::assertSent(fn (Request $r) => $r->url() === 'https://account.test/api/connections/person-token'
            && $r->hasHeader('Authorization', 'Bearer ada-token')
            && $r['provider'] === 'timetracker' && $r['share'] === 'my-clock' && $r['organization_id'] === 7);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === 'https://timetracker.test/api/features/my-clock/in'
            && $r->hasHeader('Authorization', 'Bearer person-1') && $r['location_id'] === 12 && $r['organization_id'] === 7);
        // One token for both calls
        Http::assertSentCount(3);
    }

    public function test_a_token_the_provider_refuses_is_replaced_once(): void
    {
        Http::fake([
            self::PERSON_TOKEN_URL => Http::sequence()
                ->push(['token' => 'person-1', 'expires_in' => 600, 'url' => 'https://timetracker.test/api/features/my-clock'])
                ->push(['token' => 'person-2', 'expires_in' => 600, 'url' => 'https://timetracker.test/api/features/my-clock']),
            'timetracker.test/*' => fn (Request $r) => $r->hasHeader('Authorization', 'Bearer person-1')
                ? Http::response(['message' => 'Invalid connection token.'], 401)
                : Http::response(['ok' => true]),
        ]);
        $this->inOrganization();

        $this->assertTrue(app(PersonConnections::class)->get($this->ada(), 'timetracker', 'my-clock')->json('ok'));
    }

    public function test_the_account_apps_refusal_is_said_as_it_said_it(): void
    {
        Http::fake([self::PERSON_TOKEN_URL => Http::response(['message' => "You don't have Timetracker in Acme Pools."], 403)]);
        $this->inOrganization();

        $this->expectException(PersonConnectionRefused::class);
        $this->expectExceptionMessage("You don't have Timetracker in Acme Pools.");
        app(PersonConnections::class)->get($this->ada(), 'timetracker', 'my-clock');
    }

    public function test_an_expired_sign_in_is_refreshed_first(): void
    {
        Http::fake([
            'account.test/oauth/token' => Http::response(['access_token' => 'fresh', 'refresh_token' => 'fresh-refresh', 'expires_in' => 3600]),
            self::PERSON_TOKEN_URL => Http::response(['token' => 'person-1', 'expires_in' => 600, 'url' => 'https://timetracker.test/api/features/my-clock']),
            'timetracker.test/*' => Http::response(['ok' => true]),
        ]);
        $ada = $this->ada(['sso_token_expires_at' => now()->subMinute()]);
        $this->inOrganization();

        app(PersonConnections::class)->get($ada, 'timetracker', 'my-clock');

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/connections/person-token') && $r->hasHeader('Authorization', 'Bearer fresh'));
        $this->assertSame('fresh-refresh', $ada->fresh()->sso_refresh_token);
    }

    // ---- Provider: workbench.person ----

    private function provider(): void
    {
        Http::fake(['account.test/api/connections/public-key' => Http::response(['alg' => 'RS256', 'key' => self::$keys[1]])]);
        Route::middleware(['workbench.share:my-clock', 'workbench.person'])->post('/api/features/my-clock/in', fn () => [
            'user' => ['sso_id' => (string) auth()->user()->sso_id, 'name' => auth()->user()->name, 'saved' => auth()->user()->exists],
            'organization_id' => workbench()->organizationId(),
            'contact_id' => workbench()->contactId(),
            'workforce' => workbench()->isWorkforce(),
            'sees_12' => workbench()->canSeeLocation(12),
            'sees_14' => workbench()->canSeeLocation(14),
            'can_clock' => auth()->user()->can('time.clock'),
            'admin' => workbench()->isAdmin(),
            'timezone' => workbench()->setting('timezone'),
        ]);
    }

    public function test_the_provider_acts_as_the_person_the_token_names(): void
    {
        $this->provider();

        $this->withToken($this->token())->postJson('/api/features/my-clock/in', ['organization_id' => 7])->assertOk()
            ->assertExactJson([
                // Never signed in here: an unsaved user with their login id
                'user' => ['sso_id' => '42', 'name' => 'Ada Lovelace', 'saved' => false],
                'organization_id' => 7, 'contact_id' => 101, 'workforce' => true,
                'sees_12' => true, 'sees_14' => false, 'can_clock' => true, 'admin' => false,
                'timezone' => 'America/Chicago',
            ]);
    }

    public function test_their_local_user_when_they_have_one(): void
    {
        $this->provider();
        $this->ada();

        $this->withToken($this->token())->postJson('/api/features/my-clock/in', ['organization_id' => 7])->assertOk()
            ->assertJsonPath('user.saved', true);
    }

    public function test_it_needs_a_person(): void
    {
        $this->provider();
        $claims = JWT::decode($this->token(), new \Firebase\JWT\Key(self::$keys[1], 'RS256'));
        unset($claims->person);
        $noPerson = JWT::encode((array) $claims, self::$keys[0], 'RS256');

        $this->withToken($noPerson)->postJson('/api/features/my-clock/in', ['organization_id' => 7])->assertForbidden();
        // The account app's own key is no person either
        $this->postJson('/api/features/my-clock/in', ['organization_id' => 7], ['X-Api-Key' => 'feature-key'])->assertForbidden();
        // …and the token still has to be for this request
        $this->withToken($this->token(['org' => 8]))->postJson('/api/features/my-clock/in', ['organization_id' => 7])->assertUnauthorized();
    }
}

class PersonTestUser extends Authenticatable
{
    protected $table = 'users';

    protected $guarded = [];

    protected $casts = ['sso_token_expires_at' => 'datetime'];
}
