# Third-party notices

The WordPress plugin is GPL-2.0-or-later and does not include these components. The backend uses them at runtime. Confirm the current license text in each project before you redistribute source or model weights.

| Component | Role | License to review |
|---|---|---|
| Flask and Werkzeug | HTTP application | BSD-3-Clause |
| Gunicorn | Production WSGI server | MIT |
| Pillow | Image decoding | MIT-CMU |
| Rembg | Background-removal sessions | MIT |
| ONNX Runtime | Model inference | MIT |
| BiRefNet General Lite weights | Default segmentation model | The model card and upstream repository. An open-source code license does not automatically cover the weights. Download them into the server cache. Do not put the weight file in the WordPress plugin ZIP. |

This package does not vendor those weights.
