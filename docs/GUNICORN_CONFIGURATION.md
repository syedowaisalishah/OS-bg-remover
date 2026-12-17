# Gunicorn

`gunicorn.conf.py` binds to `APP_HOST` and `APP_PORT`, default `127.0.0.1:5000`. Workers stay at 1 because each worker holds its own copy of the model. Threads default to 2. The application still admits one inference at a time. Timeout defaults to 180 seconds so a BiRefNet image is not cut off at 120 seconds.

Measured on this workstation, not on a VPS: BiRefNet requests were about 35–55 seconds after the model was loaded, and one 1000×1000 U²-Net image took 1.6 seconds on the second run with 4 CPU threads. Those numbers are not a VPS capacity claim.

Start with:

```bash
gunicorn -c gunicorn.conf.py wsgi:application
```

The object in `wsgi.py` is named `application`.
