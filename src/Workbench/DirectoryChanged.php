<?php

namespace UniqueWorkbench\SharedUi\Workbench;

/**
 * An organization's shared directory changed in the account app (POST /api/features/directory-changed), after the
 * cached copies were dropped. $changed says what: customers, vendors, locations, members, people (empty when the
 * account app didn't say). Apps that act on a change listen for it, e.g. pushing changed customers somewhere else:
 *
 *   Event::listen(DirectoryChanged::class, fn (DirectoryChanged $e) => in_array('customers', $e->changed, true) && …);
 *
 * There's no signed-in organization: use $organizationId. It's sent only to active apps, once, with a short timeout,
 * so a notice can be missed — anything that matters should also be checked on a schedule.
 */
class DirectoryChanged
{
    /** @param  array<int, string>  $changed */
    public function __construct(public readonly int $organizationId, public readonly array $changed = [])
    {
    }
}
