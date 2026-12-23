# MinePilot

**An AI assistant for Minecraft servers on [Pelican Panel](https://pelican.dev).** MinePilot is a
PHP / Laravel / Filament plugin that adds an **AI Assistant** page to each Minecraft server. The AI can inspect
that one server, and after you approve a plan, change it.

![PHP 8.4 | 8.5](https://img.shields.io/badge/PHP-8.4%20%7C%208.5-777BB4)
![Pelican Panel 1.0.0](https://img.shields.io/badge/Pelican%20Panel-1.0.0-1f6feb)
![Version 0.1.0 unreleased](https://img.shields.io/badge/version-0.1.0%20unreleased-lightgrey)
![License GPL-3.0-only](https://img.shields.io/badge/license-GPL--3.0--only-blue)

> [!WARNING]
> **MinePilot has not been used on a real panel yet.** The automated tests, PHPStan and Pint pass against
> Pelican Panel 1.0.0, but it has never been installed in a live panel, and no AI provider has been
> called for real. Expect errors. Use it only on a test panel.

## Contents

- [What it does](#what-it-does)
- [How a change happens](#how-a-change-happens)
- [Supported servers and AI providers](#supported-servers-and-ai-providers)
- [Requirements](#requirements)
- [Installation](#installation)
- [First steps](#first-steps)
- [Permissions](#permissions)
- [Configuration](#configuration)
- [Security and privacy](#security-and-privacy)
- [Troubleshooting](#troubleshooting)
- [Development](#development)
- [License](#license)

## What it does

You write what you want in plain language, for example:

- *"Why is my view distance so high?"*
- *"Set view-distance to 10, but don't restart."*
- *"Read the latest log and tell me why the server crashed."*
- *"Find a permissions plugin that works with my version and install it."*

| Feature | Description |
|---|---|
| **Ask mode** (default) | Answers questions. It asks before it reads your files. |
| **Agent mode** | Proposes a plan with a diff for each file change. A second AI call reviews the plan and adds notes. |
| **Background work** | Runs in queue jobs, so you can leave the page. A status pill shows when the AI is working or needs you. |
| **Safety net** | File snapshots before changes, full Pelican backups before major plans, change history with rollback. |
| **Plugins and mods** | Search and install from Modrinth, CurseForge, SpigotMC (Spiget), Hangar, GitHub Releases and direct URLs. |
| **Web research** | Web search and page reading. |
| **Attachments** | Logs and config files, images, and zip archives. |
| **Long chats** | Subagents for parallel analysis and automatic compaction of long conversations. |

### What a plan can contain

| Area | Steps |
|---|---|
| Files | Write, create, delete, rename, extract an archive |
| Server | Console command, start / stop / restart |
| Content | Install or remove a plugin or mod |
| Backups | Create or restore a full backup |

## How a change happens

```
You ask ──► AI reads (with your permission) ──► AI proposes a plan with diffs
                                                        │
                                     a second AI call adds review notes
                                                        │
                                          You approve this exact plan
                                                        │
         snapshot / backup ──► apply step by step ──► verify ──► Change History (rollback)
```

- An approval works **once**, and only for that plan, user, server and conversation.
- Permissions are checked when the plan is proposed, approved and executed.
- If a file changed after the proposal, it is not silently overwritten.
- Deleting files, extracting archives, installing or removing content and restoring backups count as **major**
  steps and trigger a full backup first.
- Rollback restores files. It **cannot undo console commands or power actions**.

## Supported servers and AI providers

**Server software:** Vanilla, Paper, Spigot, Purpur, Fabric, Forge, NeoForge, Quilt, Velocity,
BungeeCord / Waterfall, Bedrock Dedicated Server and PocketMine-MP. Eggs that are not recognised stay disabled
until an admin maps them. An egg is recognised by its name, tags, image or startup command,
not by the files of a server.

**AI providers:** every user connects their own account.

| Provider | How to connect |
|---|---|
| OpenAI | API key |
| ChatGPT plan | "Sign in with ChatGPT", or import credentials |
| Anthropic (Claude) | API key (Claude Pro / Max subscription login is not allowed by Anthropic) |
| Google Gemini | API key |
| OpenRouter | API key |
| Ollama | Base URL of your own server |

You pay your provider directly. MinePilot sets **no token or cost limits**, and plan reviews, subagents and
compaction add usage. Set limits with your provider.

## Requirements

| Requirement | Details |
|---|---|
| Pelican Panel | 1.0.0 |
| Wings | 1.0.0 (older versions show a warning banner) |
| PHP | 8.4 or 8.5 |
| Queue | `database` or `redis` driver with a running worker, **not `sync`** |
| Queue `retry_after` | At least **3600** seconds with the default config |
| Scheduler | The usual `php artisan schedule:run` cron entry |
| Cache | Shared by web processes and worker (not `array`) |
| Composer | The panel must be able to run Composer and reach Packagist |

## Installation

**Back up your panel first.**

### 1. Get the plugin

No release has been published yet, so use the source. Either copy the `minepilot/` folder, or build a zip
(needs Python 3):

```bash
python .github/scripts/package_release.py dist    # creates dist/minepilot-0.1.0.zip
```

### 2. Install it

- **Admin area:** open **Plugins**, import the zip and click **Install**.
- **Command line:** copy `minepilot/` to `<panel>/plugins/minepilot`, then run:

  ```bash
  php artisan p:plugin:install minepilot
  ```

Installing runs the database migrations, adds the download sources and installs the Composer packages
`firebase/php-jwt` and `sebastian/diff`.

### 3. Fix the queue settings

Laravel's default `retry_after` of 90 seconds is too low: a job that is still running would be started again.
Set the variable for your driver in the panel's `.env`:

```ini
DB_QUEUE_RETRY_AFTER=3600       # QUEUE_CONNECTION=database
REDIS_QUEUE_RETRY_AFTER=3600    # QUEUE_CONNECTION=redis
```

This applies to all jobs on that connection, including Pelican's own.

### 4. Restart the queue worker

Pelican runs one worker by default. With one worker, subagents run one after another and a long MinePilot job
delays other panel jobs. More workers avoid this.

## First steps

1. **Admin:** open the plugin settings and decide about ChatGPT login, private Ollama addresses and an optional
   SearXNG URL. Check **Egg mappings** and **Install sources** (CurseForge is off until you add an API key).
2. **Each user:** open `https://<your-panel>/ai-connections` (also in the user menu), add a provider and test
   it. Mark one connection as default.
3. **On a Minecraft server:** open **AI Assistant** and ask a question.
4. **To change something:** switch to Agent mode, or accept the switch when the AI suggests it. Read the diffs
   and commands, then approve.

The [plugin README](minepilot/README.md#connect-an-ai-account) explains the ChatGPT sign-in step by step.

## Permissions

The server owner and admins who may update the server have access. For subusers, open the server's **Users**
page and tick permissions in the **MinePilot** group. All are off by default.

| MinePilot permission | Also needs in Pelican |
|---|---|
| Use (open the page and chat) | `websocket.connect` |
| File read | `file.read`, `file.read-content` |
| File write | `file.update` |
| File create | `file.create` (plus `file.archive` to extract) |
| File delete | `file.delete` |
| Console read | `file.read-content` |
| Console command | `control.console` |
| Content manage | `file.create`, `file.delete` |
| Backup manage | `backup.create` |
| Backup restore | `backup.restore` |
| Power | `control.start`, `control.stop` or `control.restart`, matching the action |
| Player management | `control.console` |

**Player management** currently has no effect: `whitelist`, `op` and similar are ordinary console commands and
need the console command permission.

## Configuration

**Environment variables** (panel `.env`):

| Variable | Default | Purpose |
|---|---|---|
| `MINEPILOT_CHATGPT_PLAN_LOGIN` | `true` | Allow "Sign in with ChatGPT" |
| `MINEPILOT_ALLOW_PRIVATE_OLLAMA` | `false` | Allow Ollama on private or loopback addresses |
| `MINEPILOT_SEARXNG_URL` | empty | SearXNG instance for web search |
| `MINEPILOT_QUEUE` | `default` | Queue name for MinePilot jobs; your worker must listen on it |
| `MINEPILOT_LOG_CHANNEL` | `LOG_CHANNEL` | Log channel |

**Per server** (AI settings page, server owner only): snapshot retention (default 30 days), snapshot storage
limit (default 200 MB), full backup before major plans (default on) and automatic rollback on failure
(default off).

**Limits** such as file read size, attachment size, plan length and timeouts are in
[`config/minepilot.php`](minepilot/config/minepilot.php).

> [!NOTE]
> If you run a paid or commercial panel, or offer it remotely to customers, file OpenAI's interest form before
> enabling ChatGPT sign-in, or set `MINEPILOT_CHATGPT_PLAN_LOGIN=false`. Check OpenAI's current terms yourself.

## Security and privacy

- The AI reaches only the server whose page you are on. It has no terminal and no access to the host, Docker,
  other servers or Pelican admin.
- It cannot change anything without your approval.
- Secrets in config files are replaced before text is sent to the AI. This is pattern matching and **can miss
  secrets**. The diff you see on a plan card is unredacted.
- What you type and attach, and what the AI reads, is sent to **your AI provider**.
- Files, logs and web pages can try to mislead the AI (prompt injection). **Read every diff and command before
  you approve.**
- Downloaded plugins and mods are third-party code that runs on your server.
- Conversations are temporary: deleted on logout, after 24 hours of inactivity, or with **New conversation**.
  Change history stays.

These rules are intended behaviour until the tests have passed. Full list and known limits:
[docs/security.md](minepilot/docs/security.md). Report vulnerabilities privately, see
[SECURITY.md](minepilot/SECURITY.md).

## Troubleshooting

| Problem | Check |
|---|---|
| No **AI Assistant** page | The egg is mapped as Minecraft, you have `minepilot.use`, and the server is not installing, suspended or restoring. |
| Queue warning banner | The driver is not `sync` and `retry_after` is at least 3600. |
| AI stays on "Working…" | The queue worker is running and was restarted after install. |
| ChatGPT sign-in fails | An admin may have disabled it, or OpenAI refused it. Try credential import or an API key. |
| Browser shows an error at `127.0.0.1` during sign-in | Expected. Copy the full address into MinePilot. |

## Development

The plugin cannot run alone. Tests and tools come from a Pelican Panel 1.0.0 checkout with the plugin in
`<panel>/plugins/minepilot`. Use a **throwaway checkout**: the feature tests empty the database. Setup commands
are in [docs/testing.md](minepilot/docs/testing.md).

```bash
vendor/bin/pest --test-directory=plugins/minepilot/tests plugins/minepilot/tests
vendor/bin/phpstan analyse -c plugins/minepilot/phpstan.neon --memory-limit=-1
```

### Repository layout

| Path | Contents |
|---|---|
| `minepilot/src/` | PHP source (agents, AI providers, tools, plans, backups, Filament pages) |
| `minepilot/resources/` | Prompts, model lists, views and CSS |
| `minepilot/tests/` | Pest tests |
| `minepilot/docs/` | Architecture, security, testing and extension guides |
| `.github/` | CI workflow and release packaging script |
| `MINEPILOT_PLAN.md` | Implementation plan |

### Documentation

- [Architecture](minepilot/docs/architecture.md)
- [Extending](minepilot/docs/extending.md): new providers, tools, step types and download sources
- [Pelican API map](minepilot/docs/pelican-api-map.md)
- [Design decisions](minepilot/docs/decisions.md)
- [Contributing](minepilot/CONTRIBUTING.md)
- [Changelog](minepilot/CHANGELOG.md)

Fixes from the first real test run are a very welcome contribution.

## License

GPL-3.0-only with additional terms under Section 7, see [LICENSE](minepilot/LICENSE) and
[NOTICE](minepilot/NOTICE). If you distribute a modified version, you must keep the NOTICE file and author
attributions, must not present it as the original, and must state in its README and plugin description:

> This project is a modified fork of MinePilot, originally created by IanFengris.
