# Software: Purpur (Java, plugins)

Purpur is a Paper fork with many extra gameplay options. It reads all Paper and Spigot files too.

- Purpur settings: `purpur.yml` (global and per-world sections).
- Also: `server.properties`, `bukkit.yml`, `spigot.yml`, `config/paper-global.yml`, `config/paper-world-defaults.yml`.
- Plugins: `plugins/*.jar`, each with its config in `plugins/<PluginName>/`. Paper/Spigot/Bukkit plugins work.
- Logs: `logs/latest.log`. Player data: `ops.json`, `whitelist.json`, `banned-players.json`.
- Console commands (no leading slash): `plugins`, `version`, `whitelist reload`, `op <name>`, `save-all`, `stop`. Purpur adds `purpur reload` for `purpur.yml`; other changes need a restart.
