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

* Unarchiving one falls back to `draft` status.
* The Archived admin column shows a plain "Archived" with no name or date.

Nothing needs migrating. New archives record metadata from then on.

### Turning it off

Return `false` from `aps_enable_archive_meta` to stop the plugin recording any of it:

{% code overflow="wrap" %}
```php
add_filter( 'aps_enable_archive_meta', '__return_false' );
```
{% endcode %}

With it off, no meta rows are written or deleted, the Archived admin column has nothing
to show, and unarchiving always falls back to `draft`. Existing metadata stays in the
database untouched.

### Uninstalling

Uninstalling the plugin deletes every `_aps_archive_meta_*` row along with the plugin's
options. Archived posts keep their `archive` status, so unarchiving one after a reinstall
falls back to draft. Unarchive anything you want restored faithfully before uninstalling.
See [Deactivate & Uninstall](../usage/deactivate-and-uninstall.md).
