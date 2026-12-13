=== Egariums Bulk Publisher for Printify ===
Contributors: egariums
Tags: printify, woocommerce, bulk publishing, print on demand
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Select existing Printify products and publish them together to a connected WooCommerce shop. Follow the result for each product.

== Description ==

Open Egariums Publisher in the WordPress sidebar, choose your Printify destination shop and select ready products. Selections carry across catalog pages. One click starts the batch. The plugin sends the existing product settings to Printify for publication through its WooCommerce integration. There is no daily publication quota or license key. Your account is subject to Printify's API limits.

Only products without a linked sales-channel ID are listed. A locked product cannot be submitted. The destination shown is the shop linked in Printify, which may be different from the WordPress site running this plugin. Check the shop name and ID before publishing.

Keep the screen open while the requests are sent. Each result distinguishes a request awaiting confirmation from a confirmed link reported by Printify. Use Check pending results to refresh. Selection and results are kept in this tab's session for the selected shop. Reopening the page in the same tab and choosing the same shop restores them when session storage is available.

The plugin records send receipts in the WordPress database to prevent repeated requests from this installation. A timeout can occur after Printify receives a request. The plugin checks status before allowing another send. If a request remains unconfirmed for ten minutes and the product is unlocked, inspect Printify and WooCommerce. Only after verifying the previous attempt failed, mark it failed in the results, then explicitly retry. A confirmed link does not verify front-end visibility, inventory or layout.

= Create products from your design with Bulk Publisher Pro =

Bulk Publisher Pro is a separate paid plugin. It adds catalog selection by model or category, design placement on compatible print areas, provider and pricing controls, and a background queue with publication reporting. [Watch the one-minute Stariums demo](https://bulkpublisher.com/#demo) or [compare Pro plans](https://bulkpublisher.com/pricing/).

== Installation ==

1. Activate WooCommerce. Use an administrator account with product publishing permission. PHP sodium is required for encrypted credential storage.
2. Install and activate Egariums Bulk Publisher for Printify.
3. In Printify, connect the target shop to WooCommerce and generate a personal access token for your own merchant account with shops.read, products.read and products.write.
4. Open Egariums Publisher in the WordPress sidebar. Enter the token, read the connection notice and click Connect to Printify.
5. Choose the destination shop, mark prepared products and click Publish selected. Review the results before retrying.

== External services ==

This independent plugin by Egariums communicates directly with the Printify API after the administrator chooses Connect to Printify. It uses the service to list shops and products, submit publication requests and check publication status. Each request sends the merchant's token. Product operations also send the selected shop and product identifiers and, for publication, the fields to publish. Printify delivers the selected products to the sales channel connected to that shop. No payment or order information is requested. The token is stored encrypted with a key derived from the WordPress site salt. Disconnect removes the saved token. You can revoke the token in Printify.

Printify API: https://developers.printify.com/
Printify terms: https://printify.com/terms-of-service/
Printify privacy: https://printify.com/privacy-policy/

Printify and WooCommerce are trademarks of their respective owners. This plugin is not affiliated with or endorsed by Printify or WooCommerce.

== Frequently Asked Questions ==

= Will the plugin create products from an image? =
This edition publishes products you have already prepared in the selected Printify shop. It sends the saved titles, descriptions, images, variants, tags, key features and shipping settings.

= Does it publish when the tab is closed? =
New requests are sent while the page is open. Printify may finish requests it has already received. Reopen the same tab and select the shop to check results or continue an interrupted selection.

== Changelog ==

= 2.2.0 =
* Move Egariums Publisher to the main WordPress sidebar and redesign the Pro guide.

= 2.1.0 =
* Explain the separate Bulk Publisher Pro workflow within the plugin screen and link to the demo and plans.

= 2.0.0 =
* Select multiple existing Printify products for publication through the chosen WooCommerce channel.
* Record send receipts, check remote confirmation and allow explicit retries.
* Rename the plugin and use the WordPress.org translation system.

= 1.1.1 =
* Previous prerelease for reviewing local WooCommerce drafts individually.
