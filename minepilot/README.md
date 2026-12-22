# MinePilot

An AI assistant for **Minecraft servers** on [Pelican Panel](https://pelican.dev), written as a **PHP / Laravel / Filament plugin** (Pelican Panel 1.0.0, Wings 1.0.0).

Every Minecraft server gets an **AI Assistant** page. The AI can inspect and, after your approval, change *that one server* (files, console, plugins/mods, backups, power). It never touches the host, Docker, other servers or Pelican admin. Each Pelican user connects their **own** AI account (API key).

> **Status: early skeleton (0.1.0, MC-01).** The page and the status pill are placeholders. Nothing in this repository talks to an AI yet.

## Requirements

- Pelican Panel 1.0.0 and Wings 1.0.0
- A running queue worker (Pelican's default worker is enough)

## Install

Import the plugin zip in the panel's plugin list and click **Install**, or run `php artisan p:plugin:install`.

## Development

MinePilot is a PHP plugin and is developed inside a Pelican Panel checkout at `plugins/minepilot`. See `CONTRIBUTING.md`, `docs/architecture.md` and `docs/pelican-api-map.md`.

## License

GPL-3.0-only with additional terms (GPL-3.0 Section 7), see `LICENSE` and `NOTICE`.
Forks must say that they are forks (see `NOTICE`).
