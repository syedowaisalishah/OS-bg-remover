ARG PYTHON_IMAGE=python:3.10-slim
FROM ${PYTHON_IMAGE}
WORKDIR /app
RUN apt-get update && apt-get install -y --no-install-recommends libgomp1 \
    && rm -rf /var/lib/apt/lists/* \
    && useradd --create-home --uid 10001 app \
    && mkdir /models && chown app:app /models
COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt
COPY app ./app
COPY gunicorn.conf.py passenger_wsgi.py ./
USER app
ENV APP_ENV=production APP_HOST=0.0.0.0 U2NET_HOME=/models PYTHONUNBUFFERED=1
EXPOSE 5000
CMD ["gunicorn", "-c", "gunicorn.conf.py", "passenger_wsgi:application"]
