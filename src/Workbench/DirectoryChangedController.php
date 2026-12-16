<?php

namespace UniqueWorkbench\SharedUi\Workbench;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * POST /api/features/directory-changed (feature-api): the account app says an
 * organization's shared directory changed ({organization_id, changed: [customers|vendors|locations|members|people]}),
 * so the cached copies are dropped and the next read is fresh. Then DirectoryChanged is fired for apps that act on it.
 */
class DirectoryChangedController
{
    public function __invoke(Request $request, Directory $directory): Response
    {
        $directory->flush();

        $organizationId = (int) $request->input('organization_id');
        if ($organizationId > 0) {
            $changed = array_values(array_filter((array) $request->input('changed', []), 'is_string'));
            event(new DirectoryChanged($organizationId, $changed));
        }

        return response()->noContent();
    }
}
