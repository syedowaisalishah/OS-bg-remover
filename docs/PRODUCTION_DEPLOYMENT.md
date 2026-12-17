# Production deployment

The service listens on `127.0.0.1:5000` and is reached by visitors only through HTTPS on a dedicated API hostname. One Gunicorn worker loads BiRefNet General Lite once. A second worker would load the model again.

Use the user `osbg-ai`. Do not run Gunicorn as root. Do not run `python run.py` on the public server.

Copy `deployment/systemd/osbg-ai.service` only after the paths exist. Then:

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now osbg-ai
sudo systemctl status osbg-ai
sudo journalctl -u osbg-ai -n 100
```

These commands were not run. There is no authorized server in this project.

Passenger can load `passenger_wsgi.py` instead. Do not enable Passenger and this systemd unit together.

The Phase 8 archive remains in `releases/v1.0.0-phase8` after `deploy-backend.sh`. `rollback-backend.sh` points `current` back at it.
