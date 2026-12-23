"""OB-10: the barcodes on an ID photo (the back of an SA smart ID card has a PDF417 and a Code 39), as a JSON list
of their texts. Runs on our own server (zxing-cpp); nothing leaves it. Usage: python3 -I id_barcodes.py <image>..."""
import json
import sys

try:
    from PIL import Image, ImageOps
    import zxingcpp
except ImportError:  # not installed (a developer machine): say so, the reader carries on with OCR
    print(json.dumps({"missing": True}))
    sys.exit(0)

texts = []
for path in sys.argv[1:]:
    try:
        image = ImageOps.exif_transpose(Image.open(path)).convert("L")
    except Exception:  # not an image this library can open
        continue
    if max(image.size) > 3000:  # a 12 MP phone photo: smaller is faster and reads as well
        image.thumbnail((2400, 2400))
    for found in zxingcpp.read_barcodes(image):
        if found.text:
            texts.append(found.text)
print(json.dumps(texts))
