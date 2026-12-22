# Software: Forge (Java, mods)

Forge loads mods from `mods/`. Mods must match the exact Minecraft and Forge version.

- Libraries and launcher files: `libraries/net/minecraftforge/`. Newer versions start through `run.sh` with JVM options in `user_jvm_args.txt`.
- Settings: `server.properties`; mod configs in `config/`; per-world configs in `world/serverconfig/`; defaults in `defaultconfigs/`.
- Mods: `mods/*.jar`. Logs: `logs/latest.log`, `logs/debug.log`; crashes in `crash-reports/`.
- Console commands (no leading slash): `forge tps`, `whitelist reload`, `op <name>`, `save-all`, `stop`. Mod changes need a restart.
- Do not mix NeoForge or Fabric mods in; client-only mods must not be installed. Plugins do not work (unless a hybrid server, which is not assumed).
