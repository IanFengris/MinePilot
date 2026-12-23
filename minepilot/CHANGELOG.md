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
- Rolling back a rename asks first when the renamed file was deleted in the meantime.
- The context meter no longer drops when a provider reports no token count, and no longer counts attachments twice.
- Auto mode no longer stays on a reasoning model after subagents were stopped by force.
- A message whose only attachment no longer exists is refused instead of sent empty.
- Claude chats no longer send two tools called `web_search`, which Anthropic refuses. With SearXNG configured it is
  used instead of the provider's own search.
- Gemini requests no longer mix Google Search with function tools, which most models refuse; web search with Gemini
  needs SearXNG.
- Full backups made by a plan contain every file, also those listed in the server's `.pelicanignore`.
- Compaction keeps fresh tool results together with their call, so the AI no longer loses files it just read.
- Ollama chats are compacted before Ollama would cut old messages silently.
- Files with Windows line endings keep them, and their diff shows only the real changes. Files that are not UTF-8 are
  no longer edited, because their special characters would be damaged.
- A plan stops when the server was suspended, transferred or reinstalled while it ran.
- The automatic rollback summary counts changes that only the full backup can undo.
- "Auto" prefers the best known model instead of the first one the provider lists.
- An answer cut at the length limit says so; finished subagents no longer slow the chat down.
- The Minecraft version comes from the installed server, not from a changed startup variable; eggs only called
  "Vanilla" (such as Terraria) are no longer enabled.
- A stored ChatGPT sign-in can be deleted after the admin turned the sign-in off.
- "Sign in with ChatGPT" sends its tools grouped the way the plan API asks for.
- OpenRouter: Gemini 3 models can use tools again, and web search is only paid for when the model really searches.
- Claude continues after a long web search, and a refused request says so instead of showing nothing.
- When an answer is cut at the length limit, its incomplete tool calls no longer run; an empty answer says so.
- The AI reviewer also works with models that think before they answer.
- Ollama embedding models are no longer offered for chats.
- A chat goes on after the AI provider was switched while a question or plan was waiting.
- Spiget downloads use Spiget's proxy address, because the old one ends at a bot check. Some of them can still fail.
  A download without a checksum that is not a plugin file is deleted instead of counted as installed.
- A plan whose exclusions do not fit into the list any more is refused instead of dropping some silently.
- Plugin settings also reach the queue worker (it restarts after saving), so switching off private Ollama addresses
  takes effect at once. An Ollama server can be connected with an API key.
- The AI sees the newest lines of a long server log instead of the oldest, also in an attached `.log` file. At most
  200,000 bytes of one attachment are sent (`attachment_text_max_bytes`), and all attachments of a chat together take
  at most about a quarter of the model's context window. The context meter counts them.
- A rollback no longer brings back a file that someone else deleted before the step began, and it reports a failure
  when a file could not be deleted.
- An edit that grows over the size limit through Windows line endings is refused before anything is written.
- A fast restart is no longer reported as unconfirmed.
- A plugin source or node that does not answer is reported as such, not as "no results" or "no plugins installed", and
  the detected server software is checked again after a minute instead of ten.
- The AI is told which of the files it asked for could not be requested.
- Users who still have to set up required two-factor authentication can no longer upload attachments or read the status.
- CurseForge: Quilt servers also find Fabric mods, and files named like `[1.20.1] Mod.jar` are no longer skipped.
- "Sign in with ChatGPT" works when the panel's clock is a few seconds slow.
- A chat no longer stays on "running" when the queue is not available or a background job fails, and it keeps
  refreshing after a plan has finished.
- Add-ons of an installed plugin are no longer reported as "already installed".
- A plan whose background job died no longer blocks later plans and rollbacks, and its result reaches the chat's owner
  even when the chat is gone.
- The page no longer shows errors while a backup is being restored.
- Hidden control characters are made visible in plans and diffs, and long lines wrap.
- The AI sees every tool result with Ollama and other providers that reuse call ids.
- Switching from Gemini to another provider keeps an existing chat usable.
- A small compressed web page can no longer unpack to gigabytes on the panel's disk.
- `**/name` exclusions also protect a file in the server's root folder.
- A failed ChatGPT credential import no longer uses up the pasted refresh token when OpenAI's keys cannot be loaded.
- A storage error while a plan is approved or rejected no longer blocks the chat.
- A rename no longer overwrites a file that appeared under the new name after you approved the plan.
- Stop pressed during the last step of a plan no longer lets the assistant carry on.
- An attachment or conversation that could not be saved is reported instead of looking saved.
- The snapshot size limit counts the encrypted files, so it matches the disk space used.
- Removed or added `---` and `+++` lines are counted in the plan summary.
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
- A damaged snapshot is refused before a rollback writes anything, and undoing a rollback of several files no longer
  reports a conflict that is not there.
- A backup restore that the node does not accept no longer leaves the server in "restoring".
- A restart counts as done only when the old process really ended. MinePilot waits up to 180 seconds for it
  (`power_verify_timeout_seconds`; `power_restart_grace_seconds` is gone).
- Long plan titles in Cyrillic, Chinese and similar scripts no longer make the automatic backup step fail.
- Changing a server's egg no longer enables MinePilot for the new egg by mistake.
- Software detection looks at the egg's startup commands when a server has no startup command of its own.

### Security
- A folder excluded by its full path (`/home/container/plugins/X`) is protected like `plugins/X`.
- The installed plugin and mod list and the server summary leave excluded files out.
- A downloaded plugin that cannot be read back for its checksum is removed; if that fails too, or the node does not answer in time, you are told to delete it.
- Answers from a user's Ollama server are limited to 10 MiB (`ollama_max_response_bytes`).
- Path and URL guards, secret redaction, access checks at propose, approve and execute. See `docs/security.md`.
- The plan card shows the project and the full download URL of an install.
- Files, plugins and archives that changed after the plan was made are not deleted, removed or unpacked any more.
- Files on one server can no longer enable MinePilot for every server of an egg: only eggs whose name, tags, image or
  startup command point to Minecraft are enabled automatically. Mappings that were already created are not changed.
- Secret redaction also covers commented-out settings, whole groups below a secret name, lists, multi-line and inline values, passwords in URLs, Discord
  webhooks, bearer tokens and `.txt`, `.xml`, `.hocon`, `.json5`, `.jsonc` and `.sk` files. The AI cannot rewrite a file that
  contains a redacted value, so it can edit fewer files.
- Conversations, chat attachments and new file snapshots are encrypted with the panel's `APP_KEY`; without that key
  old snapshots cannot be rolled back. Encrypted snapshots take up to about 1.8 times their size on disk. Chats that are open during the update
  start again.
- The step summaries of the change history (they can contain console commands) are encrypted, existing ones too.
- Paths the user excluded are hidden from directory lists, file search and the console log.
- A change whose diff is too long to show in full is refused instead of cut.
- The AI can only open addresses the user pasted or MinePilot's own web search returned.
- Exclusions also block deleting, renaming or extracting into a folder that holds an excluded path.
- The AI reviewer gets no diff of a file the user has not allowed the AI to read.
- Rollback needs the create and delete permissions when it creates or deletes files.
- Losing access to MinePilot stops a queued plan.
- Ollama requests connect to the checked address (no DNS rebinding); host names ending in a dot are refused.
- Redaction covers key files (`.pem`, `.key`, `id_rsa`), `.sh`, `.bat` and `.ps1` files, old Forge configs, and more token types
  (Telegram, Slack, GitHub, Discord bots). Empty and on/off values stay readable.
- Redaction covers `.env`, `.ini`, backup copies such as `server.properties.bak`, and diffs of `.toml` files.
