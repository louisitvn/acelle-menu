<?php

namespace Acelle\Menu;

use Acelle\Menu\Nav\OverrideApplier;
use Acelle\Menu\Services\MenuCatalogReader;
use Acelle\Menu\Support\PluginState;
use App\Library\Facades\Hook;
use App\Services\Nav\NavPriority;
use App\Services\Nav\NavSurface;
use Illuminate\Support\ServiceProvider as Base;

class ServiceProvider extends Base
{
    /**
     * Register the service provider.
     *
     * @return void
     */
    public function register()
    {
        // Define the constants to use in the plugin source (optional)
        defined('MENU_PLUGIN_FULL_NAME') || define('MENU_PLUGIN_FULL_NAME', 'acelle/menu');
        defined('MENU_PLUGIN_SHORT_NAME') || define('MENU_PLUGIN_SHORT_NAME', 'menu');

        // MUST be a singleton, and the applier's own class note says why: it
        // memoises both of its tables per surface, and NavBuilder::build() still
        // runs more than once on an admin page (the admin sidebar renders, then
        // the Manager reads the catalog). A fresh instance per resolution would
        // multiply two SELECTs per request by the number of builds. W1.1 removed
        // one of those builds — the suspended baseline read is gone with the
        // tombstone — but not the reason for the singleton.
        $this->app->singleton(OverrideApplier::class);

        // Same argument, applied to the class that does the heavier work: the
        // reader memoises ONE catalog build per surface+locale — it was two
        // before W1.1 — and a single node-update request resolves it twice (the
        // controller takes one, the OverrideWriter injected beside it takes
        // another). Two instances mean two NavBuilder::build() runs where one
        // will do.
        $this->app->singleton(MenuCatalogReader::class);

        // Translation file registration.
        //
        // The hook tells AppServiceProvider where the dump-clones live AND
        // makes the file editable through the admin Languages UI. Master file
        // (resources/lang/en/messages.php below) is the source — Language::dump()
        // copies it into storage/app/data/plugins/acelle/menu/lang/{locale}/
        // and AppServiceProvider then registers `menu::*` to point at
        // that data/lang folder.
        //
        // ⛔ MUST be in register() (not boot). AppServiceProvider's loop runs
        //    in its own boot phase; if the hook is added in plugin's boot()
        //    it would be invisible to that loop.
        //
        // ⛔ Do NOT also call $this->loadTranslationsFrom() in boot(). Plugin
        //    boot() runs after AppServiceProvider::boot, so the second call
        //    overrides the namespace hint and turns dump-clones into zombie
        //    files (admin UI edits stop working at runtime).
        Hook::add('add_translation_file', function () {
            return [
                'id'                      => '#acelle/menu_translation_file',
                'plugin_name'             => 'acelle/menu',
                'file_title'              => 'Translation for acelle/menu plugin',
                'translation_folder'      => storage_path('app/data/plugins/acelle/menu/lang/'),
                'translation_prefix'      => 'menu',
                'file_name'               => 'messages.php',
                'master_translation_file' => realpath(__DIR__ . '/../resources/lang/en/messages.php'),
            ];
        });
    }

    /**
     * Bootstrap the application events.
     *
     * @return void
     */
    public function boot()
    {
        /*
         * Migrations reach the database by TWO routes, and both are needed.
         *
         * The activation hook below is what the scaffold ships and what most
         * plugins in this fleet use. It fires exactly once, when an admin turns
         * the plugin on — which is correct for a first install and USELESS for
         * an upgrade: `activate_plugin_*` does not fire when an already-active
         * plugin is updated in place, so every migration shipped after the
         * first release would never run. A plugin that cannot be migrated is a
         * plugin that cannot be patched.
         *
         * loadMigrationsFrom() registers the path with the framework, so a
         * plain `php artisan migrate` during an upgrade picks up whatever is
         * new. acelle/ai, acelle/landing and acelle/messenger already do this;
         * baokim, braintree, console, ecommerce, paystack and the scaffold do
         * not, and carry the same latent defect.
         *
         * Both are kept because they cover different moments, and running a
         * migration twice is a no-op — the migrations table is the arbiter.
         */
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        Hook::on('activate_plugin_acelle/menu', function () {
            \Artisan::call('migrate', [
                '--path' => 'storage/app/plugins/acelle/menu/database/migrations',
                '--force' => true,
            ]);
        });

        // Register views path. Translations are NOT registered here — handled
        // by the `add_translation_file` hook in register() above.
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'menu');

        // `menu.active` — the gate that makes every Manager URI 404 while the
        // plugin is inactive. MUST be registered before loadRoutesFrom() below,
        // because the route group names the alias.
        //
        // The routes exist whether or not the plugin is active: an inactive
        // plugin's provider is still booted (docs/plugin/SOURCE_OF_TRUTH.md),
        // so this middleware, not the absence of a route, is what refuses.
        $this->app['router']->aliasMiddleware('menu.active', Middleware\MenuPluginActive::class);

        $this->registerNavigation();
        $this->registerAdminSidebar();

        // Register routes file (also defines the icon route used below).
        $this->loadRoutesFrom(__DIR__ . '/../routes.php');

        // Plugin icon — rendered on /rui/admin/plugins. Plugin::getIconUrl()
        // resolves via Hook::perform('icon_url_<plugin_name>'); the route is
        // declared in routes.php and serves storage/app/plugins/acelle/menu/icon.svg
        // directly. Replace icon.svg in the plugin root with your own to brand it.
        Hook::set('icon_url_acelle/menu', fn () => route('plugin.acelle.menu.icon'));

        // Rollback plugin migrations when the plugin is deleted
        Hook::on('delete_plugin_acelle/menu', function () {
            \Artisan::call('migrate:rollback', [
                '--path' => 'storage/app/plugins/acelle/menu/database/migrations',
                '--force' => true,
            ]);
        });

        // NOTE: if your plugin needs to ship CSS/JS/config files into the host
        // app's public/ or config/ folder, register them via Laravel's standard
        // $this->publishes([...], 'plugin') here. Plugin::register() runs
        // `vendor:publish --tag=plugin --force` on install, so anything tagged
        // 'plugin' is copied automatically. Most plugins do NOT need this —
        // assets can be served directly from storage/ via plugin-owned routes
        // (see routes.php for the icon-serving pattern).
    }

    /**
     * The one write seam this plugin has into the navigation.
     *
     * ONE `Hook::modify` per NavSurface case, at NavPriority::ADMIN_OVERRIDE
     * (1000) — after CORE (0) and after every structural PLUGIN contribution
     * (100), because the administrator is the tiebreaker of record: they must be
     * able to rename, hide and reorder what a plugin just inserted, and a plugin
     * that ran afterwards could undo their decision with no trace.
     *
     * Registered by looping cases() rather than naming CustomerSidebar, so the
     * three surfaces W3 adds are covered with no edit here.
     *
     * The callback is declared in THIS file on purpose. NavSource::describe()
     * attributes a contribution by reflecting the callback's defining file back
     * to an installed plugin directory, so every fault this plugin causes is
     * filed against 'acelle/menu' rather than against an anonymous closure.
     */
    private function registerNavigation(): void
    {
        // An INACTIVE plugin registers no contributor at all, and that is a
        // stronger statement than "its contributor returns the tree untouched".
        //
        // NavBuilder ATTRIBUTES every registered contributor before it runs it,
        // and NavSource::installedSlugs() answers by reading both plugin
        // registries — one of which is `select * from plugins`. So merely BEING
        // in the chain costs the build a query, whatever the callback then does.
        // Measured: with this plugin loaded but switched off, the host's own
        // `NavBuilderTest > it issues zero queries for a healthy build` failed on
        // that one query; with the plugin unloaded it passes. An inactive plugin
        // has to be invisible, so it does not join the chain.
        //
        // PluginState reads the plugin master file, never the database, so this
        // is safe to ask during boot — the database may not even be reachable
        // yet, and BUILD-SPEC §3.1's "register unconditionally" was written
        // against a DB-backed check that could not be asked this early.
        // apply() keeps its own guard regardless: this decides whether we join
        // the chain, that decides whether we act once in it.
        if (!PluginState::isActive()) {
            return;
        }

        foreach (NavSurface::cases() as $surface) {
            Hook::modify(
                $surface->hook(),
                // $surface is captured by value: a `use` of the loop variable in
                // PHP binds the value at closure creation, so each callback keeps
                // its own case rather than every one of them seeing the last.
                static fn (array $groups): array => app(OverrideApplier::class)->apply($groups, $surface),
                NavPriority::ADMIN_OVERRIDE,
            );
        }
    }

    /**
     * The admin's way in, through the untouched `admin.sidebar.groups` HTML hook.
     *
     * Design §12 keeps that hook exactly as it is — this plugin contributes a
     * rendered string like every other plugin does, and adds nothing to core to
     * make it possible. Rendered lazily inside the callback: Hook::collect()
     * calls it during the admin layout render, which is the only moment the
     * translation namespace, the route table and the fault count are all
     * available.
     */
    private function registerAdminSidebar(): void
    {
        // The same guard, and the same reason, as registerNavigation(): an
        // INACTIVE plugin has to be invisible. The host boots an inactive
        // plugin's provider and the admin layout echoes every registered
        // fragment unconditionally, so without this a switched-off Menu Manager
        // still painted "Menu Manager" and "Menu faults" — with a red fault
        // badge — into the admin sidebar, both linking at URLs its own
        // menu.active middleware then 404s, and cost six queries on every admin
        // page render. A dead entry pointing at a 404 is a worse signal than no
        // entry.
        if (!PluginState::isActive()) {
            return;
        }

        Hook::add('admin.sidebar.groups', static function (): string {
            return (string) view('menu::partials.admin_sidebar_group')->render();
        });
    }
}
