// The levers: workflow/workflow.config.mjs, read and checked.

import fs from 'node:fs';
import path from 'node:path';
import { pathToFileURL } from 'node:url';
import { checks } from './checks.mjs';
import { Refusal, sha256 } from './util.mjs';

export const LEVERS = 'workflow/workflow.config.mjs';

/**
 * Loads the levers of the project at root.
 *
 * The answer carries `hash`, the file's sha256: a run keeps the hash it
 * began under, and is refused once the file says something else.
 */
export async function loadConfig(root) {
  const file = path.join(root, LEVERS);
  if (!fs.existsSync(file)) {
    throw new Refusal(`No levers: ${LEVERS} is not there.`);
  }
  const text = fs.readFileSync(file, 'utf8');
  const hash = sha256(text);
  let config;
  try {
    config = (await import(`${pathToFileURL(file).href}?levers=${hash.slice(0, 12)}`)).default;
  }
  catch (error) {
    throw new Refusal(`${LEVERS} does not load: ${error.message}`);
  }
  validate(config);
  return { ...config, hash };
}

function validate(config) {
  const wrong = (what) => {
    throw new Refusal(`${LEVERS}: ${what}`);
  };
  if (config === null || typeof config !== 'object') {
    wrong('its default export is not an object.');
  }
  if (!['interactive', 'agentic'].includes(config.mode)) {
    wrong('mode is interactive or agentic.');
  }
  for (const key of ['tickets', 'phases', 'gates']) {
    if (config[key] === null || typeof config[key] !== 'object') {
      wrong(`${key} is missing.`);
    }
  }
  for (const key of ['specs', 'state']) {
    if (typeof config[key] !== 'string' || config[key] === '') {
      wrong(`${key} names a folder.`);
    }
  }
  const phases = Object.keys(config.phases);
  if (phases.length === 0) {
    wrong('phases names no phase.');
  }
  for (const hold of config.holds ?? []) {
    if (!phases.includes(hold)) {
      wrong(`holds names "${hold}", which is not a phase.`);
    }
  }
  for (const [phase, gates] of Object.entries(config.phases)) {
    for (const gate of gates) {
      if (!(gate in checks) && !(gate in config.gates)) {
        wrong(`phase ${phase} names the gate "${gate}", which is neither one of the workflow's own checks nor in gates.`);
      }
    }
  }
  for (const [name, gate] of Object.entries(config.gates)) {
    if (name in checks) {
      wrong(`gates names "${name}", which is one of the workflow's own checks.`);
    }
    if (typeof gate.run !== 'string' || gate.run === '') {
      wrong(`gate ${name} has no run: the command it is.`);
    }
  }
}
