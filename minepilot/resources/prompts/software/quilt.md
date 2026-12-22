# Software: Quilt (Java, mods)

Quilt loads mods from `mods/` and can run most Fabric mods. Mods must match the Minecraft version.

- Launcher: `quilt-server-launch.jar`. Settings: `server.properties`.
- Mods: `mods/*.jar`; configs in `config/`. Logs: `logs/latest.log`; crashes in `crash-reports/`.
- Console commands (no leading slash): `whitelist reload`, `op <name>`, `save-all`, `stop`. Mod changes need a restart.
- Many mods need Quilted Fabric API (or Fabric API). Client-only mods must not be installed. Plugins do not work.
