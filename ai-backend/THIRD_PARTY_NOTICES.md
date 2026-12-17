# Third-party notices

The WordPress plugin is GPL-2.0-or-later and does not include these components. The backend uses them at runtime. Confirm the current license text in each project before you redistribute source or model weights.

| Component | Role | License to review |
|---|---|---|
| Flask and Werkzeug | HTTP application | BSD-3-Clause |
| Gunicorn | Production WSGI server | MIT |
| Pillow | Image decoding | MIT-CMU |
| Rembg | Background-removal sessions | MIT |
| ONNX Runtime | Model inference | MIT |
| U²-Net Lite and BiRefNet weights | Segmentation models | See each upstream model card. The server downloads the weights separately from the WordPress ZIP. |

This package does not vendor those weights.
