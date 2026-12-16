#!/usr/bin/env bats

# The add-on installed into a new ddev project, once from this checkout and
# once from the latest release, as ddev's own add-ons are tested. After
# `ddev restart` the cockpit's /health, on the project's port 8787, must
# answer ok with the version. .github/workflows/install.yml runs this on
# every push and pull request.
#
# Here, with bats-core, bats-assert, bats-file and bats-support installed,
# from this directory:
#   bats tests
#   bats tests --filter-tags '!release'   # the checkout alone

setup() {
  set -eu -o pipefail

  export GITHUB_REPO=Ignibyte/droost-cockpit

  TEST_BREW_PREFIX="$(brew --prefix 2>/dev/null || true)"
  export BATS_LIB_PATH="${BATS_LIB_PATH}:${TEST_BREW_PREFIX}/lib:/usr/lib/bats"
  bats_load_library bats-assert
  bats_load_library bats-file
  bats_load_library bats-support

  export DIR="$(cd "$(dirname "${BATS_TEST_FILENAME}")/.." >/dev/null 2>&1 && pwd)"
  export PROJNAME="test-droost-cockpit"
  mkdir -p "${HOME}/tmp"
  export TESTDIR="$(mktemp -d "${HOME}/tmp/${PROJNAME}.XXXXXX")"
  export DDEV_NONINTERACTIVE=true
  export DDEV_NO_INSTRUMENTATION=true
  export CI=true
  ddev delete -Oy "${PROJNAME}" >/dev/null 2>&1 || true
  cd "${TESTDIR}"
  run ddev config --project-name="${PROJNAME}" --project-tld=ddev.site
  assert_success
  run ddev start -y
  assert_success
}

# The cockpit answers ok with the version given. It migrates as it starts
# and answers 503 until it has, so it is asked every two seconds for up to a
# minute.
health_checks() {
  local version="$1"
  local url="https://${PROJNAME}.ddev.site:8787/health"
  for _ in $(seq 1 30); do
    run curl -sk "${url}"
    if [[ "${output}" == *'"ok":true'* ]]; then
      break
    fi
    sleep 2
  done
  echo "# ${url}: ${output}" >&3
  assert_output --partial '"ok":true'
  assert_output --partial "\"cockpit\":\"${version}\""
}

teardown() {
  set -eu -o pipefail
  ddev delete -Oy "${PROJNAME}" >/dev/null 2>&1
  if [ -n "${GITHUB_ENV:-}" ]; then
    [ -e "${GITHUB_ENV:-}" ] && echo "TESTDIR=${HOME}/tmp/${PROJNAME}" >> "${GITHUB_ENV}"
  else
    [ "${TESTDIR}" != "" ] && rm -rf "${TESTDIR}"
  fi
}

@test "install from the checkout" {
  set -eu -o pipefail
  # The version the four places name: versions_agree holds them to this one.
  version="$(grep -oE "const VERSION = '[0-9]+\.[0-9]+\.[0-9]+'" "${DIR}/droost-cockpit/src/Cockpit.php" | cut -d"'" -f2)"
  [ -n "${version}" ]
  echo "# ddev add-on get ${DIR} with project ${PROJNAME}, expecting ${version}" >&3
  run ddev add-on get "${DIR}"
  assert_success
  run ddev restart -y
  assert_success
  health_checks "${version}"
}

# bats test_tags=release
@test "install from the latest release" {
  set -eu -o pipefail
  echo "# ddev add-on get ${GITHUB_REPO} with project ${PROJNAME}" >&3
  run ddev add-on get "${GITHUB_REPO}"
  assert_success
  # The version ddev says it installed: the release's, which may be older
  # than the checkout's.
  version="$(sed -n 's/^version: *"\{0,1\}\([0-9][0-9.]*\)"\{0,1\}$/\1/p' .ddev/addon-metadata/droost-cockpit/manifest.yaml)"
  [ -n "${version}" ]
  echo "# ddev installed ${GITHUB_REPO} ${version}" >&3
  run ddev restart -y
  assert_success
  health_checks "${version}"
}
