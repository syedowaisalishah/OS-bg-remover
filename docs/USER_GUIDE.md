# User guide

Open **OS Background Remover** in wp-admin.

- **Dashboard** shows connection and queue status.
- **Remove Background** sends one JPEG, PNG, or WebP image to the backend and saves a new Media Library attachment.
- **Media Library** lists attachments you can process. The source file stays in place.
- **WooCommerce** shows one product’s gallery. Featured and variation images are marked and are not replaced.
- **Bulk Processing** scans products you select, then queues gallery images after you confirm. Pause, resume, and cancel apply to that campaign.
- **Automation** stays off on a new install. Enable it only when new or edited gallery images should be queued. Public product pages do not call the backend.
- **Backups** previews restoration. Store-wide restoration requires the confirmation phrase `RESTORE STORE`. Physical file copies are off until you set a directory outside the web root.
- **Queue** shows pending, processing, failed, and exhausted jobs. Retrying an exhausted job is a separate action.
- **System Health** reports the scheduler heartbeat, circuit breaker, and disk warning. Disk space is not known until the maintenance action runs.
- **Processing History** lists completed work.
- **Settings** stores the backend origin, model, background, format, and quality. The default background is `#FFFFFF`.

Processed gallery images are new attachments. Restoring a product puts the recorded original attachment back when that file still matches the checksum taken at processing time. A file that changed is left alone unless you explicitly allow modified originals.
