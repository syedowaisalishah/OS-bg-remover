import os

from app.config import load_environment

load_environment()
bind = f'{os.getenv("APP_HOST", "127.0.0.1")}:{os.getenv("APP_PORT", "5000")}'
workers = 1
threads = int(os.getenv("GUNICORN_THREADS", "2"))
worker_class = "gthread" if threads > 1 else "sync"
timeout = int(os.getenv("REQUEST_TIMEOUT", "180"))
graceful_timeout = timeout
accesslog = "-"
errorlog = "-"
access_log_format = '%(h)s %(m)s %(U)s %(s)s %(L)s'


def post_worker_init(worker):
    if os.getenv("WARMUP_DEFAULT_MODEL") == "1":
        app = worker.wsgi
        model = app.config["DEFAULT_MODEL"]
        app.extensions["model_manager"].get(model)
        worker.log.info("Default model ready: %s", model)
