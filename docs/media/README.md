# README image demo

[The input image](background-removal-before.webp) was generated with the built-in ImageGen tool and exported as a 640 × 640 WebP. [The output image](background-removal-after.webp) came from the local backend’s `POST /api/v1/remove-background` endpoint with `model=u2netp`, `background=#FFFFFF`, `format=WEBP`, and `quality=92`.

The [README animation](background-removal-demo.gif) uses FFmpeg to wipe from the input to the backend result and ends on the white-background image after 4.6 seconds. Both images use the same crop in the animation.

## Static comparison

| Original photo | White background |
| :---: | :---: |
| ![Orange hiking shoe photographed against a teal backdrop](background-removal-before.webp) | ![The same orange hiking shoe isolated on a white background](background-removal-after.webp) |

## Source prompt

> Use case: product-mockup. Asset type: original input photograph for the GitHub README of an image background removal project. Create a square, high-end realistic e-commerce studio photo of one burnt-orange hiking sneaker, unbranded, with textured knit and suede panels, dark charcoal rubber sole, and cream laces. Show the side and slightly the front, entire shoe in frame with balanced margin on all sides, oriented toe right. The shoe sits on a rich muted teal seamless studio backdrop with soft directional lighting and a natural grounding shadow. Teal should read clearly as a colored background in a small before-and-after preview. No writing, watermarks, logos, people, props, photo panels, or decoration. Generate the full original photo with the background included.
