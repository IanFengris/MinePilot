# Software: BungeeCord / Waterfall (proxy)

BungeeCord and its fork Waterfall are Minecraft Java proxies that forward players to backend servers.

- Main config: `config.yml` (`listeners`, `servers`, `priorities`, `ip_forward`, `online_mode`). Waterfall adds `waterfall.yml`.
- Plugins: `plugins/*.jar` with configs in `plugins/<name>/`. Modules: `modules/`. Logs: `proxy.log.0` (BungeeCord) or `logs/latest.log`.
- Console commands (no leading slash): `glist`, `server <name>`, `alert <text>`, `greload`, `end`. Changes to `config.yml` need a restart.
- Backend servers need `bungeecord: true` (Spigot) or equivalent forwarding settings when `ip_forward` is on.
- Not a game server: no worlds, ops or gamerules.
