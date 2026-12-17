# Disaster recovery

A plugin manifest or diagnostic download does not contain image files. Recovery needs all of the following from the same point in time:

1. The WordPress database.
2. `wp-content/uploads`.
3. The physical backup directory, if **Backups** has physical copies enabled.
4. Plugin settings, preferably with the API key supplied again from a secret store rather than from a dump.
5. The AI backend source and its environment, without copying the API key into a ticket.

## WordPress server failure

Install WordPress and WooCommerce at the same major versions recorded in the backup manifest. Import the database dump with `scripts/restore-staging.sh database` on a staging copy first. Extract the uploads archive into `wp-content`. Confirm featured image IDs and gallery IDs still resolve to files. Activate the plugin and open wp-admin once so schema checks run before workers start.

## AI backend failure

Galleries already written in WooCommerce stay as they are. New AI jobs pause when the circuit breaker opens or the backend cannot be reached. Restoration of gallery references does not call the AI backend. Rebuild the backend from `backup-ai-backend.sh`, install `requirements.txt` into a new virtual environment, and restore model weights from `~/.u2net` or the upstream model source. Put `BG_API_KEY` back through the host environment. Do not start a second backend with a different key while WordPress still has the old one.

## Database restoration

Importing a database dump replaces posts, orders, and plugin tables with the dumped state. Run it on a copy. After import, compare one product's featured attachment ID and gallery IDs with the uploads files. The disposable suite did this import and the featured-image audit still matched 22 products.

## Missing Media Library files

If the original attachment row exists but the file is gone, restoration keeps the current gallery image unless a checksum-verified physical backup can rebuild the file. The plugin does not invent a replacement. Enable physical backups only with a directory outside the web root.

## Interrupted campaigns

Action Scheduler retries due jobs when the runner executes. Stale processing leases are recovered by the existing one-minute workers. A job whose gallery was already updated is completed instead of processed again. Dead-letter jobs stay `failed` until an administrator retries them.

## Plugin reinstall

Deactivation keeps images, jobs, versions, and backup files. Installing the plugin ZIP again and activating it runs `dbDelta` without dropping those tables. Open wp-admin once after an upgrade so the job schema option reaches version 5 before queue workers run.

## Another server

Copy the database, uploads, and optional physical backup directory. Set the site URL with WP-CLI only after the files are in place. Configure the backend URL and key again. Run **System Health** and confirm Action Scheduler is not reported as unverified.
