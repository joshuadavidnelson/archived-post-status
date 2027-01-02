# Archive Metadata

As of version 0.4.0, archiving a post records what the post looked like beforehand. That
record is what lets unarchiving put the post back the way it was, rather than dropping it
into a draft.

### What gets stored

Five post meta keys are written when a post is archived, and deleted when it is
unarchived.

| Meta key | Holds |
| --- | --- |
| `_aps_archive_meta_status` | The post status before archiving |
| `_aps_archive_meta_time` | The archive time, as a Unix timestamp |
| `_aps_archive_meta_user` | The ID of the user who archived it, or `0` if there was none |
| `_aps_archive_meta_comment_status` | The comment status before archiving |
| `_aps_archive_meta_ping_status` | The ping status before archiving |

Archiving closes comments and pings by default. Storing the previous values is what
allows unarchiving to reopen them.

### Reading it in your own code

`ArchiveMeta::for_post()` returns a value object, or `null` if the post has no archive
metadata:

{% code overflow="wrap" %}
```php
use ArchivedPostStatus\Archive\ArchiveMeta;

$meta = ArchiveMeta::for_post( $post_id );

if ( $meta ) {
    echo $meta->previous_status;  // e.g. 'publish'
    echo $meta->archive_date;     // Unix timestamp
    echo $meta->archive_user;     // user ID, or 0
    echo $meta->comment_status;
    echo $meta->ping_status;
}
```
{% endcode %}

You can also read the meta keys directly with `get_post_meta()` if you would rather not
depend on the class.

### What unarchiving restores

Unarchiving reads the stored values and applies them: the post status, the comment
status, and the ping status. Each one can be overridden with a filter:

* `aps_unarchive_post_status`
* `aps_unarchive_post_comment_status`
* `aps_unarchive_post_ping_status`

Once the post is out of the archive, the five meta keys are deleted.

The plugin also restores comment and ping status when a post leaves the Archived status
some other way, such as through Bulk Edit. Only the unarchive action restores the
previous post status.

### Posts archived before 0.4.0

Content archived by version 0.3.x has none of this metadata, because 0.3.x never wrote
it. Those posts still work, but:

* Unarchiving one falls back to `draft` status, with comments and pings closed.
* The Archived admin column shows a plain "Archived" with no name or date.

Nothing needs migrating. New archives record metadata from then on.

### Turning it off

Return `false` from `aps_enable_archive_meta` to stop the plugin recording any of it:

{% code overflow="wrap" %}
```php
add_filter( 'aps_enable_archive_meta', '__return_false' );
```
{% endcode %}

With it off, archiving records no metadata, the Archived admin column and its sort are
removed, and a post with no recorded metadata unarchives to `draft`. Metadata that already
exists is still read: unarchiving a post restores from it and leaves the rows in place, and
a post moved out of `archive` some other way, such as core's Bulk Edit, gets its comment and
ping status back from it and the rows are deleted.

The plugin reads this filter when it loads, on `plugins_loaded`. Any active plugin that adds
the callback at file scope is in time. A theme's `functions.php`, or a callback added inside
`plugins_loaded` at priority 10 or later, is too late.

### Uninstalling

Uninstalling the plugin deletes every `_aps_archive_meta_*` row along with the plugin's
options. Archived posts keep their `archive` status, so unarchiving one after a reinstall
falls back to draft. Unarchive anything you want restored faithfully before uninstalling.
See [Deactivate & Uninstall](../usage/deactivate-and-uninstall.md).
