# Monitoring and alerts

No agent was installed. On the VPS, these are enough to start:

- `systemctl is-active osbg-ai`
- `curl --fail --max-time 20 http://127.0.0.1:5000/api/v1/health` from the server itself
- `df -h` on the model and upload disks
- `journalctl -u osbg-ai -p warning` for crashes and authentication failures

Alert a person when the health check fails three times, the service restarts repeatedly, disk use passes 90 percent, or the WordPress heartbeat is older than its critical window. Do not send mail for every image. The public health JSON does not include keys, paths, or per-site statistics.

Logs should contain the key id, byte size, model name, duration, and status. They must not contain the key, the image, or the `X-API-Key` header. Rotate them with `deployment/logrotate/osbg-ai.example`.
