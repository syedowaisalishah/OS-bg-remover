# OS AI Background Remover 1.0.0

This is the first packaged release. Internal development builds were numbered through 1.4.1. Database schema versions are unchanged (gallery jobs 5, reliability 1), so an existing 1.4.1 database is not downgraded by this package.

## Included

- Self-hosted background removal for JPEG, PNG, and WebP.
- WooCommerce gallery processing that keeps featured images and original files.
- Bulk campaigns, automatic processing, restoration, backups, queue recovery, and system health.
- Backend startup refuses a production process with a missing or placeholder API key.

## Limits

- One measured real-model image: 46.59 seconds for a 160×120 synthetic JPEG. Category quality was not tested.
- WordPress 6.5+ and PHP 8.0+ are the declared minimums. The executed runtime was PHP 8.1.2, one WordPress package from 16 December 2026, and WooCommerce 11.3.2.
- Themes were not installed for gallery rendering tests.
- Production cron, TLS, and a live catalog restore are still required before a store goes live.

If you already installed the phase 7 validated ZIP, upload this ZIP over it. Confirm System Health after activation. A duplicate-index notice for `priority_ready` can appear on reactivation and does not delete job rows.
