# MinePilot

MinePilot is a **PHP / Laravel / Filament plugin** for [Pelican Panel](https://pelican.dev). It gives every
Minecraft server an **AI Assistant** page. The AI can look at that one server and, after you approve a plan,
change it: files, console commands, plugins and mods, backups and power.

## Status: not yet run

**MinePilot 0.1.0 has never been run.** No PHP runtime was available while it was written.

- The tests, Pint and PHPStan have **never** been executed.
- It has never been installed in a real panel or connected to a real Wings daemon.
- No AI provider has been called for real, including "Sign in with ChatGPT".

Expect errors on first use. Try it only on a test panel. [docs/testing.md](docs/testing.md) explains how to
verify it, and reports of what breaks are welcome.

## What it does

- **Ask mode** (default): the AI answers questions. It asks before it reads your files.
- **Agent mode**: the AI proposes a plan with a diff for each file change. Nothing changes until you approve
  that exact plan. A second AI call reviews the plan and adds notes.
- Work runs in background queue jobs, so you can leave the page. A status pill shows when the AI is working or
  needs you.
- File snapshots before changes, full Pelican backups before major plans, and a change history with rollback.
- Plugin and mod search on Modrinth, CurseForge, SpigotMC (Spiget), Hangar, GitHub Releases and direct URLs.
- Web search and page reading, attachments, subagents, and automatic compaction of long chats.

Supported server software: Vanilla, Paper, Spigot, Purpur, Fabric, Forge, NeoForge, Quilt, Velocity,
BungeeCord/Waterfall, Bedrock Dedicated Server and PocketMine-MP. Eggs that are not recognised stay disabled
until an admin maps them.

## Requirements

| Requirement | Details |
|---|---|
| Pelican Panel | 1.0.0 |
| Wings | 1.0.0. Older versions show a warning banner. |
| PHP | 8.4 or 8.5 (the same as Panel 1.0.0) |
| Queue | `database` or `redis` driver with a running worker. **Not `sync`.** |
| `retry_after` | At least **3600** seconds with the default config (see below) |
| Scheduler | Pelican's usual `php artisan schedule:run` cron entry |
| Cache | A store shared by the web processes and the worker (not `array`) |
| Composer | The panel must be able to run Composer and reach Packagist during install |

### Queue settings

Laravel's default `retry_after` is 90 seconds, which is too low: the queue would hand a job that is still
running to a worker again. It must be at least the longest MinePilot job timeout. With the shipped config that
is `executor_lock_seconds` = 3600 (agent step: 420, subagent: 900, compaction: 180). Set the variable that
matches your driver in the panel's `.env`, then restart the queue worker:

```
DB_QUEUE_RETRY_AFTER=3600       # QUEUE_CONNECTION=database
REDIS_QUEUE_RETRY_AFTER=3600    # QUEUE_CONNECTION=redis
```

This setting affects all jobs on that connection, including Pelican's own: a job lost by a crashed worker is
retried later than before. The AI page shows a banner while the value is too low.

Pelican runs one worker by default. With one worker, subagents run one after another, and a long MinePilot job
delays other panel jobs. More workers avoid this.

## Install

Back up your panel first.

**Import a zip:** in the admin area open **Plugins**, import `minepilot-<version>.zip` and click **Install**.

**Or from the command line:** copy the `minepilot/` folder to `<panel>/plugins/minepilot` and run:

```
php artisan p:plugin:install minepilot
```

Installing runs the database migrations, adds the download sources and installs the Composer packages listed
in `plugin.json` (`firebase/php-jwt` and `sebastian/diff`). Then restart the queue worker.

> **Known install risk:** `plugin.json` asks for `firebase/php-jwt` `^6.10`. Panel 1.0.0 already locks 7.x, and
> versions below 7.0 have a security advisory (CVE-2025-45769) that recent Composer versions block by default.
> The package step may fail until the constraint is raised.

### Admin setup

- **Plugin settings** (on the Plugins page): allow "Sign in with ChatGPT", allow private Ollama addresses, and
  an optional SearXNG URL for web search. The same switches exist as `MINEPILOT_CHATGPT_PLAN_LOGIN`,
  `MINEPILOT_ALLOW_PRIVATE_OLLAMA` and `MINEPILOT_SEARXNG_URL`.
- **Egg mappings** (root admins): decide which eggs count as Minecraft.
- **Install sources** (root admins): switch download sources on or off. CurseForge is off until you add an API
  key.

All other limits are in `config/minepilot.php`.

## Connect an AI account

Every user connects their **own** account on the **AI Connections** page at `https://<your-panel>/ai-connections`, or from the user menu (top right, or bottom of the sidebar).
Pelican hides navigation on that screen, so there is no menu entry. The AI Assistant page links to it while you
have no connection; keep the address for later changes. Credentials are stored encrypted and are never shared.
The connection marked as default is the one the assistant uses.

| Provider | How to connect |
|---|---|
| OpenAI | API key |
| ChatGPT plan | "Sign in with ChatGPT" (see below) |
| Anthropic (Claude) | API key from console.anthropic.com |
| Google Gemini | API key |
| OpenRouter | API key |
| Ollama | Base URL of your own Ollama server. Private addresses need the admin switch. |

### Sign in with ChatGPT

1. Click **Sign in with ChatGPT**, open the link, sign in and approve.
2. Your browser then shows an error page at `127.0.0.1`. That is expected.
3. Copy the **full address** from the address bar and paste it into MinePilot.

This paste-back flow is **unverified against the real OpenAI service**. If it fails, use **Import credentials
instead**: run a sign-in with your own registration on your computer and paste the JSON (`client_id`,
`access_token`, `refresh_token`, optionally `id_token`). MinePilot refreshes the tokens once, so your local
copy stops working. Import is unverified too.

Usage counts against your ChatGPT plan. When the plan limit is reached, MinePilot says so and stops. It never
switches to an API key on its own.

**Hosting providers:** OpenAI lists open-source and locally hosted apps as eligible for this sign-in. If you
run a **paid or commercial** panel, or offer it remotely to customers, file OpenAI's interest form before you
enable it, or switch it off with `MINEPILOT_CHATGPT_PLAN_LOGIN=false`. Check OpenAI's current terms yourself.

### Claude

Claude works with an **API key only**. Anthropic does not allow third-party apps to use Claude Pro or Max
subscription login, and accounts that do can be blocked. MinePilot has no Claude login of any kind.

## Give subusers access

The server owner and admins who may update the server already have access. For a subuser, open the server's
**Users** page, edit the subuser and tick the permissions in the **MinePilot** group. All are off by default.

An action needs all of these:

1. the MinePilot permission,
2. the matching normal Pelican permission (for example `file.update` for changing files),
3. a Minecraft server,
4. the user's approval.

`minepilot.use` (plus `websocket.connect`) is needed to open the page at all. Subusers approve their own
requests, with their own AI account. The **Player management** permission currently has no effect: player
commands such as `whitelist` and `op` are ordinary console commands and need the console command permission.

## Security in plain words

- The AI can only reach the one server whose page you are on. It has no terminal and no access to the host,
  Docker, other servers or Pelican admin.
- The AI cannot change anything by itself. It can only propose a plan. You approve that exact plan, once.
- It asks before reading files. Passwords and tokens in config files are replaced before text is sent to the
  AI. This is pattern matching and can miss secrets.
- What the AI reads, what you type and what you attach is sent to **your AI provider**.
- Web pages and file contents are treated as data. They cannot approve anything.

Details and known limits: [docs/security.md](docs/security.md).

## FAQ

**Who pays for the AI?** You do. Each user's own provider bills their API key, or their ChatGPT plan allowance
is used. Ollama runs on your own hardware. MinePilot costs nothing and sets no token or cost limits, so a plan
review, subagents and compaction all add usage. Set limits with your provider.

**Why is there no Claude subscription login?** Anthropic forbids it. See above.

**Why can I not sign in with ChatGPT?** An admin may have switched it off, or OpenAI may refuse the paste-back.
Try the import option or an API key.

**Is my chat saved?** Conversations are temporary. They are deleted when you log out, after 24 hours without
activity, or when you click **New conversation**. Change history stays.

**The AI Assistant page is missing.** Check that the egg is mapped as Minecraft, that you have
`minepilot.use`, and that the server is not installing, suspended or restoring.

## Development

See [CONTRIBUTING.md](CONTRIBUTING.md), [docs/testing.md](docs/testing.md),
[docs/extending.md](docs/extending.md), [docs/architecture.md](docs/architecture.md) and
[docs/pelican-api-map.md](docs/pelican-api-map.md).

## License

GPL-3.0-only with additional terms under Section 7, see [LICENSE](LICENSE) and [NOTICE](NOTICE).
If you distribute a modified version, you must keep the NOTICE file and author attributions, must not present
it as the original, and must state in its README and plugin description:

> This project is a modified fork of MinePilot, originally created by IanFengris.
