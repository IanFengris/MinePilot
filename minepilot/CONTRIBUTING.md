# Contributing to MinePilot

MinePilot is a PHP / Laravel / Filament plugin for Pelican Panel. Everything (code, comments, docs, UI text) is
in **English**, in plain language.

## Setup and checks

The plugin runs only inside a Pelican Panel 1.0.0 checkout at `<panel>/plugins/minepilot`. In this repository
the plugin is the `minepilot/` folder, so copy or link that folder there. [docs/testing.md](docs/testing.md) has
the exact commands for Pint, PHPStan and Pest.

Pest passes, but PHPStan and Pint still report issues; fixing those is a good first contribution.

## Rules

Read the maintainability rules in `MINEPILOT_PLAN.md` section 2 (repository root). In short:

- One class per file, `final` unless meant to be extended, about 200 lines per class and 30 per method.
- Every PHP file starts with the GPL header and `declare(strict_types=1);`.
- Only `ServerGateway` talks to Wings; only `src/Ai/Providers/*` talks to AI APIs; only `SafeHttp` fetches
  arbitrary URLs.
- The AI only proposes. Server changes go through plan steps.
- No hard-coded UI strings (use `lang/en`), no magic numbers (use `config/minepilot.php` or enums).
- Never log API keys, file contents, prompts or provider responses.
- Add tests. No test may call a real AI or a real Wings daemon.
- Record contract changes and deviations from the plan in `docs/decisions.md`.

How to add providers, tools, step types and sources: [docs/extending.md](docs/extending.md).

## Releases

1. Set the same version in `plugin.json`, `update.json` (including the download URL) and `CHANGELOG.md`.
2. Build the zip from the repository root: `python .github/scripts/package_release.py dist`. CI also uploads it
   as an artifact.
3. Do the manual checklist in `docs/testing.md`.
4. Publish a GitHub release `v<version>` and attach `minepilot-<version>.zip`.

## Security problems

Report them privately, see [SECURITY.md](SECURITY.md).

## Forks

If you distribute a modified version, follow `NOTICE`: keep the notice, and state clearly that it is a fork.
