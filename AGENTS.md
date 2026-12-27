# AGENTS.md

Guidance for coding agents working on Archived Post Status, a WordPress plugin that adds an
`archive` post status: content that stays viewable to some users but is no longer edited.
The floor is PHP 8.2 and WordPress 6.1. Composer and npm are development tools only; nothing
under `vendor/` or `node_modules/` ships.

## Architecture

- `archived-post-status.php` is the bootstrap only: constants, the autoloader, and
  `Plugin::run()` on `plugins_loaded`. There are no activation or deactivation hooks.
- `src/Loader.php` is a hand-rolled PSR-4 autoloader for `ArchivedPostStatus\` mapped to `src/`.
- `src/Plugin.php` is the composition root. `hookables()` is the authoritative list of
  everything the plugin registers; admin-only and CLI-only classes are added conditionally.
  `Plugin::run()` also fires `aps_init` and `aps_loaded` and runs the upgrade check.
- Every feature class implements `Contracts\HookableInterface` and returns `HookDescriptor`
  objects. `Hooks\HookLoader` registers them and is the only caller of `add_action()` and
  `add_filter()` for standing hooks in `src/`. The four direct-call sites: the Undo and
  `--status` filter overrides and `PostStatusGuard`'s recursion guard are add/remove brackets;
  `ArchiveColumnSort::handle_sort()` adds `posts_join` and `posts_orderby`, which stay
  registered for the request and are scoped by an identity check on the sort query.
- Domains under `src/`: `Status/` (registration, guard, slug value, supported types),
  `Archive/` (archive and unarchive operations, meta, capabilities, read-only policy),
  `Admin/` (list table, row and bulk actions, notices, editor guard, plugin screen),
  `Frontend/` (access guard, title label), `CLI/`, `Settings/`.
- `src/functions/functions.php` holds the only two public functions, `aps_archive_post()` and
  `aps_unarchive_post()`. `deprecated.php` holds the functions 0.3.x shipped, removed in 0.5.0:
  what one minor version deprecates, the next deletes. Everything else is
  extended through filters and actions, so do not add global functions. Classes call each other
  directly, never through these functions.
- `Settings\Store` keeps settings in the `aps_settings` option. `Settings\HookAdapter` feeds
  them onto plugin filters at priority 5, so a site's default-priority filter has the final say.
- `assets/js/` holds the shipped block-editor and plugin-screen scripts; Jest imports them
  directly. `uninstall.php` runs without the autoloader, so it mirrors constants as literals.
- `docs/` is the GitBook source for docs.archivedpoststat.us, maintained and committed in git,
  with `docs/SUMMARY.md` as its table of contents. `readme.txt` (WordPress.org), `readme.md`,
  and `changelog.md` are maintained by hand and kept consistent with each other.

## Load-bearing decisions

Do not revisit these without a reason that addresses the failure each one prevents.

1. **Capability model.** Authors archive, unarchive, and view their own content;
   `edit_others_posts` covers others'. Defaults resolve through post-type primitives
   (`$pto->cap->edit_posts`, `edit_others_posts`) via `PostTypeCapabilityPrimitive`, never the
   `edit_post` meta cap, because the read-only deny below would otherwise block unarchiving.
   Archiving a published or scheduled post also needs `edit_published_posts`, and restoring to
   published, scheduled, or private needs `publish_posts`; without that a contributor could
   take posts down and publish them. `ArchiveCapability` maps the `aps_archive_post` and
   `aps_unarchive_post` meta capabilities to these, so no role is ever granted anything.
2. **Read-only is a server-side `map_meta_cap` deny.** `PostEditorGuard::deny_editing_archived()`
   denies `edit_post` on archived posts while read-only applies; core then drops the title link,
   Edit, and Quick Edit itself. It bails on the mode before calling `get_post()`, because the
   filter runs on every capability check that carries an argument. Core answers `edit_comment`,
   and `read_post` in the admin, by asking `edit_post`, so the deny is lifted from those two.
3. **`ReadOnlyPolicy::applies_to( $post )` is the single per-post read-only question** (mode on,
   post archived, and post type supported). The deny, the `load-post.php` guard, and the row actions ask it; none of
   them combines the mode and the status itself. With read-only off, archived rows keep Edit and
   Quick Edit and the editor opens.
4. **The editor guard is non-disclosing.** A user who cannot view the post gets core's own
   response, never the plugin's archived message.
5. **Checkbox restore.** The deny also hides core's bulk checkbox, so
   `PostList::show_archived_row_checkbox()` restores it exactly when the user can unarchive.
   Selectability is not a grant; core re-checks each item.
6. **No bulk pre-gate.** Per-item fail-closed checks, counted in `BulkActionResult`'s `locked`,
   `denied`, `not_found`, and `wrong_status` buckets, are the enforcement. A screen-level
   `edit_others_posts` gate would block authors bulk-archiving their own posts. Skips render as
   one notice led by the total with a per-reason breakdown.
7. **Exit-guard lifecycle.** Leaving `archive` out-of-band restores comment and ping status from
   meta, then clears it; a failed restore write preserves the meta. Archive to trash defers (core
   untrash lands on draft). Trash to a non-archive status with meta concludes. Trash to archive
   keeps meta. `UnarchiveOperation::$in_flight` (boolean, try/finally) exempts the plugin's own path.
8. **The view fallback is additive.** The filtered read capability OR author-own with `read`,
   as in core. The default is `read_private_posts` or the type's own `read_private_*`. `Frontend\AccessGuard` applies it to single pages, post lists, and every
   `read_post` check, REST included. It never grants non-owners, and overriding
   `aps_default_read_capability` does not disable the author path.
9. **Slug discipline.** Every internal comparison goes through
   `PostStatusValue::resolved_slug()`, which applies `aps_post_status_slug`. The one exception is
   the pre-0.4.0 upgrade probe in `Plugin`, which uses the literal `'archive'` because 0.3.x
   hardcoded it.
10. **`ArchiveOperation` enforces `ArchivableStatuses`.** `aps_archive_post()`, the single-post
    action, bulk, and WP-CLI share the rule. Only `$force` skips it, and only `wp post archive
    --force` passes it. The bulk and CLI pre-checks stay for their specific messages.
11. **Query args are prefixed where core collides.** The plugin's lock and total args are
    `aps_locked` and `aps_skipped`, because core's `edit.php` Bulk Edit writes the bare `locked`
    and `skipped` and renders its own notice for `locked`.
12. **`aps_enable_archive_meta` gates every consumer of archive meta:** the listener and the
    Archived column and sort. It is read once per `Plugin::hookables()` call on `plugins_loaded`.

13. **Only archiving needs a supported post type.** Unarchiving works on any archived post, and
    an archived post of an unsupported type is not locked: 0.3.x archived non-public types, and
    those posts must stay reachable.

## Accepted limitations

- `$in_flight` is a boolean, not a depth counter; reentrant cross-post unarchive from inside the
  hook cascade is unsupported.
- Same-request core Bulk Edit comment or ping changes on rows leaving the archive are
  overwritten by the restore.
- The CLI capability gate skips anonymous invocations, matching core's `wp post` commands.
- Multisite uninstall does nothing on networks of 5,000 or more sites.
- Uninstall does not change post statuses; a later unarchive of such a post falls back to draft.

## Gates

Run from the repo root before a change is done.

```
composer phpcs && composer phpstan && composer phpmd && composer lint && composer phpunit
npm test                      # Jest against the shipped assets/js
npm run test:workflows        # Jest for .github/scripts
npm run test:e2e              # Playwright, needs wp-env up
npm run test:e2e:cli          # tests/e2e/cli/run.sh, drives real wp commands
```

- phpcs is WordPress VIP-Go; phpstan is level 6 with no baseline; phpmd has no baseline.
- CI enforces PHP and Jest coverage floors from `quality-thresholds.json` through
  `.github/scripts/check-coverage.js`.
- Pot freshness: `wp i18n make-pot . languages/archived-post-status.pot --slug=archived-post-status`
  must leave the committed msgids unchanged (CI compares them).
- PHPUnit takes one path argument; run multiple files as separate invocations.
- Units run on PHPUnit 9, WP_Mock, and Patchwork with no WordPress install. The base `TestCase`
  does not stub the plugin's own functions; mock what a test asserts on.

## Working notes

- `readme.txt` is CRLF. Edit it byte-wise and confirm `file readme.txt` still reports CRLF.
  `changelog.md`, `readme.md`, and `docs/` are LF.
- Lint `src/` with a PHP 8.2 binary, the floor. A newer `composer lint` accepts syntax that 8.2
  fatals on.
- phpmd counts `mixed` parameters as object coupling. For a locked WordPress callback signature,
  use an untyped parameter with `@param mixed`. Its 120-line method cap counts comments inside
  the body, not the method's own docblock.
- Playwright is serial (`workers: 1`) on one shared wp-env tests site. Fixtures are
  `tests/e2e/fixtures/*.php`, mapped into `wp-content/mu-plugins`. Most are switched on by
  options; the `aps-cpt*.php` files and `aps-test-api.php` register their post types and REST
  routes unconditionally. `aps-legacy-release.php` swaps in the unmodified 0.3.13 release kept in
  `legacy/`, for tests that archive on 0.3.13 and then upgrade. Do not run Playwright from two processes. On a fresh
  site run Playwright before the CLI suite.
- In a git worktree wp-env mounts the plugin under the folder name; a gitignored
  `.wp-env.override.json` maps it to `archived-post-status`.
- `.dev/`, process notes, and personal working docs never enter a commit.

## Code and comment discipline

- Make the smallest change that solves the problem. Do not add layers, options, or abstractions
  a current requirement does not need.
- Check archiving and unarchiving with `current_user_can( $action->capability(), $post_id )`, and
  viewing with `ViewCapability::granted()`. Do not check the underlying primitives directly.
- Comments and docblocks describe the code as it is now, in present tense. Explain why, not
  what. Do not narrate history, name a bug that was fixed, or refer to a release as "now".
  The changelog is the one place that describes change.
- Every new public hook gets a docblock with `@since`, and an entry in
  `docs/extending-the-plugin/hooks-filters-and-actions.md`.
- User-visible changes update `changelog.md`, `readme.txt`, and the affected pages in `docs/`.
- Tests assert the behavior they name. A test that passes against reverted code is not a test.
