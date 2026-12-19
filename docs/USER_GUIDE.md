# User guide

Open **OS Background Remover** in WordPress admin after you [connect the backend](WORDPRESS_CONNECTION_GUIDE.md).

## Edit photos

1. Open **One photo** or **Media Library** and select up to 20 JPEG, PNG, or WebP images.
2. Choose a white, transparent, or custom background. For transparency, choose PNG or WebP.
3. Click **Remove the background** and keep the tab open until the batch finishes.
4. Compare the results and download them or save them as new Media Library attachments.

## Process product galleries

- **One product** shows an individual gallery and lets you process eligible images. The plugin protects featured and variation images.
- **Whiten the store** scans selected products or categories and shows a preview or runs a campaign, depending on the action you choose. Use the campaign page to review progress, pause, resume, or retry.
- **Automation** is off initially. Enable it when you want to queue eligible galleries after a product save, import, or REST update. See the [automation guide](AUTOMATION_GUIDE.md) for policy settings and exclusions.

Use a [WordPress cron runner](../deployment/contabo/README.md#connect-wordpress) to keep queued work moving after the tab is closed.

## Review and restore

- **Photo queue** shows waiting, running, and failed work. **System health** reports the worker heartbeat, backend connection, and disk status.
- **History** lists completed processing. **Backups** previews restoration before it changes galleries. Store-wide restoration requires the confirmation phrase `RESTORE STORE`.

Processed gallery images are new attachments. Restoration uses the recorded original attachment and checks its file against the original checksum. Physical backup copies are optional and need a directory outside the WordPress web root. See [backups and restoration](BACKUP_AND_RESTORE.md).
