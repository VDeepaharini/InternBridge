
from fastapi import FastAPI, UploadFile, File, HTTPException
from certificate_ocr import extract_certificate_text
from pathlib import Path
import tempfile
import os

from resume_parser import extract_resume_text

app = FastAPI(
    title="INTERNBRIDGE AI Resume Service",
    description="Extracts text from student resumes",
    version="1.0.0"
)

MAX_FILE_SIZE = 5 * 1024 * 1024  # 5 MB


@app.get("/")
def home():
    return {
        "success": True,
        "message": "INTERNBRIDGE AI Resume Service is running"
    }


@app.get("/health")
def health():
    return {
        "success": True,
        "service": "AI Resume Parser",
        "status": "running"
    }


@app.post("/analyze-resume")
async def analyze_resume(file: UploadFile = File(...)):

    filename = file.filename or ""
    extension = Path(filename).suffix.lower()

    if extension not in [".pdf", ".docx"]:
        raise HTTPException(
            status_code=400,
            detail="Only PDF and DOCX resumes are supported"
        )

    file_content = await file.read(MAX_FILE_SIZE + 1)

    if not file_content:
        raise HTTPException(
            status_code=400,
            detail="Uploaded file is empty"
        )

    if len(file_content) > MAX_FILE_SIZE:
        raise HTTPException(
            status_code=413,
            detail="Resume must not exceed 5 MB"
        )

    # Check basic file signature
    if extension == ".pdf" and not file_content.startswith(b"%PDF-"):
        raise HTTPException(
            status_code=400,
            detail="Invalid PDF file"
        )

    if extension == ".docx" and not file_content.startswith(b"PK"):
        raise HTTPException(
            status_code=400,
            detail="Invalid DOCX file"
        )

    temp_path = None

    try:
        with tempfile.NamedTemporaryFile(
            delete=False,
            suffix=extension
        ) as temp_file:
            temp_file.write(file_content)
            temp_path = temp_file.name

        result = extract_resume_text(temp_path)

        # Return the original filename, not the temporary filename
        result["filename"] = Path(filename).name

        return {
            "success": True,
            "message": "Resume text extracted successfully",
            "data": result
        }

    except ValueError as error:
        raise HTTPException(
            status_code=422,
            detail=str(error)
        )

    except Exception:
        raise HTTPException(
            status_code=500,
            detail="Resume analysis failed"
        )

    finally:
        if temp_path and os.path.exists(temp_path):
            os.remove(temp_path)



@app.post("/analyze-certificate")
async def analyze_certificate(
    file: UploadFile = File(...)
):
    allowed_extensions = {
        ".pdf", ".png", ".jpg", ".jpeg"
    }

    filename = file.filename or ""
    extension = os.path.splitext(filename)[1].lower()

    if extension not in allowed_extensions:
        raise HTTPException(
            status_code=400,
            detail="Only PDF, PNG, JPG and JPEG files are supported."
        )

    temp_path = None

    try:
        file_bytes = await file.read()

        # Maximum upload size: 10 MB
        if not file_bytes:
            raise HTTPException(
                status_code=400,
                detail="Uploaded file is empty."
            )

        if len(file_bytes) > 10 * 1024 * 1024:
            raise HTTPException(
                status_code=413,
                detail="Certificate must not exceed 10 MB."
            )

        with tempfile.NamedTemporaryFile(
            delete=False,
            suffix=extension
        ) as temp_file:
            temp_file.write(file_bytes)
            temp_path = temp_file.name

        result = extract_certificate_text(temp_path)

        return {
            "success": True,
            "message": "Certificate text extracted successfully",
            "data": result
        }

    except HTTPException:
        raise

    except Exception as error:
        raise HTTPException(
            status_code=422,
            detail=f"Certificate OCR failed: {error}"
        )

    finally:
        if temp_path and os.path.exists(temp_path):
            os.remove(temp_path)

        await file.close()
