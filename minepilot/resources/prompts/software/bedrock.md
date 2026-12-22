# Software: Bedrock Dedicated Server (Bedrock edition)

The official Mojang Bedrock server (`bedrock_server`). It is not Java: Java plugins and mods do not work.

- Settings: `server.properties` (`server-name`, `gamemode`, `difficulty`, `max-players`, `server-port`, `allow-list`).
- Allow list: `allowlist.json`; permissions: `permissions.json`.
- Worlds: `worlds/<level-name>/`. Add-ons: `behavior_packs/` and `resource_packs/` (folders), enabled per world in the world's `world_behavior_packs.json` and `world_resource_packs.json`.
- Console commands (no leading slash): `allowlist add <name>`, `allowlist reload`, `op <name>`, `permission reload`, `save hold`/`save resume`, `stop`.
- Changes to `server.properties` and packs need a restart.
