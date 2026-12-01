# process-supervisor-laravel

Laravel control plane and installer for the Process Supervisor family.

This package sits between an application and `process-supervisor-python`. Laravel remains authoritative for product configuration, authorization and user-facing operations; Python owns only OS/process lifecycle.

```mermaid
flowchart LR
    App[Laravel application] --> LaravelPkg[process-supervisor-laravel]
    LaravelPkg --> Python[process-supervisor-python]
    LaravelPkg --> Diagnostics[Host diagnostics]
    Vue[process-supervisor-vue] -. optional semantic UI .-> App
```

## Requirements

- PHP 8.4+
- Laravel 12 or 13
- `uv` plus a Python 3.10+ interpreter for the managed engine
- Reverb only when the application wants the Reverb workload group; `laravel/reverb` is intentionally optional

The package declares `symfony/process` directly because it executes the closed Python control CLI itself rather than relying on Laravel's transitive dependency graph.

## Install

When the package is available through your Composer repository/Packagist:

```bash
composer require simone-bianco/process-supervisor-laravel
php artisan process-supervisor:install
```

Before Packagist publication you can register the GitHub repository explicitly:

```bash
composer config repositories.process-supervisor-laravel vcs https://github.com/simone-bianco/process-supervisor-laravel
composer require simone-bianco/process-supervisor-laravel:dev-main
php artisan process-supervisor:install
```

The interactive installer explains each step in English and asks before modifying application files. It can optionally:

- publish `config/process-supervisor.php`
- add missing recommended `.env` defaults
- create/synchronize the dedicated Python venv
- add root Composer post-install/post-update synchronization hooks
- install the optional Vue package with npm

The tool remains disabled by default until the host chooses to enable it.

## Commands

```text
php artisan process-supervisor:install
php artisan process-supervisor:sync-python
php artisan process-supervisor:control status
php artisan process-supervisor:control recover
php artisan process-supervisor:control start <group>
php artisan process-supervisor:control stop <group>
php artisan process-supervisor:control restart <group>
php artisan process-supervisor:control start-all
php artisan process-supervisor:control probe <group>
php artisan process-supervisor:control client
```

`process-supervisor:control` is deliberately semantic. It does not expose arbitrary command execution.

## Host contracts

Applications may replace these small contracts:

- `AvailabilityProvider`
- `TimezoneProvider`
- `ReverbPortProvider`
- `DiagnosticsSink`
- `ArtisanServiceProvider` — trusted singleton service definitions (ID, label, one Artisan command name, optional bind endpoint). Defaults to `process-supervisor.services`; never derive commands from HTTP input. Secondary `SupervisorRuntimeContext` instances do not inherit host services.

Default implementations use config/logging. Local GPT replaces them with database Settings and Laravel Diagnostics adapters.

Artisan services use the same generation, exact Job ownership, crash backoff and Stop/Restart controls as other groups. They cannot be scaled or accept arbitrary argv/environment. Bind conflicts reject Start before publishing desired state. A resident without the required workload capability must be drained/restarted before adding that kind; synchronize Python bytes first with `process-supervisor:sync-python`. Disabling preserves existing workload contracts so an engine upgrade cannot prevent shutdown. Integral JSON numbers do not count as static configuration changes.

## Python runtime

The package owns a dedicated application venv, by default under:

```text
storage/framework/process-supervisor/python-venv
```

`process-supervisor:sync-python` uses `uv`, installs/upgrades `process-supervisor-python`, verifies the import, and runs the Python `doctor` command before reporting success. Synchronization owns only the managed virtualenv; a different configured external invocation is refused before package installation. The interpreter used for installation, import, doctor and the returned bridge invocation must be identical. On POSIX, the resolver validates the executable target but preserves the absolute configured virtualenv entry rather than dereferencing its symlink to the base Python interpreter. Deployment must own and protect that path and its target. The resolver is not itself a platform-capability probe. The native Unix process backend remains a production release gate; an available interpreter alone is not supervisor readiness.

## Recovery contract

Recovery is intentionally guarded:

```mermaid
sequenceDiagram
    participant Host as Laravel authority
    participant Python as Python engine

    Host->>Host: revalidate recovery_required under control lock
    Host->>Python: disable-gate
    Python-->>Host: spawn gate disabled
    Host->>Python: best-effort desired reduction + shutdown
    Host->>Python: recover
    Python-->>Host: recovered/already_clean
    Host->>Host: re-read current availability
    Host->>Python: publish normalized desired (all groups = 0)
```

A direct recovery request against a healthy runtime is rejected instead of resetting capacity.

`start-all` performs the same guarded recovery automatically when — and only when — the runtime is recovery-required because the resident heartbeat is stale. The exact-owned resident and its process tree are terminated before the configured groups are started again. Every other recovery reason still requires an explicit recovery request.

## Optional Vue UI

```bash
npm install @simone-bianco/process-supervisor-vue
```

Until npm publication:

```bash
npm install github:simone-bianco/process-supervisor-vue
```

The Vue package is optional and contains presentation only.

## Documentation

- [`z-docs/installation.md`](z-docs/installation.md)
- [`z-docs/architecture.md`](z-docs/architecture.md)
