# Third-party libraries

These files are bundled locally so the system never calls an external QR
service. They are copied **unmodified** from the published npm packages; only
the file name of `qrcode.mjs` was changed to `qrcode.js` so every web server
sends it with a JavaScript MIME type.

| Library | Version | License | Use | Bundled file | npm integrity (sha512, verified on download) |
|---|---|---|---|---|---|
| [qrcode-generator](https://github.com/kazuhikoarase/qrcode-generator) by Kazuhiko Arase | 2.0.4 | MIT ([LICENSE](qrcode-generator/LICENSE)) | Draws warranty QR codes (`dist/qrcode.mjs`) | `qrcode-generator/qrcode.js` | `mZSiP6RnbHl4xL2Ap5HfkjLnmxfKcPWpWe/c+5XxCuetEenqmNFf1FH/ftXPCtFG5/TDobjsjz6sSNL0Sr8Z9g==` |
| [jsQR](https://github.com/cozmo/jsQR) by Cosmo Wolfe | 1.4.0 | Apache-2.0 ([LICENSE](jsqr/LICENSE)) | Reads QR codes from the camera or an uploaded image when the browser has no built-in `BarcodeDetector` (`dist/jsQR.js`) | `jsqr/jsQR.js` | `dxLob7q65Xg2DvstYkRpkYtmKm2sPJ9oFhrhmudT1dZvNFFTlroai3AWSpLey/w5vMcLBXRgOJsbXpdN9HzU/A==` |

Before bundling, both files were checked for network access, `eval`,
dynamic code and storage use; none was found. jsQR is loaded only when it is
needed (camera without `BarcodeDetector`, or an uploaded image).

"QR Code" is a registered trademark of DENSO WAVE INCORPORATED.
