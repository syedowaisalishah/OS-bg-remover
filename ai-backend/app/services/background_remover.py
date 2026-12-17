from dataclasses import dataclass

from PIL import ImageChops
from rembg import remove

from app.services.image_processor import canvas_size, decode_image, render
from app.utils.validators import Options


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
        original.putalpha(ImageChops.multiply(original.getchannel("A"), mask))
        return ProcessedImage(render(original, size, options), original.size, size)

    def remove_background(self, source, options: Options = Options()):
        return self.process(source, options).data
