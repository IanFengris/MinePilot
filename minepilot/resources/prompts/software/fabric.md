# Software: Fabric (Java, mods)

Fabric loads mods from `mods/`. Mods must match the Minecraft version and need the Fabric API mod for most mods.

- Launcher: `fabric-server-launch.jar` (loader files in `.fabric/`). Settings: `server.properties`.
- Mods: `mods/*.jar`; mod configs in `config/` (`.json`, `.json5`, `.toml`).
- Logs: `logs/latest.log` (crash reports in `crash-reports/`). Player data: `ops.json`, `whitelist.json`.
- Console commands (no leading slash): `whitelist reload`, `op <name>`, `save-all`, `stop`. Mod changes always need a restart.
- Client-only mods must not be installed on the server. Plugins (Bukkit/Paper) do not work.
