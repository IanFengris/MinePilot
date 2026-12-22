# Extending MinePilot

Recipes for the common extensions. Follow the rules in [CONTRIBUTING.md](../CONTRIBUTING.md) and add tests.

## New AI provider

1. Add a case to `src/Enums/ProviderType.php` (check `defaultAuthType()` and `requiresBaseUrl()`).
2. Create `src/Ai/Providers/XyzAdapter.php` implementing `Ai\Contracts\ProviderAdapter`. Adapters receive the
   `AiConnection` and `AdapterDependencies`.
3. Register it in `ProviderFactory::MAP`.
4. Add the models to `resources/models/xyz.php` (the file name is the provider value).
5. Add the label under `provider_type` in `lang/en/enums.php` and the description under `providers` in
   `lang/en/connections.php`.
6. Add a fixture test in `tests/Unit/Ai` with `Http::fake()`.

The connections page is built from the enum; check how the new provider looks there.

## New AI tool

Tools only read. **Anything that changes the server must be a plan step instead.**

1. Create `src/Tools/<Group>/XyzTool.php` implementing `Tools\Contracts\Tool`. Check access, paths and read
   grants, redact output, and wrap third-party text with `UntrustedContent`.
2. Add the class to `ToolRegistry::TOOLS`.
3. Limit it in `isAvailable(ChatMode, AgentRole)`. Subagents must not get tools that ask the user for anything.
4. Add tests in `tests/Unit/Tools` with `FakeServerGateway`.

## New plan step type

1. Add a case to `src/Enums/StepType.php` (and to `isFileStep()` if it edits files).
2. Create `src/Plans/StepHandlers/XyzHandler.php` implementing `Plans\Contracts\StepHandler`: required
   permissions, touched paths, validation, preview, backup kind, execute and verify.
3. Register it in `StepHandlerRegistry::HANDLERS`.
4. Add the parameters to `src/Plans/PlanStepSchemas.php` so the AI can propose it.
5. If it is destructive, add it to `major_step_types` in `config/minepilot.php` and check `RiskAssessor`.
6. Add labels in `lang/en/enums.php` and `lang/en/plans.php`, and tests.

If it needs a new Wings call, add it to `ServerGateway` below the `---- write ----` marker, implement it in
`PelicanServerGateway` and `FakeServerGateway`, and call it only from the executor side.

## New download source

1. Add a case to `src/Sources/SourceKey.php` (and to `needsApiKey()` if it needs one).
2. Create `src/Sources/XyzSource.php` implementing `Sources\Contracts\ContentSource`.
3. Add it to `SourceRegistry::SOURCES`.
4. Add the label in `lang/en/sources.php` and a fixture test.

`database/Seeders/MinePilotSeeder.php` creates one row per `SourceKey` case. Run it again on existing installs;
it keeps the admin's choices.

## New Minecraft software

1. Add a case to `src/Enums/ServerSoftware.php` and its label.
2. Add a rule to `src/Detection/DetectionRules.php`. Order matters: specific rules come first.
3. Add `resources/prompts/software/xyz.md`.
4. Check `src/Sources/LoaderMap.php` for plugin or mod compatibility, and add a fixture test.
