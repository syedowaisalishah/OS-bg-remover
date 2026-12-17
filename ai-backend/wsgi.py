"""Production WSGI entry point. Use Gunicorn or Passenger; do not use the Flask development server."""

from app.main import create_app

application = create_app()
