=== OS AI Background Remover ===
Contributors: os
Tags: background removal, media library, woocommerce, image editing
Requires at least: 6.5
Requires PHP: 8.0
Stable tag: 1.5.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Remove image backgrounds with your self-hosted AI backend. Compare, download and save new Media Library attachments.

== Description ==

Process up to 20 uploads or WordPress attachments in one batch. Choose white, transparent or custom-colored output and control format, size and quality. Save results to the Media Library or download each result. Run WooCommerce gallery campaigns with protected featured and variation images and restore original gallery references.

== Installation ==

1. Upload the plugin ZIP from Plugins → Add New → Upload Plugin.
2. Activate OS AI Background Remover.
3. Open OS Background Remover → Settings.
4. Save your backend HTTPS URL and API key, then test the connection.
5. Open Remove Background and select a JPEG, PNG or WebP image.

== Frequently Asked Questions ==

= Does the plugin overwrite source images? =

Processed images are saved as new attachments. Original files and existing product references are preserved.

= Where is the AI model hosted? =

On your separately hosted Python backend. The WordPress PHP process sends images to that backend during authenticated manual processing.

= Does 127.0.0.1 connect to my computer? =

It points to the WordPress host itself. For remote WordPress installations, configure an HTTPS endpoint reachable by that host.

== Changelog ==

= 1.5.1 =
* Added Fast + Clean — Product Photos, a full U²-Net preset that reduces faint background spill around opaque products.

= 1.0.0 =
* First packaged release. Includes gallery processing, automation, backups, restoration, queue recovery, and system health.
* Internal development builds through 1.4.1 are superseded by this version number.

= 1.4.1 =
* Added an Action Scheduler heartbeat, masked API key display, and sanitized diagnostic redaction.

= 1.4.0 =
* Added gallery versions, optional physical backups, queued restoration, queue controls, a circuit breaker and system health reports.

= 1.3.2 =
* Added an optional Automation setup guide for the backend test and explicit enable step.

= 1.3.1 =
* Added product ID exclusions, output format and quality, source-change control, gallery state snapshots and hourly administrator email alerts.
* Added automation history filters and classic editor actions to queue eligible images or restore a gallery.

= 1.3.0 =
* Added opt-in WooCommerce gallery automation for product saves, CSV imports and REST updates.
* Added reconciliation, category and product rules, restoration suppression and automatic job history.
 
= 1.2.0 =
* Added bulk campaign scanning, live progress, retries, restoration and CSV reporting.
 
= 1.1.0 =
* Added product discovery, gallery replacement and restoration, and classic product editor controls.
* Added Action Scheduler jobs, retries, cancellation and gallery history.

= 1.0.0 =
* Added manual uploads, Media Library selection, previews, downloads and attachment creation.
* Added API configuration, connection testing and processing history.
* Added read-only WooCommerce gallery inspection and mandatory featured-image protection rules.
