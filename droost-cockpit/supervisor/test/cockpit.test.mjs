// The cockpit's client, over a stand-in fetch: it opens no socket.
import test from 'node:test';
import assert from 'node:assert/strict';
import { randomBytes } from 'node:crypto';
import { Cockpit, CockpitError } from '../lib/cockpit.mjs';

// A client whose every call is answered by answer().
function client(answer) {
  return new Cockpit('https://cockpit.example', randomBytes(8).toString('hex'), { fetchImpl: async () => answer() });
}

// What a call to the client threw.
async function refusal(cockpit) {
  try {
    await cockpit.sync(7, {});
  } catch (err) {
    return err;
  }
  assert.fail('the call was not refused');
}

const json = (body, status) => () => new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });

const NOT_THE_COCKPITS = {
  'a JSON object without error': (status) => json({ message: 'no session 7.' }, status),
  'a JSON object whose error is not a string': (status) => json({ error: { line: 'no session 7.' } }, status),
  'a JSON array': (status) => json(['error', 'no session 7.'], status),
  'a JSON string': (status) => json('no session 7.', status),
  'JSON null': (status) => json(null, status),
  'plain text': (status) => () => new Response('404 page not found', { status, headers: { 'Content-Type': 'text/plain' } }),
  'an HTML page': (status) => () => new Response('<html><body><h1>Not Found</h1></body></html>', { status, headers: { 'Content-Type': 'text/html' } }),
  'an empty body': (status) => () => new Response(null, { status }),
};

for (const status of [401, 403, 404, 409, 500, 502]) {
  test(`a ${status} whose body is a JSON object with a string error is the cockpit's own refusal, with its words`, async () => {
    const err = await refusal(client(json({ error: 'no session 7.' }, status)));

    assert.ok(err instanceof CockpitError);
    assert.deepEqual([err.status, err.fromCockpit, err.message], [status, true, 'no session 7.']);
  });

  test(`a ${status} with any other body is not the cockpit's`, async () => {
    for (const [what, answer] of Object.entries(NOT_THE_COCKPITS)) {
      const err = await refusal(client(answer(status)));

      assert.ok(err instanceof CockpitError, what);
      assert.equal(err.status, status, what);
      assert.equal(err.fromCockpit, false, `${what} does not count as the cockpit's`);
    }
  });
}

test('a cockpit that cannot be reached is status 0, and not the cockpit\'s word', async () => {
  const cockpit = new Cockpit('https://cockpit.example', randomBytes(8).toString('hex'), {
    fetchImpl: async () => {
      throw new TypeError('fetch failed');
    },
  });

  const err = await refusal(cockpit);

  assert.deepEqual([err.status, err.fromCockpit], [0, false]);
  assert.match(err.message, /the cockpit did not answer: fetch failed/);
});

test('an answer the cockpit gives is its decoded body', async () => {
  const answer = await client(json({ session: { id: 7 }, commands: [], answers: [] }, 200)).sync(7, {});

  assert.deepEqual(answer, { session: { id: 7 }, commands: [], answers: [] });
});
