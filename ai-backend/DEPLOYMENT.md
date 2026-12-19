# Backend deployment

Use Gunicorn behind HTTPS for a standalone deployment. For a Docker-based deployment with an HTTPS proxy, see the [Contabo guide](../deployment/contabo/README.md).

```bash
cd ai-backend
python3.11 -m venv .venv
source .venv/bin/activate
python -m pip install -r requirements.txt
```

Configure the process environment or create a private `.env` from `.env.example` in `ai-backend/`. Set `APP_ENV=production`, `APP_HOST=127.0.0.1`, and a long random `BG_API_KEY`. Production startup requires a real key or a configured website key store.

Prefetch the configured default model into `U2NET_HOME` or the default user cache. The service uses U²-Net Lite (`u2netp`) by default.

```bash
python -m app.models_cli
gunicorn -c gunicorn.conf.py wsgi:application
```

`gunicorn.conf.py` sets one worker so the model is not loaded once per worker. Threads default to 2, and the application still admits one inference at a time.

Check `GET /api/v1/health` from the server itself. Expect `"status": "healthy"` after the model loads.

Passenger can load `passenger_wsgi.py`, which constructs the same application object. Keep the application bound behind HTTPS. The WordPress plugin will not send images to a public HTTP origin.
