# Working in this repository

This is the Droost Cockpit: a Symfony 7.4 application on MySQL
(`droost-cockpit/`), a Node supervisor (`droost-cockpit/supervisor/`), and
the ddev add-on that installs them (`install.yaml`, `commands/`,
`docker-compose.droost-cockpit.yaml`). `README.md` says what it does and
what is not built; `docs/design.md` says why it is built this way.

## Every change goes through the workflow

**plan → code → test → document**, on a ticket a person made ready. Do not
edit the application, the supervisor, the add-on or the workflow outside a
run.

```bash
workflow/bin/workflow next        # what starts next, or why nothing does
workflow/bin/workflow status      # where the open run is
workflow/bin/workflow help        # every command
```

In Claude Code the procedure is four skills: `/workflow-next`,
`/workflow-start`, `/workflow-continue`, `/workflow-status`. Any other agent:
read `.claude/skills/workflow-start/SKILL.md`, then
`.claude/skills/workflow-continue/SKILL.md`, and follow them. The reference
is `workflow/README.md`.

Three things are a person's, never an agent's own: making a ticket `ready`,
approving a plan (`workflow approve`), and making a ticket `done`. The
levers (`workflow/workflow.config.mjs`) are not edited during a run.

## Running it

This directory is a ddev project. The application is at
`https://droost-cockpit.ddev.site` (demo sign-in `chad` / `cockpit`).

```bash
ddev start
ddev exec 'cd droost-cockpit && vendor/bin/phpcs'
ddev exec 'cd droost-cockpit && vendor/bin/phpstan analyse'
ddev exec 'cd droost-cockpit && vendor/bin/phpunit'      # over cockpit_test, which it empties
npm test --prefix droost-cockpit/supervisor
node --test workflow/test/
```

`workflow/bin/workflow ci` runs all of these at once, and the check that
the version is one number, with no run open: the same command
`.github/workflows/ci.yml` runs on a push.

## How it is written

- Rules live in the domain services (`droost-cockpit/src/Domain/`); a page,
  an MCP tool and a command all show the same refusal.
- Drupal's coding standard, PHPStan at its highest level, tests over a real
  database.
- Documents and messages are plain sentences that say what is so. A commit
  message is one such sentence.
