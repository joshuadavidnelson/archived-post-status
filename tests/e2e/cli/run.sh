#!/usr/bin/env bash
# WP-CLI tests for `wp post archive` and `wp post unarchive`.
#
# Usage:
#   npm run test:e2e:cli
#   APS_CLI_CONTAINER=cli ./tests/e2e/cli/run.sh   # run against the dev site
set -uo pipefail

REPO_ROOT="$( cd "$( dirname "${BASH_SOURCE[0]}" )/../../.." && pwd )"
WP_ENV="${REPO_ROOT}/node_modules/.bin/wp-env"
CONTAINER="${APS_CLI_CONTAINER:-tests-cli}"
EDITOR_LOGIN="aps_editor"

cd "${REPO_ROOT}" || exit 1

if [ ! -x "${WP_ENV}" ]; then
	echo "wp-env not found at ${WP_ENV}; run npm install first." >&2
	exit 1
fi

# Not `mktemp -t <prefix>`: GNU mktemp needs X's in the template.
STDERR_FILE="$( mktemp "${TMPDIR:-/tmp}/aps-cli-stderr.XXXXXX" )"
# A file, because `create_post` runs in a subshell.
CREATED_IDS_FILE="$( mktemp "${TMPDIR:-/tmp}/aps-cli-ids.XXXXXX" )"
PASSED=0
FAILED=0

# Harness

# Sets WP_EXIT, WP_OUT and WP_ERR.
run_wp() {
	WP_OUT="$( "${WP_ENV}" run "${CONTAINER}" -- wp "$@" 2>"${STDERR_FILE}" )"
	WP_EXIT=$?
	WP_ERR="$( cat "${STDERR_FILE}" )"
}

pass() {
	PASSED=$(( PASSED + 1 ))
	printf '  ok   %s\n' "$1"
}

fail() {
	FAILED=$(( FAILED + 1 ))
	printf '  FAIL %s\n' "$1"
	printf '       %s\n' "$2"
}

assert_exit() {
	local expected="$1" label="$2"

	if [ "${WP_EXIT}" = "${expected}" ]; then
		pass "${label} (exit ${WP_EXIT})"
	else
		fail "${label}" "expected exit ${expected}, got ${WP_EXIT}: ${WP_ERR}"
	fi
}

assert_exit_nonzero() {
	local label="$1"

	if [ "${WP_EXIT}" != "0" ]; then
		pass "${label} (exit ${WP_EXIT})"
	else
		fail "${label}" "expected a non-zero exit, got 0: ${WP_OUT}"
	fi
}

assert_eq() {
	local expected="$1" actual="$2" label="$3"

	if [ "${expected}" = "${actual}" ]; then
		pass "${label} (${actual})"
	else
		fail "${label}" "expected '${expected}', got '${actual}'"
	fi
}

assert_contains() {
	local haystack="$1" needle="$2" label="$3"

	case "${haystack}" in
		*"${needle}"*) pass "${label}" ;;
		*) fail "${label}" "expected to find '${needle}' in: ${haystack}" ;;
	esac
}

post_status() {
	"${WP_ENV}" run "${CONTAINER}" -- wp post get "$1" --field=post_status 2>/dev/null
}

assert_status() {
	assert_eq "$1" "$( post_status "$2" )" "$3"
}

# Echoes the new id.
create_post() {
	local status="$1" title="$2" id

	id="$( "${WP_ENV}" run "${CONTAINER}" -- wp post create \
		--post_type=post --post_status="${status}" --post_title="${title}" \
		--comment_status=open --ping_status=open --porcelain 2>/dev/null )"

	echo "${id}" >>"${CREATED_IDS_FILE}"
	echo "${id}"
}

# Create N posts in one container call. Echoes the ids, comma separated.
create_posts() {
	local count="$1" status="$2" title="$3" ids

	ids="$( "${WP_ENV}" run "${CONTAINER}" -- wp eval "
		\$ids = array();
		for ( \$i = 1; \$i <= ${count}; \$i++ ) {
			\$ids[] = wp_insert_post( array(
				'post_type'   => 'post',
				'post_status' => '${status}',
				'post_title'  => '${title} ' . \$i,
			) );
		}
		echo implode( ',', \$ids );
	" 2>/dev/null )"

	echo "${ids}" | tr ',' '\n' >>"${CREATED_IDS_FILE}"
	echo "${ids}"
}

# Count how many of the given ids are archived.
count_archived() {
	"${WP_ENV}" run "${CONTAINER}" -- wp eval "
		\$archived = 0;
		foreach ( array( $1 ) as \$id ) {
			if ( 'archive' === get_post_status( \$id ) ) {
				\$archived++;
			}
		}
		echo \$archived;
	" 2>/dev/null
}

set_option() {
	"${WP_ENV}" run "${CONTAINER}" -- wp option update "$1" "$2" >/dev/null 2>&1
}

delete_option() {
	"${WP_ENV}" run "${CONTAINER}" -- wp option delete "$1" >/dev/null 2>&1
}

cleanup() {
	local ids=()

	delete_option aps_test_cap_filter_enabled
	delete_option aps_test_restrict_statuses_enabled

	while IFS= read -r id; do
		[ -n "${id}" ] && ids+=( "${id}" )
	done <"${CREATED_IDS_FILE}"

	if [ ${#ids[@]} -gt 0 ]; then
		# `wp post delete <ids>` stops at the first id it cannot delete.
		local csv
		csv="$( IFS=,; echo "${ids[*]}" )"

		"${WP_ENV}" run "${CONTAINER}" -- wp eval \
			"foreach ( array( ${csv} ) as \$id ) { wp_delete_post( \$id, true ); }" \
			>/dev/null 2>&1
	fi

	rm -f "${STDERR_FILE}" "${CREATED_IDS_FILE}"
}
trap cleanup EXIT

section() {
	printf '\n%s\n' "$1"
}

# 1. `--user` respects aps_default_archive_capability

section '1. capability filter is enforced for an authenticated CLI user'

POST_CAP_OK="$( create_post publish 'CLI cap allowed' )"
POST_CAP_DENIED="$( create_post publish 'CLI cap denied' )"

run_wp post archive "${POST_CAP_OK}" --user="${EDITOR_LOGIN}"
assert_exit 0 'editor archives with the default capability'
assert_status archive "${POST_CAP_OK}" 'post is archived'

# Filtered to manage_options: the same editor is refused.
set_option aps_test_cap_filter_enabled 1

run_wp post archive "${POST_CAP_DENIED}" --user="${EDITOR_LOGIN}"
assert_exit_nonzero 'editor is refused once the capability is filtered'
assert_contains "${WP_ERR}" 'does not have capability to archive' 'refusal names the capability check'
assert_status publish "${POST_CAP_DENIED}" 'refused post keeps its status'

run_wp post unarchive "${POST_CAP_OK}" --user="${EDITOR_LOGIN}"
assert_exit_nonzero 'editor is refused unarchive once the capability is filtered'
assert_contains "${WP_ERR}" 'does not have capability to unarchive' 'refusal names the unarchive check'
assert_status archive "${POST_CAP_OK}" 'refused post is still archived'

# 2. Anonymous CLI bypasses the capability check

section '2. anonymous CLI bypasses the capability gate'

# The filter from section 1 is still on.
run_wp post archive "${POST_CAP_DENIED}"
assert_exit 0 'anonymous CLI archives despite the manage_options filter'
assert_status archive "${POST_CAP_DENIED}" 'post is archived'

run_wp post unarchive "${POST_CAP_DENIED}"
assert_exit 0 'anonymous CLI unarchives despite the filter'
assert_status publish "${POST_CAP_DENIED}" 'post is restored to its previous status'

delete_option aps_test_cap_filter_enabled

# 3. Multiple ids in one invocation

section '3. multi-id invocation'

MULTI_ONE="$( create_post publish 'CLI multi one' )"
MULTI_TWO="$( create_post draft 'CLI multi two' )"
MULTI_THREE="$( create_post pending 'CLI multi three' )"

run_wp post archive "${MULTI_ONE}" "${MULTI_TWO}" "${MULTI_THREE}"
assert_exit 0 'three ids archive in one invocation'
assert_contains "${WP_OUT}" 'archived post' 'per-post output is emitted below the count limit'
assert_status archive "${MULTI_ONE}" 'first post archived'
assert_status archive "${MULTI_TWO}" 'second post archived'
assert_status archive "${MULTI_THREE}" 'third post archived'

run_wp post unarchive "${MULTI_ONE}" "${MULTI_TWO}" "${MULTI_THREE}"
assert_exit 0 'three ids unarchive in one invocation'
assert_status publish "${MULTI_ONE}" 'first post restored to publish'
assert_status draft "${MULTI_TWO}" 'second post restored to draft'
assert_status pending "${MULTI_THREE}" 'third post restored to pending'

# 3b. Any failed item makes the exit status non-zero, at any batch size

section '3b. exit status reflects any failed item'

MIXED_FAIL="$( create_post publish 'CLI mixed failing' )"
MIXED_OK="$( create_post publish 'CLI mixed ok' )"

run_wp post archive "${MIXED_FAIL}"
assert_exit 0 'seed: the failing id is archived up front'

run_wp post archive "${MIXED_FAIL}" "${MIXED_OK}"
assert_exit_nonzero 'a batch whose FIRST item fails exits non-zero'
assert_contains "${WP_ERR}" 'is already archived' 'the failure is reported'
assert_status archive "${MIXED_OK}" 'the later valid id is still archived'

# Above 20 ids, a progress bar replaces the per-post output.
BULK_IDS="$( create_posts 21 publish 'CLI bulk' )"
BULK_FAIL="${BULK_IDS%%,*}"

run_wp post archive "${BULK_FAIL}"
assert_exit 0 'seed: one id inside the large batch is already archived'

# shellcheck disable=SC2086 -- deliberate word splitting: 21 positional ids.
run_wp post archive ${BULK_IDS//,/ }
assert_exit_nonzero 'a 21-id batch containing one failure exits non-zero'
assert_eq '' "${WP_OUT}" 'per-post output is suppressed above the count limit'
assert_eq 21 "$( count_archived "${BULK_IDS}" )" 'every valid id in the large batch is archived'

# 4. --force skips the archivable-status whitelist

section '4. --force'

FORCE_POST="$( create_post draft 'CLI force draft' )"

set_option aps_test_restrict_statuses_enabled 1

run_wp post archive "${FORCE_POST}"
assert_exit_nonzero 'a non-archivable status is refused'
assert_contains "${WP_ERR}" 'is not an archivable status' 'refusal names the status check'
assert_status draft "${FORCE_POST}" 'refused post keeps its status'

run_wp post archive "${FORCE_POST}" --force
assert_exit 0 '--force archives the same post'
assert_status archive "${FORCE_POST}" 'forced post is archived'

delete_option aps_test_restrict_statuses_enabled

run_wp post archive "${FORCE_POST}"
assert_exit_nonzero 'archiving an archived post is refused'
assert_contains "${WP_ERR}" 'is already archived' 'refusal says the post is already archived'

# 5. --status overrides the restored status on unarchive

section '5. --status on unarchive'

STATUS_POST="$( create_post publish 'CLI status override' )"

run_wp post archive "${STATUS_POST}"
assert_exit 0 'post archived before the override'

run_wp post unarchive "${STATUS_POST}" --status=draft
assert_exit 0 'unarchive with --status succeeds'
assert_status draft "${STATUS_POST}" '--status wins over the recorded previous status'

# 6. --defer-term-counting always restores term counting

section '6. --defer-term-counting'

DEFER_POST="$( create_post publish 'CLI defer counting' )"

run_wp post archive "${DEFER_POST}" --defer-term-counting
assert_exit 0 '--defer-term-counting archives the post'
assert_status archive "${DEFER_POST}" 'deferred-counting post is archived'

run_wp post unarchive "${DEFER_POST}" --defer-term-counting
assert_exit 0 '--defer-term-counting unarchives the post'
assert_status publish "${DEFER_POST}" 'deferred-counting post is restored'

# The flag is only visible inside the process that set it, hence `wp eval`.
DEFER_SUCCESS_POST="$( create_post publish 'CLI defer success' )"

# The shutdown function runs even though a failed command exits.
DEFER_EVAL="
register_shutdown_function( static function () {
	echo 'deferred=' . wp_json_encode( wp_defer_term_counting() );
} );
"

run_wp eval "${DEFER_EVAL}
( new \\ArchivedPostStatus\\CLI\\Commands() )->archive( array( '${DEFER_SUCCESS_POST}' ), array( 'defer-term-counting' => true ) );
"
assert_exit 0 'eval harness ran for the success path'
assert_contains "${WP_OUT}" 'deferred=false' 'term counting is restored after a successful archive'
assert_status archive "${DEFER_SUCCESS_POST}" 'post archived with deferred counting is archived'

DEFER_FAILURE_POST="$( create_post publish 'CLI defer failure' )"

run_wp eval "${DEFER_EVAL}
add_filter( 'aps_pre_archive_post', '__return_false' );
( new \\ArchivedPostStatus\\CLI\\Commands() )->archive( array( '${DEFER_FAILURE_POST}' ), array( 'defer-term-counting' => true ) );
"
assert_exit 1 'a failed archive exits 1'
assert_contains "${WP_OUT}" 'deferred=false' 'term counting is restored after a failed archive'
assert_status publish "${DEFER_FAILURE_POST}" 'vetoed post keeps its status'

# 7. Unsupported post type is rejected first

section '7. unsupported post type gate'

UNSUPPORTED_POST="$( "${WP_ENV}" run "${CONTAINER}" -- wp post create \
	--post_type=attachment --post_status=inherit \
	--post_title='CLI unsupported post type' --porcelain 2>/dev/null )"
echo "${UNSUPPORTED_POST}" >>"${CREATED_IDS_FILE}"

run_wp post archive "${UNSUPPORTED_POST}"
assert_exit_nonzero 'archive refuses an unsupported post type'
assert_contains "${WP_ERR}" 'is not a supported post type' 'refusal names the post-type check'
assert_status inherit "${UNSUPPORTED_POST}" 'refused post keeps its status'

run_wp post unarchive "${UNSUPPORTED_POST}"
assert_exit_nonzero 'unarchive refuses an unsupported post type'
assert_contains "${WP_ERR}" 'is not a supported post type' 'refusal names the post-type check'
assert_status inherit "${UNSUPPORTED_POST}" 'refused post keeps its status'

# 8. The capabilities resolve to what roles already hold

section '8. aps_archive_post and aps_unarchive_post capabilities'

CAP_LIVE="$( create_post publish 'CLI capability live' )"
CAP_ARCHIVED="$( create_post publish 'CLI capability archived' )"
run_wp post archive "${CAP_ARCHIVED}"

# Prints 1 or 0 for each check.
CAP_CHECKS="
	echo (int) current_user_can( 'aps_archive_post', ${CAP_LIVE} ),
		(int) current_user_can( 'aps_unarchive_post', ${CAP_ARCHIVED} ),
		(int) current_user_can( 'aps_archive_post' ),
		(int) current_user_can( 'aps_unarchive_post' );
"

run_wp eval "
	\$granted = 0;
	foreach ( wp_roles()->roles as \$role ) {
		\$granted += count( array_intersect_key( \$role['capabilities'], array( 'aps_archive_post' => 1, 'aps_unarchive_post' => 1 ) ) );
	}
	echo 'granted=', \$granted;
"
assert_contains "${WP_OUT}" 'granted=0' 'no role is granted either capability'

run_wp eval "${CAP_CHECKS}" --user="${EDITOR_LOGIN}"
assert_contains "${WP_OUT}" '1111' 'an editor holds both'

run_wp eval "${CAP_CHECKS}" --user=aps_author
assert_contains "${WP_OUT}" '0000' "an author does not hold them for others' posts"

OWN_CAP_FILTER="add_filter( 'aps_default_archive_capability', fn() => 'aps_archive_post' );"

run_wp eval "${OWN_CAP_FILTER} ${CAP_CHECKS}" --user="${EDITOR_LOGIN}"
assert_contains "${WP_OUT}" '0101' 'a site can require the capability itself'

run_wp eval "${OWN_CAP_FILTER} wp_get_current_user()->allcaps['aps_archive_post'] = true; ${CAP_CHECKS}" --user=aps_author
assert_contains "${WP_OUT}" '1010' 'and grant it to anyone'

# 9. Who can view archived content is unchanged from 0.3.13

section '9. Viewing archived content'

VIEW_OWN="$( create_post publish 'CLI view own' )"
VIEW_OTHER="$( create_post publish 'CLI view other' )"
VIEW_PAGE="$( create_post publish 'CLI view page' )"
run_wp eval "wp_update_post( array( 'ID' => ${VIEW_OWN}, 'post_author' => get_user_by( 'login', 'aps_subscriber' )->ID ) ); set_post_type( ${VIEW_PAGE}, 'page' );"
run_wp post archive "${VIEW_OWN}" "${VIEW_OTHER}" "${VIEW_PAGE}"

VIEW_CHECKS="
	echo (int) current_user_can( 'read_post', ${VIEW_OWN} ),
		(int) current_user_can( 'read_post', ${VIEW_OTHER} ),
		(int) current_user_can( 'read_post', ${VIEW_PAGE} );
"

run_wp eval "${VIEW_CHECKS}" --user=aps_subscriber
assert_contains "${WP_OUT}" '100' 'a subscriber can view only their own archived post'

run_wp eval "add_filter( 'user_has_cap', fn( \$caps ) => array( 'read_private_pages' => true ) + \$caps ); ${VIEW_CHECKS}" --user=aps_subscriber
assert_contains "${WP_OUT}" '101' 'read_private_pages covers archived pages'

section "Result: ${PASSED} passed, ${FAILED} failed."

if [ "${FAILED}" -gt 0 ]; then
	exit 1
fi

exit 0
