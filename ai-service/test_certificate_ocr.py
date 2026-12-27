import os
import shutil
from pathlib import Path

import pytest
from PIL import Image, ImageDraw, ImageFont

from certificate_ocr import extract_certificate_text


def test_extract_text_from_generated_certificate_image(tmp_path):
    tesseract = (
        os.environ.get("TESSERACT_CMD")
        or shutil.which("tesseract")
        or r"C:\Program Files\Tesseract-OCR\tesseract.exe"
    )
    if not (shutil.which("tesseract") or Path(tesseract).is_file()):
        pytest.skip("Tesseract OCR executable is not installed")
    image = Image.new("RGB", (1400, 800), "white")
    draw = ImageDraw.Draw(image)

    # Discover common Windows/Linux fonts without requiring one fixed path.
    font_candidates = [
        os.environ.get("TEST_FONT_PATH", ""),
        r"C:\Windows\Fonts\arial.ttf",
        "/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf",
        "/usr/share/fonts/truetype/liberation2/LiberationSans-Regular.ttf",
    ]
    font_path = next((p for p in font_candidates if p and Path(p).is_file()), None)
    if font_path:
        font = ImageFont.truetype(font_path, 34)
        title_font = ImageFont.truetype(font_path, 48)
    else:
        font = ImageFont.load_default()
        title_font = ImageFont.load_default()

    draw.text((100, 80), "CERTIFICATE OF COMPLETION", fill="black", font=title_font)
    draw.text((100, 220), "Awarded to: ALEX", fill="black", font=font)
    draw.text((100, 320), "Course: Python Programming", fill="black", font=font)
    draw.text((100, 420), "Issuer: InternBridge Academy", fill="black", font=font)

    certificate_path = tmp_path / "sample_certificate.png"
    image.save(certificate_path)

    result = extract_certificate_text(str(certificate_path))

    assert result["file_type"] == ".png"
    assert result["filename"] == "sample_certificate.png"
    assert result["character_count"] > 0
    assert "CERTIFICATE" in result["text"].upper()


def test_reject_unsupported_certificate_extension(tmp_path):
    unsupported = tmp_path / "certificate.docx"
    unsupported.write_text("not an image", encoding="utf-8")

    with pytest.raises(ValueError, match="Only PDF, PNG and JPG"):
        extract_certificate_text(str(unsupported))
