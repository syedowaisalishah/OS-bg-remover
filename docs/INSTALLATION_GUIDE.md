# Installation

## WordPress

1. Build the current ZIP with `bash scripts/package-plugin.sh`. Upload it from Plugins → Add New → Upload Plugin and activate it.
2. Open OS Background Remover → System Health and confirm WooCommerce and Action Scheduler are present.
3. Open Settings. Enter the backend origin (`https://your-api-host` with no path) and the API key, or define `OSBG_API_KEY` in `wp-config.php`.
4. For a backend on the same machine during development, the origin must be exactly `http://127.0.0.1:5000` and `wp-config.php` must contain `define( 'OSBG_ALLOW_LOCAL_HTTP', true );`.
5. Use Test Connection. Then process one image from Remove Background.
6. Leave automation disabled until that sample looks right. A dry scan under Bulk Processing does not change galleries.

The plugin does not include the Python service or model weights. Deactivating the plugin leaves images and history in place.

## Backend

For Docker with automatic HTTPS, see the [Contabo guide](../deployment/contabo/README.md). For a manual install, see `ai-backend/DEPLOYMENT.md`. Install the requirements, download the model with `python -m app.models_cli`, and start Gunicorn with one worker and a private `BG_API_KEY`.
