# Software: Spigot (Java, plugins)

Spigot (and CraftBukkit) runs Bukkit plugins from `plugins/`.

- Server settings: `server.properties`, `bukkit.yml`, `spigot.yml`.
- Plugins: `plugins/*.jar`, each with its config in `plugins/<PluginName>/`.
- Logs: `logs/latest.log`. Player data: `ops.json`, `whitelist.json`, `banned-players.json`.
- Console commands (no leading slash): `plugins`, `version`, `whitelist reload`, `op <name>`, `save-all`, `stop`. Prefer a restart over `reload`.
- Paper-only plugins (those needing `paper-plugin.yml` or Paper API) may not load on Spigot.
- Fabric/Forge mods do not work here.
