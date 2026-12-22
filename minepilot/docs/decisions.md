# Decisions log

Numbered decisions with the reason for each. Keep this file current: every ticket that changes a contract adds an entry.

## From the plan (section 3.4)

1. **Conversations live in the cache, not the database.** Requirement R7 says conversations are temporary (deleted at logout, after the idle TTL, or by "New conversation").
2. **Polling instead of websockets.** Pelican has no guaranteed broadcaster, so the chat page and the status pill poll.
3. **One AI round trip per job.** Short jobs avoid queue timeouts and make Stop responsive (plan section 3.2).
4. **Subuser AI permissions use Pelican's native subuser permission system** (`Subuser::registerCustomPermissions`). There is no own table. Verified possible in MC-01 (see `pelican-api-map.md` section 8), so the fallback (`minepilot_subuser_access` table plus a server page) is **not** needed.
5. **The LLM can only propose. Only `PlanExecutor` mutates.**

## Review amendments

6. **No Claude login of any kind.** Claude Pro/Max subscription login, "Sign in with Claude Platform" and any other Claude OAuth flow are **not built**. Claude (Anthropic) works with an API key only. There is no `ClaudePlatformConnector`. Reason: Anthropic forbids third-party apps from offering Claude subscription login, and users' accounts could be blocked. This overrides R4a/MC-04/MC-03 wherever they mention a Claude Platform sign-in.
7. **Background jobs and approvals are bound to a conversation id and a run id.** Every queued job (`RunAgentStepJob`, `RunSubagentJob`, `ExecutePlanJob`, `CompactConversationJob`) carries `conversationId` and `runId`. A job whose ids no longer match the stored conversation (after Stop, "New conversation", logout or TTL expiry) exits without doing anything. Every approval and read grant stores the conversation id and run id it was given for, and is rejected if they do not match the current conversation. Reason: a late job or a stale approval must never act on a new conversation.
8. **Every plan execution has its own unique `executionId`, separate from the plan hash.** The plan hash identifies *what* was approved; the execution id identifies *this run* of it. `ApprovalService::approve()` creates the execution id and passes it to `ExecutePlanJob`; an approval is single-use and yields exactly one execution id. Consequences for later tickets: `ChangeRecord` stores `execution_id` (and conversation/run id); the idempotency key for a re-run of the *same job* is (`execution_id`, `step_index`); logs and activity events reference the execution id. (MC-02 owns the migrations; the lead must reconcile the plan's `unique(plan_hash, step_index)` with this.)

## MC-01 findings

9. **Queue name is `default`.** Pelican's worker runs `queue:work --tries=3 --max-time=3600` with no `--queue`, so MinePilot dispatches on `default` (`minepilot.queue`). Because of `--tries=3`, all MinePilot jobs set `$tries = 1`.
10. **`registerCustomPermissions` call corrected.** The plan's example passed the icon as the translation prefix. The real signature is `(name, permissions, translationPrefix, icon, hidden)`; MinePilot calls it with prefix `minepilot::permissions`. Stored permission keys are `minepilot.<value>`.
11. **Test runner is Pest 4 inside a Pelican checkout.** Plugins are not loaded while tests run, so `tests/Pest.php` and the base test classes wire the plugin by hand. CI checks out `pelican-dev/panel` at `v1.0.0` and puts this repo in `plugins/minepilot`.
12. **Static analysis and formatting run from the Pelican checkout.** Larastan 3 ships with Pelican, so `phpstan.neon` includes it from `../../vendor`. Pint uses `psr12` (the plan), not Pelican's `laravel` preset.
13. **Admin settings use `HasPluginSettings` + `EnvironmentWriterTrait`.** Both exist in Panel 1.0.0. Settings: ChatGPT plan login, private Ollama, SearXNG URL.
14. **Extra config keys beyond section 6:** `allow_private_ollama` (requested), `chatgpt_plan_login` (the env switch promised in R4a) and `recommended_wings_version` (so the banner needs no magic number).
15. **Livewire components are registered by alias in the service provider** (`Livewire::component(...)`), the same way Pelican registers its own.
16. **Status pill location.** Registered on `TOPBAR_END` as planned, but the top bar is hidden under Pelican's default sidebar layout. MC-25 must add a second, always-visible location (see `pelican-api-map.md` section 4).
17. **Seeders must live in `database/Seeders/`** with namespace `Database\Seeders` (Pelican's loader), not `database/Seeder/` as written in the plan.
