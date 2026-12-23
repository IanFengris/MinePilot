# Security

The rules MinePilot is built to follow (plan section 9), where they are enforced, and what is not covered.

The tests named here passed on 2026-12-22 against Pelican Panel 1.0.0 with a fake Wings and fake AI providers.
**Nothing has been tried on a live panel yet.** Treat every rule as intended behaviour until the manual checklist
in [testing.md](testing.md) has passed too.

## Rules

| # | Rule | Enforced in | Tests |
|---|---|---|---|
| 1 | Only the executor, backup and rollback code calls Wings write methods | `ServerGateway` and its callers | `tests/Unit/Architecture/GatewayWriteMethodsTest.php` (source scan) |
| 2 | Access is checked when a plan is proposed, approved and executed | `AccessGuard`, `StepAccessChecker` | `tests/Feature/Plans`, `tests/Feature/Executor` |
| 3 | The server comes from the Filament tenant or is checked against the user's access; an id from a request is never trusted | pages, `StatusController`, `AttachmentController` | `tests/Feature/Status`, `tests/Feature/Attachments` |
| 4 | AI credentials never appear in page state, logs, activity events or prompts | `AiConnection`, connections page | `tests/Feature/Connections` |
| 5 | Paths with `..`, NUL bytes, backslashes, outside the container root or on the deny list are blocked | `PathGuard` | `tests/Unit/Access/PathGuardTest.php` |
| 6 | A write that contains `«redacted:` is refused | propose and execute steps | `tests/Feature/Executor` |
| 7 | Tool and web output cannot approve, switch mode or grant access | only `ChatService`, called by user actions | `tests/Feature/Chat` |
| 8 | An approval works once and is bound to the plan hash, user, server and conversation | `ApprovalService`, `PlanHasher` | `tests/Feature/Plans/PlanApprovalTest.php` |
| 9 | Logout deletes the user's conversations and attachments | `PurgeConversationsOnLogout` | `tests/Feature/Chat/LogoutPurgeTest.php` |
| 10 | Web fetches block private, loopback, link-local and metadata addresses, after DNS resolution and on every redirect (max 3); only http/https on ports 80/443 | `SafeHttp` | `tests/Unit/Web` |
| 11 | Subagents get read-only tools | `ToolRegistry`, `isAvailable()` | `tests/Feature/Agents`, `tests/Unit/Agents` |
| 12 | An AI connection belongs to one user | `ConnectionService` | `tests/Feature/Connections` |
| 12a | OAuth checks `state`, `nonce` and PKCE; tokens are encrypted at rest and never logged or sent to the browser; refresh runs under a lock | `src/Connections/OAuth` | `tests/Unit/Connections` |
| 13 | Non-Minecraft servers and disabled egg mappings get no AI page and no service access | `AccessGuard` | `tests/Feature/Access` |

## Secret redaction

Before text goes to the AI, values of keys that look secret (`password`, `pwd`, `secret`, `token`, `credential`,
`api_key`, `access_key`, `private_key`) are replaced in `.properties`, `.conf`, `.cfg`, `.yml`, `.yaml`, `.toml`,
`.json`, `.json5`, `.jsonc`, `.hocon`, `.xml`, `.txt`, `.sk`, `.sh`, `.bat`, `.ps1`, `.env` and `.ini` files and their backup copies (such as `.bak` or
`.old`), also when the setting is commented out. Everything inside a group
with such a name (`tokens:` with `discord: abc` under it) is replaced too, whatever the entries are called. `sk-…` keys, `ghp_…` tokens, JWTs, bearer tokens, passwords in URLs
and Discord webhooks are replaced anywhere, and Velocity's `forwarding.secret` and key files (`.pem`, `.key`, `.ppk`, `id_rsa`) are hidden completely.

The AI cannot rewrite a file that contains a replaced value, because it would overwrite the real secret.

## Where data goes

- **The user's AI provider** receives prompts, messages, approved file contents, console output and
  attachments.
- **Search and download services** receive search queries and requests (SearXNG, content sources, web pages the
  AI opens).
- **The panel** keeps encrypted AI credentials, change records, file snapshots and temporary attachments on its
  local disk, and conversations in its cache. Conversations, attachments and file snapshots are encrypted with the panel's
  `APP_KEY`, so they cannot be read from the cache or the disk alone. Keep a backup of
  the `APP_KEY`: without it, old snapshots cannot be rolled back. The step summaries of the change
  history are encrypted too; its file paths, users and times are stored readable in the panel's database.

## Known limits

- A diff shown to the AI reviewer can start in the middle of a secret group; entries whose group name is not in the
  diff are only hidden when their own name looks secret.
- Redaction is pattern based. It can miss secrets with unusual names or formats, and secrets in binary files.
- A plan notices when a file it deletes, removes or unpacks changed after the preview. For a folder it notices only
  added, removed or renamed entries directly inside, not edits to files in it; the full backup covers those.
- The diff on a plan card shows the **unredacted** file to the approving user.
- The AI can be misled by text in files, logs or web pages (prompt injection). It can only open addresses that you
  pasted into the chat or that MinePilot's own web search returned, but search queries themselves are sent without
  approval. The protection against changes is that you read and approve every one. Read diffs and console commands before you approve.
- A console command can do anything the Minecraft console can do, including actions of installed plugins.
  Rollback does not undo commands or power actions.
- Downloaded plugins and mods are third-party code that runs on your server. Checksums are compared when the
  source provides one, but files above `content_hash_max_bytes` (64 MiB) cannot be hashed and are reported as
  unverified. Direct URLs and some sources have no checksum, so the file can change after you approve.
- Wings downloads install files itself. MinePilot checks the URL first, but does not control what Wings does
  with later redirects.
- The admin-configured SearXNG URL may point into your network and is not restricted by `SafeHttp`.
- "Allow private Ollama addresses" lets users make the panel send requests to internal hosts. Enable it only if
  you trust all users.
- Only the normal logout event purges conversations. Logging out other devices or deleting a user does not;
  the conversation expiry and the attachment prune job clean up later.
- A name pattern such as `*.yml` as an exclusion blocks every folder delete, folder rename and archive extraction,
  because the folder could contain a match.
- Free-text exclusions that are not paths are shown to the AI but not enforced.
- There are no usage or cost limits.

Imported ChatGPT credentials: see [SECURITY.md](../SECURITY.md). To report a vulnerability, see the same file.
