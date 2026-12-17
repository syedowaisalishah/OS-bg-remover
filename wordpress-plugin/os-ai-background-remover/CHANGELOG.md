# Changelog

## 1.5.0

- Add a fast CPU model based on rembg U²-Net Lite.
- Process and save up to 20 photos from the uploader or Media Library.
- Drain short batches in the WooCommerce queue and honor backend retry delays.

## 1.0.0

First packaged release of OS AI Background Remover. This version number replaces the internal 1.4.1 development build.

- Manual background removal through a self-hosted backend.
- WooCommerce gallery processing that leaves featured images and original files unchanged.
- Bulk campaigns, automatic processing, and restoration.
- Backups, queue recovery, a circuit breaker, and system health.
- Production API startup refuses a missing or placeholder key.
