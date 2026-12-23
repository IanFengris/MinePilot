# Changelog

All notable changes to MinePilot are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [0.1.0] - unreleased

First version. The automated tests pass against Pelican Panel 1.0.0; **not yet tried on a live panel.**

### Added
- "AI Assistant" page on Minecraft servers with Ask and Agent modes, a status pill and a navigation badge.
- AI Connections for OpenAI, Anthropic, Gemini, OpenRouter and Ollama with API keys or base URL, and
  "Sign in with ChatGPT" (paste-back or credential import).
- Background processing in queue jobs, subagents, a plan reviewer, compaction, attachments and an activity
  dashboard.
- Grouped plans with diffs and single-use approval; file snapshots, full backups, change history and rollback.
- Content search and install (Modrinth, CurseForge, Spiget, Hangar, GitHub Releases, direct URLs) and web
  research.
- Subuser permission group, admin resources for egg mappings and install sources, and plugin settings.

- PocketMine `.phar` plugins can be installed (from GitHub Releases or direct URLs).

### Fixed
- No approved plan could run: every step stopped with a PHP error before changing anything.
- Characters such as "✅" and "Å" no longer break ChatGPT replies, file reads, logs and diffs.
- Rolling back a rename no longer loses the file when part of its snapshots was pruned; the snapshots of a change
  are now pruned together, and files left behind by deleted servers or users are removed.
- Rollback asks for confirmation before it overwrites newer edits after a rename or delete too, and refuses while
  the server is suspended, transferring or installing.
- Downloads up to 64 MiB (`content_hash_max_bytes`) can be checked against the source's hash, and `read_console`
  reads logs up to 8 MiB (`console_log_max_bytes`).
- A ChatGPT sign-in becomes the default connection when the user has none.
- Automatic compaction counts the messages added since the last AI answer.
- The release zip contains only files tracked by git.
- Software detection looks at the egg's startup commands when a server has no startup command of its own.

### Security
- Path and URL guards, secret redaction, access checks at propose, approve and execute. See `docs/security.md`.
- The plan card shows the project and the full download URL of an install.
- A change whose diff is too long to show in full is refused instead of cut.
- The AI can only open addresses the user pasted or MinePilot's own web search returned.
- Exclusions also block deleting, renaming or extracting into a folder that holds an excluded path.
- The AI reviewer gets no diff of a file the user has not allowed the AI to read.
- Rollback needs the create and delete permissions when it creates or deletes files.
- Losing access to MinePilot stops a queued plan.
- Ollama requests connect to the checked address (no DNS rebinding); host names ending in a dot are refused.
- Redaction covers `.env`, `.ini`, backup copies such as `server.properties.bak`, and diffs of `.toml` files.
