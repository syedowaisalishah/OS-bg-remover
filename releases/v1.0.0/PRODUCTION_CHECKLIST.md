# Production checklist

Statuses are from the local disposable WordPress site on 16–17 December 2026. Nothing here was marked passed unless that check ran.

| Item | Status |
|---|---|
| WordPress database backup created and checksum-verified | Passed |
| Database dump restored on the disposable site | Passed |
| Uploads archive created and five files matched by SHA-256 | Passed |
| Live uploads directory overwritten from the archive | Not Tested |
| Physical backup directory outside the web root | Passed |
| Corrupt physical backup detected | Passed |
| AI backend source archive excludes secrets and model weights | Passed |
| Production API key stored outside git and diagnostic exports | Requires Production Configuration |
| Diagnostic export omits the saved key | Passed |
| Action Scheduler loads with WooCommerce | Passed |
| Heartbeat turns healthy after the queue runner | Passed |
| One-minute cron installed on the production host | Requires Production Configuration |
| Original file checksum unchanged after processing | Passed |
| Featured images unchanged across 22 disposable products | Passed |
| Variation image left in place | Passed |
| Individual restoration | Passed |
| Product restoration keeps a manually added image | Passed |
| Campaign restoration leaves another campaign | Passed |
| Category restoration leaves products outside the category | Passed |
| Store-wide restoration on the disposable sample, with `RESTORE STORE` | Passed |
| Store-wide restoration on a live catalog | Not Tested |
| Crash before gallery write | Passed |
| Crash after gallery write, then stale recovery without a new attachment | Passed |
| Crash before the AI request leaves the gallery | Passed |
| Restoration interrupted and then resumed | Passed |
| Circuit opens, allows one probe, and closes | Passed |
| Invalid API key stays open until reset | Passed |
| Dead-letter job retries only after an administrator action | Passed |
| Cleanup refuses a featured image and deletes only a candidate | Passed |
| Critical storage mock pauses new AI work and leaves the gallery | Passed |
| Job schema migration keeps an existing job row | Passed |
| Real BiRefNet General Lite image from WordPress | Passed |
| 100 and 1,000 draft products created with WooCommerce and deleted | Passed |
| 5,000 and 10,000 synthetic product-row inserts and counts | Passed. These were not full WooCommerce products |
| 100, 1,000, 5,000, and 10,000 job inserts and one next-job lookup | Passed |
| Theme galleries (Storefront, default theme, Astra, Flatsome, WoodMart, Elementor) | Not Tested |
| PHP versions other than 8.1.2 | Not Tested |
| Production TLS, host cron, and live disk permissions | Requires Production Configuration |

Do not treat this checklist as permission to run store-wide restoration on a live catalog. Repeat the disposable suite on a copy of that catalog first.
