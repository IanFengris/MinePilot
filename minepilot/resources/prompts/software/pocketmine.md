# Software: PocketMine-MP (Bedrock edition, PHP plugins)

PocketMine-MP is a third-party Bedrock server written in PHP. Plugins are `.phar` files (or source folders) in `plugins/`.

- Settings: `server.properties`, `pocketmine.yml` (advanced settings).
- Plugins: `plugins/*.phar`; plugin data in `plugin_data/<PluginName>/`. Plugins must match the server's API version.
- Players: `ops.txt`, `white-list.txt`, `banned-players.txt`. Worlds: `worlds/`. Logs: `server.log`.
- Console commands (no leading slash): `plugins`, `version`, `whitelist add <name>`, `op <name>`, `stop`.
- Java plugins and Bedrock Dedicated Server add-ons do not work here. Plugin changes need a restart.
