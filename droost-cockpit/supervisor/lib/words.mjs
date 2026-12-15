// What the supervisor tells an agent it hosts, and how it says a step in
// one line: the same for Claude Code and for Codex.

export const SUPERVISED_NOTE = [
  'You are running under a supervisor, not in a terminal with a person at it.',
  'A person is reachable only through AskUserQuestion: use it whenever the work needs a decision, a credential or a step done by hand.',
  'When the workflow gives you a question to ask (a hold, a sign-off on a plan or on finished work, an approval of an operator step), ask it exactly as the workflow wrote it: the same question, the same option labels, nothing reworded, merged or added, because the workflow matches the answer word for word.',
  'An operator step (a waiver, a bypass, a reset) is approved by the person through that question, never by asking them to type a command.',
  'Report progress in short plain lines.',
  'A gate run (droost workflow:run) spends a limited number of attempts: read its whole output, fix every failure, and only then run it again.',
].join(' ');

export const clip = (text, most = 500) => {
  const s = String(text ?? '').replace(/\s+/g, ' ').trim();
  return s.length > most ? `${s.slice(0, most - 1)}…` : s;
};

export const now = () => new Date().toISOString();

// A tool call in one line: what it runs or the file it touches. Never the
// whole input: no file contents, no environment.
export function summarise(tool, input) {
  const what = input?.command ?? input?.file_path ?? input?.path ?? input?.pattern ?? input?.url ?? input?.description ?? input?.skill ?? '';
  return clip(`${tool} ${typeof what === 'string' ? what : ''}`, 500);
}
