# Pelican API map (MC-01)

Verified against the **Pelican Panel `v1.0.0` tag** (cloned from `github.com/pelican-dev/panel`, file paths below are relative to that repo) and the plugin docs at `pelican.dev/docs/panel/advanced/plugins`. Nothing here was run: PHP, Composer and Docker are not available in the dev environment. Anything not read in source is marked **UNVERIFIED** with the chosen fallback.

## 0. Stack versions (from `composer.lock` / `composer.json`)

| Package | Version | Consequence |
|---|---|---|
| PHP | `^8.4 \|\| ^8.5` | Plugin code may use PHP 8.4 features; CI uses 8.4. |
| laravel/framework | v13.46.0 | |
| filament/filament | **v5.12.5** | The plan says "Filament 4". Real 1.0.0 ships Filament **5** (Schemas API, `protected string $view` non-static). Code written for the v4 API is compatible for what MC-01 uses. |
| livewire/livewire | v4.4.12 | |
| lcobucci/jwt | 5.7.0 (direct dependency) | See section 12. |
| pestphp/pest | ^4.7 (+ livewire and faker plugins) | See section 11. |
| larastan/larastan | ^3.10 | PHPStan level 6 in Pelican itself. |
| sebastian/diff | 7.0.1 | Available for plan diffs. |

## 1. Plugin loader behaviour (`app/Services/Helpers/PluginService.php`, `app/Models/Plugin.php`)

- Plugin folder: `plugins/<id>/` (`plugin_path($id, ...$parts)` helper). Folder name must equal `plugin.json` `id` (lower-cased), else the plugin is shown as errored.
- `plugin.json`: required `id, name, author, category, namespace, class`; optional `version, description, url, update_url, panels, panel_version, api_version, composer_packages`; internal `meta.{status,status_message,load_order}` (omit before publishing). `panels` is an array of panel ids or a comma string.
- `SUPPORTED_API_VERSION = 1`. `panel_version: "^1.0.0"` means `>=1.0.0 <2.0.0`.
- **PSR-4:** `"<namespace>\\"` is mapped to `plugins/<id>/src/` automatically. Also `Database\Factories\` → `database/Factories/` (note capital F; this plugin uses lower-case `database/factories/`, which only matters on case-sensitive filesystems, see "Deviations") and `Database\Seeders\` → `database/Seeders/`.
- **Config:** `plugins/<id>/config/<id>.php` is `require`d and stored with `config()->set('<id>', ...)`. Read as `config('minepilot.<key>')`. No `mergeConfigFrom` needed. Because it is `require`d at runtime (not part of `config:cache`), `env()` inside it only works while the `.env` file is loaded or the variable is a real process env var. **UNVERIFIED** whether Pelican ever runs `config:cache` in production; `EnvironmentWriterTrait::writeToEnvironment()` calls `config:clear` itself, which suggests it does not.
- **Translations:** `plugins/<id>/lang/` is registered as translator namespace `<id>` → `trans('minepilot::chat.page.title')` reads `lang/en/chat.php`. Only `language`-category plugins register without a namespace.
- **Views:** `plugins/<id>/resources/views` is registered as view namespace `<id>` → `view('minepilot::livewire.status-pill')`.
- **Migrations:** `plugins/<id>/database/migrations` is added to the migrator; run on install, rolled back (`reset`) on uninstall.
- **Seeder:** class `\Database\Seeders\{Studly(plugin name)}Seeder` → for name "MinePilot" that is `Database\Seeders\MinePilotSeeder` in `database/Seeders/` (**plural**; the docs and the plan say `database/Seeder/` singular, which would not be autoloaded). MC-11 must use `database/Seeders/MinePilotSeeder.php` with namespace `Database\Seeders`.
- **Service providers:** *every* file in `src/Providers/` (recursive) is registered as `<namespace>\Providers\<relative name>` if it is a `ServiceProvider` subclass. There is no manual registration. This includes a `RouteServiceProvider`.
- **Artisan commands:** every class in `src/Console/Commands/` that extends `Illuminate\Console\Command`.
- **Panel plugin:** `class` + `namespace` give `\MinePilot\MinePilotPlugin`, instantiated as `new $class()` (**no constructor arguments**) and passed to `$panel->plugin(...)` for each panel allowed by `panels`. Must implement `Filament\Contracts\Plugin` (`getId(): string`, `register(Panel): void`, `boot(Panel): void`).
- **Tests:** `PluginService::loadPlugins()` and `loadPanelPlugins()` both return immediately when `runningUnitTests()` is true. Plugin tests must wire the plugin themselves (see section 11).
- **Update feed** (`update_url`): JSON keyed by panel version with `*` wildcard; each entry needs `version` and `download_url`, and may contain `sha256` (verified when present, rejected when present but invalid).

## 2. `HasPluginSettings` (verified)

`App\Contracts\Plugins\HasPluginSettings`:

```php
public function getSettingsFormData(): array;          // array<string, mixed>
public function getSettingsForm(): array;              // Filament\Schemas\Components\Component[]
public function saveSettings(array $data): void;
```

`App\Traits\EnvironmentWriterTrait::writeToEnvironment(array $values = []): void` writes `.env` via `Env::writeVariables(...)` and runs `config:clear`. Both exist, so `MinePilotPlugin` implements the interface as planned.

## 3. Pages, resources and Livewire

- Panel ids: `admin`, `app` (server list), `server` (tenant = `App\Models\Server`, tenant slug attribute `uuid_short`; `->tenant(Server::class, 'uuid_short')` in `app/Providers/Filament/ServerPanelProvider.php`).
- `discoverPages(in, for)` / `discoverResources(in, for)` exactly as in plan section 5. Folder pattern `src/Filament/<Panel>/Pages`. **UNVERIFIED:** whether Filament ignores a non-existent `in` directory (the official plugin docs use the same pattern for all panels, so it must).
- Pelican's own server pages extend `Filament\Pages\Page`; the access trait `App\Traits\Filament\BlockAccessInConflict` (`canAccess()` returns false when `$server->isInConflictState()`: installing, suspended, restoring a backup, transferring, node maintenance) is reusable and `AiAssistant` uses it.
- Icons are strings such as `'tabler-robot'` (exists in `App\Enums\TablerIcon::Robot`).
- **Livewire components from a plugin:** the plugin docs do not cover this. Pelican registers its own with `Livewire::component('filament-passkeys', Passkeys::class)` (`FilamentServiceProvider`), so MinePilot does the same in `MinePilotServiceProvider::boot()`: `Livewire::component('minepilot-status-pill', StatusPill::class)`. Components are rendered with `@livewire('minepilot-status-pill')`. For pages, Filament renders Livewire page classes itself. **UNVERIFIED at runtime** (no panel available): component alias resolution and Livewire 4 class-based component support.
- **Routes from a plugin:** a class in `src/Providers/` extending `Illuminate\Support\ServiceProvider`/`RouteServiceProvider` is auto-registered. Use `$this->routes(fn () => Route::middleware(['web', 'auth.session'])->prefix('minepilot')->group(plugin_path('minepilot', 'routes/web.php')))` (pattern from the plugin docs and `app/Providers/RouteServiceProvider.php`). Pelican's session auth middleware alias is `auth.session` (used for `routes/base.php`). No route files exist yet; MC-23/MC-25 add `src/Providers/RouteServiceProvider.php` and `routes/web.php`. The route group must also resolve the server from the user's access, never from input (plan rule 9.3).

## 4. Render hooks (`Filament\View\PanelsRenderHook`, filament v5.12.5)

Available constants include (all `panels::...`): `TOPBAR_START`, `TOPBAR_END`, `TOPBAR_BEFORE`, `TOPBAR_AFTER`, `TOPBAR_LOGO_BEFORE/AFTER`, `GLOBAL_SEARCH_BEFORE/AFTER/START/END`, `USER_MENU_BEFORE/AFTER`, `TENANT_MENU_BEFORE/AFTER`, `SIDEBAR_START`, `SIDEBAR_NAV_START`, `SIDEBAR_NAV_END`, `SIDEBAR_FOOTER`, `SIDEBAR_LOGO_BEFORE/AFTER`, `CONTENT_BEFORE/START/END/AFTER`, `PAGE_START/END`, `PAGE_HEADER_ACTIONS_BEFORE/AFTER`, `BODY_START`, `BODY_END`, `LAYOUT_START/END`, `HEAD_*`, `SCRIPTS_*`, `STYLES_*`, `FOOTER`. Pelican adds `App\Enums\CustomRenderHooks::{FooterStart, FooterEnd}`.

**Finding that affects MC-25:** Pelican's base panel sets `->topbar(fn () => ...)` which is true only when the user's `TopNavigation` customization is `topbar` or `mixed`. The default (`config('panel.filament.default-navigation', 'sidebar')`) is `sidebar`, so **the top bar is not rendered by default** and a pill on `TOPBAR_END` is invisible for most users. MC-01 registers the pill on `TOPBAR_END` as planned. **Fallback for MC-25:** additionally show it in a layout that is always visible (for example `SIDEBAR_NAV_START`/`SIDEBAR_FOOTER`, or `PAGE_START` on every server page) and avoid rendering it twice in `mixed` mode, or accept the navigation badge only (plan fallback).

Pelican itself registers server-panel hooks through the plugin's `register(Panel)` via `$panel->renderHook(...)` and uses `Blade::render('@livewire(...)')` (`ServerPanelProvider`, `BODY_END`), which is the pattern MinePilot copies.

## 5. Daemon (Wings) access: classes and methods per `ServerGateway` method

All repositories live in `App\Repositories\Daemon\`, extend `DaemonRepository`, and are used as `(new DaemonFileRepository())->setServer($server)` or via the container with `->setServer($server)`. Paths are passed as given; Wings roots them in the container. Pelican only treats `FileSizeTooLargeException` (`App\Exceptions\Http\Server\FileSizeTooLargeException`), `FileExistsException` and `FileNotEditableException` (`App\Exceptions\Repository\*`) specially; everything else surfaces as `Illuminate\Http\Client\RequestException` / `ConnectionException`.

| `ServerGateway` method | Pelican call (exact) | Notes |
|---|---|---|
| `readFile(Server, path)` | `DaemonFileRepository::getContent(string $path, ?int $notLargerThan = null): string` → `GET /api/servers/{uuid}/files/contents` | `$notLargerThan` aborts the transfer early with `FileSizeTooLargeException`; use `max_file_read_bytes`. Panel editor limit is `config('panel.files.max_edit_size')` (4 MiB). |
| `listDirectory(Server, path)` | `getDirectory(string $path): array` → `GET .../files/list-directory?directory=` | Each entry: `name, created, modified, mode, mode_bits, size, directory (bool), file (bool), symlink (bool), mime`. May return `['error' => ...]`. |
| `fileExists(Server, path)` | No dedicated call. List the parent with `getDirectory` and look for the name. | `search(string $searchTerm, ?string $directory): array` also exists (`GET .../files/search`). |
| `resources(Server)` | `DaemonServerRepository::getDetails(int $timeout = 1): array` → `GET /api/servers/{uuid}` (returns `state`, `utilization`, ...); `getState(): ?ContainerStatus` for state only. `getDetails` returns `['state' => 'missing']` when the daemon does not answer; `getDetailsIfAnswered()` returns null instead. | `Server::retrieveStatus(): ContainerStatus` is a 15 s cache around `getState()`. |
| `listBackups(Server)` | **No daemon call.** Backups are DB rows: `$server->backups()` (`App\Models\Backup`: `uuid, name, bytes, checksum, completed_at, is_successful, is_locked, status: App\Enums\BackupStatus {InProgress, Successful, Failed}`). | Use `nonFailed()` scope for counts. |
| `writeFile(Server, path, content)` | `DaemonFileRepository::putContent(string $path, string $content): Response` → `POST .../files/write?file=` | |
| `createDirectory(Server, parent, name)` | `createDirectory(string $name, string $path): Response` | **Argument order is (name, path).** Throws `FileExistsException` on HTTP 400. |
| `deleteFiles(Server, root, names)` | `deleteFiles(?string $root, array $files): Response` | `$files` = list of names relative to `$root`. |
| `renameFile(Server, root, from, to)` | `renameFiles(?string $root, array $files): Response` with `$files = [['from' => $from, 'to' => $to]]` | Also usable as move. |
| `decompress(Server, root, file)` | `decompressFile(?string $root, string $file): Response` | 15-minute timeout built in. Compression (`compressFiles`) exists but is not needed. |
| `pullFromUrl(Server, url, directory, fileName)` | `pull(string $url, ?string $directory, array $params = []): Response`; `$params` keys: `filename`, `use_header`, `foreground` | Wings fetches the URL itself (outside `SafeHttp`); validate the URL with `SafeHttp` rules first. |
| `sendCommand(Server, command)` | `$server->send(array\|string $command)` on the **model** (`App\Models\Server::send`) → `POST /api/servers/{uuid}/commands` with `{"commands": [...]}` | `DaemonServerRepository` has no command method. A stopped server yields HTTP 502 (the client API maps this to "Server must be online"). The API controller also logs `Activity::event('server:console.command')`. |
| `power(Server, action)` | `DaemonServerRepository::power(string $action): Response`; actions `start`, `stop`, `restart`, `kill` | `SubuserPermission::fromPowerSignal()` maps them to `control.start/restart/stop` (`kill` needs `control.stop`). |
| `createBackup(Server, name)` | `App\Services\Backups\InitiateBackupService::handle(Server $server, ?string $name = null, bool $override = false): Backup`, optionally after `setIsLocked(bool)`, `setIgnoredFiles(?array)`, `setIncludeConfig(bool)` | Creates the DB row and starts the backup on the node via the backup host adapter. Throws `TooManyBackupsException` at `backup_limit` and `TooManyRequestsHttpException` when `config('backups.throttles')` is exceeded. Completion is reported later by the node: poll `Backup::status`/`completed_at`. |
| `restoreBackup(Server, backupUuid)` | There is **no single service**. Mirror `Api\Client\Servers\BackupController::restore`: require `is_null($server->status)` and `$backup->status === BackupStatus::Successful`; `ServerRestoreService::whileRestoring($backup, fn)`; `DownloadLinkService::handle(Backup, User): string`; `$server->update(['status' => ServerState::RestoringBackup])`; then `DaemonBackupRepository::restore(Backup $backup, ?string $url = null, bool $truncate = false): Response`. | Needs the acting `User` for the download link, so the gateway method needs a `User` (or the plan's signature must be extended). Flag to MC-06. |

`DaemonBackupRepository` also has `create(Backup)`, `restoreInto(...)`, `delete(Backup)`, `deleteKept(Backup)` (not needed). Activity logging: Pelican uses `App\Facades\Activity::event('server:...')`; MinePilot does not need to write to it (decision: optional, MC-09 may add).

## 6. Native permission names vs plan section 5.1

Source of truth: `App\Enums\SubuserPermission` (string values, `group.permission`). All names used in section 5.1 **exist**:

`websocket.connect`, `control.console`, `control.start`, `control.stop`, `control.restart`, `file.read`, `file.read-content`, `file.create`, `file.update`, `file.delete`, `file.archive`, `backup.create`, `backup.restore` (plus `backup.read/delete/download`).

Pelican has no separate "console read" permission: reading the console needs `websocket.connect`; log files are files (`file.read-content`). The plan maps `console_read` to `file.read-content`, which is correct.

Checking permissions: **`$user->can('file.update', $server)`** or `$user->can(SubuserPermission::FileUpdate, $server)`. `User::can()` is overridden (`app/Models/User.php`): when the argument is a `Server` and the ability is a known permission key (`Subuser::doesPermissionExist`), it calls `hasPermission()`; otherwise Laravel's normal gate. Results are cached per request in `Context`. The same call works for the custom `minepilot.*` keys once registered.

## 7. Owner vs subuser vs admin (`User::hasPermission`, `ServerPolicy::before`)

`User::hasPermission(Server $server, string $permission)` returns true, in order, for:
1. the **owner**: `$server->owner_id === $user->id` (every permission, including custom ones);
2. an **admin who may update the server**: `$user->canned('update', $server)` (root admins and admins with the `update server` role permission, subject to node restrictions `canTarget($node)`), which grants every permission, including `minepilot.*`;
3. `websocket.connect` for anyone who can `view` the server;
4. a **subuser** whose `Subuser::$permissions` array (JSON of strings such as `file.read`, `minepilot.use`) contains the key.

Detection helpers: `$user->isRootAdmin()`, `$user->isAdmin()`, `$server->owner_id`, `$server->subusers` (relation, `where('user_id', ...)`), `$user->canTarget($node)`. A read-only demo mode (`config('panel.demo')`) makes `hasPermission` false for everything except `SubuserPermission::readOnly()`; this also blocks `minepilot.*` writes, which is desirable.

**Consequence for `AccessGuard` (MC-05):** `$user->can('minepilot.file_write', $server)` already implements "owner and root admin get everything, subusers need the key", and `PermissionMap` native checks are `$user->can('<native>', $server)`. A "view-only admin" gets nothing (they only receive `websocket.connect`).

## 8. `Subuser::registerCustomPermissions` (verified signature; the plan's example call is wrong)

```php
public static function registerCustomPermissions(
    string $name,
    array $permissions,
    ?string $translationPrefix = null,
    null|string|BackedEnum $icon = null,
    ?bool $hidden = null,
): void
```

- Stored keys are `"$name.$permission"`, i.e. `minepilot.use`, `minepilot.file_read`, ... So `AiPermission::values()` must return the **short** values (`use`, `file_read`, ...), which MC-02's enum already does.
- The plan's `registerCustomPermissions('minepilot', AiPermission::values(), 'tabler-robot', false)` would pass `'tabler-robot'` as the **translation prefix**. Correct call: `('minepilot', [...], 'minepilot::permissions', 'tabler-robot', false)`.
- The subuser edit screen (`app/Filament/Server/Resources/Subusers/SubuserResource.php`) builds labels as `trans("$prefix.{$name}_title")`, `trans("$prefix.{$name}_desc")` and, per permission, `trans("$prefix.{$name}_" . str_replace('-', '_', $permission))`. With prefix `minepilot::permissions` the file `lang/en/permissions.php` needs flat keys `minepilot_title`, `minepilot_desc`, `minepilot_use`, `minepilot_file_read`, ... (done).
- Repeated calls merge permissions; call it from the service provider's `register()` (static array, no DB). Subuser permissions are validated by `Subuser::doesPermissionExist`, so a stale key cannot be saved.

## 9. Database notifications

`app/Providers/Filament/PanelProvider.php` calls `->databaseNotifications()` in the base panel, so they are enabled on **admin, app and server** panels, and the `notifications` table migration exists. `Filament\Notifications\Notification::make()->title(...)->sendToDatabase($user)` works for the section 3.2.7 notification (it is stored in the DB; Filament polls for it). Verified by source; **UNVERIFIED at runtime**.

## 10. Queue name and worker

`docker/supervisord.conf`: `php artisan queue:work --tries=3 --max-time=3600` (and the systemd unit `QueueWorkerServiceCommand` runs `queue:work --tries=3`). **No `--queue` option**, so the worker only processes the `default` queue. `minepilot.queue` therefore defaults to `default`. Consequences for MC-12/13/09:
- `--tries=3`: every MinePilot job must set `public int $tries = 1;` (and `failed()` handling) so a failed AI call is never retried automatically (plan 8.2 step 10, avoids double usage and double writes).
- `--max-time=3600` restarts the worker hourly; jobs must be short (one AI round trip) as the plan intends.
- Tests force `queue.default = sync` (`tests/TestCase.php`).

## 11. Wings version storage

Not stored in the database. `App\Models\Node::systemInformation(): array` calls `DaemonSystemRepository::getSystemInformation()` (`GET /api/system`, requires keys `architecture, cpu_count, kernel_version, os, version`) and caches it with `cache()->flexible("nodes.{id}.system_information", [30, 360], ...)`. Read the version as `$server->node->systemInformation()['version'] ?? null`; on failure the array is `['exception' => '...']` (no `version` key). `SoftwareVersionService::latestWingsVersion()` returns the newest released version. **UNVERIFIED:** exact string format of `version` (may be `v1.0.0`, `1.0.0` or `develop`); the banner code must strip a leading `v`, treat `develop`/unparsable as "unknown" (hide the banner), and compare with `version_compare`. Fallback in the plan (hide banner) applies when the node is unreachable.

## 12. Test runner

Pelican 1.0.0 uses **Pest 4** on top of PHPUnit (`phpunit.xml` suites Integration, Unit, Filament, Feature; CI runs `vendor/bin/pest tests/Unit --parallel`). Base classes: `App\Tests\TestCase` (autoloaded from `tests/` via `autoload-dev`) and `App\Tests\Integration\IntegrationTestCase` (DB truncation, seeding, `CreatesTestModels` for users/servers/subusers). Tests use `sqlite` (`DB_DATABASE=testing.sqlite`) in CI.

Because the plugin loader is disabled in tests, MinePilot's `tests/Pest.php` registers the PSR-4 maps itself, binds `MinePilot\Tests\TestCase` to `tests/Unit` and `MinePilot\Tests\FeatureTestCase` to `tests/Feature`, and the base classes register config, translator, view namespaces and the service provider. Run from a Pelican checkout with the plugin in `plugins/minepilot`:

```
vendor/bin/pest --test-directory=plugins/minepilot/tests plugins/minepilot/tests
vendor/bin/pint --test --config plugins/minepilot/pint.json plugins/minepilot/src
vendor/bin/phpstan analyse -c plugins/minepilot/phpstan.neon --memory-limit=-1
```

Pest picks up PHPUnit-style classes (`*Test.php`, `test_*` methods), so the plan's naming rule (`test_<behaviour>`) works. **UNVERIFIED:** the base-class wiring (never executed); the first real run may need small fixes in `tests/TestCase.php`/`tests/FeatureTestCase.php`. Pelican's `pint.json` uses the `laravel` preset; MinePilot uses `psr12` as the plan requires, so plugin code is not formatted like Pelican's.

## 13. JWT library for `IdTokenVerifier` (MC-04)

`lcobucci/jwt` 5.7.0 is a **direct** Pelican dependency (`composer.json`), so it may be used without `composer_packages`. It verifies signatures, issuer, audience and time constraints but does **not** fetch or parse JWKS. `firebase/php-jwt` (has `JWK::parseKeySet`) and `phpseclib/phpseclib` are present in `composer.lock` (transitive), so converting a JWK to a PEM key is possible, but relying on transitive packages is fragile. Recommended: use `lcobucci/jwt` for validation and `phpseclib/phpseclib` (or `openssl` functions) to build the RSA key from the JWK; if that is judged too brittle, declare `firebase/php-jwt` in `plugin.json` `composer_packages`.

## 14. Items not verified (summary)

| Item | Status | Fallback / decision |
|---|---|---|
| Livewire alias registration and rendering of `StatusPill` from a plugin | UNVERIFIED (no running panel) | Same pattern as Pelican's own `Livewire::component(...)`; if it fails, render with `@livewire(StatusPill::class)`. |
| `discoverPages/Resources` ignoring a missing folder | UNVERIFIED | Create empty folders (done for `src/Filament/Server/Pages`). |
| Top-bar pill visibility with default sidebar layout | Verified problem (see section 4) | MC-25 adds a second location. |
| Wings `version` string format | UNVERIFIED | Strip `v`, hide banner when unparsable. |
| `config:cache` and `env()` in the plugin config | UNVERIFIED | Document `MINEPILOT_*` as real process env vars for Docker. |
| Test base-class wiring | UNVERIFIED | Fix on first real run. |
| `php artisan p:plugin:install` end-to-end | UNVERIFIED (cannot run) | Source review only. |
