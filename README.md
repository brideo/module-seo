# UpturnStudio SEO

SEO tools for Magento 2 and Mage-OS, used through an AI client. Connect Claude
(or another MCP client) to the store with `UpturnStudio_Mcp`, and it can audit a
store view, propose improvements, apply the ones you approve and undo them.

## What it does

| Feature | |
|---|---|
| **Audits** | Finds problems with metadata, content, images, indexing, redirects and internal links. |
| **Edits** | Metadata, content, image alt text, URL keys, redirects, robots settings, robots.txt, CMS blocks and widgets. |
| **Review first** | Up to 200 changes can be saved as a proposal, showing each old and new value, before anything is touched. |
| **Undo** | Every edit is recorded with its old value and can be reverted. |

There is no admin screen beyond one setting; everything is done from the AI
client.

## Install

```bash
composer require upturnstudio/module-seo
bin/magento module:enable UpturnStudio_Mcp UpturnStudio_Seo
bin/magento setup:upgrade
```

In production mode, also run `bin/magento setup:di:compile`.

Needs PHP 8.2 or later. Tested on Mage-OS 3.5.0 with PHP 8.4. Composer also
installs `upturnstudio/module-mcp`; see its README for how to connect a client.

Setting noindex, nofollow and noarchive also needs `MageOS_MetaRobotsTag`, which
comes with Mage-OS.

## Set up

1. Under **System > Permissions > User Roles**, give the roles that will connect
   the **SEO Tools (AI Connector)** permissions they need:

   | Permission | Allows |
   |---|---|
   | Read SEO Data and Run Audits | The read-only tools |
   | Propose, Apply and Revert Metadata and Content | Metadata, content, alt text, blocks and widgets |
   | Change URLs, Redirects and Indexing | URL keys, redirects, robots settings, robots.txt and sitemaps |

   Each edit also needs Magento's own permission for what it changes, such as
   Products, Blocks or Widgets.

2. To allow edits, turn on **Stores > Configuration > UpturnStudio > SEO Tools >
   AI Connector (MCP) > Allow Tools That Change Data**. It is off by default.
   Audits and proposals work without it.

> The connector's sign-in screen tells admins that it grants read-only access.
> Once you turn on this setting, that is no longer true.

## Example requests

- "Audit the metadata of the default store view and propose titles for the ten
  products that need them most."
- "Which links in our CMS blocks are broken?"
- "Change the URL key of the Sale category to `offers`."
- "Undo the last batch."

## Tools

Each tool works on one store view, given by its code.

### Read

| Tool | |
|---|---|
| `seo_list_store_views` | Store views with their SEO settings, robots.txt rules and sitemaps |
| `seo_get_entity` | Every field of one product, category, CMS page, CMS block or widget |
| `seo_audit_metadata` | Missing, duplicate, too long and too short titles and descriptions |
| `seo_audit_content` | Missing, thin and duplicate content |
| `seo_audit_images` | Images without alt text, in galleries and in content |
| `seo_audit_indexability` | Conflicts between noindex, robots.txt, canonical tags and sitemaps |
| `seo_audit_urls` | Redirect chains, loops and dead ends |
| `seo_audit_internal_links` | Broken links, links to redirects, and products in no category |
| `seo_list_redirects` | Redirects, with search |
| `seo_list_cms_blocks` | CMS blocks, with search |
| `seo_list_widgets` | Widgets, their parameters and where they are shown |
| `seo_list_changes` | Past changes, with who made them |

### Propose, apply, undo

| Tool | |
|---|---|
| `seo_propose_changes` | Saves changes for review without touching the store |
| `seo_apply_changes` | Applies a proposal |
| `seo_revert_changes` | Undoes a batch, or some of its changes |

### Edit directly

| Tool | |
|---|---|
| `seo_update_product_meta`, `seo_update_category_meta`, `seo_update_cms_page_meta` | Meta title, description and keywords |
| `seo_update_product_content`, `seo_update_category_content`, `seo_update_cms_page_content` | Names, titles and descriptions or content |
| `seo_update_cms_block` | Title, content and status of a CMS block |
| `seo_update_widget` | Title, order and parameters of a widget |
| `seo_update_image_alt` | Alt text of product images |
| `seo_reset_to_default` | Removes a store view's own values, so the default applies |
| `seo_update_url_key` | Changes an address and redirects the old one |
| `seo_save_redirect`, `seo_delete_redirect` | Redirects |
| `seo_set_robots_meta` | noindex, nofollow and noarchive |
| `seo_update_robots_txt` | The robots.txt rules |
| `seo_generate_sitemap` | Builds the XML sitemaps |

## Good to know

- **Edits made by others are safe.** If a value has changed since it was
  proposed or applied, it is skipped, not overwritten.
- **Sitemaps cannot be undone.** Generating one overwrites the public file. It
  is the only edit that is not recorded.
- **CMS pages, blocks and widgets have no values per store view.** Changing one
  that other store views also show is refused unless the request confirms it.
- **robots.txt belongs to the website**, so it affects every store view in it.
  Rules that block the home page are refused.
- **Widget changes** show after you refresh the caches under **System > Cache
  Management**.
- **With one store view**, values are saved at the default scope and there is
  nothing to reset.
- **Scripts** in content are refused.
- **Not covered:** creating or deleting blocks and widgets, moving a widget, and
  checking links in templates, menus and widgets.

## Tests

From the Magento root:

```bash
vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist --no-extensions app/code/UpturnStudio/Seo/Test/Unit
```

## Licence

MIT
