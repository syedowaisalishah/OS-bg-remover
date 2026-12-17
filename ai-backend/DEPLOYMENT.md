# Backend deployment

Do not use `flask run` or `python run.py` as the public server. They are development entry points.

```bash
python3.10 -m venv venv
source venv/bin/activate
pip install -r requirements.txt
```

Copy `.env.example` to a file that is not committed. Set `APP_ENV=production`, `APP_HOST=127.0.0.1`, and a long random `BG_API_KEY`. The process exits if production starts with an empty or placeholder key.

Download BiRefNet General Lite with the rembg model setup you already use, into the cache directory named by `U2NET_HOME` or the default user cache. Confirm the file is `birefnet-general-lite.onnx`. This package does not contain the weight.

```bash
gunicorn -c gunicorn.conf.py wsgi:application
```

`gunicorn.conf.py` sets one worker so the model is not loaded once per worker. Threads default to 2, and the application still admits one inference at a time.

Check `GET /api/v1/health` from the server itself. Expect `"status": "healthy"` after the model loads.

Passenger can load `passenger_wsgi.py`, which constructs the same application object. Keep the application bound behind HTTPS. The WordPress plugin will not send images to a public HTTP origin.
