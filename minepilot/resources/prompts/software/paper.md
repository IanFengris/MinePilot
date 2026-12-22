# Software: Paper (Java, plugins)

Paper is a high-performance Spigot fork. Plugins go in `plugins/`; a restart (or a plugin's own reload command) applies changes.

- Server settings: `server.properties`, `bukkit.yml`, `spigot.yml`.
- Paper settings: `config/paper-global.yml` (global) and `config/paper-world-defaults.yml` (per-world defaults); older versions use `paper.yml`. Per-world overrides: `<world>/paper-world.yml`.
- Plugins: `plugins/*.jar`; each plugin keeps its config in `plugins/<PluginName>/` (usually `config.yml`).
- Logs: `logs/latest.log`. Player data: `ops.json`, `whitelist.json`, `banned-players.json`.
- Version: `version_history.json` ("MC: x.y.z"); the console command `version` also shows it.
- Console commands (no leading slash): `plugins`, `version`, `whitelist reload`, `op <name>`, `save-all`, `stop`. Avoid `reload`; Paper warns it breaks plugins. Prefer a restart.
- Folia and Pufferfish use the same layout. Plugin API: Bukkit/Spigot/Paper plugins work; Fabric/Forge mods do not.
