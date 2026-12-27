import os
import shutil
from pathlib import Path

import pytest
from fastapi.testclient import TestClient

from main import app


os.environ["AI_SERVICE_SHARED_SECRET"] = "test-secret-that-is-at-least-32-characters-long"
client = TestClient(app)
TEST_DIR = Path(__file__).parent / "test_files"


def test_health_endpoint():
    response = client.get("/health")
    assert response.status_code == 200
    assert response.json()["status"] == "running"


def test_resume_endpoint_accepts_docx_and_returns_original_filename():
    path = TEST_DIR / "sample_resume.docx"
    with path.open("rb") as stream:
        response = client.post(
            "/analyze-resume",
            headers={"X-Internal-Service-Token": os.environ["AI_SERVICE_SHARED_SECRET"]},
            files={
                "file": (
                    "student-resume.docx",
                    stream,
                    "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
                )
            },
        )
    assert response.status_code == 200
    assert response.json()["data"]["filename"] == "student-resume.docx"
    assert response.json()["data"]["text"].strip()


def test_resume_endpoint_rejects_unsupported_extension():
    response = client.post(
        "/analyze-resume",
        headers={"X-Internal-Service-Token": os.environ["AI_SERVICE_SHARED_SECRET"]},
        files={"file": ("resume.txt", b"plain text", "text/plain")},
    )
    assert response.status_code == 400


def test_resume_endpoint_rejects_invalid_pdf_signature():
    response = client.post(
        "/analyze-resume",
        headers={"X-Internal-Service-Token": os.environ["AI_SERVICE_SHARED_SECRET"]},
        files={"file": ("resume.pdf", b"not a pdf", "application/pdf")},
    )
    assert response.status_code == 400


def test_certificate_endpoint_returns_original_filename():
    tesseract = (
        os.environ.get("TESSERACT_CMD")
        or shutil.which("tesseract")
        or r"C:\\Program Files\\Tesseract-OCR\\tesseract.exe"
    )
    if not (shutil.which("tesseract") or Path(tesseract).is_file()):
        pytest.skip("Tesseract OCR executable is not installed")

    path = TEST_DIR / "sample_certificate.png"
    with path.open("rb") as stream:
        response = client.post(
            "/analyze-certificate",
            headers={"X-Internal-Service-Token": os.environ["AI_SERVICE_SHARED_SECRET"]},
            files={"file": ("student-certificate.png", stream, "image/png")},
        )
    assert response.status_code == 200
    assert response.json()["data"]["filename"] == "student-certificate.png"
    assert response.json()["data"]["text"].strip()


def test_certificate_endpoint_rejects_unsupported_extension():
    response = client.post(
        "/analyze-certificate",
        headers={"X-Internal-Service-Token": os.environ["AI_SERVICE_SHARED_SECRET"]},
        files={"file": ("certificate.docx", b"not an image", "application/octet-stream")},
    )
    assert response.status_code == 400


def test_private_endpoint_rejects_missing_internal_token():
    response = client.post("/analyze-resume", files={"file": ("resume.pdf", b"%PDF-test", "application/pdf")})
    assert response.status_code == 401


def test_private_endpoint_rejects_invalid_internal_token():
    response = client.post(
        "/analyze-resume",
        headers={"X-Internal-Service-Token": "wrong-secret-value"},
        files={"file": ("resume.pdf", b"%PDF-test", "application/pdf")},
    )
    assert response.status_code == 401


def test_resume_endpoint_rejects_malformed_docx():
    response = client.post(
        "/analyze-resume",
        headers={"X-Internal-Service-Token": os.environ["AI_SERVICE_SHARED_SECRET"]},
        files={"file": ("resume.docx", b"PK-not-a-real-docx", "application/octet-stream")},
    )
    assert response.status_code == 400


def test_certificate_endpoint_rejects_malformed_image():
    response = client.post(
        "/analyze-certificate",
        headers={"X-Internal-Service-Token": os.environ["AI_SERVICE_SHARED_SECRET"]},
        files={"file": ("certificate.png", b"not-an-image", "image/png")},
    )
    assert response.status_code == 400


def test_resume_endpoint_rejects_oversized_file():
    payload = b"%PDF-" + (b"0" * (5 * 1024 * 1024))
    response = client.post(
        "/analyze-resume",
        headers={"X-Internal-Service-Token": os.environ["AI_SERVICE_SHARED_SECRET"]},
        files={"file": ("large.pdf", payload, "application/pdf")},
    )
    assert response.status_code == 413
