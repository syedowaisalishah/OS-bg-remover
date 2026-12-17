# Passenger

`ai-backend/passenger_wsgi.py` builds the same Flask app as `wsgi.py`. Use it only when cPanel Application Manager is the selected host. Set the application root to the release directory, the startup file to `passenger_wsgi.py`, and the same environment variables as `production.env`.

Passenger and the systemd Gunicorn service must not both be running. Passenger’s process limits can be too small for the model. If the application is killed during the first health check, the account needs a higher memory limit or a root-managed Gunicorn service.

This path was not started on a server.
