=== Auto Focus Keyword for SEO ===
Contributors: the-rock, pagup, freemius
Tags: focus keyword, yoast seo, rank math, seopress, aioseo
Requires at least: 4.1
Requires PHP: 7.4
Tested up to: 7.2
Stable tag: 1.0.14
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatically fill missing Yoast SEO, Rank Math, SEOPress or All in One SEO focus keywords from post titles. Batch sync, exclusions and Pro auto-sync.

== Description ==

**Auto Focus Keyword for SEO** is a WordPress plugin that fills **missing** focus keyword fields from the **post title**.

It is designed for sites that already use **Yoast SEO**, **Rank Math**, **SEOPress**, or **All in One SEO (AIOSEO)** and want a faster way to populate focus keywords across existing content.

Official documentation: [https://autolinksforseo.com/focus-keyword](https://autolinksforseo.com/focus-keyword)

= Try before installing =

[Try the live demo](https://autolinksforseo.com/focus-keyword/demo) to find and fill missing focus keywords in bulk. Use the real Free edition interface with sample content, directly in your browser. No installation or account required.

= Quick product facts =

- **Product type:** WordPress SEO workflow plugin
- **Main action:** fills missing focus keyword fields from post titles
- **Works in:** WordPress admin / backend
- **Supported SEO plugins:** Yoast SEO, Rank Math, SEOPress, All in One SEO (AIOSEO)
- **Default workflow:** FETCH then SYNC
- **Overwrite existing keywords:** no
- **Keyword research / AI generation:** no
- **WooCommerce product pages:** Pro
- **Automatic sync when you save in the classic editor:** Pro

= What Auto Focus Keyword does =

Auto Focus Keyword scans selected post types and finds published items that do not yet have a focus keyword in the supported SEO plugin.

When you run **SYNC**, it writes the **post title** into the supported focus keyword field.

This plugin is useful when you want to:

- populate missing focus keywords in bulk
- save time on large WordPress sites
- standardize a starting point for SEO workflows
- prepare content for downstream systems that rely on focus keywords

= What Auto Focus Keyword does not do =

Auto Focus Keyword does **not** do the following:

- it does **not** generate AI keyword suggestions
- it does **not** perform keyword research
- it does **not** estimate search volume or difficulty
- it does **not** rewrite titles, content, or meta descriptions
- it does **not** overwrite existing focus keywords during batch sync
- it does **not** guarantee that a page title is the ideal target query in every case

This distinction matters: Auto Focus Keyword is a **bulk field population tool**, not a full keyword research platform.

= Why this plugin exists =

Many WordPress sites never filled focus keyword fields consistently, especially on large content libraries and WooCommerce catalogs.

Auto Focus Keyword gives you a fast way to assign a practical default value so your editorial and SEO workflow starts from something structured instead of something empty.

It also fits naturally into a broader SEO pipeline. If your site uses focus keywords as a signal for internal linking or other rule-based SEO automation, this plugin helps you establish that signal first.

Pipeline overview: [https://autolinksforseo.com/pipeline](https://autolinksforseo.com/pipeline)

= Important SEO note =

Using the post title as the focus keyword is a **practical starting point**, not a universal SEO truth.

For product pages and large catalogs, the title is often close to the intended target query. For editorial pages, service pages, or branded content, the best focus keyword may still need manual refinement.

Auto Focus Keyword is best understood as a **workflow accelerator**, not as a substitute for SEO judgment on every page.

= Free edition =

The free edition is built for manual batch work.

Included in Free:

- select post types to scan
- FETCH missing items
- SYNC missing focus keywords in bulk
- blacklist / exclusions
- activity log
- plugin settings cleanup option on deactivation

The free edition is intended to help you retrofit existing content quickly.

= Pro edition =

The Pro edition extends the workflow for sites that publish continuously.

Included in Pro:

- automatic sync when you save a post, a page or a product in the classic editor
- WooCommerce product page support
- per-page disable control in the sidebar

See plans and documentation: [https://autolinksforseo.com/pricing](https://autolinksforseo.com/pricing)

= Compatibility =

Auto Focus Keyword supports:

- **Yoast SEO**
- **Rank Math**
- **SEOPress**
- **All in One SEO (AIOSEO)**

It does not create its own focus keyword system. It writes to the supported SEO plugin field already present on the site.

If none of Yoast SEO, Rank Math, SEOPress, or All in One SEO is active, there is no supported focus keyword field to fill.

= How it works =

1. Select the post types and click **Save Changes**. Check that the page confirms the save.
2. Choose any posts to exclude in the Black List by title or number. Click **Save Changes** again and check the saved list.
3. Click **Fetch Items** to list published items with a missing focus keyword.
4. Review the list and click **Sync Now** to fill the empty fields with the post titles.
5. Check **Sync Logs**.

In Pro, saving a post, a page or a product in the classic editor also fills its focus keyword when it is empty. Content written in the block editor still goes through **FETCH** and **SYNC**, once it is published.

= Use cases =

Auto Focus Keyword is especially useful for:

- large blog archives
- WooCommerce stores
- editorial teams that inherited unoptimized content
- agencies standardizing an SEO workflow before deeper manual review

= Links =

- [Official documentation](https://autolinksforseo.com/focus-keyword)
- [Pricing and plans](https://autolinksforseo.com/pricing)
- [Pipeline overview](https://autolinksforseo.com/pipeline)
- [Full changelog](https://autolinksforseo.com/guides/changelog-afk)

= About the publisher =


Auto Focus Keyword for SEO is developed by [Pagup](https://pagup.com/), a digital readability firm based in Quebec, Canada.


A focus keyword gives editors a starting point for reviewing the topic of each page. Auto Focus Keyword fills that field in your SEO plugin. What visitors, search engines and AI systems can read depends on the content and metadata your site publishes.


Auto Focus Keyword is part of a broader practice that includes [semantic content architecture](https://pagup.com/en/services/semantic-content-architecture/) and [interpretive SEO](https://pagup.com/en/glossary/interpretive-seo/).


= Part of the Pagup ecosystem =


* [pagup.com](https://pagup.com/) — Digital readability firm. Diagnostic, semantic architecture, AI governance.
* [gautierdorval.com](https://gautierdorval.com/) — Doctrine, canonical definitions, interpretive governance research.
* [interpretive-governance.org](https://interpretive-governance.org/) — Formal versioned standard for interpretive governance.


== Installation ==

= Installing from WordPress =

1. Go to Plugins > Add New in WordPress admin
2. Search for "Auto Focus Keyword for SEO"
3. Click "Install Now"
4. Click "Activate"
5. Open "Auto Focus Keyword" in the admin menu

= Installing manually =

1. Unzip all files to the `/wp-content/plugins/auto-focus-keyword-for-seo` directory
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Open "Auto Focus Keyword" in the admin menu

= After activation =

1. Select the post types, click **Save Changes** and check the confirmation.
2. Add any exclusions to the Black List. Save again and verify the list.
3. Click **Fetch Items** and review the posts.
4. Click **Sync Now**.

== Frequently Asked Questions ==

= What is Auto Focus Keyword for SEO? =

It is a WordPress plugin that fills **missing** Yoast SEO, Rank Math, SEOPress, or All in One SEO focus keyword fields from post titles.

= Which SEO plugins are supported? =

Auto Focus Keyword supports **Yoast SEO**, **Rank Math**, **SEOPress**, and **All in One SEO (AIOSEO)**.

= Does it work without Yoast SEO, Rank Math, SEOPress, or All in One SEO? =

No. The plugin needs a supported focus keyword field to write into.

= Does it overwrite existing focus keywords? =

No. The plugin is designed to fill **missing** focus keyword fields during the batch process.

= What value does the plugin write? =

It writes the **post title** into the supported focus keyword field. All in One SEO 5 keeps at most 255 characters of it. A title of more than 2,000 characters is left out. Rank Math and SEOPress separate keywords with commas: they read a title such as "Red, white and blue" as two keywords.

The focus keyword does not follow the title afterwards. After you change the title of a post, either edit its focus keyword yourself, or empty the field and then click Fetch Items and Sync Now.

= Does it change the frontend of my site? =

Not by itself. Auto Focus Keyword works in the admin workflow: it fills the focus keyword field of your SEO plugin, and does not rewrite your post title or body content. Your SEO plugin may then publish that field. Rank Math, for instance, adds the focus keyword to the schema markup of posts and pages by default, and Yoast SEO, Rank Math and SEOPress can show it in your SEO titles and descriptions if you use their focus keyword variable there.

= Is the post title always the perfect focus keyword? =

No. The post title is a practical default, not always the best final keyword. Manual refinement may still be preferable on important pages.

= Can I exclude pages from the process? =

Yes. Select them in the Black List, click **Save Changes** and check the saved list. A number alone, such as #3, can mean that the title is missing, the post could not be read or it was deleted. Verify the post number before removing it.

In Pro, the per-post box stops automatic sync. It also stops Sync Now from refilling the field while there is a Sync Logs entry for that post and the active SEO plugin. On a first sync, after deleting the entry or after switching to an SEO plugin without a matching entry, Sync Now can still fill the field. Use the saved Black List to exclude a post in every case.

= Does the free version support WooCommerce product pages? =

WooCommerce product pages require Pro.

= Does the plugin support continuous auto-sync? =

Yes, with Pro. On each site, select the post types in Auto Focus Keyword and click **Save Changes**, unless a WordPress filter already supplies that selection. When you save a post, a page or a WooCommerce product in the classic editor, Pro fills the empty focus keyword with the title if the post type is selected. If the save does not finish, for instance because of an error in another plugin, the field stays empty.

Automatic sync does not run in the block editor, with Quick Edit or Bulk Edit, or for imported or duplicated content. For those, once the content is published, open Auto Focus Keyword, click Fetch Items, then Sync Now. A copy, or a translation that Polylang starts from another post, keeps the focus keyword that it came with: empty the field first if you want its own title there.

= Sync Now says that the database tables do not support transactions. What can I do? =

Since version 1.0.13, the plugin writes a focus keyword inside a database transaction, which requires the InnoDB storage engine for the WordPress posts, postmeta and options tables, and for the All in One SEO posts table when that plugin is used. A site created many years ago may still use MyISAM for these tables. Your host can convert them to InnoDB, the default engine of MySQL and MariaDB for years. The plugin does not write on an SQLite database, which WordPress Playground uses.

In that transaction and under lock, the plugin checks that the field is still empty, writes, then checks the result before it confirms the change. The database itself refuses to write the keyword or its log entry once the transaction has been cancelled, once its connection has been replaced, or once the field no longer holds what the plugin had read there: a keyword saved before the last check is kept. That check is the limit of what the plugin can promise: a save that comes later, for instance from an editor window that was already open, can still change or empty the field. If the database cancels the transaction, the focus keyword and Sync Logs stay as they were; with All in One SEO, the empty row that it adds for a post may stay. If its connection is lost while the change is being confirmed, the plugin cannot tell what was stored. If another plugin makes the database confirm the transaction on its way, each step that remains is checked and stored on its own: when one of them then fails or meets a change, part of the work may be stored, such as a focus keyword without its entry in Sync Logs. In both cases the plugin reports an uncertain result, and you check the focus keyword and Sync Logs before you try again.

= Sync Now quotes "Got a packet bigger than 'max_allowed_packet' bytes". What can I do? =

The plugin keeps Sync Logs in one option of the database, and each sync writes it whole. A database refuses a statement longer than its `max_allowed_packet` setting. MySQL 5.7 sets it to 4 MB unless your host changed it: that is room for about 6,000 to 11,000 entries, depending on your SEO plugin and on the length of your titles. Sync Now then changes nothing and quotes that message. Ask your host to raise the setting, for instance to 64 MB, the default of MySQL 8.

= Does the plugin clean up after deactivation? =

The plugin includes a **remove settings** option for plugin settings: Sync Logs stays. Generated focus keywords are stored in the supported SEO plugin field and are not automatically removed just by deactivating the plugin. If you want to remove generated values, use the sync log workflow before uninstalling: it leaves alone the keywords that you changed by hand.

= Can I use this with your internal linking plugin? =

Yes. Auto Focus Keyword is designed to work naturally with the broader focus keyword to internal linking workflow documented on autolinksforseo.com.

= Can I use Claude Code or Codex with this WordPress site? =

Auto Focus Keyword does not grant AI agents access to WordPress. PAGUP Agent Control is a separate product designed to give compatible AI agents a dedicated WordPress identity with explicit permissions. It can support read-only content audits and controlled draft workflows, depending on the selected mode. It does not write directly to proprietary SEO fields on behalf of Auto Focus Keyword.

= Where can I find the full documentation? =

Documentation is available at [https://autolinksforseo.com/focus-keyword](https://autolinksforseo.com/focus-keyword).

= Who develops Auto Focus Keyword? =

Auto Focus Keyword is developed by [Pagup](https://pagup.com/), a digital readability firm based in Quebec, Canada. Pagup specializes in semantic architecture, interpretive SEO, and AI governance.

= Can AI systems read my focus keyword? =

The focus keyword is an internal field. Your SEO plugin may include it in a published title, description or structured data. If the public page stays the same, a reader of that page gets no new information from a change to the field. Check the published page to see how it describes the topic.

= What is digital readability? =

Digital readability is the capacity of a website to be correctly understood by all four reading layers: humans, search engines, generative AI systems, and autonomous agents. Learn more at [pagup.com](https://pagup.com/en/glossary/digital-readability/).


== Screenshots ==

1. Auto Focus Keyword dashboard
2. FETCH and SYNC workflow
3. Post type selection and exclusions
4. Activity log

== Upgrade Notice ==

= 1.0.14 =
Fixes a security issue on networks of sites. Sync Now can refill a field you cleared after an earlier sync. Save exclusions in the Black List before you run it.

= 1.0.10 =
Maintenance release: refreshes the bundled Freemius SDK to 2.13.4 and adds contextual PAGUP Agent Control examples. Focus keyword generation is unchanged.

== Changelog ==

= 1.0.14 =
* Security: the page of the plugin now shows the name of a content type as plain text. On a network of sites, the administrator of one site could write a script in such a name, and it ran for the network administrator who opened the page.
* Sync Now can refill a field you cleared after an earlier sync. Version 1.0.13 skipped it. With a Pro licence, a checked "Disable Auto Focus Keyword" box prevents this manual refill only while Sync Logs has an entry for the post and the active SEO plugin. After removing the entry or switching to a plugin without one, Sync Now can fill the field again. Save the post in the Black List to exclude it in every case.
* Fetch Items follows post numbers so changes to earlier items no longer skip or repeat posts. Both Fetch Items and Sync Now ask you to save pending settings first.
* Pro: updating a product or a post in the classic editor no longer leaves its focus keyword empty, a regression of version 1.0.13. The automatic sync now runs once for each post, at the very end of the save. Posts left empty by 1.0.13 are filled at their next update there or, once published, by Sync Now.
* Pro: the automatic sync now also runs at the first Publish in the classic editor, and when a post is scheduled or submitted for review. Posts from the block editor, Quick Edit, Bulk Edit, an import or a copy still need Fetch Items, then Sync Now.
* Pro: "Disable Auto Focus Keyword" now counts for its own post only. When you uncheck it in the classic editor, the same save fills an empty focus keyword. In the block editor, you can check it and uncheck it again without loading the page in between.
* Posts that version 1.0.13 could leave empty are now filled: titles whose commas SEOPress 10.5 or later rewrites, any post with All in One SEO 4.1.7 to 4.2.1, and titles with a character, such as an emoji, that a table of the database cannot store.
* A title such as "Nuts & Bolts" now gives that focus keyword, without the HTML code that WordPress can store for its "&", and "100%acrylic" no longer loses letters. Focus keywords already written that way stay: empty those fields, then click Fetch Items and Sync Now.
* The page of the plugin tells how many posts it leaves out because they have no title, or one that cannot be used as a focus keyword, with a link to each of the first ten. It shows 100% only when no focus keyword is missing, so it can show less than before.
* A sync no longer locks the focus keywords of other posts. With MariaDB, this could cancel a change that was being saved at the same moment, such as the price of a product.
* When the database cancels a sync, or when its connection is lost on the way, the plugin no longer writes over what somebody else has just saved. The messages of Sync Now and Sync Logs name the post, and quote the reason that the database gave.
* Sync Logs: "Delete Selected Items" no longer stops at the first keyword that you changed by hand. It removes the others, those of deleted posts included, then names the posts that it left alone. A page that stayed open for too long now asks to be reloaded, instead of saying "Invalid nonce". With Polylang, the translated messages of the page now come in the language of your profile, not in that of the site.
* Black List: an excluded post now stays in the list when it becomes a draft, scheduled or private, or when its post type is no longer selected. Until now, the next change to the list dropped it, and it could then be filled. The list is no longer emptied when the form is sent before the page has finished loading. Pro: it now also covers the copy that Yoast Duplicate Post puts in the place of an excluded post ("Rewrite & Republish").
* The Black List now accepts posts you select by title or number, published or unpublished. Older text entries without a number at the start excluded nothing. A title like "2024 in pictures" could exclude post #2024. Check the number before replacing or removing an entry. The Black List and Sync Logs also find titles typed with straight quotes or without accents.
* After a sync, the page counts again what is left to fill, and gives the date of that sync in your language. It no longer says that the settings are saved when the database has refused them. Settings that another plugin gives through a WordPress filter now count for the syncs too.
* Content types that have the same name are now all offered in the settings. Until now, only one of them was, and saving the settings dropped the others.
* On a multisite network, sites without saved settings can now use Sync Now for published posts and pages by default. Pro syncs automatically only for post types saved in that site's settings or explicitly supplied by a WordPress filter.
* When you activate one edition while the other is still active, the settings and the Black List now stay, even when "Remove Settings" is checked. An edition older than 1.0.14 still removes them in that case: update it before you activate the other one.
* Saving the settings with the free edition, or while the licence is not active, no longer clears the products and the option that turns the automatic sync off. In Pro, a click on the question mark of that option no longer switches it.
* On a site with thousands of posts, the page of the plugin needs less memory. From the next sync on, WordPress no longer loads the sync log with each page of the site.
* WordPress 4.4 to 4.9: the page of the plugin now shows its sync section, and Sync Logs its entries. The "Settings" link of the Plugins screen now opens the right page when WordPress is installed in a folder of its domain.

= 1.0.13 =
* Sync Now reads each post again before writing: it fills a focus keyword only while the field is still empty, with the current title, and leaves posts unpublished or excluded since Fetch Items untouched.
* All in One SEO: the coverage count, the waiting list, the sync and the removal read the focus keyword column and its legacy fallback alike, and a sync keeps additional keyphrases and saved analyses.
* The waiting list shows SYNC NOW in bold instead of HTML tags; Plugin Check fixes (prepared queries, translator comments, license header, direct access guard).

= 1.0.12 =
* Updated Freemius SDK to the latest version
* Fixed editor script initialization on unrelated administration screens.

= 1.0.11 =
* Hardened the bundled Freemius SDK after a WordPress.org security review: API certificate verification is on by default, the silent fallback to plain HTTP is removed, and the clone-resolution action now requires an explicit capability check.

= 1.0.10 =
* Updated the bundled Freemius WordPress SDK from 2.13.1 to 2.13.4 for current pricing, payment-history currency, API-timeout, PHP compatibility, and add-on checkout behavior.
* Added contextual PAGUP Agent Control examples for read-only content reviews and controlled draft workflows.
* Refreshed the translation template and all ten shipped locale catalogs for the new interface strings.

= 1.0.9 =
* Anchor all PHP includes to the plugin directory to prevent include_path conflicts with other plugins.

= 1.0.8 =
* Add SEOPress and All in One SEO focus keyword support, and harden metabox saves.

= 1.0.7 =
* Add a focus keyword coverage panel, update translation catalogues, and remove admin debug logging.

= 1.0.6 =
* Add 10 locale translation catalogues.

= 1.0.5 =
* Update Freemius SDK to 2.13.1.

= 1.0.4 =
* FIX: Namespace issue with certain servers
* IMPROVE: Updated Freemius SDK to v2.12.0

= 1.0.3 =
* FIX: Freemius SDK security fix

= 1.0.2 =
* FIX: Critical error because of array sort function

Older release notes: [https://autolinksforseo.com/guides/changelog-afk](https://autolinksforseo.com/guides/changelog-afk)
