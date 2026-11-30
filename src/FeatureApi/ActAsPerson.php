<?php

namespace UniqueWorkbench\SharedUi\FeatureApi;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use UniqueWorkbench\SharedUi\Workbench\Workbench;

/**
 * `->middleware(['workbench.share:my-clock', 'workbench.person'])` — a share another app uses to act
 * for one person (clock them in, say). After `workbench.share`, it requires a **person connection
 * token** (the account app's POST /api/connections/person-token: the person's own sign-in, through
 * the calling app) and, for this request only, makes that person the signed-in user here:
 *
 * - `workbench()` is set from the token's `person` claim — who they are in the token's organization,
 *   as this app would hear it from /api/user (contact, type, role, personas, units, which locations
 *   they see, this app's permissions and settings) — so gates, `can()`, `ScopedToLocations` and
 *   `BelongsToOrganization` work as on a page. Never Admin Mode.
 * - the default guard's user is their local user (by `sso_id`), or — if they've never signed in
 *   here — an unsaved one with their `sso_id` and name. Don't store its `id`; key people by contact id.
 *
 * Nothing is kept: the session isn't started or saved on API routes. Without a person in the token
 * (an organization-level token, or the account app's X-Api-Key) the answer is 403.
 */
class ActAsPerson
{
    public function handle(Request $request, Closure $next): Response
    {
        $connection = $request->attributes->get('workbench.connection');
        $person = is_array($connection['person'] ?? null) ? $connection['person'] : null;
        if (! $person || empty($person['user_id'])) {
            return response()->json(['message' => 'This needs a person connection token.'], 403);
        }

        app(Workbench::class)->set(Workbench::fromSsoUser(
            ['organization_id' => $connection['organization_id'], 'is_admin' => false] + $person,
        ));

        $model = config('auth.providers.users.model');
        $user = $model::query()->where('sso_id', $person['user_id'])->first()
            ?? (new $model)->forceFill(['sso_id' => $person['user_id'], 'name' => $person['name'] ?? '']);
        Auth::guard()->setUser($user);

        return $next($request);
    }
}
