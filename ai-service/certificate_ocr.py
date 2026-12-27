
import os
import shutil

import pymupdf
import pytesseract

from PIL import Image
from pathlib import Path
from io import BytesIO


# Allow an explicit path, otherwise use Tesseract from PATH. Keep the
# conventional Windows install path as a fallback for existing deployments.
_tesseract_cmd = (
    os.environ.get("TESSERACT_CMD")
    or shutil.which("tesseract")
    or r"C:\Program Files\Tesseract-OCR\tesseract.exe"
)
pytesseract.pytesseract.tesseract_cmd = _tesseract_cmd


def extract_image_text(file_path: str) -> str:
    """Extract text from JPG and PNG certificates."""

    try:
        image = Image.open(file_path)
        image = image.convert("RGB")

        text = pytesseract.image_to_string(
            image,
            lang="eng"
        )

        return text.strip()

    except Exception as error:
        raise ValueError(
            f"Image OCR failed: {error}"
        ) from error


def extract_pdf_ocr(file_path: str) -> str:
    """Extract text from scanned PDF certificate pages."""

    text_parts = []

    try:
        with pymupdf.open(file_path) as pdf:

            if len(pdf) == 0:
                raise ValueError("PDF contains no pages.")

            for page in pdf:

                # Convert PDF page into an image
                pix = page.get_pixmap(
                    matrix=pymupdf.Matrix(2, 2),
                    alpha=False
                )

                image = Image.open(
                    BytesIO(pix.tobytes("png"))
                )

                text = pytesseract.image_to_string(
                    image,
                    lang="eng"
                )

                if text.strip():
                    text_parts.append(text.strip())

        return "\n".join(text_parts)

    except Exception as error:
        raise ValueError(
            f"PDF OCR failed: {error}"
        ) from error


def extract_certificate_text(file_path: str) -> dict:
    """Main certificate text extraction function."""

    path = Path(file_path)

    if not path.exists() or not path.is_file():
        raise FileNotFoundError(
            "Certificate file not found."
        )

    extension = path.suffix.lower()

    if extension not in [".pdf", ".png", ".jpg", ".jpeg"]:
        raise ValueError(
            "Only PDF, PNG and JPG certificates are supported."
        )

    if extension == ".pdf":
        text = extract_pdf_ocr(str(path))
    else:
        text = extract_image_text(str(path))

    if not text.strip():
        raise ValueError(
            "No readable text found in certificate."
        )

    return {
        "filename": path.name,
        "file_type": extension,
        "text": text,
        "character_count": len(text)
    }
