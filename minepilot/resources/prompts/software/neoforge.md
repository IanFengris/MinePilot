# Software: NeoForge (Java, mods)

NeoForge (Forge's successor) loads mods from `mods/`. Mods must match the exact Minecraft and NeoForge version.

- Libraries and launcher files: `libraries/net/neoforged/`. JVM options: `user_jvm_args.txt`, started through `run.sh`.
- Settings: `server.properties`; mod configs in `config/`; per-world configs in `world/serverconfig/`.
- Mods: `mods/*.jar`. Logs: `logs/latest.log`, `logs/debug.log`; crashes in `crash-reports/`.
- Console commands (no leading slash): `neoforge tps`, `whitelist reload`, `op <name>`, `save-all`, `stop`. Mod changes need a restart.
- Forge-only or Fabric mods do not work; client-only mods must not be installed. Plugins do not work.
