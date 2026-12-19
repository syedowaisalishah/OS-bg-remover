# README image demo

[The input image](background-removal-before.webp) was generated with the built-in ImageGen tool and exported as a 640 × 640 WebP. [The output image](background-removal-after.webp) came from the local backend’s `POST /api/v1/remove-background` endpoint with `model=u2netp`, `background=#FFFFFF`, `format=WEBP`, and `quality=92`.

## Source prompt

> Use case: product-mockup. Asset type: original input photograph for the GitHub README of an image background removal project. Create a square, high-end realistic e-commerce studio photo of one burnt-orange hiking sneaker, unbranded, with textured knit and suede panels, dark charcoal rubber sole, and cream laces. Show the side and slightly the front, entire shoe in frame with balanced margin on all sides, oriented toe right. The shoe sits on a rich muted teal seamless studio backdrop with soft directional lighting and a natural grounding shadow. Teal should read clearly as a colored background in a small before-and-after preview. No writing, watermarks, logos, people, props, photo panels, or decoration. Generate the full original photo with the background included.
