
import pymupdf
from docx import Document
from pathlib import Path


# ==========================================
# 1. EXTRACT TEXT FROM PDF
# ==========================================

def extract_pdf_text(file_path: str) -> str:

    text_parts = []

    try:
        with pymupdf.open(file_path) as pdf:

            if len(pdf) == 0:
                raise ValueError("PDF file contains no pages.")

            for page in pdf:
                page_text = page.get_text("text")

                if page_text.strip():
                    text_parts.append(page_text)

        return "\n".join(text_parts).strip()

    except Exception as error:
        raise ValueError(f"PDF extraction failed: {error}") from error


# ==========================================
# 2. EXTRACT TEXT FROM DOCX
# ==========================================

def extract_docx_text(file_path: str) -> str:

    try:
        document = Document(file_path)

        text_parts = []

        # Extract paragraphs
        for paragraph in document.paragraphs:
            content = paragraph.text.strip()

            if content:
                text_parts.append(content)

        # Extract tables
        for table in document.tables:

            for row in table.rows:

                row_content = []

                for cell in row.cells:
                    content = cell.text.strip()

                    if content:
                        row_content.append(content)

                if row_content:
                    text_parts.append(" | ".join(row_content))

        return "\n".join(text_parts).strip()

    except Exception as error:
        raise ValueError(f"DOCX extraction failed: {error}") from error


# ==========================================
# 3. MAIN RESUME EXTRACTION FUNCTION
# ==========================================

def extract_resume_text(file_path: str) -> dict:

    path = Path(file_path)

    # Check file existence
    if not path.exists() or not path.is_file():
        raise FileNotFoundError("Resume file not found.")

    # Check supported file extension
    extension = path.suffix.lower()

    if extension not in [".pdf", ".docx"]:
        raise ValueError("Only PDF and DOCX files are supported.")

    # Extract according to file type
    if extension == ".pdf":
        text = extract_pdf_text(str(path))

    else:
        text = extract_docx_text(str(path))

    # Check extracted text
    if not text.strip():
        raise ValueError(
            "No readable text found. The resume may be scanned or image-based."
        )

    return {
        "filename": path.name,
        "file_type": extension,
        "text": text,
        "character_count": len(text)
    }


# ==========================================
# 4. TEST FUNCTION
# ==========================================

if __name__ == "__main__":

    resume_path = "test_files/sample_resume.docx"

    try:
        result = extract_resume_text(resume_path)

        print("\nRESUME EXTRACTION SUCCESSFUL")
        print("--------------------------------")

        print("Filename:", result["filename"])
        print("File Type:", result["file_type"])
        print("Character Count:", result["character_count"])

        print("\nEXTRACTED RESUME TEXT")
        print("--------------------------------")
        print(result["text"])

    except Exception as error:
        print("ERROR:", error)
