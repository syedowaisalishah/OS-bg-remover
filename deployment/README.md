# Deployment preparation

For a new Contabo backend with Docker and automatic HTTPS, use the [Contabo guide](contabo/README.md).

These scripts install nothing until `OSBG_DEPLOY_CONFIRM=apply` and `OSBG_DEPLOY_ROOT` is an absolute private directory on the VPS. They do not contain a server address, SSH key, or API key.

Phase 9 did not open a server connection. No value was available for the VPS address, SSH user, cPanel account, or API subdomain.

## Order on the server

1. `bash deployment/verify-environment.sh`
2. Create the user `osbg-ai` and `/opt/osbg-ai` owned by that user.
3. `OSBG_DEPLOY_CONFIRM=apply OSBG_DEPLOY_ROOT=/opt/osbg-ai bash deployment/deploy-backend.sh`
4. Copy `.env.example` to `/opt/osbg-ai/shared/config/production.env`, mode `600`. Set `APP_ENV=production`, `APP_HOST=127.0.0.1`, a real `BG_API_KEY`, and `U2NET_HOME=/opt/osbg-ai/shared/models`.
5. `ln -sfn /opt/osbg-ai/releases/v1.0.0-phase9/ai-backend /opt/osbg-ai/current`
6. `OSBG_DEPLOY_CONFIRM=apply OSBG_DEPLOY_ROOT=/opt/osbg-ai bash deployment/install-dependencies.sh`
7. `OSBG_DEPLOY_CONFIRM=apply OSBG_DEPLOY_ROOT=/opt/osbg-ai bash deployment/setup-model.sh`
8. Install `deployment/systemd/osbg-ai.service` and start it. Gunicorn binds to `127.0.0.1` only.
9. `OSBG_HEALTH_URL=http://127.0.0.1:5000/api/v1/health bash deployment/health-check.sh`
10. Put HTTPS in front of that port. Do not open port 5000 in the firewall.

`bash deployment/rollback-backend.sh` points `current` back at the Phase 8 tree. Restart the service after that.

Website keys, once `API_KEYS_FILE` is set:

```bash
python -m app.keys_cli create-key --label "Shop name"
python -m app.keys_cli list-keys
```

The create command prints the secret once. Listings show the id, label, status, and request count.
