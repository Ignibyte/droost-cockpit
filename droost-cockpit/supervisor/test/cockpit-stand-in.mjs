// A stand-in cockpit for a supervisor started as its own process: loaded with
// `node --import`, it answers the supervisor's requests in-process, so the
// test opens no socket. It answers a supervisor starting: its seat (given as
// JSON in STAND_IN_SEAT), no session left open, and no ticket.
const seat = JSON.parse(process.env.STAND_IN_SEAT ?? '{}');

globalThis.fetch = async (resource) => {
  const url = new URL(String(resource));
  const answer = {
    '/work-items/v1/seat': { seat },
    '/work-items/v1/sessions': { sessions: [] },
    '/work-items/v1/heartbeat': { seat: seat.name },
    '/work-items/v1/queue/next': { ticket: null, why: 'nothing is ready for this seat.', session: null, agent: seat.agent },
  }[url.pathname];
  return new Response(JSON.stringify(answer ?? { error: 'no such route' }), {
    status: answer ? 200 : 404,
    headers: { 'Content-Type': 'application/json' },
  });
};
