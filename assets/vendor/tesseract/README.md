# Local OCR assets

Tesseract.js 7.0.0 and tesseract.js-core 7.0.0 are copied from their npm distributions (Apache-2.0). Six embedded WASM cores cover standard, SIMD and relaxed SIMD devices with both engine variants. The Spanish `spa.traineddata.gz` model comes from https://github.com/tesseract-ocr/tessdata_fast and is served from this application. License files are included. `versions.json` records file hashes.

All OCR worker, engine and model paths point to this directory. Images are processed by a local browser worker and are not uploaded or sent to an external OCR service. Assets load only when a user imports an image. Text pasting needs no OCR runtime.
