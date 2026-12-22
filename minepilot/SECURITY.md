# Security Policy

## Reporting a vulnerability

Please do **not** open a public issue for security problems. Report them privately through GitHub's "Report a
vulnerability" feature on the MinePilot repository (Security tab). Include the affected version, steps to
reproduce and the impact.

We aim to acknowledge reports within 7 days.

## Scope

Of particular interest: anything that lets the AI act without the user's approval, reach another server or the
host, read or leak credentials (AI API keys, OAuth tokens), bypass the path or URL restrictions, or let one
user use another user's AI connection or conversation.

## Supported versions

Only the latest released version receives security fixes. Version 0.1.0 has not been run or tested yet.

## Note on imported ChatGPT credentials

"Import credentials" relies on a registration that **the user made with their own local sign-in**. MinePilot
cannot prove who created it. It refuses OpenAI's placeholder client id and a list of known client ids of other
apps, can be restricted to a client id pattern (`chatgpt_import_client_id_pattern`), refreshes the tokens once
and verifies the new ID token. These checks do not show that the registration was created for MinePilot or by
the person pasting it. Import only credentials you created yourself, and never paste credentials that another
person or another application gave you. Administrators who do not want this can switch off ChatGPT plan login.

How MinePilot protects users and servers: [docs/security.md](docs/security.md).
