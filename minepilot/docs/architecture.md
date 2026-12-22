# Architecture

Layers (plan section 2.1): UI → Application services → Domain → Infrastructure. Nothing calls upward, and only `ServerGateway` talks to Wings.

## Big picture (plan section 3.1)

```
 Browser (any page)                          Browser (AI Assistant page)
 ┌──────────────────────────┐                ┌────────────────────────────────────┐
 │ StatusPill (topbar)      │ poll 5s        │ AssistantChat (Livewire)           │ poll 1s while running
 │ "Working…"/"Needs you"   │───────┐        │ messages · cards · dashboard       │───────┐
 └──────────────────────────┘       │        └────────────────────────────────────┘       │
                                    ▼                         │ actions                    ▼
                          ConversationStore (Laravel Cache, lock per conversation)  ◄──────┘
                                    ▲                         │
                                    │ writes state/events     ▼
              ┌──────────── Queue worker (Pelican's existing worker) ─────────────┐
              │ RunAgentStepJob ─► AgentOrchestrator ─► ProviderAdapter ─► AI API  │
              │        │                └─► ToolRegistry ─► read tools ─► ServerGateway (read)
              │        └─► RunSubagentJob (parallel) ─► FinishSubagentsJob         │
              │ ExecutePlanJob ─► PlanExecutor ─► StepHandlers ─► ServerGateway (write) ─► Wings
              │ CompactConversationJob · PruneBackupsJob (scheduler)               │
              └────────────────────────────────────────────────────────────────────┘
```

## Identifiers that bind work together (review amendments)

- **Conversation id** and **run id** travel with every queued job and every approval/read grant. A job or approval whose ids no longer match the stored conversation is discarded (see `decisions.md` #7).
- **Plan hash** identifies *what* was approved. **Execution id** identifies *one run* of an approved plan and is created by `ApprovalService::approve()` (see `decisions.md` #8). They are never the same value.

## Why work continues when the user leaves the page

See plan section 3.2: the browser holds no work. `ChatService::sendMessage()` stores the message and dispatches `RunAgentStepJob`; each job does one AI round trip; the page only reads state; the status pill polls a tiny endpoint.

## Pelican integration points

| Concern | Where | Details |
|---|---|---|
| Plugin class | `src/MinePilotPlugin.php` | Pages/resources discovery, status pill hook, admin settings |
| Service provider | `src/Providers/MinePilotServiceProvider.php` | Subuser permission group, Livewire alias, scheduler |
| Config | `config/minepilot.php` | Loaded by Pelican's plugin loader |
| Server page | `src/Filament/Server/Pages/AiAssistant.php` | Per-server chat page |

Details and verified class names: `docs/pelican-api-map.md`.
