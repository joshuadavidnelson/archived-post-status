---
description: What changes when you update from version 0.3.x to 0.4.0
---

# Upgrading from 0.3.x

Version 0.4.0 is a full rewrite. Your archived content carries over untouched, but a few
things work differently, and code that called the plugin's old functions will need
updating.

{% hint style="info" %}
**If you have never written custom code against this plugin**, the short version is:
update, and read the "What changes for everyone" section below. Nothing else applies to
you.
{% endhint %}

### Before you update

* **PHP 8.2 and WordPress 6.1 or newer are now required.** WordPress checks both at install
  time and will not let you update on an older version.
* **Back up your database** if your site filters `aps_post_status_slug`. See the last
  section on this page. If you have never used that filter, there is nothing to do.

Your existing archived posts stay archived. Because 0.3.x never recorded what a post's
status was before archiving, unarchiving one of those older posts puts it into `draft`.
Anything archived from 0.4.0 onward returns to its original status. See
[Archive Metadata](../extending-the-plugin/archive-metadata.md).

### What changes for everyone

**Quick Edit no longer changes the status.** In 0.3.x you could pick "Archived" from the
status dropdown in Quick Edit. 0.4.0 replaces that with row actions, bulk actions, and a
button in the post editor, which matches how WordPress handles Trash. See
[How to Archive Content](how-to-archive-content.md).

**Archived posts no longer appear in the "All" list.** Use the "Archived" filter on the
Posts screen to find them.

**Archived posts are genuinely read-only.** 0.3.x hid the edit links with JavaScript,
which meant anyone who knew the URL could still edit the post. 0.4.0 blocks editing on
the server. To edit an archived post, unarchive it first. If your site returns `false`
from the `aps_is_read_only` filter, archived posts stay editable and keep their Edit and
Quick Edit links.

**Only public post types can be archived.** 0.3.x allowed the Archived status on any post
type that was not explicitly excluded, including non-public ones. If you were archiving a
non-public post type, add it back with the `aps_supported_post_types` filter. See
[Custom Post Type Support](../extending-the-plugin/custom-post-type-support.md). Posts of
such a type that are already archived stay editable, and you can unarchive them from the
posts list.

**Posts with a custom status cannot be archived by default.** 0.3.x offered "Archived" in Quick
Edit whatever the post's status was. If another plugin adds statuses you archive from, add
them with the `aps_archivable_statuses` filter.

**Unarchiving now restores comments and pings.** Archiving closes both, and unarchiving
puts them back the way they were.

### What changes for developers

**Ten global functions were removed.** Calling any of them now causes a fatal error.
The full list, with replacements where one exists, is in the
[changelog](https://github.com/joshuadavidnelson/archived-post-status/blob/stable/changelog.md).

**Unhooking no longer works.** 0.4.0 registers its hooks on internal objects that your
code cannot reach. Calls like `remove_filter( 'the_title', 'aps_the_title' )` do not
error, they simply do nothing, which means the behavior you meant to turn off is still
running. Two common cases:

* To drop the "Archived: " title prefix, return an empty string from `aps_title_label`
  rather than unhooking `the_title`.
* To stop comments closing on archive, filter `aps_archive_post_comment_status` to return
  `'open'`.

Use the documented filters instead. See
[Hooks, Filters, and Actions](../extending-the-plugin/hooks-filters-and-actions.md).

**Five functions are deprecated.** `aps_archived_label_string()`,
`aps_current_user_can_view()`, `aps_is_excluded_post_type()`, `aps_is_read_only()`, and
`aps_post_status_slug()` still work and emit a standard deprecation notice. They will be
removed in 0.5.0. Use the
matching filter instead. See [PHP Functions](../extending-the-plugin/functions.md).

**`aps_default_read_capability` is now enforced everywhere.** In 0.3.x, anyone with
`read_private_posts` could still open an archived post when the filter required something
stricter. Now only users with the capability you return, and the post's own author, can.

**Post types registered with `map_meta_cap` set to `false` follow the plural capabilities.**
Someone who holds only the singular ones, such as `edit_book`, could archive, unarchive and
view others' archived posts of that type in 0.3.x. They now need `edit_others_books`, and
`read_private_books` to view.

**Five `aps_status_arg_*` filters changed their default value.** If your site depends on
the old defaults, set them explicitly. The filters are documented with their version
history in the
[hooks reference](../extending-the-plugin/hooks-filters-and-actions.md).

### If you filter `aps_post_status_slug`

**The default slug is still `archive`. Skip this section unless your site renames it.**

What changed is where the filter applies. 0.3.x used it only when registering the status,
then wrote the literal `archive` to the database anyway. 0.4.0 honors the filtered slug
everywhere, including database reads and writes, so rows saved under the old literal no
longer match.

Back up your database, then run this once, substituting your own slug and table prefix:

{% code overflow="wrap" %}
```sql
UPDATE wp_posts SET post_status = 'your-custom-slug' WHERE post_status = 'archive';
```
{% endcode %}

{% hint style="danger" %}
Do not run this query if you are not filtering the slug. It would rename your archived
posts to a status the plugin does not recognize, and they would disappear from view.
{% endhint %}

### After updating

The plugin records its version in the `archived_post_status_version` option, and the
version you came from in `archived_post_status_previous_version`. Upgrading from a
pre-0.4.0 install records the previous version as `pre-0.4.0`. Both are useful to
include in a support request. No action is needed either way.
