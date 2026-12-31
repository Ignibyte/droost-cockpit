// The supervisor's side of docs/supervisor-api.md: a small HTTP client for the
// cockpit's /work-items/v1 routes, sent with the seat's bearer token.

// A refusal is the cockpit's own when its body is what the cockpit answers
// on every refusal: a JSON object whose `error` is a string. Anything else
// with the same status (an empty body, the plain text of ddev's router while
// the project restarts, an HTML page) came from something in between.
export function isCockpitRefusal(decoded) {
  return decoded !== null && typeof decoded === 'object' && !Array.isArray(decoded) && typeof decoded.error === 'string';
}

export class CockpitError extends Error {
  constructor(status, message, fromCockpit = false) {
    super(message);
    this.status = status;
    // True only when the cockpit itself refused: see isCockpitRefusal().
    this.fromCockpit = fromCockpit;
  }
}

export class Cockpit {
  constructor(url, token, { fetchImpl = fetch, timeoutMs = 20_000 } = {}) {
    this.base = `${String(url).replace(/\/+$/, '')}/work-items/v1`;
    this.token = token;
    this.fetch = fetchImpl;
    this.timeoutMs = timeoutMs;
  }

  // One call. Answers the decoded body, or throws a CockpitError carrying the
  // status (0 when the cockpit could not be reached at all) and whether the
  // refusal was the cockpit's own.
  async call(method, path, body) {
    let response;
    try {
      response = await this.fetch(this.base + path, {
        method,
        headers: { Authorization: `Bearer ${this.token}`, 'Content-Type': 'application/json', Accept: 'application/json' },
        body: body === undefined ? undefined : JSON.stringify(body),
        signal: AbortSignal.timeout(this.timeoutMs),
      });
    } catch (err) {
      throw new CockpitError(0, `the cockpit did not answer: ${err?.message || err}`);
    }
    let decoded;
    try {
      decoded = await response.json();
    } catch {
      // An answer with no JSON body: the status says what it is.
    }
    if (!response.ok) throw new CockpitError(response.status, decoded?.error || `the cockpit answered ${response.status}`, isCockpitRefusal(decoded));
    return decoded ?? {};
  }

  seat() { return this.call('GET', '/seat').then((b) => b.seat); }
  heartbeat(state, note = '', about = {}) { return this.call('POST', '/heartbeat', { state, note, about }); }
  items(status) { return this.call('GET', `/items${status ? `?status=${encodeURIComponent(status)}` : ''}`).then((b) => b.items || []); }
  item(id) { return this.call('GET', `/items/${encodeURIComponent(id)}`).then((b) => b.item); }
  release(id, reason) { return this.call('POST', `/items/${encodeURIComponent(id)}/release`, { reason }); }
  putDiff(id, diff, base, head) { return this.call('PUT', `/items/${encodeURIComponent(id)}/diff`, { diff, base, head }); }
  putSpec(id, body, run) { return this.call('PUT', `/items/${encodeURIComponent(id)}/spec`, { body, run }); }
  queueNext(data = {}) { return this.call('POST', '/queue/next', data); }
  openSession(data) { return this.call('POST', '/sessions', data).then((b) => b.session); }
  openSessions() { return this.call('GET', '/sessions?status=open').then((b) => b.sessions || []); }
  sync(id, data) { return this.call('POST', `/sessions/${id}/sync`, data); }
  request(id, data) { return this.call('POST', `/sessions/${id}/requests`, data).then((b) => b.request); }
}
