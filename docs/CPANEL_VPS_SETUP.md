# cPanel VPS setup

cPanel was not installed or inspected. Use a VPS whose operating system is already on cPanel’s supported list. Do not install cPanel onto an unsupported release, and do not reinstall WHM to host this service.

Suggested private layout, owned by `osbg-ai`:

```text
/opt/osbg-ai/releases/v1.0.0-phase8
/opt/osbg-ai/releases/v1.0.0-phase9
/opt/osbg-ai/current
/opt/osbg-ai/shared/config
/opt/osbg-ai/shared/models
/opt/osbg-ai/shared/logs
/opt/osbg-ai/shared/tmp
```

The application must sit outside `public_html`. Port 5000 stays closed on the public firewall. Ports 80 and 443 stay open for the web server that is already hosting the shops.

If the account cannot run a long-lived Gunicorn process, use cPanel Application Manager with `passenger_wsgi.py` and the same private model directory. Shared hosting that kills long CPU jobs cannot run this model reliably. That needs a VPS.
