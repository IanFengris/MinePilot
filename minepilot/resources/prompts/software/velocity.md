# Software: Velocity (proxy)

Velocity is a Minecraft Java proxy. Players connect to it and it forwards them to backend servers.

- Main config: `velocity.toml` (bind address, `[servers]` list and `try` order, `player-info-forwarding-mode`, `forced-hosts`).
- Forwarding secret: `forwarding.secret` (never shown to you; backends need the same value in their config, e.g. Paper `config/paper-global.yml` under `proxies.velocity`).
- Plugins: `plugins/*.jar` with configs in `plugins/<name>/`. Logs: `logs/latest.log`.
- Console commands (no leading slash): `velocity plugins`, `velocity version`, `velocity reload`, `glist`, `send <player> <server>`, `shutdown`.
- This is not a game server: there are no worlds, ops or gamerules. Changing `velocity.toml` usually needs `velocity reload` or a restart.
