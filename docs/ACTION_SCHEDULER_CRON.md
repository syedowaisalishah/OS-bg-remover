# Action Scheduler cron

The queue does not finish an image every minute. The cron command only asks Action Scheduler to run due actions. On this workstation a BiRefNet image took about 35–55 seconds, so a 1,000-image gallery is many hours even when cron is healthy.

Use one runner per WordPress account. The example is `deployment/cron/wordpress-cron.example`. It covers gallery processing, bulk processing, automatic processing, restoration, and maintenance because those actions are scheduled in Action Scheduler and `wp cron event run --due-now` runs due hooks.

System Health is healthy only after a heartbeat arrives. A missing heartbeat is not healthy. Do not turn off the visitor-triggered WP-Cron fallback until this command has produced a heartbeat.

The line was not installed on a host.
