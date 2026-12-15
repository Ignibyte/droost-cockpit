// The levers: what a run in this repository is held to.
//
// It is a file so that loosening a gate shows in review as a diff. A run
// keeps this file's hash from when it began, and is refused once the file
// says something else: the rules do not change under a run.

const PHP = ['droost-cockpit/src/', 'droost-cockpit/tests/', 'droost-cockpit/bin/'];
const APP = [
  ...PHP,
  'droost-cockpit/templates/',
  'droost-cockpit/config/',
  'droost-cockpit/migrations/',
  'droost-cockpit/public/',
  'droost-cockpit/extensions/',
  'droost-cockpit/composer.json',
  'droost-cockpit/composer.lock',
];
const SUPERVISOR = ['droost-cockpit/supervisor/'];
const WORKFLOW = ['workflow/lib/', 'workflow/bin/', 'workflow/test/', 'workflow/workflow.config.mjs'];

// The analysers and the suites, each a command run from the repository's
// root. `when`: the gate runs only if the run changed something under one of
// these paths; otherwise it is recorded skipped, never passed.
const analysers = ['phpcs', 'phpstan'];
const suites = ['phpunit', 'supervisor_tests', 'workflow_tests'];

export default {

  // interactive: a phase named in `holds` stops, once its gates pass, for the
  //   person's yes (workflow approve).
  // agentic: plan through document without stopping.
  mode: 'interactive',

  // The plan is the cheapest moment to be told the request was understood
  // wrong, so it is the one phase held by default.
  holds: ['plan'],

  tickets: { dir: 'workflow/tickets', prefix: 'TICKET' },
  specs: 'workflow/specs',
  state: 'workflow/state',

  // The phases in order, and the gates that close each. A name is one of
  // the workflow's own checks (workflow/lib/checks.mjs) or a command in
  // `gates` below.
  phases: {
    // No code to measure yet. The plan must have looked, and written only
    // the spec.
    plan: ['spec_shape', 'docs_declared', 'plan_grounded', 'plan_wrote_no_code'],

    // The analysers, on code that now exists.
    code: ['criteria_as_approved', ...analysers],

    // The suites, the analysers again over the tests just written, and each
    // criterion tied to the test that proves it.
    test: ['criteria_as_approved', ...analysers, ...suites, 'tests_changed', 'criteria_verified'],

    // The documents the plan named, what was built written into the spec,
    // and then everything once more: the last net before review.
    document: [
      'docs_changed', 'realized', 'versions_agree',
      'criteria_as_approved', 'criteria_verified', 'tests_changed',
      ...analysers, ...suites,
    ],
  },

  gates: {
    phpcs: {
      run: "ddev exec 'cd droost-cockpit && vendor/bin/phpcs'",
      when: PHP,
    },
    phpstan: {
      run: "ddev exec 'cd droost-cockpit && vendor/bin/phpstan analyse --no-progress'",
      when: [...PHP, 'droost-cockpit/config/'],
    },
    // Over a real database, cockpit_test, which the suite empties. About a
    // minute.
    phpunit: {
      run: "ddev exec 'cd droost-cockpit && vendor/bin/phpunit'",
      when: [...APP, 'docs/'],
      timeout: 1200,
    },
    supervisor_tests: {
      run: 'npm test --prefix droost-cockpit/supervisor',
      when: SUPERVISOR,
    },
    workflow_tests: {
      // Named by a glob the shell expands: Node 22 does not take a folder.
      run: 'node --test workflow/test/*.test.mjs',
      when: WORKFLOW,
    },
  },

  // Where a test lives: what `Verified by` in a spec may name.
  tests: ['droost-cockpit/tests/', 'droost-cockpit/supervisor/test/', 'workflow/test/'],

  // tests_changed: code that changed has a test that changed with it.
  pairs: [
    { name: 'the cockpit', source: ['droost-cockpit/src/'], tests: ['droost-cockpit/tests/'] },
    {
      name: 'the supervisor',
      source: ['droost-cockpit/supervisor/lib/', 'droost-cockpit/supervisor/bin/'],
      tests: ['droost-cockpit/supervisor/test/'],
    },
    { name: 'the workflow', source: ['workflow/lib/', 'workflow/bin/'], tests: ['workflow/test/'] },
  ],

  // versions_agree: the version is one number in each of these places.
  versions: [
    { file: 'README.md', match: /This is version (\d+\.\d+\.\d+)/ },
    { file: 'droost-cockpit/src/Cockpit.php', match: /const VERSION = '(\d+\.\d+\.\d+)'/ },
    { file: 'droost-cockpit/supervisor/package.json', match: /"version": "(\d+\.\d+\.\d+)"/ },
    { file: 'droost-cockpit/supervisor/bin/supervisor.mjs', match: /supervisor: '(\d+\.\d+\.\d+)'/ },
  ],

};
