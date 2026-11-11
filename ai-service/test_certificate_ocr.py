
from PIL import Image, ImageDraw, ImageFont
from certificate_ocr import extract_certificate_text

# Create a dummy certificate image
image = Image.new("RGB", (1200, 700), "white")
draw = ImageDraw.Draw(image)

font_path = r"C:\Windows\Fonts\arial.ttf"
font = ImageFont.truetype(font_path, 32)
title_font = ImageFont.truetype(font_path, 48)

draw.text((300, 80), "CERTIFICATE OF COMPLETION",
          fill="black", font=title_font)

draw.text((100, 220), "This certificate is awarded to:",
          fill="black", font=font)

draw.text((100, 290), "ALEX",
          fill="black", font=title_font)

draw.text((100, 390), "Course: Python Programming",
          fill="black", font=font)

draw.text((100, 460), "Issuer: InternBridge Academy",
          fill="black", font=font)

draw.text((100, 530), "Issue Date: 11-11-2026",
          fill="black", font=font)

test_path = "test_files/sample_certificate.png"

image.save(test_path)

# Extract certificate text
result = extract_certificate_text(test_path)

print("CERTIFICATE OCR SUCCESSFUL")
print("--------------------------------")
print("Filename:", result["filename"])
print("File Type:", result["file_type"])
print("Character Count:", result["character_count"])
print("\nEXTRACTED TEXT:")
print("--------------------------------")
print(result["text"])
