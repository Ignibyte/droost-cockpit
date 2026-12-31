# TICKET-90: A project's About page becomes Skills: its CLAUDE.md or AGENTS.md to edit, and its hooks and skills

## Summary

The owner said on 2026-12-30: "About should show editable version of the
CLAUDE.md or AGENTS.md. It shoudl then show all the claude hooks and skills.
Rename this to Skills. Most of this stuff on this page can be removed and/or
moved into a settings. We dont need dashboard info here at all".

The link About in a project's bar becomes Skills, at `/p/<project>/skills`,
and `/p/<project>` leads there. The page shows three things and nothing
else: what an agent is told in the project (its `AGENTS.md` and its
`CLAUDE.md`, as the project last sent them), its Claude hooks, and its
skills and commands. The hooks and the skills are read, never changed
there. `cockpit project:sync` sends three more kinds of file so that there
is something to list: `.claude/settings.json`, each skill's `SKILL.md`, and
each command under `.claude/commands/`.

A person edits `AGENTS.md` or `CLAUDE.md` on the page, and the cockpit keeps
the edit: who wrote it, when, and against which text of the file. The
cockpit does not write it into the project. The page shows the edit as a
diff against the project's file and says it is not in the project yet; a
person puts it there with one command of their own on the machine that has
the checkout (`cockpit project:edited <project> AGENTS.md > AGENTS.md`),
looks at it with git and commits it. Once the project sends the file with
the edit's text, the page says the edit is in the project. That is the
recommendation of "How an edit reaches the file" below, and it is the
owner's to say yes or no to.

Everything else About holds goes one of two ways:

| What About holds today | Where it is after |
|---|---|
| the form About: name, where its code is, what it is | Settings (this ticket moves it) |
| Who is in it: the list, let in, take out | Settings (this ticket) |
| Tickets from Jira | Settings (this ticket) |
| What an agent is told first | Settings (this ticket) |
| Facts, from droost brief | Settings, to read (this ticket) |
| Remove…, an admin's | Settings (this ticket) |
| the tickets counted by state | removed: the Projects list and the Tickets page say them |
| Its own documents | removed: the Knowledge page lists them |
| Its seats | removed: the Agents page lists them |

**This ticket is built after TICKET-85.** TICKET-85 makes the project's
Settings page, puts its link in the project's bar and sets the limits
there. This ticket moves onto that page the six rows above, and moves
nothing of the limits. Its code starts
from a commit that holds TICKET-85's.

Left out: changing a hook, a skill or a command on the page; an edit of any
file but the two at the project's root (a nested `CLAUDE.md`, a `SKILL.md`);
making a file the project does not have; hooks and skills that are not the
project's (a person's own `~/.claude`, a plugin's, `.claude/settings.local.json`);
a tool that writes an edit; the cockpit or the supervisor writing into a
checkout; when and how often a project's files are sent (TICKET-89 looks at
why a cockpit that stands alone is sent none); the limits (TICKET-85); and
the version number.

## How an edit reaches the file

The file is in the project's checkout. The cockpit reads a checkout and has
never written to one: the add-on mounts it read-only, the design document
says the cockpit's container has the project read-only and may be on
another machine, and the supervisor, which does run in the checkout, writes
only inside git's own folder. What an agent is told is also the most
valuable thing in a project to change without being seen. Four ways were
weighed.

1. **The cockpit writes the file where it runs beside the checkout.** One
   step for the person. It needs the add-on's mount made writable, does
   nothing for a cockpit on another machine, and makes a signed-in browser
   session a way to change every agent's instructions with no one looking
   at a diff. Turned down.
2. **The supervisor writes the edit into the checkout as an uncommitted
   change.** It runs on the right machine. But a supervisor refuses to take
   work in a checkout with uncommitted changes to tracked files, so the
   edit would block the seat it was meant for; and with `--worktrees` an
   uncommitted change in the checkout is in no ticket's worktree, so no
   agent would read it. It would also be the first thing the cockpit tells
   a supervisor to do to a project's files. Turned down.
3. **The page is read-only, with a copy button.** Nothing new to trust. It
   is not what was asked for: nothing is edited, nothing says who wanted
   which change, and the words are lost with the browser tab. Turned down.
4. **The cockpit keeps the edit, and a person puts it into the checkout.**
   Recommended. The edit is written on the page and kept with who and when.
   It reaches the file by a command the person runs where the checkout is,
   which prints the edit and writes nothing itself; the person's shell
   writes the file, `git diff` shows it, and a person commits it. The cost
   is that an edit is two steps and is not live when Save is pressed, and
   the page has to say so until the project sends the file again. In
   return: only a person writes an edit, every edit is kept with who and
   when, the change is shown as a diff before and after it lands, nothing
   reaches an agent that a person with the checkout did not put there, and
   the cockpit still writes to no checkout.

An agent is told the file, never the edit: `document_read` and the Knowledge
page go on answering the file as the project sent it.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| where is the link About? | `CoreNav`, in the project's bar, with the icon `settings` | `droost-cockpit/src/Web/CoreNav.php::new NavItem('About', 'cockpit_project', $in, 'settings'` |
| what does the page show? | facts, documents, seats, people; and forms | `droost-cockpit/src/Controller/ProjectController.php::One project: what it is, its facts, its documents, its seats, its people.` |
| which cards does its template have? | counts, first words, facts, documents, About, who is in it, Jira, seats | `droost-cockpit/templates/project/show.html.twig::Who is in it` |
| where do its forms land after a save? | back on About, at the card | `droost-cockpit/src/Controller/ProjectController.php::'_fragment' => 'first-prompt'` |
| is what an agent is first told a setting? | yes, the owner decided so | `docs/design.md::What an agent is first told.` |
| who may set it today? | a manager who reaches the project; an agent's seat is refused | `droost-cockpit/src/Domain/Queue.php::does not set them` |
| which files does a sync keep? | five at the root, and three folders | `droost-cockpit/src/Cli/ProjectSync.php::private const FILES = ['AGENTS.md', 'CLAUDE.md', 'README.md', 'droost/droost.yml', 'droost.yml'];` |
| does anything send a project's hooks? | no | `none: .claude/settings.json` |
| does anything send its commands? | no | `none: .claude/commands` |
| what may a document's path and size be? | any path inside the project, at most 1 MiB | `droost-cockpit/src/Domain/Knowledge.php::a document needs its path inside the project.` |
| how does a seat send documents? | `PUT /documents` of the work-items API | `droost-cockpit/src/Controller/Api/WorkItemsController.php::PUT /documents: the project's own files.` |
| what does the cockpit do with a checkout? | reads it, for a diff | `droost-cockpit/src/Domain/Checkout.php::A git checkout of a project's code, read for the change it holds.` |
| which folder is the checkout? | the one `COCKPIT_PROJECT_DIR` names | `droost-cockpit/config/services.yaml::cockpit.project_dir: '%env(COCKPIT_PROJECT_DIR)%'` |
| can the add-on's cockpit write to it? | no: it is mounted read-only | `docker-compose.droost-cockpit.yaml::The project's checkout, read-only: its documents, and its diffs.` |
| what does the design say of writing to a checkout? | the container has it read-only and may be elsewhere; the supervisor is on the host | `docs/design.md::container has the project read-only and may be on another machine` |
| what does the supervisor write in a checkout? | lines in git's own folder, no tracked file | `droost-cockpit/supervisor/lib/worktree.mjs::const file = path.join(common, 'info', 'exclude');` |
| does a supervisor work in a checkout with uncommitted changes? | no, unless told to | `docs/supervisor-api.md::with no uncommitted changes to tracked files` |
| does a worktree hold the checkout's uncommitted changes? | no | `docs/supervisor-api.md::changes in the checkout do not stop a ticket and are not in its worktree.` |
| what may the cockpit tell a supervisor to do? | message, pause, resume, stop, mode, model: nothing about a file | `docs/supervisor-api.md::never one that skips permissions` |
| does an agent's session load the project's hooks? | yes: the project's settings are a source | `droost-cockpit/supervisor/lib/claude.mjs::settingSources: ['user', 'project', 'local']` |
| where does PHP write a file today? | where a person names a folder at the command line | `droost-cockpit/src/Command/SkillsCommand.php::or writes them where the person says.` |
| what does "skills" mean in the cockpit already? | the cockpit's own, for a person's agent | `droost-cockpit/src/Command/SkillsCommand.php::the skills for the person's own agent` |
| is there a place for an edit? | no | `none: document_edits` |
| is there a Skills page? | no | `none: cockpit_skills` |
| who makes the Settings page? | TICKET-85, which names this ticket | `workflow/tickets/open/TICKET-85-a-project-has-a-settings-page-and-the-limits-are-set-there.md` |
| is there a rule that only a person does a thing? | yes, removing; the check of actions names it | `droost-cockpit/src/Web/Actions.php::The rule refuses every actor that is not a person` |
| where is a document read on a page? | the Knowledge page's document | `droost-cockpit/src/Controller/KnowledgeController.php::One of the project's own documents, as it last sent it.` |
| does Knowledge list the documents? | yes | `droost-cockpit/templates/knowledge/index.html.twig::The project's documents` |
| are documents given to a seat? | yes, by a tool and as resources | `droost-cockpit/tests/McpTest.php::testDocumentsAreResources` |
| are the counts by state elsewhere? | the Projects list has them | `droost-cockpit/src/Controller/ProjectController.php::'counts' => $this->cockpit->projects->counts($project)` |
| are the seats elsewhere? | the Agents page | `README.md::sees each seat's health` |
| are the facts anywhere but About? | in `project_get`'s answer, on no other page | `droost-cockpit/src/Mcp/CoreTools.php::its facts (stack, versions, conventions)` |
| is there something that makes a diff? | yes | `droost-cockpit/src/Domain/Diff.php::Unified diffs: counting them, reading them for a page, and making one.` |
| is there a reader of YAML, for a skill's first lines? | yes | `droost-cockpit/composer.json::"symfony/yaml"` |
| is there an icon for Skills? | no; `settings` is About's today | `droost-cockpit/templates/_icons.html.twig::'settings':` |
| which test names the bar's links? | the pages' test | `droost-cockpit/tests/PagesTest.php::['Tickets', 'Queue', 'Runs', 'Specs', 'Knowledge', 'About', 'Settings']` |
| which documents name About? | the README, the design document, the style guide | `README.md::On a project's About page` |
| who looks at how files reach a cockpit that stands alone? | TICKET-89 | `workflow/tickets/open/TICKET-89-a-project-s-knowledge-page-shows-the-project-s-wiki-pages.md` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | A project's bar has the link Skills where About was, and no link About. `/p/<project>` leads to `/p/<project>/skills`. To a person who is not in the project both addresses are answered as not found. | `droost-cockpit/tests/SkillsTest.php::testSkillsIsWhereAboutWasAndTheProjectsAddressLeadsThere`, `droost-cockpit/tests/NavTest.php::testEveryCoreEntryHasAnIconOfItsOwn`, `droost-cockpit/tests/PagesTest.php::testLinksAreTwoBarsAcrossTheTop`, `droost-cockpit/tests/ReachTest.php::testPagesAndFormsOfAnotherProjectAreNotFound` |
| AC-2 | The Skills page shows the project's `AGENTS.md` and its `CLAUDE.md`, those at the project's root, each with its text as the project last sent it and when that was, `AGENTS.md` first. A project that sent one of them is shown that one. A project that sent neither is told so, with the command that sends them, and is shown no form. | `droost-cockpit/tests/SkillsTest.php::testPageShowsTheFilesTheProjectSent` |
| AC-3 | `cockpit project:sync` keeps, beside what it kept before, `.claude/settings.json`, each `.claude/skills/<name>/SKILL.md` and each `.md` file under `.claude/commands/`. It does not keep `.claude/settings.local.json`, any other file under `.claude`, or a file or folder reached through a symlink. One of them that is gone from the project is gone from the cockpit after the next sync. | `droost-cockpit/tests/CliTest.php::testSyncKeepsTheProjectsClaudeFiles` |
| AC-4 | The page lists the hooks in the project's `.claude/settings.json`, in the file's order: for each, the event it fires on, what it matches or that it matches everything, its kind, and its command or its prompt. Nothing else of that file is on the page. The list has no form. A project that sent no such file is told it sent none. A file that is not JSON, or whose hooks are not laid out as hooks are, is said to be unreadable, with no hook listed, and the page still answers. | `droost-cockpit/tests/SkillsTest.php::testHooksAreListedInTheFilesOrder`, `droost-cockpit/tests/SkillsTest.php::testHooksSkillsAndCommandsAreReadFromTheText` |
| AC-5 | The page lists the project's skills, each `.claude/skills/<name>/SKILL.md` with its name and its description, and its commands, each `.md` file under `.claude/commands/` as `/<name>` (one in a subfolder as `/<folder>:<name>`) with its description, or its first line of text where it has none. Each is a link to that document as the project sent it. One with no description and no text says it has none. The list has no form. | `droost-cockpit/tests/SkillsTest.php::testSkillsAndCommandsAreListedWithWhatTheySay` |
| AC-6 | A person in the project changes the text of `AGENTS.md` or `CLAUDE.md` in a plain box of text on the page and saves: the cockpit keeps the edit with who saved it and when. The page then says that an edit by that person is not in the project yet, shows the lines it adds and removes against the project's file, and names the command and the link that give the edit's text. The project's document is unchanged: its page under Knowledge and `document_read` answer the text the project sent. | `droost-cockpit/tests/SkillsTest.php::testPersonsEditIsKeptAndTheDocumentIsUnchanged` |
| AC-7 | Saving an edit writes nothing to a checkout: with `COCKPIT_PROJECT_DIR` naming a checkout that holds the file, the file there is byte for byte what it was. | `droost-cockpit/tests/SkillsTest.php::testSavingWritesNothingToCheckout` |
| AC-8 | `cockpit project:edited <project> <path>` prints the waiting edit's text, byte for byte and nothing else, and exits 0. When no edit waits for that file it prints nothing, says so on standard error and exits with another number. The page's link answers the same bytes as a file of plain text to download. | `droost-cockpit/tests/CliTest.php::testEditedPrintsTheWaitingEditsBytes`, `droost-cockpit/tests/SkillsTest.php::testLinkAnswersTheEditsBytesAsFile` |
| AC-9 | When the project next sends the file with exactly the edit's text, the page says the edit is in the project and since when, and no edit waits. When the project sends a text that is neither the edit's nor the one the edit was written against, the edit still waits, the page says the project's file changed after the edit was written, and the lines shown are against the file as it is now. | `droost-cockpit/tests/SkillsTest.php::testEditIsInTheProjectOnceTheProjectSendsItsText` |
| AC-10 | A save is refused, keeps nothing and says why: when the text is the project's file unchanged; when it is over 1 MiB; when the path is not `AGENTS.md` or `CLAUDE.md` at the root; when the project has not sent that file; and when another edit of the file was saved after the form was opened, which names who saved it and leaves what was typed in the form. | `droost-cockpit/tests/SkillsTest.php::testSaveIsRefusedAndKeepsNothing` |
| AC-11 | Only a person writes or withdraws an edit. No tool that does either is listed, the rule refuses an actor that is not a person and says that what an agent is told is a person's to change, and `cockpit actions` names the two actions as an exception of that name. | `droost-cockpit/tests/SkillsTest.php::testOnlyPersonWritesOrWithdrawsEdit`, `droost-cockpit/tests/ActionsTest.php::testCockpitsOwnActionsAreAsInventoried`, `droost-cockpit/tests/ActionsTest.php::testActionsCommandPrintsAndFails` |
| AC-12 | A person in the project withdraws a waiting edit: no edit waits, and the file is shown as the project sent it. Under each file the page lists the edits it had, the newest first, each with who saved it, when, and what became of it: waiting, in the project, withdrawn and by whom, or replaced by a later one. | `droost-cockpit/tests/SkillsTest.php::testPersonWithdrawsEditAndThePageListsTheEdits` |
| AC-13 | The project's Settings page holds what About held that is a setting: the form of its name, where its code is and what it is; who is in it, with let in and take out; Tickets from Jira; what an agent is told first; its facts, to read; and, for an admin, Remove…. Each form's save lands on Settings again, and each is held to the rule it was held to: someone who is not an admin is shown no form to let in, take out or set Jira, and is refused when they send one. | `droost-cockpit/tests/SettingsPagesTest.php::testSettingsHoldsWhatAboutHeld`, `droost-cockpit/tests/MembersTest.php::testAdminLetsInAndTakesOutOnTheSettingsPage`, `droost-cockpit/tests/JiraTest.php::testAdminAndOperatorSetProjectToReadJira`, `droost-cockpit/tests/JiraTest.php::testSettingIsRefusedAndNothingTakesSecret`, `droost-cockpit/tests/QueuePagesTest.php::testPersonSetsFirstWords`, `droost-cockpit/tests/RemovingTest.php::testAdminRemovesProjectAndNothingOfItIsAnywhere` |
| AC-14 | The Skills page has none of these: the tickets counted by state, the list of the project's documents, its seats, its facts, and the forms AC-13 names. The link to a project's people from the People page, and the link to what an agent is told first from the Queue page, lead to those parts of Settings. | `droost-cockpit/tests/SkillsTest.php::testPageHoldsNothingElseAboutHeld`, `droost-cockpit/tests/MembersTest.php::testAdminLetsInAndTakesOutOnTheSettingsPage`, `droost-cockpit/tests/QueuePagesTest.php::testPersonSetsFirstWords` |

## Test plan

- A new `droost-cockpit/tests/SkillsTest.php`, over a real database, with a
  project fixture that holds `AGENTS.md`, `CLAUDE.md`,
  `.claude/settings.json`, two skills, a command in a subfolder, a
  `settings.local.json` and a symlinked folder:
  - the page and its three parts, with one file, both and neither (AC-2);
    hooks listed, none, and a file that cannot be read (AC-4); skills and
    commands, their names and descriptions (AC-5);
  - an edit saved, its diff, the document unchanged for the Knowledge page
    and `document_read` (AC-6); the checkout's file byte for byte (AC-7);
    the edit in the project after a sync, and a file that changed
    meanwhile (AC-9); each refusal (AC-10); a seat refused by the rule and
    no tool listed (AC-11); withdrawing, and the list of edits (AC-12).
- `droost-cockpit/tests/CliTest.php`: what `project:sync` keeps and leaves
  (AC-3); `project:edited` with an edit and with none (AC-8).
- `droost-cockpit/tests/NavTest.php` and `PagesTest.php`: the bar's links,
  and `/p/<project>` leading to Skills (AC-1); `ReachTest.php`: both
  addresses for someone outside the project (AC-1).
- `droost-cockpit/tests/ActionsTest.php`: the two actions and the new
  exception (AC-11).
- `droost-cockpit/tests/MembersTest.php`, `JiraTest.php`,
  `QueuePagesTest.php`, `RemovingTest.php`: what they do on About they do
  on Settings, with the same refusals (AC-13); what is no longer on Skills,
  and the two links (AC-14).
- By hand in the browser, on the development cockpit: edit `AGENTS.md`,
  read the diff, run `cockpit project:edited` into the checkout, sync, and
  see the page say the edit is in the project; the page at a narrow width.

## Documentation

- `README.md`: the rows of "The pages" (Projects no longer speaks of an
  About page; a row for Skills; Settings' row gains what moved); the three
  places that send a person to "the project's About page"; what
  `cockpit project:sync` sends; the new command `project:edited`; the new
  exception in "Every action has a tool or a command"; and "What is not
  built" (the cockpit writes an edit into no checkout; a hook or a skill is
  not changed on a page).
- `docs/design.md`: the list of the project's bar, which names About; and a
  decision of 2026-12-30: why an edit is kept and put into the checkout by
  a person, the three ways turned down, why only a person writes one, and
  why the hooks and skills are read from what the project sends.
- `docs/extending.md`: the icons' names gain `skills`.
- `droost-cockpit/public/styleguide.html`: the bar's sample link About
  becomes Skills.


## Realized

### Why, where the diff does not say

- **The owner's answers were the recommended ones** (2026-12-30): the
  cockpit keeps an edit and a person puts it into the checkout with one
  command; any person in the project may write an edit and no seat; what an
  agent is told first and the facts are on Settings; `.claude/settings.json`
  is kept whole as a document and only its hooks are listed; the counts,
  the documents list and the seats leave the page. No criterion changed.
- **What had moved since the plan was written.** The Summary and the
  grounding describe About and the bar as they were. By the time this was
  built TICKET-85's Settings page was there, with the icon `gear`, the
  blocks `settings_limits` and `settings_more`, and a bar of seven links
  that ends in Settings; TICKET-86 had taken Activity out of the cockpit's
  bar; TICKET-84 had made the Dashboard's panels fold; TICKET-83 had added
  page components. So Skills is the sixth of the project's seven links,
  between Knowledge and Settings, not the last; the cards moved from About
  are in `settings_more`, after Limits; and About's icon `settings` is no
  link's now (the template and the style guide still have the shape).
- **`/p/<project>` keeps its route name, `cockpit_project`,** and answers
  301 to `/p/<project>/skills` after the same check of the project, so the
  crumbs of every project page, which link to it, still lead somewhere and
  none had to change. To a person not in the project it is 404, not a
  redirect.
- **The forms moved from About have new addresses and route names**, under
  `/p/{project}/settings/` and `cockpit_settings_`: `about` (was `/edit`),
  `first-prompt`, `members/add`, `members/remove`, `jira`. A route that
  starts `cockpit_settings` marks Settings in the bar. The old addresses
  are gone with no redirect, as TICKET-85 did for the form of limits. The
  CSRF ids (`project`, `members`, `project-jira`) and every rule are as
  they were. Adding a project lands on its Settings page, where people are
  let in; a removal that is refused lands on Settings, at Remove.
- **The exception is named `told`.** Removing's refusal says what removing
  is; this one says what an agent is told is a person's to change.
- **An edit is the whole text, with the file's text it was written against
  kept as a sha256.** Nothing is patched or merged: when the project's file
  moves, the edit still waits and its lines are shown against the file as it
  is now. One edit waits for a file; a later save marks the earlier one
  `replaced`.
- **"Saved after the form was opened" is told by the newest edit's id.**
  The form carries the id of the newest edit the file had when the page was
  drawn (`seen`); a save whose `seen` is not the newest now is refused with
  409, names who saved it, and the page is drawn again with what was typed
  in the box and the other person's edit shown. That page's form carries the
  new id, so saving again from it replaces theirs, and says so.
- **A browser's line ends.** A browser sends a box's lines with CR LF, and
  drops one line break after `<textarea>`. Where the project's file has no
  CR LF the typed text's are made LF again (`DocumentEdits::typed()`), so an
  untouched box is "unchanged" and a diff shows only the lines changed; and
  the page always writes one line break after the tag.
- **`Knowledge::putDocument()` marks an edit as in the project**, in one
  line at its top and one private method, so a sync and a seat's
  `PUT /documents` both do it. It is kept small for TICKET-89, which
  changes the same method.
- **A symlink.** Nothing under `.claude` that is reached through a symlink
  is kept, the folder `.claude` itself included: a link may lead out of the
  project. What the sync kept before is read as it was.
- **A skill with no description** shows its first line of text, as a
  command does; the criterion says so of commands and is silent on skills.
- **The migration is `Version20261231010000`** and is not transactional,
  as every migration here: MySQL commits around `CREATE TABLE`.
- **The version** is not changed.

### What was built

- **The Skills page**: `src/Controller/SkillsController.php`
  (`cockpit_skills`, `cockpit_skills_edit`, `cockpit_skills_withdraw`,
  `cockpit_skills_edited`) and `templates/skills/index.html.twig`.
- **The rule of edits**: `src/Domain/DocumentEdits.php`, the entity
  `src/Entity/DocumentEdit.php`, the table `document_edits`
  (`migrations/Version20261231010000.php`), and the marking in
  `src/Domain/Knowledge.php`.
- **Reading hooks, skills and commands**: `src/Domain/ClaudeFiles.php`.
- **What a sync sends**: `src/Cli/ProjectSync.php` (`claude()`).
- **The command**: `src/Command/ProjectEditedCommand.php`, and the case
  `project:edited` in the add-on's `commands/host/cockpit`.
- **Settings**: `src/Controller/SettingsController.php` and
  `templates/settings/index.html.twig` hold the cards The project, What an
  agent is told first, Facts, Who is in it, Tickets from Jira and Remove the
  project. `src/Controller/ProjectController.php` keeps the Projects page,
  adding, removing and the redirect; `templates/project/show.html.twig` is
  removed.
- **The bar and the icon**: `src/Web/CoreNav.php`,
  `templates/_icons.html.twig` (`skills`), `public/styleguide.html`.
- **The check of actions**: `src/Web/Actions.php` (`told`).
- **The links**: `templates/people/index.html.twig` and
  `templates/queue/index.html.twig` lead to Settings; the words "About
  page" on the Dashboard, the Projects page and the People page say
  Settings.
- **Tests**: `tests/SkillsTest.php` and `tests/Support/ClaudeProject.php`
  (new); `CliTest`, `SettingsPagesTest`, `ActionsTest`, `NavTest`,
  `PagesTest`, `ReachTest`, `MembersTest`, `JiraTest`, `QueuePagesTest` and
  `RemovingTest` changed for what moved.
- **Documents**: `README.md`, `docs/design.md`, `docs/extending.md`.

### How to check it

```bash
ddev exec 'cd droost-cockpit && vendor/bin/phpunit tests/SkillsTest.php tests/CliTest.php tests/SettingsPagesTest.php'
```

In the browser, on the development cockpit, after `ddev cockpit
project:sync`: open a project, which lands on Skills; change `AGENTS.md` in
its box and save; read the lines added and removed; in the checkout run
`ddev cockpit project:edited AGENTS.md > AGENTS.md` and `git diff`; sync
again, and the page says the edit is in the project. Settings holds the
cards that were on About.

**Not checked by hand.** This was built in a git worktree, and the
development site serves the main checkout, so no page of it was opened in a
browser: not the edit, the diff, the command into a checkout and the sync
that the test plan names, and not the page at a narrow width. What the
tests prove instead: every criterion, through the pages' own controllers
over a real database; the command run as the script itself with a shell
writing what it prints into a file, which is then the edit byte for byte;
and a sync of a folder on disk with links in it. How the page looks, at any
width, nobody has seen.
