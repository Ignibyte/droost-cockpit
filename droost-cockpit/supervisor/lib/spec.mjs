// The spec of a droost run, read from the folder a session works in.
//
// droost keeps a run's record in a folder of the project that git ignores:
// `run.json` while the run is open, which names the ticket (`work_item.id`)
// and the spec's file (`spec_path`), and `history/run-<id>.json` with the
// spec beside it as `history/run-<id>.spec.md` once the run is over. This
// reads them, and writes nothing.
import fs from 'node:fs';
import path from 'node:path';

// Where droost keeps its runs, as it names the folder now and named it.
export const DROOST_FOLDERS = ['droost/droost-workflow', '.droost-workflow'];
export const MAX_SPEC = 1_048_576;

function record(file) {
  try {
    if (!fs.lstatSync(file).isFile()) return null;
    const read = JSON.parse(fs.readFileSync(file, 'utf8'));
    return read !== null && typeof read === 'object' && !Array.isArray(read) ? read : null;
  } catch {
    return null;
  }
}

const ticketOf = (run) => (typeof run?.work_item?.id === 'string' ? run.work_item.id.trim() : '');

// A spec's file, read: { text }, { tooLarge: file }, or null when it is not
// a file of its own within root (a link, a path that leads out, nothing
// there) or is not UTF-8 text.
function read(root, file) {
  try {
    if (!fs.lstatSync(file).isFile()) return null;
    const real = fs.realpathSync(file);
    if (!real.startsWith(fs.realpathSync(root) + path.sep)) return null;
    if (fs.statSync(real).size > MAX_SPEC) return { tooLarge: path.relative(root, file) };
    const text = new TextDecoder('utf-8', { fatal: true }).decode(fs.readFileSync(real));
    return text.trim() === '' ? null : { text };
  } catch {
    return null;
  }
}

// The latest archived run of a ticket in a droost folder, with its spec.
function archived(root, folder, ticket) {
  let entries;
  try {
    entries = fs.readdirSync(path.join(folder, 'history'));
  } catch {
    return null;
  }
  let latest = null;
  for (const name of entries) {
    if (!name.endsWith('.json')) continue;
    const file = path.join(folder, 'history', name);
    const run = record(file);
    if (!run || ticketOf(run) !== ticket) continue;
    const began = Date.parse(run.started_at);
    const at = Number.isNaN(began) ? fs.statSync(file).mtimeMs : began;
    if (!latest || at > latest.at) latest = { at, run, spec: `${file.slice(0, -'.json'.length)}.spec.md`, base: name.slice(0, -'.json'.length) };
  }
  if (!latest) return null;
  const spec = read(root, latest.spec);
  return spec && { ...spec, run: typeof latest.run.run_id === 'string' && latest.run.run_id ? latest.run.run_id : latest.base };
}

// The spec of the run of a ticket, looked for under each of dirs in turn:
// { text, run }, { tooLarge: file }, or null when there is none to send.
// Where droost has a run open, only that run counts: one on another ticket,
// or on none, is no spec of this ticket. Where no run is open, it is the
// archived copy of the ticket's latest run.
export function runSpec(dirs, ticket) {
  for (const root of dirs) {
    for (const name of DROOST_FOLDERS) {
      const folder = path.join(root, name);
      if (!fs.existsSync(folder)) continue;
      if (fs.existsSync(path.join(folder, 'run.json'))) {
        const run = record(path.join(folder, 'run.json'));
        if (!run || ticketOf(run) !== ticket || typeof run.spec_path !== 'string' || run.spec_path.trim() === '') return null;
        const spec = read(root, path.isAbsolute(run.spec_path) ? run.spec_path : path.join(root, run.spec_path));
        return spec && { ...spec, run: typeof run.run_id === 'string' ? run.run_id : '' };
      }
      const found = archived(root, folder, ticket);
      if (found) return found;
    }
  }
  return null;
}
