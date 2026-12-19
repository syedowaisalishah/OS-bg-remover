# Installation

1. Deploy the AI backend on a Linux host using the [Docker and HTTPS guide](../deployment/contabo/README.md) or the [standalone Python guide](../ai-backend/DEPLOYMENT.md). For a disposable WordPress site and backend in one Compose project, follow [local development](LOCAL_DEVELOPMENT.md).
2. [Download plugin v1.5.5](../new-plugin/os-ai-background-remover-v1.5.5.zip?raw=true) or build a ZIP from the checkout with `bash scripts/package-plugin.sh`.
3. In WordPress, upload the ZIP from **Plugins → Add New → Upload Plugin**, then activate it.
4. [Connect WordPress to your backend](WORDPRESS_CONNECTION_GUIDE.md) and try one image from **OS Background Remover → One photo**.

For WooCommerce galleries, confirm the worker heartbeat under **System health** before starting campaigns. See [WordPress cron setup](../deployment/contabo/README.md#connect-wordpress) and the [user guide](USER_GUIDE.md).
