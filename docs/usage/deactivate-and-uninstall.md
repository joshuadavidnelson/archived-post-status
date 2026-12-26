# Deactivate & Uninstall

### Deactivate the plugin

{% hint style="warning" %}
**Caution**: If you deactivate the **Archived Post Status** plugin the `archive` status will no longer exist.&#x20;

This means **all** archived content will be _inaccessibl&#x65;**.**_ The entries will still exist in the database, but it will no longer be recognized by WordPress as valid content to display.

[**Unarchive your content**](how-to-unarchive-content.md) **before deactivating the plugin.**
{% endhint %}

#### From the plugins screen

1. From the WordPress admin screen, navigate to "Plugins."
2. Locate the Archived Post Status plugin
3. Click on "Deactivate"

<figure><img src="../.gitbook/assets/archived-post-status-active-plugin-row.png" alt=""><figcaption></figcaption></figure>

{% hint style="info" %}
If archived content exists, the Plugins screen asks for confirmation before
deactivating, whether you use the row's "Deactivate" link or Bulk Actions.
Deactivation hides archived content until the plugin is reactivated.

On a network's Plugins screen this confirmation always appears, because no
single site can answer for the whole network.
{% endhint %}

#### With WP CLI

Deactivate the plugin with wp-cli:

{% code overflow="wrap" %}
```bash
wp plugin deactivate archived-post-status
```
{% endcode %}

### Uninstall the plugin

{% hint style="warning" %}
Uninstalling (unlike deactivating) permanently deletes the plugin's stored
data: its settings and every post's archive metadata. That metadata is the
previous status, archive date, archiving user, and prior comment and ping
settings recorded when the content was archived.

Archived posts themselves are left in place, but a later reinstall cannot
restore them to their original status, and unarchiving falls back to draft.
Unarchive anything you want restored faithfully **before** uninstalling.

On a multisite network of 5,000 or more sites, uninstalling removes nothing, and the
data has to be cleaned up separately.
{% endhint %}

#### Uninstall from the plugins screen

1. Deactivate the plugin (see above)
2. From the WordPress admin screen, navigate to "Plugins."
3. Locate the Archived Post Status plugin
4. Click on "Uninstall"

#### Uninstall with WP CLI

Uninstall the plugin with wp-cli:

{% code overflow="wrap" %}
```bash
wp plugin uninstall archived-post-status
```
{% endcode %}

#### Remove from Composer

Run this command:

{% code overflow="wrap" %}
```bash
composer remove wpackagist-plugin/archived-post-status
```
{% endcode %}
