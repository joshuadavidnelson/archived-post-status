# Hooks, Filters, and Actions

This document outlines all the plugin filters and actions.&#x20;

Use these to modify the plugin behavior and customize its functionality.&#x20;

{% hint style="info" %}
**Filters are the only way to change plugin behavior.** As of 0.4.0 the plugin
registers its hooks on internal objects that your code cannot reach, so calls like
`remove_action( 'save_post', 'aps_save_post' )` or
`remove_filter( 'the_title', 'aps_the_title' )` no longer do anything. They fail
silently rather than throwing an error.

Use the filters below instead. To opt a post type out of the plugin entirely, drop it
from [Custom Post Type Support](custom-post-type-support.md).
{% endhint %}

### Filters

#### **`aps_post_status_slug`**

Filters the slug the archived post status is registered and stored under.
In 0.3.x this only applied when the status was registered, while the plugin
still saved the literal `archive` to the database. As of 0.4.0 the filter is
honored at every internal comparison and write, so a custom slug behaves
consistently everywhere.

**Warning:** changing this on a site with existing archived content
orphans those posts under the old slug. Migrate the stored rows once when
adopting a custom slug (see the 0.4.0 upgrade notes in the changelog).

**Since:** 0.3.9 (applied everywhere since 0.4.0; 0.3.x applied it at registration only)

**Parameters:**

* `string $slug` - The post status slug (default: "archive")

**Returns:** `string`

**Example:**

```php
add_filter( 'aps_post_status_slug', fn() => 'your-custom-slug' );
```

#### **`aps_archived_label_string`**

Filters the label used throughout the plugin for archived content.

**Since:** 0.3.9

**Parameters:**

* `string $label` - The "Archived" label (default: "Archived")

**Returns:** `string`

**Example:**

```php
add_filter( 'aps_archived_label_string', function( $label ) {
    return 'Archived Content';
} );
```

#### **`aps_title_label`**

Filters the label that appears in archived post titles on the frontend.

**Since:** 0.3.9

**Parameters:**

* `string $label` - The label text for archived posts (default: result of `aps_archived_label_string()`)
* `int $post_id` - The post ID
* `string $title` - The post title

**Returns:** `string`. The HTML allowed in post content is allowed here too, for example a
`<span>` to style the label.

**Example:**

```php
add_filter( 'aps_title_label', function( $label, $post_id, $title ) {
    return '[ARCHIVED]';
}, 10, 3 );
```

#### **`aps_title_label_before`**

Controls whether the archived label appears before or after the post title.

**Since:** 0.3.9

**Parameters:**

* `bool $before` - True to place before the title, false to place after (default: `true`)
* `int $post_id` - The post ID

**Returns:** `bool`

**Example:**

```php
add_filter( 'aps_title_label_before', function( $before, $post_id ) {
    return false; // Place label after title
}, 10, 2 );
```

#### **`aps_title_separator`**

Filters the separator used between the archived label and post title.

**Since:** 0.3.9

**Parameters:**

* `string $sep` - The separator string (default: ": " when before, " - " when after)
* `int $post_id` - The post ID

**Returns:** `string`

**Example:**

```php
add_filter( 'aps_title_separator', function( $sep, $post_id ) {
    return ' | ';
}, 10, 2 );
```

#### **`aps_excluded_post_types`**

Filters the post types that should not support the archived status.

**Since:** 0.1.0

**Parameters:**

* `array $post_types` - Array of post type slugs to exclude (default: `['attachment']`)

**Returns:** `array`

**Example:**

```php
add_filter( 'aps_excluded_post_types', function( $post_types ) {
    $post_types[] = 'custom_post_type';
    return $post_types;
} );
```

#### **`aps_supported_post_types`**

Filters the post types that can use the archived post status.

**Since:** 0.4.0

**Parameters:**

* `array $post_types` - Array of supported post type slugs

**Returns:** `array`

**Example:**

```php
add_filter( 'aps_supported_post_types', function( $post_types ) {
    return array_merge( $post_types, ['custom_post_type'] );
} );
```

### **Status Argument Filters**

These filters control the behavior of the archived post status registration.

{% hint style="warning" %}
Most of these filters existed before 0.4.0, but four of them changed their default
value in 0.4.0. If your site relies on the old defaults, set them explicitly.
{% endhint %}

#### **`aps_status_arg_public`**

Controls whether archived posts are public.

**Since:** 0.1.0. Default as listed below since 0.4.0 (`is_admin()` before 0.3.0, `aps_current_user_can_view()` from 0.3.0).

**Parameters:**

* `bool $public` - True to make public (default: `!is_admin() && aps_current_user_can_view()`)

**Returns:** `bool`

#### **`aps_status_arg_private`**

Controls whether archived posts are private.

**Since:** 0.3.0. Default `!is_admin()` since 0.4.0 (`true` before).

**Parameters:**

* `bool $private` - True to make private (default: `!is_admin()`)

**Returns:** `bool`

#### **`aps_status_arg_protected`**

Controls whether archived posts are protected.

**Since:** 0.4.0

**Parameters:**

* `bool $protected` - True to make protected (default: `false`)

**Returns:** `bool`

#### **`aps_status_arg_exclude_from_search`**

Controls whether the archived status is excluded from `post_status => 'any'` queries.

This does not control the Posts screen search box or front-end search. Those take a
different path in `WP_Query` and never read this argument.

**Since:** 0.1.0. Default as listed below since 0.4.0 (in effect `!is_admin()` before).

**Parameters:**

* `bool $exclude` - True to exclude from `'any'` queries (default: `!(is_admin() && aps_current_user_can_view())`)

**Returns:** `bool`

#### **`aps_status_arg_show_in_admin_all_list`**

Controls whether archived posts appear in the admin "All" list.

**Since:** 0.1.0. Default `false` since 0.4.0 (`is_admin()` before 0.3.0, `aps_current_user_can_view()` from 0.3.0).

**Parameters:**

* `bool $show` - True to show in admin all list (default: `false`)

**Returns:** `bool`

#### **`aps_status_arg_show_in_admin_status_list`**

Controls whether the "Archived" filter link appears above the posts list. Users who
can't view or unarchive others' archived content see only their own posts under it,
and no link when they have none.

**Since:** 0.1.0. Default `true` since 0.4.0 (`is_admin()` before 0.3.0, `aps_current_user_can_view()` from 0.3.0).

**Parameters:**

* `bool $show` - True to show in admin status list (default: `true`)

**Returns:** `bool`

### **Capability Filters**

Archive and unarchive checks are **ownership-aware**. With a post ID in context, the
default capability is the post type's `edit_posts` capability when the current user is
the post's author, and its `edit_others_posts` capability otherwise. So authors can
archive and unarchive their own content, while acting on someone else's content
requires `edit_others_posts`.

Changing what is published takes more, for authors and everyone else:

* Archiving a published or scheduled post requires `edit_published_posts`.
* Unarchiving a post back to published, scheduled, or private requires `publish_posts`.
  The status that counts is the one the post would be restored to, after
  `aps_unarchive_post_status`.

So a contributor can archive and unarchive their own drafts, but cannot take down a live
post or put one back.

A capability your filter returns in place of the default replaces all of these checks.

#### **`aps_default_read_capability`**

Filters the capability required to view archived content: on the front end, in
post lists, and through the REST API. Independent of this filter, a post's own
author can always view their own archived content if they hold the post type's `edit_posts` capability.

**Since:** 0.3.0. The `$post_id` parameter was added in 0.4.0. Callbacks registered with one argument still work.

**Parameters:**

* `string $capability` - The capability name (default: "read\_private\_posts")
* `int $post_id` - The post ID

**Returns:** `string`

**Example:**

```php
add_filter( 'aps_default_read_capability', function( $capability, $post_id ) {
    return 'read_archived_posts';
}, 10, 2 );
```

#### **`aps_default_archive_capability`**

Filters the capability required to archive content.

**Since:** 0.4.0

**Parameters:**

* `string $capability` - The capability name (default: the post type's "edit\_posts" for the post's own author, or "edit\_published\_posts" when the post is published or scheduled; "edit\_others\_posts" for anyone else)
* `int $post_id` - The post ID

**Returns:** `string`

#### **`aps_default_unarchive_capability`**

Filters the capability required to unarchive content.

**Since:** 0.4.0

**Parameters:**

* `string $capability` - The capability name (default: the post type's "edit\_posts" for the post's own author, or "publish\_posts" when it would be restored to published, scheduled, or private; "edit\_others\_posts" for anyone else)
* `int $post_id` - The post ID

**Returns:** `string`

#### **`aps_default_edit_capability`**

Filters the capability consulted by `aps_current_user_can_edit()`. This decides
things like whether an admin notice includes an edit link.

**Since:** 0.4.0

**Parameters:**

* `string $capability` - The capability name (default: "edit\_post")
* `int $post_id` - The post ID

**Returns:** `string`

### **Link Filters**

#### **`aps_get_archive_post_link`**

Filters the URL for archiving a post.

**Since:** 0.4.0

**Parameters:**

* `string $link` - The archive link URL
* `int $post_id` - The post ID
* `string $context` - The link context (default: 'display')

**Returns:** `string`

The matching function, `aps_get_archive_post_link( $post = 0, $context = 'display', $action = 'archive' )`, also takes a third argument so it can build either link. Pass `'unarchive'` to get the unarchive URL, though `aps_get_unarchive_post_link()` is clearer. Any other value falls back to `'archive'`. See [PHP Functions](functions.md).

#### **`aps_get_unarchive_post_link`**

Filters the URL for unarchiving a post.

**Since:** 0.4.0

**Parameters:**

* `string $link` - The unarchive link URL
* `int $post_id` - The post ID
* `string $context` - The link context (default: 'display')

**Returns:** `string`

#### **`aps_archived_post_link`**

Filters the URL used to view an archived post.

**Since:** 0.4.0

**Parameters:**

* `string $archived_link` - The archived post URL
* `WP_Post $post` - The post object

**Returns:** `string`

### **Archive/Unarchive Process Filters**

#### **`aps_pre_archive_post`**

Filters whether a post archiving should take place.

**Since:** 0.4.0

**Parameters:**

* `bool|null $archive` - Whether to proceed with archiving (default: `null`)
* `WP_Post $post` - The post object
* `string $previous_status` - The post's previous status

**Returns:** `bool|null` - Return non-null to short-circuit the archiving process

#### **`aps_pre_unarchive_post`**

Filters whether a post unarchiving should take place.

**Since:** 0.4.0

**Parameters:**

* `bool|null $unarchive` - Whether to proceed with unarchiving (default: `null`)
* `WP_Post $post` - The post object
* `string $previous_status` - The status recorded when the post was archived (`draft` if none was recorded)

**Returns:** `bool|null` - Return non-null to short-circuit the unarchiving process

#### **`aps_archive_post_comment_status`**

Filters the comment status a post is given when it is archived. Archiving closes
comments by default, so return `'open'` to leave them open. Any value other than
`'open'` or `'closed'` is treated as `'closed'`.

**Since:** 0.4.0

**Parameters:**

* `string $comment_status` - The comment status (default: `'closed'`)
* `int $post_id` - The post ID
* `string $previous_status` - The post's status before archiving

**Returns:** `string`

**Example:**

```php
// Keep comments open on archived posts
add_filter( 'aps_archive_post_comment_status', function( $comment_status ) {
    return 'open';
} );
```

#### **`aps_archive_post_ping_status`**

Filters the ping status a post is given when it is archived. Archiving closes pings by
default. Any value other than `'open'` or `'closed'` is treated as `'closed'`.

**Since:** 0.4.0

**Parameters:**

* `string $ping_status` - The ping status (default: `'closed'`)
* `int $post_id` - The post ID
* `string $previous_status` - The post's status before archiving

**Returns:** `string`

#### **`aps_unarchive_post_status`**

Filters the status assigned to a post when restored from archive.

Priority `PHP_INT_MAX` is reserved for the plugin's own short-lived overrides, the Undo
link and `wp post unarchive --status`. Register your callbacks at a lower priority.

**Since:** 0.4.0

**Parameters:**

* `string $new_status` - The new status (default: previous status)
* `int $post_id` - The post ID
* `string $previous_status` - The status at archiving time

**Returns:** `string`

#### **`aps_unarchive_post_comment_status`**

Filters the comment status assigned when a post is restored from archive. Any value
other than `'open'` or `'closed'` is treated as `'closed'`.

**Since:** 0.4.0

**Parameters:**

* `string $comment_status` - The comment status (default: stored value)
* `int $post_id` - The post ID
* `string $previous_status` - The status at archiving time

**Returns:** `string`

#### **`aps_unarchive_post_ping_status`**

Filters the ping status assigned when a post is restored from archive. Any value other
than `'open'` or `'closed'` is treated as `'closed'`.

**Since:** 0.4.0

**Parameters:**

* `string $ping_status` - The ping status (default: stored value)
* `int $post_id` - The post ID
* `string $previous_status` - The status at archiving time

**Returns:** `string`

#### **`aps_archivable_statuses`**

Filters which post statuses can be archived. `aps_archive_post()`, the single-post and
bulk actions, and `wp post archive` all refuse a post whose status is not in the list, so
a trashed post cannot be archived. `aps_archive_post( $post_id, true )` and
`wp post archive --force` skip the check.

**Since:** 0.4.0

**Parameters:**

* `array $statuses` - Array of archivable status names (default: `['publish', 'future', 'draft', 'pending', 'private']`)

**Returns:** `array`

#### **`aps_is_read_only`**

Filters whether archived content is read-only. When `true`, archived posts cannot be
edited: the editor is blocked and the Edit and Quick Edit row actions are removed. When
`false`, archived posts keep Edit and Quick Edit and open in the editor like any other
post.

The plugin's stored setting runs on this filter at priority 5. A callback you add at the
default priority (10) receives the stored value, or the plugin default (`true`) when none
is stored, and has the final say.

A user who cannot view an archived post gets WordPress's own "not allowed to edit this
item" response at the edit URL, not the plugin's read-only message.

**Since:** 0.3.5

**Parameters:**

* `bool $is_read_only` - True if read-only (default: `true`)

**Returns:** `bool`

**Example:**

```php
// Keep archived content editable
add_filter( 'aps_is_read_only', '__return_false' );
```

### **Feature Toggle Filters**

#### **`aps_enable_archive_meta`**

Toggles the archive metadata: the previous status, archive date, archiving user, and
prior comment and ping status recorded when a post is archived. Turning this off also
removes the Archived admin column and its sort, and means a post with no recorded
metadata unarchives to `draft`. See [Archive Metadata](archive-metadata.md).

The plugin reads this filter when it loads, on `plugins_loaded`. Any active plugin that adds
the callback at file scope is in time. A theme's `functions.php`, or a callback added inside
`plugins_loaded` at priority 10 or later, is too late.

**Since:** 0.4.0

**Parameters:**

* `bool $enabled` - True if archive metadata is recorded (default: `true`)

**Returns:** `bool`

**Example:**

```php
// Disable archive metadata entirely
add_filter( 'aps_enable_archive_meta', '__return_false' );
```

#### **`aps_is_classic_editor`**

Filters how the plugin decides which editor is running, which in turn decides whether
to load the classic editor metabox link or the block editor panel button. Use it if
your site disables the block editor in a way the plugin does not detect on its own.

**Since:** 0.4.0

**Parameters:**

* `bool $is_classic` - True when the classic editor is rendering

**Returns:** `bool`

#### **`aps_enable_notices`**

Toggles the admin notices shown after an archive or unarchive action. Returning `false`
suppresses all of them, both the success notices and the notice explaining why posts were
skipped.

**Since:** 0.4.0

**Parameters:**

* `bool $enabled` - True to render the notices (default: `true`)

**Returns:** `bool`

**Example:**

```php
add_filter( 'aps_enable_notices', '__return_false' );
```

### Actions

### Plugin Lifecycle Actions

#### **`aps_init`**

Fires when the plugin is initialized, before anything is loaded. The plugin runs on
`plugins_loaded`, so any active plugin that adds the callback at file scope is in time. A
theme's `functions.php`, or a callback added inside `plugins_loaded` at priority 10 or later,
is too late.

**Since:** 0.4.0

**Parameters:** None

**Example:**

```php
add_action( 'aps_init', function() {
    // Plugin initialization code
} );
```

#### **`aps_loaded`**

Fires when the plugin is loaded, after all dependencies are loaded. Like `aps_init`, it
fires on `plugins_loaded`.

**Since:** 0.4.0

**Parameters:** None

**Example:**

```php
add_action( 'aps_loaded', function() {
    // Code to run after plugin is fully loaded
} );
```

### Archive/Unarchive Actions

#### **`aps_archive_post`**

Fires before a post is archived.

**Since:** 0.4.0

**Parameters:**

* `int $post_id` - The post ID
* `string $previous_status` - The post's status before archiving

**Example:**

```php
add_action( 'aps_archive_post', function( $post_id, $previous_status ) {
    // Log the archiving action
    error_log( "Post {$post_id} archived from {$previous_status}" );
}, 10, 2 );
```

#### **`aps_archived_post`**

Fires after a post is archived.

**Since:** 0.4.0

**Parameters:**

* `int $post_id` - The post ID
* `string $previous_status` - The post's status before archiving
* `WP_Post $post` - The post object as it was **before** archiving

The third argument is a snapshot taken before the status changed, so read
`comment_status` and `ping_status` from it rather than fetching the post again inside
your callback. A fresh fetch returns the post in its archived state.

**Example:**

```php
add_action( 'aps_archived_post', function( $post_id, $previous_status, $post ) {
    error_log( "Post {$post_id} archived from {$previous_status}" );
}, 10, 3 );
```

#### **`aps_unarchive_post`**

Fires before a post is unarchived.

**Since:** 0.4.0

**Parameters:**

* `int $post_id` - The post ID
* `string $previous_status` - The status recorded when the post was archived (`draft` if none was recorded)

#### **`aps_unarchived_post`**

Fires after a post is unarchived.

**Since:** 0.4.0

**Parameters:**

* `int $post_id` - The post ID
* `string $previous_status` - The status recorded when the post was archived (`draft` if none was recorded)
* `WP_Post $post` - The post object in its archived form, captured before unarchiving

As with `aps_archived_post`, the third argument is a snapshot taken before the change.

**Example:**

```php
add_action( 'aps_unarchived_post', function( $post_id, $previous_status, $post ) {
    error_log( "Post {$post_id} restored to {$previous_status}" );
}, 10, 3 );
```

### Usage Examples

#### Custom Post Type Support

```php
// Add support for custom post types
add_filter( 'aps_supported_post_types', function( $post_types ) {
    return array_merge( $post_types, ['product', 'event'] );
} );

// Custom archive behavior for products
add_filter( 'aps_pre_archive_post', function( $archive, $post, $previous_status ) {
    if ( 'product' === $post->post_type ) {
        // Update product inventory when archived
        update_post_meta( $post->ID, '_stock_status', 'archived' );
    }
    return $archive;
}, 10, 3 );
```

#### Change Label on Archived Content

```php
// Custom archived label for different post types
add_filter( 'aps_title_label', function( $label, $post_id, $title ) {
    // On product post types
    if ( 'product' === get_post_type( $post_id ) ) {
        return 'Discontinued';
    }
    return $label;
}, 10, 3 );
```
