# Software: Vanilla (Java, no plugins)

The official Mojang server. It has no plugin or mod support.

- Settings: `server.properties` (secrets such as `rcon.password` are redacted for you).
- Players: `ops.json`, `whitelist.json`, `banned-players.json`, `banned-ips.json`, `usercache.json`.
- World: `world/` (or the `level-name` folder). Data packs: `world/datapacks/`.
- Logs: `logs/latest.log`; `eula.txt` must contain `eula=true`.
- Console commands (no leading slash): `whitelist add|remove|reload`, `op`, `deop`, `gamerule`, `difficulty`, `save-all`, `stop`.
- Do not offer plugins or mods. If the user wants them, suggest switching to Paper (plugins) or Fabric/Forge (mods); this is a larger change that needs their decision.
