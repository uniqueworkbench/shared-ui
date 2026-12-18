# Shared UI Package

This package contains shared Blade layouts/components, plus cross-app backend
infrastructure (hard-abend error tracking, the Feature API key check) used across all Unique Workbench apps.

## What lives here
- `<x-workbench-layout>` (`resources/views/components/workbench-layout.blade.php`
  + `resources/views/workbench/`) — the app shell every Unique Workbench app
  uses (the account app via its `layouts/app.blade.php` override, client apps
  directly). Two layouts, picked by `config('shared-ui.layout')`:
  - **desktop** — a dark top bar (logo, organization, bell, user menu) over a dark
    left sidebar (Return to Workbench at the very top, menu, Help & Support, version at the very
    bottom); the page title (`header`) heads the content. Below `lg` the sidebar
    turns into a drawer (hamburger in the top bar) that also holds the user,
    their links and Log Out. From `lg` up, a toggle above the version collapses the sidebar to its
    icons (labels, counts and headings hidden; titles as tooltips; badges on the icon). The choice is the
    `uw_nav_collapsed` cookie on the apps' parent domain, so it carries across every app; the styles are
    inline in `desktop.blade.php` (keyed on `html.uw-nav-collapsed` + `data-nav-*` attributes), so apps rebuild nothing.
  - **phone** — dark app-style header (hamburger + centred title + bell); the
    drawer holds the user, organization, Return to Workbench, menu, their links,
    Log Out and the version. Content is `max-w-lg`.
  - Configured per app in its `config/shared-ui.php` (also `organization`, `notifications`,
    `help` — see the package config): `navigation` (label,
    route, icon, optional `active`/`except` routeIs() patterns, `can` gate,
    `badge` `[Class::class, 'staticMethod']` count (a red alert pill, shown when > 0); `count` the same kind of
    callable for how many things the page manages (shown muted after the label, 0 included); `image` (a URL) shows a picture in the icon's place (e.g. an app's icon); `highlight` (true) makes
    a link always stand out — tinted and bold, red while it's the page — e.g. a section's home over its menu; an item with `children`
    and no route is a collapsible group header, open while a child is active;
    while collapsed it shows its children's badges added up, expanded each child shows its own;
    `['divider' => true]` is a line between sections, dropped at the start/end or when doubled up by hidden items;
    `['heading' => 'Modules']` is a small label over the items after it, up to the next heading or divider, hidden
    when none of them show — older shared-ui skips it, as an item without a route; a heading's `sortable` (a URL)
    lets its items — each with a `sort_key` — be dragged into another order, saved by PUT `{order: [keys]}` there;
    a heading's `collapsible` (true) makes it a button that shows/hides its items — collapsed by default, open while
    one of them is active (older shared-ui shows it as a plain heading);
    an item can have a `url` (any link, e.g. another app) instead of a `route` — active only by its `active`),
    `user_menu` (extra user
    links), `portal_url` (null hides Return to Workbench), `app_header_logo` / `app_icon` (paths
    under `public/`, the fallback when nothing was uploaded in the account app: the app's wide logo, else its
    square icon + name, replace the Unique Workbench logo). No closures — apps
    cache config on deploy. Items with unknown routes are skipped.
  - Slots `header`, `breadcrumb`; props `title`, `padded` (false = pages bring
    their own spacing), `nav` (false = no menu — desktop drops the sidebar and drawer,
    phone keeps the drawer with only the user's links; e.g. the account app's Choose Organization),
    `vite` (the entries to load, default `resources/css/app.css` + `resources/js/app.js`), `inertia`
    (true for an Inertia/React app whose slot is `@inertia` — e.g. Trigonon Report: the `<title>` is
    marked for Inertia to change, and the page-loading overlay, confirm/prompt modals and dirty forms,
    made for full page loads, are left out); `@push('head')` adds to `<head>` before the scripts
    (`@routes`, `@viteReactRefresh`, `@inertiaHead`); `@push('banners')` renders under the header; `@push('topbar')` (desktop layout only) goes in the top bar right after the organization (e.g. the account app's search). The
    LOCAL/BUILD/BETA badge shows next to the wordmark outside production, and
    an empty `#main-nav-filler` sits in the header for native app wrappers
    whose JS sizes it to the status bar.
- **The Unique Workbench look** (every app, set here — never restyle it per app):
  - Logo: `resources/images/logo-dark.png` (white "unique", for the dark chrome) and
    `logo-light.png` (black "unique", the guest/login page), inlined as data URIs by
    `UniqueWorkbench\SharedUi\Brand::logo('dark'|'light')` so apps publish nothing.
  - Chrome: a dark (`zinc-900`) top bar across the page — the logo (`brand`: the app's
    wide header logo, else its icon on a small white tile + its name, else the Unique Workbench logo —
    each the one uploaded in the account app's Admin → Applications, sent at sign-in as `app_branding`
    (`workbench()->brandingUrl('header_logo_url'|'icon_url'|'favicon_url')`), else the app's
    `app_header_logo` / `app_icon` file; a configured file that isn't there yet is skipped; the uploaded
    favicon replaces the app's own),
    the organization the user is working in — its `avatar_url` image (else a building icon), name
    and `role` pill — with Switch Organization (`organization`), the
    notification bell (`notifications`), the user's picture (the user model's `avatar_url`, if the
    app has one) or red initials avatar and menu — over a dark
    sidebar: menu items in white, the active one filled brand red; a client app's menu starts with
    Return to Workbench (`portal-link`); Help & Support (`help`) and the version at the bottom;
    `@push('sidebar')` adds a note under the menu. Pages sit on a light `zinc-100` canvas; the
    `header` slot is the page title (3xl bold).
  - Colour: `bt_primary` is the brand red (`#D03A3A` at 600) — primary buttons, links, the active
    menu item, focus rings, pills. Neutrals are Tailwind `zinc`. Font: Inter.
  - Type is a step smaller than Tailwind's defaults (`tailwind.config.js`: `text-base` and
    unsized text 15px, the rest of the scale to match); the sidebar menu is smaller still
    (0.8rem items, 0.76rem group children) in a `w-60` sidebar under a `h-16` top bar.
  - Page patterns, as components (see `/ui-kit`, registered outside production, which rebuilds
    the reference design from them): `x-callout` (pale red page intro: icon circle, title, text,
    link), `x-page-header` (2xl bold section title, description, `actions` slot for a search or
    buttons), `x-card` (white, thin `zinc-200` border, `rounded-md`; optional title/description/
    `aside`; `:padded="false"` for edge-to-edge tables), `x-icon-circle` (tinted circle: gray, red,
    green, purple, orange, amber, teal, blue), `x-list-group` + `x-list-row` (bordered rows: icon,
    title, subtitle, chevron; `bordered` for a stack of item cards; `leading`/`actions` slots),
    `x-pill`, `x-info-box`, and buttons: `x-primary-button` (filled red), `x-outline-button` (red
    outline, `href` makes it a link), `x-secondary-button` (white, grey border), `x-danger-button`
    (dark red). Buttons are sentence case, `text-sm font-semibold`, never uppercase.
  - **List tables**: `<x-data-table>` (`head` slot of `x-data-table.th`, rows of `x-data-table.row` /
    `x-data-table.td`), edge to edge in an `<x-card :padded="false">`. Keep to a few columns: put flags in
    pills (e.g. under the name), stack related values in one cell (email over phone), and move one-row
    settings into the row's ⋯ menu (`x-data-table.actions` of `x-data-table.action`: a link, or a form button
    with `action`/`method`, `params` — extra hidden fields, e.g. `['applications[]' => $id, 'action' => 'test']`
    to run one row through a bulk endpoint — `confirm`, `disabled` reason, `danger`; the menu is teleported to
    `<body>` so a scrolling table never cuts it off, which also lets its forms sit inside a row that is itself in a
    form, and keeps the row's Alpine scope). A `hide` (md/lg/xl/2xl) on a column's `th` and its `td`s drops it
    below that width. On phones (below `sm`) each row is a card: the `primary` cell is its title, the others
    show their `label`, the `actions` cell sits top right. Still too wide, it scrolls sideways with a shadow
    on the cut-off edge; `scroll` caps it at the screen's height so the header stays put and the scrollbar
    stays in view; `sticky-first` pins the first column. Needs Alpine ≥ 3.9 (`x-teleport`).
- **Dialogs — never the browser's own `alert()` / `confirm()` / `prompt()`** (`resources/views/workbench/dialogs.blade.php`, included by
  `<x-workbench-layout>` with `<x-confirm-modal>`, `<x-alert-modal>`, `<x-input-modal>`). Asking before a form is sent: `data-confirm="Delete this?"`
  on the `<form>`, or on the submit button that needs it, plus optional `data-confirm-title` and `data-confirm-button` (the red button's label).
  From a script (promises): `await window.uwConfirm(msg, {title, button})` → true/false, `await window.uwAlert(msg, {title})`,
  `await window.uwPrompt(msg, {title, placeholder, value, required, button})` → the text or null. Alpine can dispatch the window events directly:
  `confirm-action` ({title, message, confirmLabel, callback, onCancel, loading}), `alert-action`, `input-action`. The dialogs sit above the
  page-loading overlay (z-70); `page-loading-end` dismisses that overlay. `tests/DialogsTest` fails any view that calls a native dialog.
- **Dirty forms** (`resources/views/workbench/dirty-forms.blade.php`, included by `<x-workbench-layout>`):
  a `<form data-dirty-form>` starts with its Save (submit) buttons disabled; any change enables them (changing
  it back by hand disables them again). Its **Cancel is always enabled** and returns to the previous state: on a
  full-page form, with changes it puts every field back as loaded (`data-dirty-form="reload"`: reloads, for
  forms whose rows Alpine adds/removes), with none it goes back to the page the person came from (else to the
  Cancel's `data-href` / the form's `data-dirty-back`); an inline form's Cancel (`data-dirty-cancel="collapse"`
  plus its own `@click` that hides the form) puts the fields back and lets that click collapse it. Cancel is the
  form's `[data-dirty-cancel]` button, else a plain-text one is added before the first Save (spaced from it
  unless the container has a gap or Save a margin). Buttons that submit another form (`form="…"`) and
  `data-dirty-ignore` ones are left alone; a form with no Save hides its Cancel. Alpine state that isn't a plain
  field resets itself on `@dirty-reset.window` (`$event.detail.form.contains($el)`). After validation errors forms
  start enabled. `window.uwDirtyForms.init(form)` for forms added later. Opt in only forms that edit existing values.
  - **Create pages' Cancel**: `<a data-back href="…">` goes back to the page the person came from (same site,
    another page), else follows its href.
- **Breadcrumbs** (`<x-breadcrumbs>`): the first crumb is Home (the dashboard), or `config('shared-ui.breadcrumb_home')`
  (`label`, `url`) when an app sets it for a section with its own home page. The link just above the current page goes *back* (keeping a filtered
  list's state) only when the previous page is that link; otherwise (e.g. after a form posted and redirected
  here) it's followed normally.
- `resources/views/layouts/` — app, guest, navigation, public layouts (the
  original top-nav shell; kept for apps that haven't moved to the workbench layout)
- `resources/views/components/` — all shared Blade components
- **Addresses are looked up, not typed** — `<x-address-lookup>` (Google Places API (New) autocomplete,
  US/Canada; needs `GOOGLE_MAPS_API_KEY` → `config('shared-ui.google_maps_key')`, a browser key with the
  Maps JavaScript API + Places API (New), restricted to the apps' domains). Picking a suggestion fills
  `{prefix}street/city/state/zip/country`, and with `place-id` `{prefix}place_id` (present = verified),
  with `coordinates` `latitude`/`longitude`; apt/suite (`street2`) stays free text; "Can't find it? Enter
  it manually" types it in (no place id → shown "Entered manually — not verified"). In a form it renders
  its own named inputs from `:values` (keyed street, street2, …); in an Alpine row, `target="row"` reads
  and writes that object and renders no names. The script (`window.uwAddressLookup`, Google loaded on the
  first search) is pushed once to `@stack('scripts')`. `<x-address-fields>` uses it whenever a key is set
  (same field names), so every app's address forms look addresses up. No key = plain fields.
- `resources/css/app.css` — base styles, FontAwesome, table utilities
- `tailwind.config.js` — shared color palette, fonts and type scale (no imports — apps handle
  those); apps spread `sharedConfig.plugins` into their own `plugins` (it sizes unsized text)
- `src/ErrorTracking/` — captures uncaught exceptions to an `error_logs` table,
  emails an alert, and renders formatted error pages (with a back button) for
  500/403/404. `HardAbendRecorder::register($exceptions)` is called from each
  app's `bootstrap/app.php` inside `withExceptions()` — nothing else to wire
  up per app. Config: `config/shared-ui.php` (`error_alert_email`,
  overridable per app via `ERROR_ALERT_EMAIL`). Migration auto-loads via
  `loadMigrationsFrom` — no publish step needed, just `php artisan migrate` in
  the consuming app.
  - **500** (genuine unhandled crash): recorded + emailed (as before), custom
    page shown — except when `APP_DEBUG=true`, where Laravel's normal debug
    trace still shows so local dev isn't hampered.
  - **Handled** (the app caught an exception and passed it to `report()` /
    `rescue()`, then carried on): recorded with `handled = true` and no
    status code, emailed as "Handled error" — not a 500. Detected by the
    global `report()` helper being on the call stack.
  - **403**: recorded + emailed (Laravel's default reportable() hook never
    sees 403/404/etc. — they're Symfony `HttpException` subclasses, which are
    in `Handler::$internalDontReport` — so this is recorded explicitly in the
    `render()` callback instead), custom page shown. Exception: an anonymous
    (no logged-in user) 403 from Laravel's storage-serving route
    (`storage.*` named route) is NOT recorded/emailed — that route 403s any
    unsigned request before checking file existence, so bots probing for
    exposed `.env`/`.git` files trigger it constantly, and only on
    non-production environments (prod gets a plain 404 there instead, per
    Laravel's own `ServeFile::isProduction` check — so this noise shows up on
    dev/stage specifically). An authenticated user hitting it is still a real
    signal and is recorded/emailed as usual.
  - **404**: custom page always shown, but only recorded + emailed if the
    request has a logged-in user. Anonymous 404 traffic (bots, scanners, dead
    links) is high-volume noise; a 404 hit by an authenticated user usually
    means a real broken internal link, so that's worth flagging.
  - JSON/API requests (`Accept: application/json` or an `api/*` path) are
    left alone — they keep whatever JSON error response the app already
    produces; only browser page loads get the formatted views.
  - Views: `resources/views/errors/_page.blade.php` (shared shell, no Vite
    dependency — self-contained inline CSS so it still renders even if the
    app's asset build is broken) plus thin `404.blade.php`, `403.blade.php`,
    `hard-abend.blade.php` wrappers.
- `src/FeatureApi/VerifyFeatureApiKey.php` — route middleware alias
  `feature-api`, for an app's **Feature API**: the endpoints the account app's
  App Features pages read the app's data from, server to server. Requires
  `X-Api-Key` to equal `config('shared-ui.feature_api_key')` (`FEATURE_API_KEY`
  in the app's .env; New App Setup writes it, and stores the same value as the
  app's Feature API Key in the account app). No key set = every request gets
  a JSON 401. The key lives in the package's config, so apps that publish
  their own `config/shared-ui.php` still get it (Laravel merges top-level keys).

- `src/Mail/WorkbenchMailTransport.php` — the **`workbench` mail driver** (`MAIL_MAILER=workbench`; registered with
  `Mail::extend` and added to `mail.mailers` by the service provider, so apps' own `config/mail.php` needn't list it):
  every email goes out through the account app's mail relay (`POST <sso.base_url>/api/mail`) with a client-credentials
  token (`Workbench\ClientToken`, scope `mail` when `SSO_SCOPES` is set), so apps hold no mail provider settings. Sends
  to/cc/bcc addresses (not names), the from name, reply-to, subject, HTML/text bodies and attachments (base64); the
  account app sends from its own address. Several reply-to addresses go as `reply_to` (the first, for an older relay) and `reply_to_all` ([{email, name}], the account app ≥ v1.04.30). A refusal or outage throws `TransportException`. **Replies back to the app**: a
  Mailable that sets the header `WorkbenchMailTransport::REPLY_TAG_HEADER` (`X-Workbench-Reply-Tag`, letters and digits — e.g.
  a token naming what the email is about) is sent with `reply_tag`; the relay makes the reply-to `<inbox>+<app key>.<tag>@<reply
  domain>` (Admin → Settings → Email → Replies) and, when a reply arrives, posts it to the app's
  `POST /api/features/inbound-mail` (feature-api) with the tag. The app never touches Postmark. A Mailable may also set `WorkbenchMailTransport::FROM_ADDRESS_HEADER` (`X-Workbench-From-Address`) to send from another address; the relay accepts it only for an allowed domain.
- `src/Workbench/ClientToken.php` — client-credentials tokens for the account app's server-to-server APIs (config/sso.php),
  cached per scope; `Directory` and the mail driver use it.
- `src/Workbench/` — what client apps are built on (the template uses all of it;
  existing apps can adopt it piece by piece). The account app (the portal) doesn't use it.
  - `Workbench` (`workbench()` helper, a scoped binding): the signed-in user's
    organization context, kept in the session from the account app's `/api/user`
    at SSO sign-in (`Workbench::fromSsoUser`): organization, the person's contact there (`contactId()` — what
    apps key people by — and `contactType()`/`relationship()`, `isWorkforce()` from the account app's `is_workforce`,
    `customerIds()`/`vendorIds()`), role,
    personas, units (`unitScopeIds()`/`canSeeUnit()`: their units and those below), visible locations, permissions (`can()`; `canEverywhere()`: ones a Super Admin gave them in every organization — the account app's `everywhere_permissions` — or they're a Super Admin; `grantedEverywhere()`: only the ones given them in every organization, Super Admin or not — for permissions declared `'everywhere_only' => true` in config/workbench.php, e.g. the app's own Admin Mode, which organizations' owners never get and whose gate uses it), app settings,
    **Admin Mode**: the account app's `is_admin` only makes a Super Admin *eligible* (`isAdminEligible()`). `isAdmin()` — and so `isOwner()`,
    `can()` and `canEverywhere()` — is true only while Admin Mode is on in this app's session (`adminMode()`, `setAdminMode()`;
    session key `Workbench::ADMIN_MODE_KEY`): **off at every sign-in**, whatever it was in the account app, and switched from the user menu
    (**Enter / Exit Admin Mode**, POST `workbench.admin-mode` → `AdminModeController`, apps with a `config/workbench.php`), which also shows the
    red Admin Mode bar (`workbench/mode-banners`). Check `workbench()->isAdmin()` in app code, never the local `users.is_admin` column. Also the user's and organization's pictures (`avatarUrl()` / `organizationAvatarUrl()`,
    which the top bar shows — the user's only when the app's user model has no `avatar_url`).
  - `EnsureWorkbenchContext` (alias `workbench`; apps append it to `web`): a
    signed-in session without a context — or with one from before it carried `contact_id` (`isCurrent()`) —
    goes back through SSO.
  - `Concerns\BelongsToOrganization` / `Concerns\ScopedToLocations`: model traits
    that fill in and filter `organization_id`, and limit location data to the
    locations the user may see.
  - `Directory`: the account app's `/api/customers|vendors|locations|people|members|personas|units`,
    with a cached client-credentials token (needs the app's `config/sso.php`). `people()` / `person($contactId)` are
    the organization's contacts, with or without a login (`id` = contact id, `user_id` = login or null);
    `members()` only those who sign in, by user id (with `contact_id`).
  - `OrganizationMenu::current` for `shared-ui.organization` (name, avatar, role pill, Switch).
  - For apps with a `config/workbench.php` manifest: a gate per key in its
    `permissions`, `GET /api/features/permissions` (feature-api) — the declared
    permissions (`Workbench::declaredPermissions()`: key, label, description,
    default) and contact types (`contact_types`, `Workbench::declaredContactTypes()`: key, label,
    description, workforce), shares (`provides`, `Workbench::declaredShares()`) and uses (`uses`,
    `Workbench::declaredUses()`) for the account app to sync — and `POST /api/features/directory-changed`
    (feature-api) to flush the directory cache when the account app says something changed — then it fires
    `Workbench\DirectoryChanged` (`organizationId`, `changed`: customers | vendors | locations | members | people; ≥ 1.9.7)
    for apps that act on a change (Genesys pushes changed customers to QuickBooks); there's no signed-in organization,
    and a notice can be missed, so pair it with a scheduled check — and
    `POST /api/features/user-removed` (feature-api, `{user_id}` = the account app's user id) — a login was
    deleted or removed, so `SignOutRemovedUser` signs them out: the users with that `sso_id` lose their
    sessions (database driver only), remember token and `sso_*` tokens; the row stays. Apps without the
    manifest (Measure) register `UserRemovedController` on their own route.
  - **App Connections** — apps share data with each other through the account app (the broker), never
    holding each other's keys:
    - Declared in `config/workbench.php`: `provides` — `share-key => [label, description, endpoint]`
      (endpoint a path under `/api/features/`), and `uses` — `"<provider app key>.<share key>" => [reason]`.
      Keys: `/^[a-z][a-z0-9-]{0,63}$/`; bad entries are skipped and logged. Both go out as `provides` / `uses`
      on `/api/features/permissions`, so the account app's **Sync from app** records them; an admin approves
      each use there (Admin → Connections).
    - **Subscriber**: `Connections` (singleton) — `get($provider, $share, $query = [], $organizationId = null)`
      returns the provider's JSON or null, `available(...)`. It asks the account app for a 10-minute
      connection token (`POST /api/connections/token`, client credentials with scope `connections` —
      add `connections` to `SSO_SCOPES` for a restricted client), cached until shortly before it expires,
      then calls the provider directly (`Authorization: Bearer`, `organization_id` added). Answers are cached
      `config('workbench.connections_cache_seconds', 300)`; the last good one is kept a week and returned
      when the provider or the account app fails (a warning is logged). 401 from the account app → new
      client token, once; 401 from the provider → new connection token, once; 403/404 from the account app
      (not approved, unknown share) → null, remembered 60 s. No SSO configured → null, nothing called.
      `refusal($provider, $share, $organizationId = null)` (≥ 1.9.1) says **why** it isn't available — the account app's own
      message, remembered with the refusal for 60 s — or null when it is: for telling an owner or admin, never everyone.
      **Writes** (≥ 1.9.6): `post($provider, $share, $path = '', $data = [], $organizationId = null)` / `put(...)` — to the
      provider's endpoint plus `$path`, with `organization_id` added — return the provider's raw `Response`, never cached
      (read 2xx JSON, show 422 errors as they are); a 401 from the provider → a new connection token, once. The account
      app's refusal throws `ConnectionRefused` (its message) and no SSO throws `ConnectionException` — no fallback for writes.
      A successful write moves that share's cache generation on (per organization), so the next `get()` asks the provider again.
    - **Provider**: route middleware `workbench.share:<share key>` (`FeatureApi\VerifyConnectionToken`):
      accepts this app's Feature API key (`X-Api-Key`, the account app's App Features) or a connection
      token — an RS256 JWT checked with the account app's public key (`GET /api/connections/public-key`,
      cached a day, fetched again once on a bad signature in case it rotated): `iss` = `sso.base_url`,
      `aud` = `sso.client_id`, `share` = the middleware's, `org` = the request's `organization_id`, `exp`
      (30 s leeway). The caller is on the request as `workbench.connection` (`app`, `share`,
      `organization_id`, `jti`, and `person` from a person token); anything else is a 401. Needs `firebase/php-jwt` (^6.10 or ^7).
    - **Acting as one person** (≥ 1.9.0) — for a share that does what the person could do there themselves (Timetracker's
      `my-clock`: clock them in): the same declarations and the same admin approval.
      - **Subscriber**: `PersonConnections` (singleton) — `get($user, $provider, $share, $path = '', $query = [])` /
        `post($user, $provider, $share, $path, $data)` → the provider's raw `Response` (never cached; show its 422 errors
        as they are). It asks the account app for a **person connection token** with the person's own sign-in
        (`POST /api/connections/person-token` through `AccountApi`) for `workbench()`'s organization, cached per person
        until shortly before it expires; a 401 from the provider → a new one, once. The account app's refusal (not
        approved, not a member, no access to the provider app) throws `PersonConnectionRefused` with its message;
        no SSO → `ConnectionException`; a sign-in that can't be refreshed → `SignInAgain`.
      - **Provider**: `->middleware(['workbench.share:<key>', 'workbench.person'])` (`FeatureApi\ActAsPerson`): requires the
        token's `person` claim (403 without — an organization-level token or the account app's key is nobody) and, for the
        request only, sets `workbench()` from it (`Workbench::fromSsoUser`: contact, type, role, personas, units, visible
        locations, this app's permissions and settings; never Admin Mode) and the default guard's user — their local
        user by `sso_id`, else an unsaved one with `sso_id` and name (don't store its `id`). So the app's own services,
        gates, `can:` middleware and scopes work as on a page. Nothing is persisted (API routes have no session).
  - **The account app as the signed-in person** — `AccountApi::for($user)->get/patch/post('path')` (paths under `/api/`):
    their own `sso_access_token`, refreshed with `sso_refresh_token` when expired or refused (401) once; `AccountApi::refresh($user)`
    (also what an app's `sso:refresh-tokens` can call). When there's no token that works it throws `SignInAgain`, which renders a
    redirect back through SSO (`sso.redirect`, silent while they're signed in there) and returns to the page. No SSO → `ConnectionException`.

- **Portals** — with `config('shared-ui.portal')` (`WORKBENCH_PORTAL=true`, written by New App Setup for a portal) the provider adds
  **Company Info** (`/portal/company`, `portal.company`, under the Manage branding permission: name, address, phone, email, website, tax/registration number and a document footer — saved per owner in the account app, which starts them as its organization's name and address; apps read them for quotes and other documents with `workbench()->portalCompany()`, the owner's whose portal this visit is, customers included), **Customers** (`/portal/customers`, laid out like the account app's Client Hub list: the owner's own account-app Customers, searchable and paged, each in the portal / invited / neither — invite, resend, withdraw, remove from the portal, or delete the customer altogether (from the list or its edit page); **New Customer** (`/portal/customers/new`) adds one to that account-app list; a customer's name opens **Edit Customer** (`/portal/customers/{id}/edit`: name and primary contact; a contact who can sign in to the owner's organization is read-only there); invited ones show on the Customer's page in the account app) and **Branding** (title, icons and a colour palette picked from presets — the account app owns them), **Portal Access** (`/portal/access`, `portal.access`, the customers permission: who can use the portal — only those invited, or all of the owner's Customers) to the menu and routes `/portal/customers`, `/portal/branding` (`portal.*`; each screen is gated by its permission — `portal.manage_customers` / `portal.manage_branding`, `workbench()->canManagePortalCustomers()` / `canManagePortalBranding()`: a member of an owner organization who holds it, owners of the organization always; never a customer organization. Declared with the app's own permissions so Sync from app keeps them) — `Workbench\Portal\PortalController`, calling the account app's `/api/portal` with the signed-in
  user's `sso_access_token`. `workbench()->portal()` / `portalRole()` (owner|customer) / `isPortalOwner()` / `isPortalCustomer()` /
  `portalBrand()` come from `/api/user`'s `portal`, for a portal and for the apps in it. One portal app is shared by many owner
  organizations: `portalOwnerId()` / `portalOwnerName()` say whose portal this visit is (an owner's own organization; for a
  customer, the owner whose tile it opened), and `portalBrand()` is that owner's look. Key the portal's own data by
  `portalOwnerId()` and never show one owner's customers, data or branding to another.
  A Super Admin who opened the portal from the account app's Admin → Portals is seen as that owner's owner (`portalAsOwner()`
  true — the account app's `portal.as_owner`): like an impersonation, **not** Admin Mode. The layouts show an amber "viewing as
  owner" bar (`workbench/mode-banners`, included above `@stack('banners')`) with **Stop viewing as owner** back to the account app.
  `portalOwnerId()` is null for a portal that has no owner — handle it.
  In a portal the bottom of the menu is **Unique Workbench** (`workbench/help-link`), not Help & Support: it and the bar's way out use
  `workbench()->workbenchUrl()` (the SSO URL), never `shared-ui.portal_url` — an app may repoint that for a section of its own, so a
  portal's module can't hijack the way back to the workbench.

- **App groups (a package's home app)** — in the account app a package can name one app its home; the package's other apps lose their
  home-page tile and are reached through it. `/api/user`'s `app_group` (`workbench()->appGroup()`: `package`, `role` home|member, `home`,
  `members`, each app `{id, key, name, url, icon_url}` — `url` signs in) tells each app. `workbench()->returnLink()` is the "← Return to …"
  at the top of the menu, the phone drawer and the user menu: in a **member** app it's **Return to <home app>** (and the user menu keeps a
  **Unique Workbench** link, `workbenchUrl()`); everywhere else it's Return to Workbench (`portal_url`, hidden in a portal). The **home**
  app offers its members: `<x-package-apps />` (tiles, nothing elsewhere) or `...workbench()->groupMenuItems()` in a menu
  (heading + one link per app); `isGroupHome()` / `isGroupMember()` / `groupHome()` / `appGroupMembers()`. Apps pick it up at sign-in.

## Rules
- No app-*specific* logic here — logic must be generic enough to apply to every
  consuming app (not "how account.uniqueworkbench.com handles X")
- No imports in tailwind.config.js (apps handle their own node_modules)
- Changes here affect ALL apps — test in account/ after any change
- Tests: `composer test` (Orchestra Testbench, in-memory SQLite, `tests/`); the package has no lock file
- After view/CSS changes, apps may need: php artisan view:clear
- After backend changes (migrations, config), apps need: composer update
  uniqueworkbench/shared-ui && php artisan migrate
- **Releasing:** apps require `"*"`, so they get the latest `vX.Y.Z` tag. Bump
  `"version"` in composer.json to match *before* tagging — Composer ignores a
  tag whose composer.json version differs. Each app's `push.sh` checks GitHub
  for the latest tag and updates its composer.lock when there's a newer one.

- **Portal chrome & colours** — in a portal (`config('shared-ui.portal')`) the layouts hide the organization switcher and Return to Workbench, and the owner's title is shown in full: no `truncate` (`data-portal-title`), the desktop top bar's brand box is `lg:min-w-[15rem]` (the sidebar's width) and grows with the title instead of the fixed `lg:w-60` other apps keep, and in the narrow phone header and drawer it wraps. `workbench/theme.blade.php` (in `<head>`) sets the top bar / left menu colours (`.uw-chrome-top` / `-side`, zinc-900 by default) and, from the owner's palette, `--bt-primary-50…900` ("r g b"); `tailwind.config.js` reads those variables for `bt_primary`, so apps must rebuild their CSS after updating.
