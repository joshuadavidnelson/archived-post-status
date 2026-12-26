# How to Archive Content

There are a variety of ways to archive content.

### From the Posts screen

The [Posts screen](https://wordpress.org/documentation/article/posts-screen/) displays content in a table format, with each post as a row in the table.&#x20;

From this screen a user can modify each entry with Row Actions, in the Post Editor, or with Bulk Actions. See more about these actions [here](https://wordpress.com/support/edit-pages-screen/).

<figure><img src="../.gitbook/assets/edit-post screens.png" alt=""><figcaption><p>Example: Edit Posts admin screen</p></figcaption></figure>

Archived Post Status provides options in the posts screen for core content types `post` and `page`, as well as all `public` custom post types. See [Extending the Plugin](../extending-the-plugin/custom-post-type-support.md) for how to modify this behavior.

#### Archive via Inline Action

When a user mouses over or focuses on an entry in the table, a list of links displays "inline" actions. Entries in an archivable status will have a link to "Archive" the content. By default that means Published, Scheduled, Draft, Pending, and Private posts.

1. From the Edit Screen, hover over the post's row
2. Click on the "Archive" link

<figure><img src="../.gitbook/assets/inline-archive.gif" alt=""><figcaption><p>Archiving content with inline action</p></figcaption></figure>

If the user has the permissions to view archived content, the "View" link will also appear in the inline actions.

By default archived content is only viewable for users with the `read_private_posts` capability (Typically Editor roles and higher), plus each post's own author

After archiving, the notice at the top of the screen includes an **Undo** link. Clicking it puts the post straight back to the status it had before, without needing to find it in the Archived filter.

#### Bulk Archive

To archive content in bulk:

1. Navigate to edit screen.
2. Select the entries to be archived.
3. From the "Bulk actions" dropdown, select "Archive."
4. Click "Apply"

<figure><img src="../.gitbook/assets/bulk-archive.gif" alt=""><figcaption><p>Bulk archive content from edit screen</p></figcaption></figure>

The Undo link appears after a bulk archive too, and restores every post in the batch.

If some of the selected posts cannot be archived, they are skipped and the rest still go through. One follow-up notice gives the number skipped, then the count for each reason. For example: "3 posts skipped: 1 is locked by another user, 1 you are not allowed to change, and 1 no longer exists or is unsupported." The fourth reason, an ineligible status, covers a status that cannot be archived, a post declined by the `aps_pre_archive_post` filter, and a save that fails.

#### Note on Quick Edit

Prior to version 0.4.0 this plugin supported changing the post status in the "Quick Edit" via the status dropdown.&#x20;

In version 0.4.0 this functionality was replaced with the inline and bulk actions above, to better align with how WordPress core handles post-published statuses like Trash.

### In the Post Editor

#### Block Editor

1. From the block editor, navigate to the Post Settings tab.
2. Click the "Archive" button in the Summary panel.
3. Confirm the action in the dialog that appears.

The button appears once the post has been saved.

<figure><img src="../.gitbook/assets/screenshot-3.png" alt=""><figcaption><p>In the block editor, the archive button appears in the post settings bar, below the "Author" select field and above the "trash" button</p></figcaption></figure>

#### Classic Editor

1. Form the classic editor view.
2. Locate and click the "Publish" box, click "Archive."

<div align="center"><figure><img src="../.gitbook/assets/classic-editor-box.png" alt="" width="301"><figcaption><p>Classic editor post box</p></figcaption></figure></div>

### With a function

{% hint style="warning" %}
Always [check that a plugin function exists](https://www.php.net/manual/en/function.function-exists.php), in case the plugin is ever deactivated.
{% endhint %}

Content can be archived in a plugin or theme using the `aps_archive_post` function:

{% code overflow="wrap" %}
```php
aps_archive_post( int $post_id = 0, bool $force = false ): WP_Post|bool
```
{% endcode %}

**Parameters**

`$post_id` int optional

Post ID. Default is the ID of the global `$post`&#x20;

`$force` bool optional

Skip the archivable-status check. Default is `false`. This is what `wp post archive --force` passes.

**Return**

`WP_Post` on success and `false` on failure: the post does not exist, is already archived, has a status outside `aps_archivable_statuses`, or fails to save. If a site short-circuits the action with the `aps_pre_archive_post` filter, that filter's value is returned as-is, which is why the return type is `bool` rather than just `false`.

**Example**

{% code overflow="wrap" %}
```php
if ( function_exists( 'aps_archive_post' ) ) {
    aps_archive_post( $post_id );
}
```
{% endcode %}

{% hint style="warning" %}
`aps_archive_post()` runs no capability check and does not check whether the post type is supported. It is the mechanism, not the gate, which is what lets it work from cron and WP-CLI where there is no logged-in user. WordPress core takes the same approach with `wp_trash_post()`.

It does refuse a post whose status is not in `aps_archivable_statuses`, so a trashed post cannot be archived. Pass `$force` as `true` to skip that check.

If you are calling it in response to something a user did, check first:

```php
if ( aps_current_user_can_archive( $post_id )
    && aps_is_supported_post_type( get_post_type( $post_id ) ) ) {
    aps_archive_post( $post_id );
}
```
{% endhint %}

### With WP CLI

{% hint style="warning" %}
Be sure the plugin is active before attempting to use the commands: Activate the plugin with this command: `wp plugin activate archived-post-status`
{% endhint %}

As of version 0.4.0, CLI commands similar to `wp post delete` ([source](https://developer.wordpress.org/cli/commands/post/delete/)) are available to archive content.&#x20;

{% code overflow="wrap" %}
```bash
# Archive a post
$ wp post archive 123
Success: Archived post 123.

# Archive multiple posts
$ wp post archive 123 456 789
Success: Archived post 123.
Success: Archived post 456.
Success: Archived post 789.
```
{% endcode %}

See [WP-CLI Commands](../extending-the-plugin/wp-cli.md) for the full options list, capability behavior, and more examples.

### What happens if an archived post is trashed

You can trash an archived post like any other. The plugin holds onto its archive
metadata while it sits in the trash, so nothing is lost.

Restoring it is where things differ. WordPress core's own "Restore" link puts the post
back as a **Draft**, not as Archived. That is core's behavior for any restored post since
WordPress 5.6, not something this plugin sets. If you want a post back in its
pre-archive status, unarchive it rather than trashing and restoring it.

The same care applies to any other way of moving a post out of the Archived status, such
as the status dropdown in Bulk Edit. The plugin still restores the post's original
comment and ping settings and clears its archive metadata, but the status you pick is
the status you get.
