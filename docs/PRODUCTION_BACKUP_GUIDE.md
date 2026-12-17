# Production backups

Each shop keeps its own database, `wp-content/uploads`, plugin tables, and gallery history. cPanel backups are the right daily copy if they already run. A copy that exists only on the same VPS does not survive losing the VPS.

The AI host needs a copy of:

- `/opt/osbg-ai/releases`
- `/opt/osbg-ai/shared/config` after every credential change (`deployment/backup-config.sh`)
- the systemd unit and the proxy include
- the model cache, or the instructions to download it again

`backup-config.sh` was not run. Test a restore on a spare directory before relying on it. Do not delete gallery history as part of backup rotation.
