from dataclasses import dataclass

from PIL import ImageChops
from rembg import remove

from app.services.image_processor import canvas_size, decode_image, render
from app.services.model_manager import PRODUCT_MODEL
from app.utils.validators import Options

# Suppress faint upholstery and shadows while keeping a graded transition at the cutout edge.
PRODUCT_ALPHA = [round(255 * min(1, max(0, (alpha - 145) / 80))) for alpha in range(256)]


@dataclass(frozen=True)
class ProcessedImage:
    data: bytes
    original_size: tuple[int, int]
    output_size: tuple[int, int]


class BackgroundRemover:
    def __init__(self, models, max_pixels=25_000_000, inference=remove):
        self.models = models
        self.max_pixels = max_pixels
        self.inference = inference

    def process(self, source, options: Options = Options()):
        original = decode_image(source, self.max_pixels)
        size = canvas_size(original.size, options, self.max_pixels)
        session = self.models.get(options.model)
        mask = self.inference(original, session=session, only_mask=True).convert("L")
        if options.model == PRODUCT_MODEL:
            mask = mask.point(PRODUCT_ALPHA)
        original.putalpha(ImageChops.multiply(original.getchannel("A"), mask))
        return ProcessedImage(render(original, size, options), original.size, size)

    def remove_background(self, source, options: Options = Options()):
        return self.process(source, options).data
