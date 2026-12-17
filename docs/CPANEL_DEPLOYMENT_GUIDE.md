# cPanel deployment preparation

Phase 8 does not change DNS, cPanel, or a live VPS. Use this when you later provision the server.

## Backend host

- Python 3.10, a virtual environment, and `pip install -r requirements.txt`.
- One Gunicorn worker: `gunicorn -c gunicorn.conf.py wsgi:application`.
- Bind to `127.0.0.1`. Put HTTPS in front of it with the host’s proxy or Passenger.
- `APP_ENV=production` and a unique `BG_API_KEY`.
- Download BiRefNet General Lite into the rembg cache on that server. Do not commit the weight.
- Open only the proxy port publicly. Do not publish port 5000.

## WordPress host

- Install the plugin ZIP. Set the backend origin to the HTTPS hostname and the same API key.
- Cron, every minute, the command printed by `scripts/action-scheduler-runner.sh` with the site’s PHP and WordPress path. `OSBG_INSTALL_CRON=1` does not install the crontab; it exits so a person can copy the line.
- Confirm System Health shows a recent heartbeat after cron runs.
- Keep database and `wp-content/uploads` backups outside the plugin. Physical image copies inside the plugin stay off until a directory outside the web root is configured.

## Rollback

Deactivate the plugin. Galleries keep the attachment IDs they already have. Restoring a previous gallery is a plugin action, not a file overwrite of the original upload. To return a product, use Backups on a copy of the site before repeating it on the live catalog.
