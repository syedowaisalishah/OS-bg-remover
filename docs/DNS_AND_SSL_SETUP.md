# DNS and SSL

No domain was authorized for DNS changes. Replace `API_SUBDOMAIN` in the proxy examples with the hostname you create in cPanel or WHM.

Create an A record for that hostname to the VPS address. Issue the certificate with AutoSSL or Let’s Encrypt. Redirect HTTP to HTTPS. WordPress must use `https://` in Backend URL. Do not turn off certificate verification in the plugin.

Confirm the certificate name matches the hostname before saving the plugin setting. Renewal is the host’s AutoSSL job. This project did not request or install a certificate.
