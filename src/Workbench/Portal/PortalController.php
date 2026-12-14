<?php

namespace UniqueWorkbench\SharedUi\Workbench\Portal;

use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * A portal's built-in screens for its owners: access (how customers get in), customers (the owner's Customers from the account app, each invited or not; add a new one, resend, withdraw, remove from the portal, edit, delete) and
 * branding (colours and icons). The data is the account app's; this calls its /api/portal with the
 * signed-in user's own token (sso_access_token on the app's users).
 */
class PortalController
{
    public function customers(Request $request)
    {
        $response = $this->fetchCustomers($request, array_filter(['q' => trim((string) $request->query('q')), 'page' => $request->query('page')], fn ($value) => filled($value)));

        return view('shared-ui::portal.customers', [
            'allowAll' => (bool) $response->json('allow_all_customers', false),
            'customers' => $response->json('customers', []),
            'page' => (int) $response->json('page', 1),
            'lastPage' => (int) $response->json('last_page', 1),
            'total' => (int) $response->json('total', 0),
            'search' => trim((string) $request->query('q')),
        ]);
    }

    /** The Portal Access screen: how customers get in */
    public function access(Request $request)
    {
        return view('shared-ui::portal.access', ['allowAll' => (bool) $this->fetchCustomers($request)->json('allow_all_customers', false)]);
    }

    /** The New Customer form */
    public function createCustomer()
    {
        return view('shared-ui::portal.customer-create');
    }

    /** The Edit Customer form: its name and primary contact */
    public function editCustomer(Request $request, int $customer)
    {
        $response = $this->send($request, 'get', "/api/portal/customers/{$customer}");
        if ($response->failed()) {
            Log::warning('Portal API failed', ['status' => $response->status()]);
            abort(in_array($response->status(), [403, 404], true) ? $response->status() : 502, __('The portal could not be reached. Try again.'));
        }

        return view('shared-ui::portal.customer-edit', ['customer' => $response->json('customer')]);
    }

    public function updateCustomer(Request $request, int $customer): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'first_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
        ]);
        // Blanks go too: that's how a detail is cleared
        $response = $this->send($request, 'put', "/api/portal/customers/{$customer}", $validated);
        if ($response->failed()) {
            // The account app's message under its field
            $errors = collect($response->json('errors', []))->map(fn ($messages) => $messages[0] ?? null)->filter()->all();

            return $errors ? back()->withInput()->withErrors($errors) : $this->done($response, '');
        }

        return redirect()->route('portal.customers')->with('success', __(':name was saved.', ['name' => $validated['name']]));
    }

    /** Who may use the portal: only the customers invited (option 1) or all of the owner's Customers (option 2) */
    public function saveAccess(Request $request): RedirectResponse
    {
        $validated = $request->validate(['access' => ['required', 'in:invited,all']]);
        $all = $validated['access'] === 'all';

        return $this->done(
            $this->send($request, 'put', '/api/portal/customer-access', ['allow_all_customers' => $all]),
            $all ? __('All of your customers can now use this portal.') : __('Only the customers you invite can use this portal.'),
        );
    }

    /** A new customer: added to the owner's Customers in the account app (with its first contact), and optionally invited */
    public function storeCustomer(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'invite' => ['nullable', 'boolean'],
        ]);
        $response = $this->send($request, 'post', '/api/portal/customers', array_filter($validated, fn ($value) => filled($value)) + ['invite' => $request->boolean('invite')]);
        if ($response->failed()) {
            return $this->done($response, '', 'new_customer');
        }

        // Back to the list, where they now are
        return redirect()->route('portal.customers')->with('success', match (true) {
            (bool) $response->json('invite_error') => __(':name was added to your Customers, but not invited: :why', ['name' => $validated['name'], 'why' => $response->json('invite_error')]),
            $request->boolean('invite') => __(':name was added to your Customers and invited.', ['name' => $validated['name']]),
            default => __(':name was added to your Customers.', ['name' => $validated['name']]),
        });
    }

    /** Invite one of the owner's Customers (customer_id) at one of its contacts' emails */
    public function invite(Request $request): RedirectResponse
    {
        $validated = $request->validate(['customer_id' => ['required', 'integer'], 'via' => ['nullable', 'string', 'max:300']]);
        // `via` is the channel picked: email:a@b.com or phone:5551234567 (none: the account app picks the primary contact's)
        [$kind, $value] = array_pad(explode(':', (string) ($validated['via'] ?? ''), 2), 2, null);
        $data = ['customer_id' => $validated['customer_id']] + (in_array($kind, ['email', 'phone'], true) && filled($value) ? [$kind => $value] : []);
        $response = $this->send($request, 'post', '/api/portal/invites', $data);

        return $this->done($response, __('Invitation sent to :to.', ['to' => $response->json('invite.sent_to')]));
    }

    public function resend(Request $request, int $invite): RedirectResponse
    {
        return $this->done($this->send($request, 'post', "/api/portal/invites/{$invite}/resend"), __('Invitation sent again.'));
    }

    public function revoke(Request $request, int $invite): RedirectResponse
    {
        return $this->done($this->send($request, 'delete', "/api/portal/invites/{$invite}"), __('Invitation withdrawn.'));
    }

    public function removeCustomer(Request $request, int $organization): RedirectResponse
    {
        return $this->done($this->send($request, 'delete', "/api/portal/customers/{$organization}"), __('Removed from the portal.'));
    }

    /** Delete the customer from the owner's Customers in the account app, and so from the portal */
    public function deleteCustomer(Request $request, int $customer): RedirectResponse
    {
        $response = $this->send($request, 'delete', "/api/portal/customer-records/{$customer}");
        if ($response->failed()) {
            return back()->withErrors(['portal' => $response->json('message') ?: __('That did not work. Try again.')]);
        }

        return redirect()->route('portal.customers')->with('success', __('Customer deleted.'));
    }

    /** The company information (name, address, contacts, website…) the portal puts on its documents */
    public function company(Request $request)
    {
        // Fresh from the account app, else what they signed in with
        $response = $this->send($request, 'get', '/api/portal');

        return view('shared-ui::portal.company', [
            'company' => $response->successful() ? ($response->json('portal.company') ?: []) : workbench()->portalCompany(),
        ]);
    }

    public function saveCompany(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'], 'street' => ['nullable', 'string', 'max:255'], 'street2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'], 'state' => ['nullable', 'string', 'max:255'], 'zip' => ['nullable', 'string', 'max:30'],
            'country' => ['nullable', 'string', 'max:255'], 'phone' => ['nullable', 'string', 'max:50'], 'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'url', 'max:255'], 'tax_id' => ['nullable', 'string', 'max:255'], 'footer' => ['nullable', 'string', 'max:500'],
        ]);
        $response = $this->send($request, 'put', '/api/portal/company', $data);

        // Their own session's copy, so documents show it now rather than at next sign-in
        if ($response->successful()) {
            $context = workbench()->all();
            $context['portal']['company'] = $response->json('company');
            workbench()->set($context);
        }

        return $this->done($response, __('Company information saved.'));
    }

    public function branding(Request $request)
    {
        // Fresh from the account app (its palettes to pick from, and the look as saved), else what they signed in with
        $response = $this->send($request, 'get', '/api/portal');

        return view('shared-ui::portal.branding', [
            'brand' => $response->successful() ? ($response->json('portal.branding') ?: workbench()->portalBrand()) : workbench()->portalBrand(),
            'palettes' => $response->successful() ? $response->json('palettes', []) : [],
        ]);
    }

    public function saveBranding(Request $request): RedirectResponse
    {
        $request->validate([
            'title' => ['nullable', 'string', 'max:40'],
            'palette' => ['nullable', 'string', 'max:40'],
            'icon_image' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,gif,webp', 'max:2048'],
            'logo_image' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,gif,webp', 'max:2048'],
            'favicon_image' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,gif,webp', 'max:2048'],
        ], ['*' => __('Upload a PNG, JPG, GIF or WebP picture under 2 MB.')]);

        // Pictures go along as a multipart POST (a PUT body isn't read as one)
        $fields = $request->only(['title', 'palette', 'icon', 'remove_icon_image', 'remove_logo_image', 'remove_favicon_image']);
        $pending = Http::withToken($this->token($request))->acceptJson()->timeout(30);
        foreach (['icon_image', 'logo_image', 'favicon_image'] as $key) {
            if ($file = $request->file($key)) {
                $pending = $pending->attach($key, file_get_contents($file->getRealPath()), $file->getClientOriginalName());
            }
        }
        $response = $pending->post(rtrim((string) config('sso.base_url'), '/') . '/api/portal/branding', $fields);

        // Their own session's copy of the look, so it shows now rather than at next sign-in
        if ($response->successful()) {
            $context = workbench()->all();
            $context['portal']['branding'] = $response->json('branding');
            workbench()->set($context);
        }

        return $this->done($response, __('Branding saved.'));
    }

    private function token(Request $request): string
    {
        $token = $request->user()?->sso_access_token;
        abort_unless($token, 403, __('Sign in again to manage the portal.'));

        return $token;
    }

    /** The owner's customers (and how they get in) from the account app; a failure ends the page */
    private function fetchCustomers(Request $request, array $query = []): Response
    {
        $response = $this->send($request, 'get', '/api/portal/customers', $query);
        if ($response->failed()) {
            Log::warning('Portal API failed', ['status' => $response->status()]);
            abort($response->status() === 403 ? 403 : 502, __('The portal could not be reached. Try again.'));
        }

        return $response;
    }

    private function send(Request $request, string $method, string $path, array $data = []): Response
    {
        return Http::withToken($this->token($request))->acceptJson()->timeout(15)->{$method}(rtrim((string) config('sso.base_url'), '/') . $path, $data);
    }

    private function done(Response $response, string $success, string $errorField = 'portal'): RedirectResponse
    {
        if ($response->successful()) {
            return back()->with('success', $success);
        }

        return back()->withInput()->withErrors([$errorField => $response->json('message') ?: __('That did not work. Try again.')]);
    }
}
