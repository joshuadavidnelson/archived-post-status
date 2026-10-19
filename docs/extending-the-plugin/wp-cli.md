# WP-CLI Commands

As of version 0.4.0 the plugin adds two [WP-CLI](https://wp-cli.org/) commands, modeled
on core's own `wp post delete` and `wp post update`.

{% hint style="warning" %}
The plugin has to be active for these commands to exist. Activate it with
`wp plugin activate archived-post-status`.
{% endhint %}

### `wp post archive`

Archive one or more posts.

{% code overflow="wrap" %}
```bash
wp post archive <id>... [--force] [--defer-term-counting]
```
{% endcode %}

**`<id>...`**

One or more IDs of posts to archive.

**`[--force]`**

Only posts whose status is in `aps_archivable_statuses` can be archived (by default
`publish`, `future`, `draft`, `pending`, and `private`). Use this flag to skip that status
check, for example to archive a trashed post. The post type must still be supported, and
an already archived post is still refused.

**`[--defer-term-counting]`**

Recalculate term counts in one batch at the end rather than after each post. Worth using
on large runs.

**Examples**

{% code overflow="wrap" %}
```bash
# Archive a post
$ wp post archive 123
Success: Archived post 123.

# Archive a post without checking the current status
$ wp post archive 123 --force
Success: Archived post 123.

# Archive multiple posts
$ wp post archive 123 456 789
Success: Archived post 123.
Success: Archived post 456.
Success: Archived post 789.

# Archive all pages
$ wp post archive $(wp post list --post_type='page' --format=ids) --defer-term-counting
Archiving  100% [=====================] 0:01 / 0:06
```
{% endcode %}

### `wp post unarchive`

Remove one or more posts from the archive. By default each post returns to the status it
had when it was archived.

{% code overflow="wrap" %}
```bash
wp post unarchive <id>... [--status=<status>] [--defer-term-counting]
```
{% endcode %}

**`<id>...`**

One or more IDs of posts to unarchive.

**`[--status=<status>]`**

Override the new status of the post(s). Without it, each post goes back to its recorded
previous status. Posts archived before version 0.4.0 have no recorded status and fall
back to `draft`.

**`[--defer-term-counting]`**

Recalculate term counts in one batch at the end.

**Examples**

{% code overflow="wrap" %}
```bash
# Unarchive a post, back to its previous status
$ wp post unarchive 123
Success: Unarchived post 123.

# Unarchive a post and set a specific status
$ wp post unarchive 123 --status=draft
Success: Unarchived post 123.

# Unarchive multiple posts
$ wp post unarchive 123 456 789
Success: Unarchived post 123.
Success: Unarchived post 456.
Success: Unarchived post 789.

# Unarchive everything
$ wp post unarchive $(wp post list --post_status=archive --format=ids)
Unarchiving  100% [=====================] 0:01 / 0:06
```
{% endcode %}

{% hint style="info" %}
`--force` is only available on `wp post archive`, and `--status` is only available on
`wp post unarchive`.
{% endhint %}

### Output above 20 posts

Acting on more than 20 posts switches the output from one line per post to a progress
bar. Per-post results are not printed in that mode, including the reasons posts were
skipped, but the command still exits non-zero if any post failed.

### Permissions

Both commands respect the same capability filters as the admin screens, but only when
WP-CLI is running as a specific user:

{% code overflow="wrap" %}
```bash
# Anonymous. No capability check, this always runs.
$ wp post archive 42

# As a user who passes the check.
$ wp --user=admin post archive 42
Success: Archived post 42.

# As a user who does not.
$ wp --user=editor1 post archive 42
Warning: User does not have capability to archive post 42.
```
{% endcode %}

An anonymous invocation is the WP-CLI default and runs in a privileged context, which
matches how core's own `wp post update`, `wp post delete`, and `wp post create` behave.
Pass `--user=<id-or-login>` if you want the capability filters applied.

See [Hooks, Filters, and Actions](hooks-filters-and-actions.md) for
`aps_default_archive_capability` and `aps_default_unarchive_capability`.

### Posts that get skipped

A post is skipped, with an explanatory warning, when:

* Its post type is not supported. See [Custom Post Type Support](custom-post-type-support.md).
* It is already archived (`wp post archive`), or it is not archived (`wp post unarchive`).
* Its current status is not one that can be archived, unless you pass `--force`.
* Someone has it locked for editing. This is stricter than core's `wp post update`, which
  does not check locks at all. It matches how the plugin's bulk actions behave in the
  admin.
* The `--user` you passed does not have the capability for it.

Skipping one post does not stop the rest of the run. The command exits non-zero if any
post was skipped.
