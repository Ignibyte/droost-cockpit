#!/bin/sh
# Starts the cockpit's container: a secret of its own, a fresh cache (so the
# classes in extensions/ are found), the schema, then the server.
set -eu
cd /app

# A secret for sessions and form tokens, made once and kept in var/state,
# which is a volume. Written to .env.local so a command run in the container
# (docker exec) reads the same one.
if [ -z "${APP_SECRET:-}" ]; then
  mkdir -p var/state
  if [ ! -s var/state/secret ]; then
    head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n' > var/state/secret
    chmod 600 var/state/secret
  fi
  printf 'APP_SECRET=%s\n' "$(cat var/state/secret)" > .env.local
  chmod 600 .env.local
fi

php bin/console cache:clear --no-interaction >/dev/null

# The database may still be starting. The schema is brought up as soon as it
# answers; the server starts either way, and /health says where things stand.
tries=0
until php bin/console cockpit:migrate --no-interaction; do
  tries=$((tries + 1))
  if [ "$tries" -ge 30 ]; then
    echo "cockpit: the database did not answer; starting anyway. Run 'cockpit migrate' when it does." >&2
    break
  fi
  sleep 2
done

# A session whose supervisor stopped cannot say so itself: once a minute the
# cockpit looks over the open ones.
(
  while sleep 60; do
    php bin/console cockpit:watch --no-interaction >/dev/null 2>&1 || true
  done
) &

exec "$@"
