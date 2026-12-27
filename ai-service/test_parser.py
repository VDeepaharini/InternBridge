from pathlib import Path

import pytest

from resume_parser import extract_pdf_text, extract_resume_text


SAMPLE_DIR = Path(__file__).parent / "test_files"


def test_extract_sample_docx_resume():
    result = extract_resume_text(str(SAMPLE_DIR / "sample_resume.docx"))

    assert result["file_type"] == ".docx"
    assert result["filename"] == "sample_resume.docx"
    assert result["character_count"] > 0
    assert result["text"].strip()


def test_extract_second_docx_resume():
    result = extract_resume_text(str(SAMPLE_DIR / "sample_resume_v2.docx"))

    assert result["file_type"] == ".docx"
    assert result["character_count"] > 0
    assert result["text"].strip()


def test_reject_unsupported_resume_extension(tmp_path):
    unsupported = tmp_path / "resume.txt"
    unsupported.write_text("not a resume document", encoding="utf-8")

    with pytest.raises(ValueError, match="Only PDF and DOCX"):
        extract_resume_text(str(unsupported))


def test_reject_missing_resume():
    with pytest.raises(FileNotFoundError, match="Resume file not found"):
        extract_resume_text(str(SAMPLE_DIR / "does-not-exist.docx"))


def test_extract_generated_pdf_resume(tmp_path):
    import fitz

    sample_pdf = tmp_path / "synthetic_resume.pdf"
    document = fitz.open()
    page = document.new_page()
    page.insert_text((72, 72), "Synthetic Resume\nPython PHP MySQL\nSoftware Engineering Project")
    document.save(sample_pdf)
    document.close()

    text = extract_pdf_text(str(sample_pdf))
    assert "Synthetic Resume" in text
    assert len(text) > 20
