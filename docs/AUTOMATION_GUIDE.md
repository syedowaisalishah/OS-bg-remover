# Automation

Automation is disabled until an administrator enables it on the Automation screen. The setup guide can be skipped and reappears only on a site that has never enabled automation and has not dismissed the guide.

When enabled, the plugin queues gallery images after:

- a product is created with gallery images
- gallery meta changes
- a WooCommerce CSV import
- a WooCommerce REST product update

Featured images and variation images are not queued. A product or category exclusion skips those images. A restoration writes suppression meta so the same original is not immediately queued again.

Jobs run through Action Scheduler. The runner script in `scripts/action-scheduler-runner.sh` must be invoked about once a minute on the host. That schedule starts queued work. It does not mean each image finishes within a minute. BiRefNet General Lite took 46.59 seconds for one small synthetic image on this development machine.

Reconciliation is a separate scheduled scan. It yields to newer manual work. The circuit breaker stops new AI calls after repeated backend failures and after an authentication failure until an administrator resets it.
