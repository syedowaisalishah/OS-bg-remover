# OS AI Background Remover

A WordPress admin plugin for the self-hosted OS Background Remover Flask backend. It supports manual uploads and local Media Library attachments, saves results as new attachments and processes explicitly selected WooCommerce galleries with Action Scheduler.

## Install and connect

1. In WordPress, open **Plugins → Add New → Upload Plugin** and select `os-ai-background-remover-v1.0.0.zip`.
2. Activate the plugin. It requires WordPress 6.5+, PHP 8.0+, PHP cURL and a WordPress-supported MySQL or MariaDB database. Enable GD or Imagick with WebP support to generate WebP thumbnails. WooCommerce is optional for manual processing.
3. Open **OS Background Remover → Settings**. Enter the public backend HTTPS origin and its API key, save, and select **Test Backend Connection**.
4. Verify that the selected model is ready and that the test reports **API key verified**. The model list reports supported models. The health endpoint initializes only the backend's default model, and the authentication probe sends a request without an image.

Configure `OSBG_API_KEY` in `wp-config.php` to keep the key out of the WordPress options table. The constant takes precedence over the saved key. Without the constant, WordPress stores the key server-side in its options database. The password field never displays it. To rotate a saved key, enter the replacement and save. To remove it, use **Remove saved key**.

```php
define( 'OSBG_API_KEY', getenv( 'OSBG_API_KEY' ) ?: '' );
```

For local work, add the following above WordPress's stop-editing line and keep the default `http://127.0.0.1:5000` origin.

```php
define( 'OSBG_ALLOW_LOCAL_HTTP', true );
```

`127.0.0.1` refers to the server or container that runs PHP. Remote WordPress cannot reach the backend on your local computer through that address. A WordPress container and a separate backend container also have different loopback interfaces.

### cPanel and production

Serve WordPress on the cPanel host and the Python backend on a reachable VPS behind a TLS proxy, for example `https://ai.example.com`. The backend origin must use a public DNS hostname with an IPv4 address, HTTPS and port 443. An IPv6-only origin or subdirectory backend is outside this release's connection policy. Keep the API key on both servers and confirm that PHP, the proxy and the backend all allow sufficient processing time for a cold model. Set PHP `post_max_size` above `upload_max_filesize` to accommodate multipart overhead. The plugin caps input files at the lower of the configured limit and the WordPress upload limit. Processed responses are limited to 16 MiB, and saving a result also requires that it fit the WordPress upload limit.

## Manual processing

1. Open **Remove Background** and choose or drop a JPEG, PNG or WebP, or select an editable attachment using **Media Library**. The **Media Library** submenu opens the same workspace with the Media Library picker emphasized.
2. Select a background and model. Transparent background switches an incompatible JPEG selection to PNG. You can set JPEG or WebP quality, custom canvas dimensions, subject centering and padding. Original dimensions and no subject centering are the defaults.
3. Select **Remove Background**, then compare the original and processed previews. The preview shows file size, dimensions and backend time when available.
4. Download the result or save it to the Media Library. Saving creates a new attachment and copies title, caption, description and alt text from a selected source attachment. WordPress generates its normal metadata and thumbnails. A matching saved result for the same attachment, source bytes and processing configuration can be reused. Local uploads that have never been saved as WordPress attachments have no original attachment ID.

The processing history records completed and failed backend attempts. A completed download-only result has no saved attachment or history thumbnail. Save it from the comparison screen before leaving if you need its attachment to persist. Failed requests appear once they reach the processing workflow; local form validation errors are shown immediately in the workspace. Dashboard totals count recorded manual requests, including failures. Reuse of an existing attachment skips inference and adds no processing event.

## WooCommerce galleries

Open **OS Background Remover → WooCommerce**. Filter by name, SKU, category, product status or processing status. Results are paginated. The matching-product count covers the query, and gallery and job cards summarize the current page. Select **View Gallery** to see saved references, dimensions, progress and history. Use **Remove Background** for one image or **Process All Gallery Images** for the selected product. The classic WooCommerce product editor has an **OS AI Background Remover** box. Save product changes before queuing. Use the gallery dashboard with alternate product editors.

The default gallery result is a white JPEG at quality 95 with original dimensions. Gallery background and model settings apply to new jobs. Featured and variation images are protected. When another product uses a gallery source as its featured image, the processed copy replaces only the selected product's gallery reference. Standard WooCommerce galleries, responsive sizes, zoom and lightbox use normal attachment references and depend on active theme support.

### Jobs and recovery

Action Scheduler runs one gallery worker per WordPress site. It revalidates requester permissions, gallery membership, protected images and the source checksum. The worker saves a separate attachment before reloading the product. An advisory lock coordinates plugin writes and a compare-and-swap check guards the stored WooCommerce gallery value against concurrent edits. A removed image, changed source, duplicate target or stale write produces a conflict. Failed references stay in the gallery. Active-job keys and source/configuration mappings prevent duplicate jobs and inference. Set or update the optional OSBG_MODEL_REVISION constant after swapping weights under the same model name to invalidate cached derivatives.

Use **Cancel Pending Jobs** to stop unclaimed work. A running job can finish. Temporary failures retry after 30, 60 and 120 seconds, up to the configured maximum of three retries. Permanent errors remain in history. The per-minute recovery action reclaims abandoned processing jobs after ten minutes. Product states summarize the latest per-source jobs, and image history retains status, attempts, timestamps and original and processed IDs.

Enable WP-Cron or run the Action Scheduler group osbg-gallery-processing regularly from the WordPress root using the WP-CLI action-scheduler run command and the --group option. Set the host and backend timeouts to accommodate model inference. Check the dedicated group in WooCommerce Scheduled Actions if jobs remain pending. [Action Scheduler API](https://actionscheduler.org/api/)

### Restoration and lifecycle

Select **Restore Original** on a result or **Restore Original Gallery** for the selected product. The worker replaces matching processed IDs with their originals and preserves order and later edits. Missing originals and conflicting references are reported. Processed files stay in Media Library because they may be shared. Cancel pending jobs separately if they should not continue during restoration.

Deactivation attempts to unschedule the group's worker actions. Saved jobs and restoration records remain, and an in-flight worker may finish. Reactivation reinstates recovery. Uninstall clears settings and keeps the history tables, attachment attribution, references and files. For permanent cleanup, restore affected galleries, confirm no active jobs or needed history remain, and back up the database. An administrator can then drop the site's osbg_gallery_jobs and osbg_history tables after uninstall and manually review unused processed attachments in Media Library.

Custom galleries, offloaded files without a local copy and alternate editor integrations may need separate support. Use the Automation page to configure deferred processing of newly added gallery images.

## Bulk gallery campaigns

Open **OS Background Remover → Bulk Processing** with a WordPress administrator account. Select the store, categories, or products, then choose the image mode and output settings. The default creates white JPEGs at quality 95 without resizing. Use the scan button to create an asynchronous dry run, or save the configuration as a draft and start the scan later. It records eligible references and exclusions without calling inference or changing a gallery. Counts distinguish references from unique eligible source attachments. The scan uses a product ID checkpoint and a high-water mark. Products created after the scan begins are handled by a later campaign.

Review the scan before choosing **Confirm and Process**. The earliest start time is UTC. Use **Pause Processing** to stop new claims, **Resume Processing** to resume, or **Cancel Campaign** to discard unclaimed work while retaining results already applied. An image request already in flight may finish. Retry permanent failures manually after correcting their cause. The queue applies bounded backoff with jitter to temporary failures and observes backend Retry-After. Repeated temporary failures trigger a three-minute cooldown for bulk inference across the site. Dry runs and restoration can continue during the cooldown.

The configured scan batch size is independent of inference. The default is one inference job per WordPress site, shared with the single-product queue. An operator can set OSBG_BULK_CONCURRENCY in wp-config.php to 1–4 when both the backend and Action Scheduler worker configuration can support parallel inference. It stages database rows and dispatches a bounded stream of Action Scheduler actions. A recovery action revisits expired ten-minute leases and checks the gallery before retrying interrupted work. Closing the browser does not stop the queue.

Use **Restore Original Galleries** on a finished or cancelled campaign. Restoration is asynchronous and scoped to references that campaign changed. For selected products or categories, use a campaign created with that scope. To restore an individual image or product, use its WooCommerce gallery screen. Newer mappings, protected references, and missing originals are reported as conflicts. Processed and original attachments remain in Media Library. Restored rows identify processed attachment IDs you can review for possible cleanup after checking their use elsewhere. Reprocessing uses the original attached file and can reuse an identical valid derivative.

The dashboard reports scanned products and previewed jobs, skipped references, completed results and reuse. The storage estimate uses twice the eligible input bytes as a heuristic before reuse. WordPress image sizes and encoding affect actual disk use. The local free-space check cannot see every hosting quota or remote storage limit. Increase the campaign reserve or free space before resuming a low-storage campaign. CSV exports include job status, safe error codes, durations, and WooCommerce product identifiers.

### Background runners on cPanel

Enable WordPress cron and loopback requests, or use cPanel Cron Jobs with the site's PHP CLI and WP-CLI. For example, run this every minute from the WordPress root:

    wp action-scheduler run --group=osbg-bulk-processing --batch-size=1 --batches=1

Keep the regular WordPress and WooCommerce runners active for the other Action Scheduler groups. Use a WP-CLI invocation without a group filter until a fresh Action Scheduler installation finishes its datastore migration. Configure PHP process limits and reverse proxy timeouts for the longest expected inference. The AI backend should remain on a host sized for its CPU and memory needs. [Action Scheduler API](https://actionscheduler.org/api/)

Deactivation unschedules bulk callbacks and keeps campaign rows and attachments. On reactivation the recovery schedule resumes eligible running work. Cancelled campaigns stay cancelled. Uninstall preserves the campaign table, gallery jobs and restoration history. For explicit permanent cleanup, restore affected galleries and back up the database first. Set OSBG_PURGE_CAMPAIGN_DATA to true in wp-config.php before deleting the plugin to remove campaigns and their gallery job records. Single-product and manual history and all attachments are retained.

### Bulk testing

On the disposable site used by the gallery integration suite, run the fixture server and then:

    OSBG_BULK_CATALOG=1000 wp --user=osbg_admin eval-file tests/bulk-integration.php

The synthetic option creates test products and scans them in 50-product batches using the local HTTP fixture. After stopping both backend servers, run the offline regression with a valid original attachment ID:

    OSBG_OFFLINE_ATTACHMENT=123 wp --user=osbg_admin eval-file tests/bulk-offline.php

Keep these test scripts outside the installed ZIP.

## Automatic gallery processing

After upgrading, open **OS Background Remover → Settings**, configure the existing Flask endpoint and test the backend connection. Then open **Automation**. The setup guide lists the same steps and can be skipped. Save your policy and choose **Enable Automation**. An administrator must enable it explicitly. The guide does not process existing products. The default processes published products using BiRefNet General Lite at the original dimensions, with white backgrounds and JPEG quality 95.

WooCommerce product saves, draft publication, the native CSV importer, and the WooCommerce REST products endpoint record deferred inspections. The defaults allow each of these channels. An inspection runs about 30 seconds after the most recent relevant edit, subject to the background runner. Multiple saves share one durable event per product. Workers read the latest gallery, verify permissions and check its source files. Each output is a separate attachment. The featured and variation references are protected, including when another product shares the original attachment. Reordering a gallery leaves current valid derivatives in place. If a local source changes, inspection or reconciliation compares its SHA-256 checksum and generates a new result. Offline media and custom storage integrations need a readable local original.

### Rules and restoration

Use category IDs to include or exclude categories. Put product IDs in **Excluded product IDs** to stop those products even when a category is included or the product is set to enable automation. Child rules are optional. An override line contains a category ID, model identifier and hex color separated by commas. Direct categories take priority over ancestor categories, with the lowest term ID breaking ties. To turn a category off, add its ID to the exclusion list. In the classic product editor, **Gallery Automation** lets you use the global policy, opt a product in or out, and exclude specific gallery attachments. **Process Eligible Images Now** queues an inspection. **Restore Original Gallery** restores completed automatic and manual results that are still in the gallery. Product opt-in still respects global disable, excluded products, excluded categories and image protection.

Restoring an original writes a product-specific suppression record with the source checksum and restoration time. To opt that image back in, select **Enable Automatic Processing Again** in the classic product editor and save. Other products sharing that attachment keep their own settings. The manual gallery dashboard remains available for immediate explicit operations.

### Queue operation and recovery

The saved administrator is the policy owner. The worker revalidates that account and each product and source. Save the rules with a current administrator if the former owner loses capabilities. The automatic queue uses the first shared site inference slot. Bulk and single-product processing use that same slot by default. Product saves and storefront requests never run inference directly. Pause retains outstanding work and lets an active request finish. Disable blocks new claims and prevents active requests from committing uncommitted gallery changes. It retains job history and paused work. If an inference response arrives after disable, its generated attachment may remain available for reuse.

Reconciliation defaults to six hours and uses a stored product ID checkpoint in 30-product pages. It can be started manually from Automation. Pause and disable remove the reconciliation schedule. The reconciler follows the current category and status policy across the catalog, including products missing an event hook. Channel switches govern real-time events. Reconciliation can still discover images on eligible products that were imported through a disabled real-time channel. Use product and category exclusions to exclude them entirely. Each inspection stores the featured image, gallery IDs, a checksum hash, the configuration hash and the inspection time. Ten-minute leases let the worker recover stale jobs. Transient backend failures use bounded backoff and backend Retry-After. The dashboard shows storage, backend, and recovery notices where applicable. Optional email goes to the site administrator and is limited to one message per hour. Successful images do not send email. Integrations that bypass WooCommerce product saves are picked up by reconciliation rather than by a custom endpoint.

Automatic processing is asynchronous. A new product is inspected about 30 seconds after the last save, then waits for the shared AI slot. Large images and a busy queue take longer. WordPress also creates thumbnails for each new attachment, so storage use is higher than the processed file alone. Changing automation rules does not reprocess existing galleries. Use Bulk Processing when the whole catalog should be run again.

Closing the browser does not affect server-side processing. On low-traffic or production stores use WP-CLI with system cron or cPanel Cron Jobs. For example, run this every minute from the WordPress root:

    wp action-scheduler run --group=osbg-automatic-processing --batch-size=1 --batches=1

Keep other Action Scheduler groups active for manual and bulk work. Choose PHP and backend timeouts suitable for inference. Deactivation unschedules automatic actions and preserves event checkpoints and jobs. Reactivation recreates the schedule if the persisted policy is enabled. Uninstall disables automatic processing and retains automation history, suppressions and attachment files. [Action Scheduler API](https://actionscheduler.org/api/)

On the disposable WooCommerce test site, start the fixture server and run:

    wp --user=osbg_admin eval-file tests/automation-integration.php

## Backups, restoration and queue recovery

Open **Backups**, **Queue** and **System Health** after upgrading. Gallery changes made by the plugin record the featured image, the gallery before and after, and the attachment mapping. Restoring a single image, a product, selected products, a category, a campaign, the store, or one recorded version starts with a dry run. Confirming queues the work. The dry run does not change products. Entire-store restoration also requires the text `RESTORE STORE`.

Featured images are not restored over. A restored gallery image stays suppressed for automatic processing on that product. Pending automatic jobs for that original are cancelled. If the original file checksum changed, restoration waits until an administrator explicitly includes those rows. If the original attachment is gone, the current gallery image stays unless a verified physical backup can rebuild it.

Physical backups are off by default. The directory must be writable and outside the WordPress web root. Preserving a Media Library attachment is not the same as an independent file backup. The plugin does not delete backup files. A manifest or diagnostic export does not contain the image bytes. Recovery of a server also needs the WordPress database, the uploads directory, any physical backup directory and the backend configuration, without copying private keys into tickets.

**Queue** shows live counts and can pause AI claims, resume them, cancel pending jobs, or retry a failed job. Failed jobs that have used their retries are the dead-letter list. They stay failed until an administrator retries them. Manual jobs run before automatic jobs, and both run before bulk and reconciliation. A job that has waited more than 15 minutes is no longer kept behind newer work forever. Restoration does not take an AI slot.

The circuit breaker opens after five consecutive temporary backend failures, or immediately for a rejected API key. Cooldown starts at 60 seconds and grows to 15 minutes. One probe is allowed after the cooldown. Invalid credentials stay blocked until **Reset Circuit Breaker**. Existing galleries are not reverted when the backend is down.

Disk use is checked from the uploads volume when the host reports it. At the critical threshold, new AI image creation pauses. The page says when capacity cannot be verified. Cleanup only lists restored derivative attachments that are not referenced by featured images, galleries, variation thumbnails or post content, and it still requires a manual delete. Originals are never deleted automatically.

Maintenance runs every 15 minutes through Action Scheduler group `osbg-maintenance`: daily temporary-file cleanup and audit pruning, a six-hour storage check, and a daily sample of 20 physical backups. Stale processing leases continue to be recovered by the existing one-minute workers. Audit rows older than the configured retention, 90 days by default, are removed. Image mappings and gallery versions are kept.

Deactivation unschedules maintenance and leaves images, jobs, versions and backups in place. Uninstall does not delete those files or tables.

## Implementation and security

- Manual endpoints use authenticated WordPress AJAX with capability and nonce checks. Attachment and product actions also enforce object-level permissions.
- PHP cURL constructs the multipart upload and streams binary results into a size-limited temporary file. Backend connections disable redirects and proxy discovery, verify TLS, and pin a validated IPv4 address. The only HTTP exception is explicitly enabled loopback development. WordPress HTTP API host/proxy filters do not control this transport.
- For a download-only result, the temporary output is deleted after the AJAX response and the browser holds the image. Saving sends the bytes back to WordPress, where a user-owned history record binds the image to the server-computed SHA-256. Original files are never used as save targets.
- A prefixed, versioned table installed with `dbDelta()` stores user-owned manual history and saved attachment links. It records the input checksum and options. A scoped MySQL/MariaDB lock serializes matching operations, and a unique mapping key limits each source and configuration to one current saved attachment. Deactivation retains settings and history. Uninstall clears settings and retains history, mappings and attachments for restoration.
- Restrict editor and upload capabilities to trusted users. Backend image processing uses both services' CPU and memory resources.

## Local testing

Use a disposable WordPress 6.5+ site with a MySQL-compatible database, PHP cURL, GD and optional WooCommerce. You can use a local PHP runtime with WP-CLI or a local WordPress stack. Keep WordPress and Flask on the same host network for the loopback example. In a disposable site:

```bash
# From the local WordPress root with WP-CLI available
wp plugin install /absolute/path/to/os-ai-background-remover-v1.0.0.zip --activate
wp plugin install woocommerce --activate
wp config set OSBG_ALLOW_LOCAL_HTTP true --raw
# From ai-backend, in a separate terminal using its existing virtual environment
python run.py
```

Activate and deactivate once without WooCommerce to verify manual menus, then activate WooCommerce. Set the backend key using the admin settings or the constant. Test a saved key followed by a deliberately incorrect key. Exercise local upload, Media Library selection, white JPEG, transparent PNG, custom background, binary download, saving, reuse, and original file checksums. With a variable product, include its featured and variation attachments in the test gallery alongside a normal gallery image, and reuse the normal attachment as another product's featured image. Confirm no references change. Try a text file with an image extension, an oversized image, an expired nonce and a subscriber account. Verify both the dashboard and paginated history.

```bash
find os-ai-background-remover -name '*.php' -print0 | xargs -0 -n1 php -l
node --check os-ai-background-remover/assets/js/admin.js
node --check os-ai-background-remover/assets/js/uploader.js
```

### Gallery integration tests

Use a disposable site titled **OSBG Phase 4 Test** with WooCommerce, GD and an administrator named osbg_admin. Enable local backend HTTP and keep the site's scheduler runner paused during the controlled test. Start the HTTP fixture from the plugin source with the backend virtual environment, then run the suite with WP-CLI. It creates its own attachments and products.

    python tests/gallery-backend.py
    wp --user=osbg_admin eval-file tests/gallery-integration.php

The fixture deliberately rejects one image to exercise partial failure. For a real-model smoke test, stop the fixture, start Flask with the existing cached BiRefNet model, enter the real key, and queue a product. After Action Scheduler finishes its installation or migration, run jobs through the dedicated group:

    wp action-scheduler run --group=osbg-gallery-processing

Verify the processed attachment on the product page and the featured image on the shop page. With a theme that enables zoom and lightbox, select the processed thumbnail and test both interactions.

### Manual processing integration tests

The repository includes Playwright and WP-CLI smoke checks under `tests/`. They use a fresh local site titled `OSBG Disposable Test` with WooCommerce, an admin named `osbg_admin`, a subscriber named `osbg_subscriber` with the same disposable password, and the upstream 480 × 360 car JPEG. Install `playwright-core` in the test environment and point `OSBG_PLAYWRIGHT` to it if Node cannot resolve it from the repository. The ZIP omits test scripts and fixtures.

From the plugin directory, set `OSBG_TEST_IMAGE` to the fixture path, `OSBG_FIXTURES` and `OSBG_BROWSER_RESULT` to temporary JSON paths, and `OSBG_WP_URL` to the local WordPress URL. Supply `OSBG_WP_PASSWORD` and `OSBG_TEST_KEY` as environment variables in the test shell. Use saved-key mode for this test because it verifies key replacement and rejection before restoring the valid key. Run the following with WP-CLI targeting the disposable site's path.

```bash
wp --user=osbg_admin eval-file tests/wordpress-fixtures.php > "$OSBG_FIXTURES"
node tests/browser.cjs
wp --user=osbg_admin eval-file tests/verify-wordpress.php
```

## Troubleshooting

| Symptom | Check |
|---|---|
| Disconnected | Confirm the URL, loopback configuration, IPv4 DNS, CA trust and backend listening address. |
| Connected but Key rejected | Update the saved key or the `OSBG_API_KEY` constant and test again. |
| Model unavailable | Check cache access, backend logs, available RAM and startup time. A listed model may still require a first download. |
| Backend busy | Wait before retrying. The backend starts with one inference slot. |
| Upload rejected | Check actual JPEG/PNG/WebP content, the PHP and plugin byte limits and the 25-megapixel ceiling. |
| Attachment save failed | Check local uploads, available space and WordPress image editor support. Download remains available while the preview is open. |
| WooCommerce unavailable | Activate WooCommerce to inspect products. Manual processing remains available. |
| Automation stays idle | Confirm it is enabled, the product is published, and it is not in an excluded category or product list. Then confirm Action Scheduler is running the `osbg-automatic-processing` group. |
| Restored image was not processed again | That is expected. Use **Enable Automatic Processing Again** on the product and save. |
| Gallery did not change immediately | Automatic work is queued. Check pending jobs and the next reconciliation time on the Automation screen. |

License is GPL-2.0-or-later. [WordPress plugin documentation](https://developer.wordpress.org/plugins/)
