# Capacity

No production server was measured. These figures are from the development workstation on 17 December 2026.

| Work | Result |
|---|---|
| BiRefNet General Lite, after load, images sent by WordPress | about 35–55 seconds each |
| U²-Net, 1000×1000 synthetic image, 4 threads | 3.7 seconds first, 1.6 seconds second |
| Concurrent inferences configured | 1 |
| Gunicorn workers | 1 |

At 40 seconds per BiRefNet image, a sustained hour is about 90 images if the CPU is otherwise idle and WordPress keeps the queue full. Thumbnail creation and network transfer make the real rate lower. At 2 seconds for U²-Net the same hour is a few hundred images, with rougher edges. Neither figure is a promise for the VPS.

Do not add workers to match the core count. Measure RAM with one loaded model before any increase. Keep each shop at or below 30 requests per minute so a retry loop cannot pile up.
