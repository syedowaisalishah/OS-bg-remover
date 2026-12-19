# Connect WordPress

Have the origin of your AI backend and its API key ready. The **Backend URL** should look like `https://ai.example.com`, with the scheme and hostname only.

1. [Install and activate the plugin](INSTALLATION_GUIDE.md).
2. Open **OS Background Remover → Settings**. Paste the backend origin into **Backend URL** and its key into **API key**. If the key is [managed by your WordPress server](SECURITY_AND_SECRETS.md), configure it in `wp-config.php`.
3. Save and run **Test Connection**.
4. Open **One photo** and try a sample using the model and background you want. U²-Net Lite is the fastest model. Fast + Clean is designed for opaque products where background spill is visible.

For WooCommerce, [set up a cron runner](../deployment/contabo/README.md#connect-wordpress), confirm **System health** shows a recent heartbeat, and try a dry scan and a small campaign on a staging store. Original files stay in the Media Library and the plugin skips featured and variation images.

For the included [local Compose stack](LOCAL_DEVELOPMENT.md), WordPress reaches the backend at `http://127.0.0.1:5000`. Compose configures the loopback exception and shares the local API key.
