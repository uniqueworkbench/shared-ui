<?php

namespace UniqueWorkbench\SharedUi\Workbench;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * The person's account-app token is gone or no longer works: send them back
 * through SSO (silent while they're signed in to the account app), returning
 * to the page they were on.
 */
class SignInAgain extends RuntimeException
{
    public function render(Request $request): RedirectResponse
    {
        $request->session()->put('url.intended', $request->isMethod('GET') ? $request->fullUrl() : url()->previous());

        return redirect()->route('sso.redirect');
    }
}
