# Changelog

All notable changes to MinePilot are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [0.1.0] - unreleased

First version. **Not yet run or tested:** no PHP runtime was available during development.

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

### Security
- Path and URL guards, secret redaction, access checks at propose, approve and execute. See `docs/security.md`.
