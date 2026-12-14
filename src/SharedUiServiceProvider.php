<?php

namespace UniqueWorkbench\SharedUi;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;
use UniqueWorkbench\SharedUi\FeatureApi\ActAsPerson;
use UniqueWorkbench\SharedUi\FeatureApi\VerifyConnectionToken;
use UniqueWorkbench\SharedUi\FeatureApi\VerifyFeatureApiKey;
use UniqueWorkbench\SharedUi\Mail\WorkbenchMailTransport;
use UniqueWorkbench\SharedUi\Workbench\AdminModeController;
use UniqueWorkbench\SharedUi\Workbench\Connections;
use UniqueWorkbench\SharedUi\Workbench\PersonConnections;
use UniqueWorkbench\SharedUi\Workbench\Directory;
use UniqueWorkbench\SharedUi\Workbench\DirectoryChangedController;
use UniqueWorkbench\SharedUi\Workbench\EnsureWorkbenchContext;
use UniqueWorkbench\SharedUi\Workbench\UserRemovedController;
use UniqueWorkbench\SharedUi\Workbench\Portal\PortalController;
use UniqueWorkbench\SharedUi\Workbench\Workbench;

class SharedUiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/shared-ui.php', 'shared-ui');

        // Client apps' organization context (workbench()) and the account app's shared directory
        require_once __DIR__ . '/Workbench/helpers.php';
        $this->app->scoped(Workbench::class, fn ($app) => new Workbench($app['session.store']));
        $this->app->singleton(Directory::class);
        // Other apps' shared data, through connection tokens from the account app
        $this->app->singleton(Connections::class);
        $this->app->singleton(PersonConnections::class);
    }

    public function boot(): void
    {
        // Add package views to the global view finder (makes @extends('layouts.app') work)
        $this->callAfterResolving('view', function ($view) {
            $view->addLocation(__DIR__ . '/../resources/views');
        });

        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'shared-ui');
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        Blade::anonymousComponentPath(__DIR__ . '/../resources/views/components');

        // The UI kit (the standard look, built from the shared components), outside production
        $this->app->booted(function () {
            if (! $this->app->environment('production') && ! $this->app->routesAreCached()) {
                $this->app['router']->middleware(['web', 'auth'])->get('/ui-kit', fn () => view('shared-ui::ui-kit'))->name('shared-ui.ui-kit');
            }
        });

        // The `workbench` mail driver (MAIL_MAILER=workbench): email goes out through the account app's mail relay,
        // so apps need no mail provider settings. Defined here so apps' own config/mail.php needn't list it.
        Mail::extend('workbench', fn () => new WorkbenchMailTransport());
        if (! config()->has('mail.mailers.workbench')) {
            config(['mail.mailers.workbench' => ['transport' => 'workbench']]);
        }

        // Guards routes the account app's App Features read (X-Api-Key = FEATURE_API_KEY)
        $this->app['router']->aliasMiddleware('feature-api', VerifyFeatureApiKey::class);
        // Guards what the app shares with other apps (config/workbench.php `provides`): the Feature API key
        // or a connection token the account app issued for that share — `workbench.share:service-codes`
        $this->app['router']->aliasMiddleware('workbench.share', VerifyConnectionToken::class);
        // …and, after it, makes the person a person connection token acts for the signed-in user for the request
        $this->app['router']->aliasMiddleware('workbench.person', ActAsPerson::class);
        // Signed-in pages get the organization context, or go back through SSO (client apps add it to `web`)
        $this->app['router']->aliasMiddleware('workbench', EnsureWorkbenchContext::class);

        // Client apps built on the workbench (they have a config/workbench.php manifest)
        if (config()->has('workbench.audiences')) {
            // A gate per app permission, e.g. @can('schedule.publish') — an `everywhere_only` one
            // only for people given it in every organization (Workbench::grantedEverywhere)
            foreach (config('workbench.permissions', []) as $permission => $definition) {
                Gate::define($permission, is_array($definition) && ($definition['everywhere_only'] ?? false)
                    ? fn () => workbench()->grantedEverywhere($permission)
                    : fn () => workbench()->can($permission));
            }

            $this->app->booted(function () {
                if (! $this->app->routesAreCached()) {
                    // A Super Admin turns Admin Mode on or off here, from the user menu (off at every sign-in)
                    $this->app['router']->middleware(['web', 'auth', 'workbench'])
                        ->post('/workbench/admin-mode', [AdminModeController::class, 'update'])
                        ->name('workbench.admin-mode');
                    // The account app says an organization's shared directory changed: drop the cached copies
                    $this->app['router']->middleware(['api', 'feature-api', 'throttle:120,1'])
                        ->post('/api/features/directory-changed', DirectoryChangedController::class)
                        ->name('features.directory-changed');
                    // The account app says a login is gone: sign that person out here
                    $this->app['router']->middleware(['api', 'feature-api', 'throttle:120,1'])
                        ->post('/api/features/user-removed', UserRemovedController::class)
                        ->name('features.user-removed');
                    // The permissions, contact types, shares and uses the app declares, for the account app to sync
                    $this->app['router']->middleware(['api', 'feature-api', 'throttle:120,1'])
                        ->get('/api/features/permissions', fn () => [
                            'permissions' => Workbench::declaredPermissions(),
                            'contact_types' => Workbench::declaredContactTypes(),
                            'provides' => Workbench::declaredShares(),
                            'uses' => Workbench::declaredUses(),
                        ])
                        ->name('features.permissions');
                }
            });
        }

        // A portal app: its owners manage customers and branding (the account app holds the data)
        if (config('shared-ui.portal')) {
            // The portal's two permissions (the account app makes them with every portal; owners of the owning
            // organization hold both, others through a persona): one gate each, never for a customer organization
            Gate::define(Workbench::PORTAL_MANAGE_BRANDING, fn () => workbench()->canManagePortalBranding());
            Gate::define(Workbench::PORTAL_MANAGE_CUSTOMERS, fn () => workbench()->canManagePortalCustomers());
            Gate::define('portal-owner', fn () => workbench()->isPortalOwner());

            // Added once: a cached config (php artisan config:cache runs the providers first) already holds them
            $navigation = config('shared-ui.navigation', []);
            $present = array_column($navigation, 'route');
            foreach ([
                ['label' => 'Customers', 'route' => 'portal.customers', 'active' => ['portal.customers', 'portal.customers.create', 'portal.customers.edit'], 'icon' => 'fa-solid fa-handshake', 'can' => Workbench::PORTAL_MANAGE_CUSTOMERS],
                ['label' => 'Portal Access', 'route' => 'portal.access', 'icon' => 'fa-solid fa-door-open', 'can' => Workbench::PORTAL_MANAGE_CUSTOMERS],
                ['label' => 'Company Info', 'route' => 'portal.company', 'icon' => 'fa-solid fa-id-card', 'can' => Workbench::PORTAL_MANAGE_BRANDING],
                ['label' => 'Branding', 'route' => 'portal.branding', 'icon' => 'fa-solid fa-palette', 'can' => Workbench::PORTAL_MANAGE_BRANDING],
            ] as $item) {
                if (! in_array($item['route'], $present, true)) {
                    $navigation[] = $item;
                }
            }
            config(['shared-ui.navigation' => $navigation]);

            $this->app->booted(function () {
                if (! $this->app->routesAreCached()) {
                    $this->app['router']->middleware(['web', 'auth', 'workbench'])->prefix('portal')->group(function ($router) {
                        $router->middleware('can:' . Workbench::PORTAL_MANAGE_CUSTOMERS)->group(function ($router) {
                            $router->get('/access', [PortalController::class, 'access'])->name('portal.access');
                            $router->get('/customers', [PortalController::class, 'customers'])->name('portal.customers');
                            $router->get('/customers/new', [PortalController::class, 'createCustomer'])->name('portal.customers.create');
                            $router->put('/customers/access', [PortalController::class, 'saveAccess'])->name('portal.customers.access');
                            $router->post('/customers', [PortalController::class, 'storeCustomer'])->name('portal.customers.store');
                            $router->get('/customers/{customer}/edit', [PortalController::class, 'editCustomer'])->whereNumber('customer')->name('portal.customers.edit');
                            $router->put('/customers/{customer}', [PortalController::class, 'updateCustomer'])->whereNumber('customer')->name('portal.customers.update');
                            $router->post('/customers/invites', [PortalController::class, 'invite'])->name('portal.invites.store');
                            $router->post('/customers/invites/{invite}/resend', [PortalController::class, 'resend'])->name('portal.invites.resend');
                            $router->delete('/customers/invites/{invite}', [PortalController::class, 'revoke'])->name('portal.invites.destroy');
                            $router->delete('/customers/{organization}', [PortalController::class, 'removeCustomer'])->name('portal.customers.destroy');
                            $router->delete('/customers/{customer}/record', [PortalController::class, 'deleteCustomer'])->whereNumber('customer')->name('portal.customers.delete');
                        });
                        $router->middleware('can:' . Workbench::PORTAL_MANAGE_BRANDING)->group(function ($router) {
                            $router->get('/company', [PortalController::class, 'company'])->name('portal.company');
                            $router->put('/company', [PortalController::class, 'saveCompany'])->name('portal.company.update');
                            $router->get('/branding', [PortalController::class, 'branding'])->name('portal.branding');
                            $router->put('/branding', [PortalController::class, 'saveBranding'])->name('portal.branding.update');
                        });
                    });
                }
            });
        }

        $this->publishes([
            __DIR__ . '/../resources/views' => resource_path('views/vendor/shared-ui'),
        ], 'shared-ui-views');

        $this->publishes([
            __DIR__ . '/../config/shared-ui.php' => config_path('shared-ui.php'),
        ], 'shared-ui-config');
    }
}