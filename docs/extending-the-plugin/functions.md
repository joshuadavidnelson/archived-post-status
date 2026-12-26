# PHP Functions

These functions are the plugin's public API. Use them from a theme or plugin to archive
content, build links, and check permissions.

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

Check `aps_current_user_can_archive()` and `aps_is_supported_post_type()` yourself when
acting on a user request.
{% endhint %}

#### `aps_unarchive_post_set_previous_status( string $new_status, int $post_id, string $previous_status ): string`

Returns the recorded previous status, ignoring everything else. Hook it onto
`aps_unarchive_post_status` when you want unarchiving to always restore the archive-time
status, whatever else may be filtering it. This is how the plugin's own Undo link works.

{% code overflow="wrap" %}
```php
add_filter( 'aps_unarchive_post_status', 'aps_unarchive_post_set_previous_status', 10, 3 );
```
{% endcode %}

### Permission checks

Each of these takes an optional post ID and returns a boolean. Each one routes through a
matching filter, so use these rather than calling `current_user_can()` directly.

| Function | Filter | Default capability |
| --- | --- | --- |
| `aps_current_user_can_view( $post_id = 0 )` | `aps_default_read_capability` | `read_private_posts`, or the post's own author |
| `aps_current_user_can_archive( $post_id = 0 )` | `aps_default_archive_capability` | `edit_posts` for the author, `edit_others_posts` for anyone else, plus `edit_published_posts` if the post is published or scheduled |
| `aps_current_user_can_unarchive( $post_id = 0 )` | `aps_default_unarchive_capability` | `edit_posts` for the author, `edit_others_posts` for anyone else, plus `publish_posts` if the post would be restored to published, scheduled, or private |
| `aps_current_user_can_edit( $post_id = 0 )` | `aps_default_edit_capability` | `edit_post` |

#### `aps_is_read_only(): bool`

Whether archived content is read-only. Defaults to `true`. Filterable with
`aps_is_read_only`.

The plugin's stored setting runs on that filter first (priority 5), so a callback you
add at the default priority receives the stored value, or the plugin default when none
is stored, and has the final say.

### Links

#### `aps_get_archive_post_link( int $post = 0, string $context = 'display', string $action = 'archive' ): string|false`

The nonce-protected URL that archives a post. Modeled on core's
`get_delete_post_link()`. Returns `false` if the post does not exist or its post type is
not supported.

Pass `'unarchive'` as the third argument to build the unarchive URL instead, though
`aps_get_unarchive_post_link()` reads more clearly. Any other value falls back to
`'archive'`.

#### `aps_get_unarchive_post_link( int $post = 0, string $context = 'display' ): string|false`

The nonce-protected URL that unarchives a post.

#### `aps_get_archived_post_link( $post = null, array $query_args = [], string $archived_link = '' ): string|false`

The URL for viewing an archived post. Modeled on core's `get_preview_post_link()`.

### Post types and labels

#### `aps_get_supported_post_types(): array`

The post type slugs that can use the Archived status.

#### `aps_is_supported_post_type( string $post_type ): bool`

Whether a given post type can use the Archived status. See
[Custom Post Type Support](custom-post-type-support.md).

#### `aps_archived_label_string(): string`

The "Archived" label used throughout the plugin. Filterable with
`aps_archived_label_string`.

### Deprecated

#### `aps_is_excluded_post_type( string $post_type ): bool`

Deprecated in 0.4.0. Use `! aps_is_supported_post_type( $post_type )` instead. The
function still works and now emits a standard WordPress deprecation notice.

The two are not exact opposites. The old function only ever checked the exclusion list,
so it reported a non-public post type as "not excluded" even though 0.4.0 will not
archive it. See [Custom Post Type Support](custom-post-type-support.md).

#### `aps_post_status_slug(): string`

Deprecated in 0.4.0. Use `apply_filters( 'aps_post_status_slug', 'archive' )` instead.
The function still works and now emits a standard WordPress deprecation notice.
