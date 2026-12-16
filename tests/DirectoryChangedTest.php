<?php

namespace UniqueWorkbench\SharedUi\Tests;

use Illuminate\Support\Facades\Event;
use UniqueWorkbench\SharedUi\Workbench\DirectoryChanged;

class DirectoryChangedTest extends TestCase
{
    public function test_the_account_apps_notice_fires_the_event_with_what_changed(): void
    {
        Event::fake([DirectoryChanged::class]);

        $this->postJson('/api/features/directory-changed', ['organization_id' => 7, 'changed' => ['customers', 'locations', 3]], ['X-Api-Key' => 'feature-key'])
            ->assertNoContent();

        Event::assertDispatched(DirectoryChanged::class, fn (DirectoryChanged $e) => $e->organizationId === 7 && $e->changed === ['customers', 'locations']);
    }

    public function test_without_an_organization_it_only_drops_the_cache(): void
    {
        Event::fake([DirectoryChanged::class]);

        $this->postJson('/api/features/directory-changed', [], ['X-Api-Key' => 'feature-key'])->assertNoContent();

        Event::assertNotDispatched(DirectoryChanged::class);
    }

    public function test_it_needs_the_feature_api_key(): void
    {
        Event::fake([DirectoryChanged::class]);

        $this->postJson('/api/features/directory-changed', ['organization_id' => 7], ['X-Api-Key' => 'wrong'])->assertUnauthorized();

        Event::assertNotDispatched(DirectoryChanged::class);
    }
}
