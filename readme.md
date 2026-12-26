<!-- Keep this file in sync with readme.txt by hand. There is no generator for it. -->
# Archived Post Status

![Banner](.wordpress-org/banner-1544x500.png)

[![WordPress Plugin Version](https://img.shields.io/wordpress/plugin/v/archived-post-status)](https://wordpress.org/plugins/archived-post-status/) ![Downloads](https://img.shields.io/wordpress/plugin/dt/archived-post-status.svg) ![Rating](https://img.shields.io/wordpress/plugin/r/archived-post-status.svg)

[![WP compatibility](https://plugintests.com/plugins/wporg/archived-post-status/wp-badge.svg)](https://plugintests.com/plugins/wporg/archived-post-status/latest) [![PHP compatibility](https://plugintests.com/plugins/wporg/archived-post-status/php-badge.svg)](https://plugintests.com/plugins/wporg/archived-post-status/latest)

**Contributors:** [joshuadavidnelson](https://github.com/joshuadavidnelson), [fjarrett](https://profiles.wordpress.org/fjarrett)  
**Minimum PHP version supported:** 8.2  
**Tested up to PHP version:** 8.5  
**Minimum WP Version supported:** 6.1  
**Tested up to WP version:** 7.2  
**Stable tag:** 0.4.0  
**License:** [GPLv2 or later](https://www.gnu.org/licenses/gpl-2.0.html)  

## Description

This plugin gives you the power to archive your WordPress content.

WordPress supports a publishing workflow by marking content with a post status:
* 3 for pre-published states: _draft_, _pending_, and _future_. These are editable and pre-viewable, not yet ready for public view.
* 2 types of published statuses: _publish_ and _private_. These are editable and viewable to the public or specific users.
* 1 non-published status: _trash_. Trashed content is not editable or viewable and [automatically deleted](https://codex.wordpress.org/Trash_status#Default_Days_before_Permanently_Deleted) after 30 days.

The one thing missing here is a status for content that is _viewable_ but **not** editable.

### Introducing the Archive

The 'archive' status marks content to a _post-published_ state, viewable to some but no longer edited. Examples might include:

* an out-of-date walkthrough
* a review of a discontinued product
* a rough draft replaced with a final version
* an old, time-specific post that is now irrelevant

Whatever the reason, incorporating the 'Archive' status can be a useful addition to your WordPress editing workflow.

* Unpublish your posts and pages without having to trash them
* Compatible with posts, pages, and public custom post types
* Ideal for sites where certain kinds of content is not meant to be evergreen
* Archive content is hidden from public view, only users with Editor or higher roles, and each post's own author, can see archived content.

## New in 0.4.0

0.4.0 is a major feature release and a full rewrite of the plugin's internals. Archiving is now available everywhere you work, and archived posts remember where they came from, so restoring one puts it back the way it was.

* **Archive from the block editor** - an "Archive" button in the post summary panel, with a confirmation prompt.
* **Archive from the classic editor** - an "Archive" link next to "Move to Trash" in the Publish box.
* **Bulk archive and unarchive** - available in the Bulk actions dropdown. Posts that can't be processed are skipped rather than stopping the batch, with one notice giving the total and the reasons, and successful archives come with an Undo link.
* **Inline row actions** - hover a post to reveal "Archive", or "Unarchive" when viewing the Archived filter. Replaces the 0.3.x status dropdown in Quick Edit.
* **"Archived" admin column** - a sortable column showing who archived each post and when. Removed when `aps_enable_archive_meta` is turned off.
* **Archive metadata** - the previous post status, previous comment and ping status, archive date, and archiving user are recorded on archive and restored on unarchive.
* **Read-only archived posts** - editing is blocked on the server, not just hidden. Return `false` from `aps_is_read_only` to keep archived posts editable; a callback at the default priority has the final say over the stored setting.
* **WP-CLI** - `wp post archive <id>...` and `wp post unarchive <id>...`, with `--force`, `--status=<status>`, and `--defer-term-counting` flags.
* **`aps_archive_post()` / `aps_unarchive_post()`** - API functions modeled on core's `wp_trash_post()` and `wp_untrash_post()`, with matching pre-filters and post-actions. `aps_archive_post()` refuses statuses outside `aps_archivable_statuses` unless `$force` is `true`. `aps_get_archive_post_link()`, `aps_get_unarchive_post_link()`, and `aps_get_archived_post_link()` return the corresponding URLs.
* **Front-end protection** - visitors without permission to view archived content get a 404 for a single archived post.
* **Per-action, ownership-aware capabilities** - `aps_current_user_can_view()`, `aps_current_user_can_archive()`, `aps_current_user_can_unarchive()`, and `aps_current_user_can_edit()`, each filterable via a matching `aps_default_*_capability` filter. Authors can archive, unarchive, and view their own content; archiving or unarchiving other authors' content requires `edit_others_posts`, and changing what is published also requires `edit_published_posts` or `publish_posts`. Viewing others' archived content defaults to `read_private_posts`.
* **Settings groundwork** - settings are stored in a single `aps_settings` option (currently just `is_read_only`). There is no settings screen yet; the admin UI is planned for a future release.
* **Archiving is now restricted to `public` post types** - `aps_get_supported_post_types()` returns the public post types minus `aps_excluded_post_types`; a non-public post type that wasn't explicitly excluded could be archived in 0.3.x, and can no longer be unless added back via the `aps_supported_post_types` filter. Its already archived posts stay editable and can be unarchived.
* **Deprecated** `aps_is_excluded_post_type()` in favor of `! aps_is_supported_post_type( $post_type )`.
* **Removed** eleven 0.3.x global functions, including `aps_post_status_slug()`, `aps_the_title()`, `aps_save_post()`, and `aps_is_frontend()` - calling any of them now fatals, and unhooking one (e.g. `remove_filter( 'the_title', 'aps_the_title' )`) is now a silent no-op. 0.4.0 registers its hooks on internal object instances that third-party code cannot reach, so use the documented filters instead - to drop the "Archived: " title prefix, for example, return an empty string from `aps_title_label`. See [changelog.md](changelog.md) for the full list and replacements.
* **Fixed** the `aps_post_status_slug` filter, which 0.3.x only applied when registering the status while still saving the literal `archive` to the database. The default slug is unchanged (`archive`); only sites that add this filter to rename it need a one-off database migration - see [changelog.md](changelog.md) before updating.

Full details in [changelog.md](changelog.md).

**Pull requests welcome, please follow [these guidelines](/code-of-conduct.md).**

**Please see [issues reported](https://github.com/joshuadavidnelson/archived-post-status/issues) there before going to the plugin forum.**

**Did you find this plugin helpful? Please consider [leaving a 5-star review](https://wordpress.org/support/view/plugin-reviews/archived-post-status).**

## Documentation

Learn how to use and extend the plugin at [docs.archivedpoststat.us](https://docs.archivedpoststat.us/)

## Security

Security fixes are released against the latest version, published on [WordPress.org](https://wordpress.org/plugins/archived-post-status/) and in this repository. Please report vulnerabilities privately using **Report a vulnerability** on the [Security tab](https://github.com/joshuadavidnelson/archived-post-status/security/advisories/new), not through public issues or the support forum. See the [general security policy](https://github.com/joshuadavidnelson/.github/blob/main/.github/SECURITY.md) for response times. If the plugin appears abandoned or unresponsive, the [WordPress.org plugin review team](https://developer.wordpress.org/plugins/wordpress-org/plugin-security/reporting-plugin-security-issues/) can be contacted at plugins@wordpress.org.

## Contributing

There are lots of ways to help with this project and all contributions are welcomed, thanks for your help! 

Please refer to [contributing.md](contributing.md).

## Pull requests

All pull requests should be directed at the `develop` branch, and will be reviewed prior to merging.

Stable releases should include unit tests, but it's okay if you don't initially have any tests. Please create a draft pull request for proof of concept code or changes you'd like to have input on prior to review.

### Branches

The `stable` branch is reserved for releases and intended to be a mirror of the official current release, or `trunk` on `wordpress.org`.

The `develop` branch is the most current working branch. _Please direct all pull requests to the `develop` branch_

Please make your changes on a branch specific to a single issue or feature. For instance, if you are suggest a solution to an issue, please create fork with a branch like `issue-894`. Or if you are proposing a new feature, create a fork with the branch name indicating the feature like `feature/example-bananas`

All improvements are merged into `develop` and then queued up for release before being merged into `stable`. Releases are deployed via github actions to `wordpress.org` on tagging a new release.

### Local Development

#### Requirements

- Docker
- Node Package Manager (npm)
- PHP Composer

This repo contains the files needed to boot up a local development environment using [wp-env](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/).

Run `npm install` and use the `npm run env:start` to boot up a local environment.

Use `npm run env:stop` to stop the local environment.

#### Accessing Shell

To access the shell interface of your local development: `npm run env:shell`

#### Debug.log

You can access the `debug.log` file inside the `wp-env` via `npm run env:debuglog`, which will stream the most recent logs.

#### Database Connection

To connect to the local wp-env database (useful for tools like TablePlus, Sequel Pro, or phpMyAdmin), you'll need the connection details. Since wp-env uses dynamic ports for the database, use these npm scripts to find the current connection information:

- `npm run env:db-port` - Shows just the database port
- `npm run env:db-info` - Shows complete database connection details

**Connection Details:**
- Host: `localhost` or `127.0.0.1`
- Port: Use the script above to get the current port
- Database: `wordpress`
- Username: `root`
- Password: `password`

Note: There are typically two database containers running - one for the main WordPress site and one for tests. The scripts will show both ports if available.

### Tests and checks

Github actions will run phpunit tests, coding standard checks, and static analysis. You can run these checks locally as outlined below.

First, install composer dependencies by running `composer install`

#### PHPUnit Tests

PHP Unit tests go in the `/tests/php/` folder.

To run tests in the terminal with `./vendor/bin/phpunit` or use the composer script: `composer run phpunit`

#### PHP Coding Standards

This project follows WordPress Coding Standards. To check your code:

1. Run PHP Code Sniffer: `./vendor/bin/phpcs` or use the composer script: `composer run phpcs`
2. To automatically fix coding standard issues: `./vendor/bin/phpcbf` or use the composer script: `composer run phpcbf`

#### PHP Stan

PHPStan is used for static analysis to catch potential issues.

To run PHPStan in the terminal `./vendor/bin/phpstan analyse --memory-limit=2048M` or use the composer script: `composer run phpstan`

#### PHP MD

Another tool for checks, use `composer phpmd` to run this check.

#### PHP Metrics

Ideally we're keeping an eye on complexity of the code, use `composer phpmetrics` to generate a detailed report of code complexity.

#### JS Unit tests

The repo uses Jest for unit tests, through `npm`. Run `npm install` and then `npm run test` to run unit tests, or `npm run test:watch` to have tests run and watch for changes.
