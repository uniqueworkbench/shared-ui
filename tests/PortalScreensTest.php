<?php

namespace UniqueWorkbench\SharedUi\Tests;

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use UniqueWorkbench\SharedUi\Workbench\Workbench;

/** A portal owner's Customers, New Customer and Portal Access screens */
class PortalScreensTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('shared-ui.portal', true);
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('a', 32)));
    }

    protected function setUp(): void
    {
        parent::setUp();
        Route::get('/dashboard', fn () => '')->name('dashboard');
        Route::post('/logout', fn () => '')->name('logout');
        $this->withoutVite();
        $this->actingAs(new class extends User {
            public $id = 1;
            public $name = 'Pat';
            public $sso_access_token = 'token';
        });
        workbench()->set(Workbench::fromSsoUser([
            'organization_id' => 5, 'organization_role' => 'owner', 'contact_id' => 1,
            'permissions' => ['portal.manage_customers'],
            'portal' => ['id' => 9, 'role' => 'owner', 'owner' => ['id' => 5, 'name' => 'Acme']],
        ]));
    }

    private function customer(int $id, string $name, array $extra = []): array
    {
        return $extra + ['id' => $id, 'name' => $name, 'account_number' => null, 'address' => '1 Main St', 'locations_count' => 2,
            'contacts' => [['name' => 'Sam Lee', 'email' => 'sam@example.test', 'phone' => '3145550100', 'is_primary' => true]],
            'portal_status' => null, 'organization_id' => null, 'organization_name' => null, 'since' => null, 'invite' => null];
    }

    public function test_the_customers_list_shows_each_with_where_they_stand(): void
    {
        Http::fake(['account.test/api/portal/customers*' => Http::response(['allow_all_customers' => false, 'page' => 1, 'last_page' => 1, 'total' => 2, 'customers' => [
            $this->customer(1, 'Test Pools'),
            $this->customer(2, 'Blue Water', ['portal_status' => 'customer', 'organization_id' => 7, 'organization_name' => 'Blue Water LLC', 'since' => '2026-01-02']),
        ]])]);

        $this->get('/portal/customers')->assertOk()
            ->assertSee(route('portal.customers.create'), false)->assertSee('1 Main St')->assertSee('(314) 555-0100')
            ->assertSee('Blue Water LLC')->assertSee(route('portal.invites.store'), false)
            ->assertDontSee('Who can use this portal');
    }

    public function test_a_customer_is_edited_on_its_own_page(): void
    {
        Http::fake(['account.test/api/portal/customers/3' => Http::sequence()
            ->push(['customer' => ['id' => 3, 'name' => 'Test Co', 'contact' => null, 'contact_locked' => false]])
            ->push(['customer' => []])
            ->push(['message' => 'Taken.', 'errors' => ['email' => ['That email is taken.']]], 422)]);

        $this->get('/portal/customers/3/edit')->assertOk()->assertSee('Test Co')->assertSee(route('portal.customers.update', 3), false);

        $this->put('/portal/customers/3', ['name' => 'Test Company', 'first_name' => 'Sam'])
            ->assertRedirect(route('portal.customers'))->assertSessionHas('success', 'Test Company was saved.');

        $this->from('/portal/customers/3/edit')->put('/portal/customers/3', ['name' => 'Test Company', 'email' => 'x@example.test'])
            ->assertRedirect('/portal/customers/3/edit')->assertSessionHasErrors('email');
    }

    public function test_a_customer_is_deleted_from_the_list_or_its_page(): void
    {
        Http::fake([
            'account.test/api/portal/customer-records/3' => Http::response(['deleted' => true]),
            'account.test/api/portal/customers/3' => Http::response(['customer' => ['id' => 3, 'name' => 'Test Co', 'contact' => null, 'contact_locked' => false]]),
            'account.test/api/portal/customers*' => Http::response(['allow_all_customers' => false, 'page' => 1, 'last_page' => 1, 'total' => 1, 'customers' => [$this->customer(3, 'Test Co')]]),
        ]);

        $this->get('/portal/customers')->assertOk()->assertSee(route('portal.customers.delete', 3), false);
        $this->get('/portal/customers/3/edit')->assertOk()->assertSee(route('portal.customers.delete', 3), false)->assertSee('Delete customer');

        $this->delete('/portal/customers/3/record')->assertRedirect('/portal/customers')->assertSessionHas('success', 'Customer deleted.');
        Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/api/portal/customer-records/3'));
    }

    public function test_access_is_its_own_page(): void
    {
        Http::fake(['account.test/api/portal/customers*' => Http::response(['allow_all_customers' => true, 'customers' => []])]);

        $this->get('/portal/access')->assertOk()->assertSee('Who can use this portal')->assertSee(route('portal.customers.access'), false);
    }

    public function test_a_new_customer_has_its_own_page_and_returns_to_the_list(): void
    {
        $this->get('/portal/customers/new')->assertOk()->assertSee(route('portal.customers.store'), false);

        Http::fake(['account.test/api/portal/customers' => Http::response(['customer' => []], 201)]);
        $this->from('/portal/customers/new')->post('/portal/customers', ['name' => 'Test Pools', 'first_name' => 'Sam'])
            ->assertRedirect(route('portal.customers'))->assertSessionHas('success', 'Test Pools was added to your Customers.');
    }
}
