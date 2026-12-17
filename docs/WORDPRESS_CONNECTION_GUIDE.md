# Connect WordPress

Backend URL is the AI hostname, for example `https://API_SUBDOMAIN`. It is not the shop address. `https://ranahandicraft.com` returns the storefront, which is why the plugin said the response was too large.

1. Install `releases/v1.0.0/os-ai-background-remover-v1.0.0.zip` on a staging copy of the shop first.
2. Open Settings. Save the API origin and the key created for that shop.
3. Test Backend Connection.
4. Process one sample with the model you intend to keep. BiRefNet General Lite is the quality default. U²-Net is faster and less precise.
5. Confirm the product image is unchanged and a gallery image becomes white.
6. Add the cron line in `deployment/cron/wordpress-cron.example` only after `wp cron event run` works for that account.
7. Leave automation off. Run a dry scan, then five products, then twenty, then fifty. A full catalog needs a separate approval.

Featured images and variation images are skipped. Original files stay in the Media Library.
