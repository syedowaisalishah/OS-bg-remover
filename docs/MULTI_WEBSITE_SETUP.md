# More than one website

Create one API key per shop with `create-key`. Paste that key only into that shop’s plugin settings. Use the same HTTPS API origin for every shop.

Revoking one key stops that shop. The others keep working. Temporary files are created per request and removed by the existing cleanup. Processed bytes go back in the HTTP response. They are not written to a public folder.

A shop cannot read another shop’s Media Library through this API. The API never receives WordPress product ids.

Rate limits and the single inference slot stop one shop from occupying the CPU without bound. With one inference at a time, shops wait. They do not run side by side on this configuration.
