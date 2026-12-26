# Custom Post Type Support

### Which post types are supported

By default, the Archived status is available on every `public` post type except
`attachment`. That covers `post` and `page`, plus any public custom post type your site
or another plugin registers.

The plugin builds the list in three steps:

1. Start with all post types registered as `public`.
2. Remove anything in the `aps_excluded_post_types` filter, which contains `attachment`
   by default.
3. Pass the result through the `aps_supported_post_types` filter.

{% hint style="warning" %}
**Changed in 0.4.0.** Version 0.3.x allowed the Archived status on any post type that
was not explicitly excluded, including non-public ones. 0.4.0 starts from public post
types only. If you were archiving a non-public post type, add it back with
`aps_supported_post_types` as shown below.

Posts of an unsupported type that are already archived are never stuck. They stay
editable, and the "Unarchive" row action and `wp post unarchive` work on them.
{% endhint %}

### Add a post type

Use the `aps_supported_post_types` filter. Add this to your theme's `functions.php` file
or as an [MU plugin](https://codex.wordpress.org/Must_Use_Plugins):

{% code overflow="wrap" %}
```php
function my_aps_supported_post_types( $post_types ) {
    $post_types[] = 'my_custom_post_type';

    return $post_types;
}
add_filter( 'aps_supported_post_types', 'my_aps_supported_post_types' );
```
{% endcode %}

Be sure to update the function name to something unique and the post type slug to the
post type(s) you are supporting.

### Remove a post type

Use `aps_excluded_post_types`:

{% code overflow="wrap" %}
```php
function my_aps_excluded_post_types( $post_types ) {
    $post_types[] = 'my_custom_post_type';

    return $post_types;
}
add_filter( 'aps_excluded_post_types', 'my_aps_excluded_post_types' );
```
{% endcode %}

Note that a slug you add here is ignored if no post type by that name is registered, so
check for typos if an exclusion does not seem to take effect.

### Which filter wins

`aps_supported_post_types` runs last, and whatever it returns becomes the final list. It
does not merge with the earlier steps, it replaces them. That means it can add back a
post type that `aps_excluded_post_types` removed, and it can remove a public post type
that nothing excluded.

If you use both filters, `aps_supported_post_types` is the one that decides.

### Checking support in your own code

Two functions read the same list:

{% code overflow="wrap" %}
```php
// True if the post type can use the Archived status.
aps_is_supported_post_type( 'my_custom_post_type' );

// The full array of supported post type slugs.
aps_get_supported_post_types();
```
{% endcode %}

The older `aps_is_excluded_post_type()` is deprecated as of 0.4.0. Use
`! aps_is_supported_post_type( $post_type )` instead. The results are not identical: the
old function only ever checked the exclusion list, so it returned `false` for a
non-public post type that was never excluded, while `aps_is_supported_post_type()`
correctly returns `false` for it now. See [PHP Functions](functions.md).

### Post types with custom capabilities

If your post type registers its own `capability_type`, WordPress uses that type's own
capabilities instead of the generic post ones. The plugin follows suit. For a post type
registered with `'capability_type' => 'book'`, the archive and unarchive checks resolve to
`edit_books` and `edit_others_books` rather than `edit_posts` and `edit_others_posts`,
and likewise to `edit_published_books` and `publish_books`.

So when granting a role access to archive that post type, grant the post type's own
capabilities. You can override the check entirely with `aps_default_archive_capability`
and `aps_default_unarchive_capability`. See
[Hooks, Filters, and Actions](hooks-filters-and-actions.md).

### A note on timing

The supported list is cached once WordPress has fully loaded (the `wp_loaded` action).
Register your post types and add these filters on `init` as usual, from a plugin or a
theme, and everything resolves correctly. A post type registered after `wp_loaded` will
not be picked up.
