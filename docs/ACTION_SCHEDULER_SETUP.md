# Action Scheduler setup

WooCommerce loads Action Scheduler. The plugin does not ship a second copy. Queue work runs only when something invokes the runner. Opening wp-admin is not required if system cron calls WP-CLI.

## Groups

| Group | Work |
|---|---|
| `osbg-gallery-processing` | Manual gallery jobs and their one-minute sweep |
| `osbg-bulk-processing` | Bulk campaigns |
| `osbg-automatic-processing` | Automatic inspection, recovery, and reconciliation |
| `osbg-maintenance` | Maintenance every 15 minutes, a one-minute heartbeat, and restoration batches |

The automatic group has no actions until automation is enabled. A runner that asks for a missing group prints an error and should continue with the other groups. `scripts/action-scheduler-runner.sh` does that and uses `flock` so two runs do not overlap.

## Invocation versus completion

A cron line every minute starts the runner. That is not the same as a job finishing in one minute. Image inference uses the shared AI slot and can run longer than the interval. The heartbeat action is scheduled every 60 seconds. System Health calls the runner healthy only after a heartbeat arrives inside the configured window (180 seconds by default). No heartbeat is **unverified**, not healthy. Five minutes without a heartbeat is a warning. Fifteen minutes is critical. Those three values can be changed on **Backups**.

## Local command that was executed

```bash
export OSBG_WP_PATH=/home/owais/OS-bg-remover/.staging/wordpress
export OSBG_PHP=/home/owais/OS-bg-remover/.tools/php81/usr/bin/php8.1
export OSBG_PHP_INI=/home/owais/OS-bg-remover/.tools/php.ini
export OSBG_WP_CLI=/home/owais/OS-bg-remover/.staging/src/wp-cli.phar
./scripts/action-scheduler-runner.sh
```

This does not install a crontab. `OSBG_INSTALL_CRON=1` is rejected on purpose.

## Production runner

Use the WP-CLI binary and PHP version installed on the server. Do not copy the `.tools` paths above.

```bash
* * * * * flock -n /tmp/osbg-action-scheduler.lock /usr/local/bin/wp action-scheduler run --path=/path/to/wordpress --batch-size=20 --batches=1 --quiet
```

One general runner covers every group, including maintenance and restoration. If the host can only run a few groups, call `action-scheduler run --group=` once for each group listed above.

Confirm with `wp action-scheduler list --hook=osbg_heartbeat --status=pending` and with **System Health** after two minutes. The disposable suite scheduled one pending heartbeat and a queue runner marked the heartbeat healthy.
