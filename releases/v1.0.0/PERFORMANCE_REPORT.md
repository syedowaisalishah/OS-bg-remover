# Performance report

Measured on 17 December 2026 on the disposable site (PHP 8.1.2, MariaDB 10.6.23, WooCommerce 11.3.2). Rows created for the test were deleted afterward. Counts of leftover `OSBG perf` and `OSBG synthetic` posts, and `perf-` jobs, were zero.

These timings are insert and lookup costs. They are not AI processing throughput.

## Queue rows

`Gallery_Jobs::next()` reads one pending job. It does not run the model.

| Jobs inserted | Insert | Next lookup | Peak memory delta |
|---|---|---|---|
| 100 | 24 ms | 1 ms | 0 MB |
| 1,000 | 96 ms | 2 ms | 2 MB |
| 5,000 | 486 ms | 16 ms | 2 MB |
| 10,000 | 1,080 ms | 31 ms | 2 MB |

The earlier reliability suite, on 16 December 2026, inserted 5,000 synthetic jobs in 944 ms, with the following lookup at 21 ms and a 2 MB peak delta. The 17 December 5,000-row run was faster on the same machine. Both numbers are reported. Neither is a processing rate.

## WooCommerce products

Products were created with `WC_Product_Simple` as drafts, then a 50-id search ran, then the drafts were deleted.

| Products created | Create | Search of 50 ids |
|---|---|---|
| 100 | 14,001 ms | 5 ms |
| 1,000 | 150,317 ms | 10 ms |

The search was limited to 50 results. It did not load 1,000 product objects.

## Synthetic product rows

These are `wp_posts` rows with `post_type=product`. They are not full WooCommerce products and were not passed through `WC_Product`.

| Rows | Insert | `COUNT(*)` | Rows found |
|---|---|---|---|
| 5,000 | 910 ms | 8 ms | 5,000 |
| 10,000 | 1,138 ms | 18 ms | 10,000 |

## AI inference

One synthetic 160×120 JPEG was processed through WordPress and BiRefNet General Lite on 17 December 2026. Duration 46.59 seconds. PHP peak memory 128.6 MB. The original checksum was unchanged and the corner pixel was 255,255,255. No clothing, shoe, jewellery, or other catalog samples were available, so category quality was not measured. One worker is the recommended Gunicorn setting because each worker would load the model again.
