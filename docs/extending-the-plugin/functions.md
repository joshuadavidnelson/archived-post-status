# PHP Functions

Two functions archive and unarchive content from a theme or plugin. To change how the
plugin behaves, use its [filters and actions](hooks-filters-and-actions.md).

{% hint style="warning" %}
Always [check that a plugin function exists](https://www.php.net/manual/en/function.function-exists.php)
before calling it, in case the plugin is ever deactivated.
{% endhint %}

### Archiving and unarchiving

#### `aps_archive_post( int $post_id = 0, bool $force = false ): WP_Post|bool`

Archive a post. Modeled on core's `wp_trash_post()`. Returns the post object on success
and `false` on failure. Defaults to the global `$post`.

A post whose status is not in `aps_archivable_statuses` is refused, so a trashed post
cannot be archived. Pass `$force` as `true` to skip that check, as `wp post archive
--force` does. A post that is already archived is always refused.

#### `aps_unarchive_post( int $post_id = 0 ): WP_Post|bool`

Remove a post from the archive. Modeled on core's `wp_untrash_post()`. By default the
post returns to the status it had when archived. Returns the post object on success and
`false` on failure.

{% hint style="warning" %}
Neither function checks capabilities or post type support. They are the mechanism, not
the gate, which is what keeps them usable from cron and WP-CLI where there is no
logged-in user. Core takes the same approach with `wp_trash_post()`.

When acting on a user request, check the user's permission first, as shown below.
{% endhint %}

### Permission checks

Two capabilities work with core's `current_user_can()` and `user_can()`. Pass the post ID.

{% code overflow="wrap" %}
```php
if ( current_user_can( 'aps_archive_post', $post_id ) ) {
    aps_archive_post( $post_id );
}
```
{% endcode %}

| Capability | Filter | What the user needs by default |
| --- | --- | --- |
| `aps_archive_post` | `aps_default_archive_capability` | `edit_posts` for the author, `edit_others_posts` for anyone else, plus `edit_published_posts` if the post is published or scheduled |
| `aps_unarchive_post` | `aps_default_unarchive_capability` | `edit_posts` for the author, `edit_others_posts` for anyone else, plus `publish_posts` if the post would be restored to published, scheduled, or private |

Like core's `edit_post`, these resolve to capabilities that roles already hold, so there is
nothing to grant and upgrading changes nobody's access. Without a post ID, both need
`edit_others_posts`.

To hand the permission out role by role instead, return its own name from the filter, then
grant it to the roles you choose:

{% code overflow="wrap" %}
```php
add_filter( 'aps_default_archive_capability', function() {
    return 'aps_archive_post';
} );
```
{% endcode %}

### Deprecated

These still work and emit a standard WordPress deprecation notice as of 0.4.0. They will be
removed in 0.5.0. Use the
filter instead.

| Function | Filter |
| --- | --- |
| `aps_archived_label_string()` | `aps_archived_label_string` |
| `aps_current_user_can_view()` | `aps_default_read_capability` |
| `aps_is_excluded_post_type( $post_type )` | `aps_supported_post_types` |
| `aps_is_read_only()` | `aps_is_read_only` |
| `aps_post_status_slug()` | `aps_post_status_slug` |

To check whether someone can view an archived post, use
`current_user_can( 'read_post', $post_id )`.
