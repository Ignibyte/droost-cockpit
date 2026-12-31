# Extensions

A class in this folder (namespace `CockpitExtension\`) is a service of the
cockpit, found without being listed anywhere. See `docs/extending.md` in the
repository for what one can do: listen for the cockpit's events, add MCP
tools, add panels to the dashboard and to a ticket's page, add checks to an
agent's health, add pages and menu links, and add components of a page and
sources of a chart. A component of a page is a folder here that holds its
class, its template (`<name>.html.twig`) and its stylesheet (`<name>.css`).

Nothing in this folder belongs to the cockpit itself, so updating the
cockpit never touches it.
