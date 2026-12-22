# Contributing to MinePilot

MinePilot is a PHP / Laravel / Filament plugin for Pelican Panel. Everything (code, comments, docs, UI text) is in **English**.

## Setup

1. Get a Pelican Panel 1.0.0 checkout and run `composer install`.
2. Clone this repository to `<panel>/plugins/minepilot`.
3. Run the checks from the panel directory:
   ```
   vendor/bin/pint --test --config plugins/minepilot/pint.json plugins/minepilot/src plugins/minepilot/config plugins/minepilot/tests
   vendor/bin/phpstan analyse -c plugins/minepilot/phpstan.neon --memory-limit=-1
   vendor/bin/pest plugins/minepilot/tests
   ```

## Rules

Read the maintainability rules in `MINEPILOT_PLAN.md` section 2. In short:

- One class per file, `final` unless meant to be extended, about 200 lines per class and 30 per method.
- Every PHP file starts with the GPL header and `declare(strict_types=1);`.
- Only `ServerGateway` talks to Wings; only `src/Ai/Providers/*` talks to AI APIs; only `SafeHttp` fetches arbitrary URLs.
- No hard-coded UI strings (use `lang/en`), no magic numbers (use `config/minepilot.php` or enums).
- Never log API keys, file contents, prompts or provider responses.
- Add tests. No test may call a real AI or a real Wings daemon.

## Forks

If you distribute a modified version, follow `NOTICE`: keep the notice, and state clearly that it is a fork.
