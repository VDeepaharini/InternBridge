from fastapi import FastAPI, UploadFile, File, HTTPException, Request, Depends
from fastapi.responses import JSONResponse
from certificate_ocr import extract_certificate_text
from resume_parser import extract_resume_text
from pathlib import Path
from PIL import Image
import tempfile, os, hmac, time, hashlib, zipfile, io

app = FastAPI(title="INTERNBRIDGE AI Resume Service", description="Private document analysis service", version="1.1.0")
MAX_RESUME_SIZE = 5 * 1024 * 1024
MAX_CERT_SIZE = 10 * 1024 * 1024
RATE_LIMIT = int(os.getenv("AI_RATE_LIMIT_PER_MINUTE", "30"))
RATE_DIR = Path(os.getenv("AI_RATE_LIMIT_DIR", str(Path(tempfile.gettempdir()) / "internbridge-ai-rate")))

@app.get("/")
def home():
    return {"success": True, "message": "INTERNBRIDGE AI service is running"}

@app.get("/health")
def health():
    return {"success": True, "service": "AI document processor", "status": "running"}

async def require_internal_service(request: Request):
    configured = os.getenv("AI_SERVICE_SHARED_SECRET", "")
    supplied = request.headers.get("X-Internal-Service-Token", "")
    if len(configured) < 32 or not supplied or not hmac.compare_digest(configured, supplied):
        raise HTTPException(status_code=401, detail="Unauthorized")
    client_ip = request.client.host if request.client else "unknown"
    digest = hashlib.sha256(client_ip.encode()).hexdigest()
    RATE_DIR.mkdir(parents=True, exist_ok=True)
    bucket = RATE_DIR / (digest + ".txt")
    now = int(time.time())
    try:
        # Atomic replace keeps the limiter safe across worker processes.
        values = []
        if bucket.exists():
            values = [int(x) for x in bucket.read_text().splitlines() if x.isdigit() and int(x) > now - 60]
        if len(values) >= RATE_LIMIT:
            raise HTTPException(status_code=429, detail="Too many requests")
        values.append(now)
        tmp = bucket.with_suffix(".tmp")
        tmp.write_text("\n".join(map(str, values)))
        os.replace(tmp, bucket)
    except HTTPException:
        raise
    except OSError:
        raise HTTPException(status_code=503, detail="Service temporarily unavailable")


def validate_docx(data: bytes):
    try:
        with zipfile.ZipFile(io.BytesIO(data)) as archive:
            if "[Content_Types].xml" not in archive.namelist() or "word/document.xml" not in archive.namelist():
                raise ValueError
    except Exception:
        raise HTTPException(status_code=400, detail="Invalid DOCX file")

@app.post("/analyze-resume", dependencies=[Depends(require_internal_service)])
async def analyze_resume(file: UploadFile = File(...)):
    filename = Path(file.filename or "").name
    extension = Path(filename).suffix.lower()
    if extension not in {".pdf", ".docx"}:
        raise HTTPException(status_code=400, detail="Only PDF and DOCX resumes are supported")
    content = await file.read(MAX_RESUME_SIZE + 1)
    if not content:
        raise HTTPException(status_code=400, detail="Uploaded file is empty")
    if len(content) > MAX_RESUME_SIZE:
        raise HTTPException(status_code=413, detail="Resume must not exceed 5 MB")
    if extension == ".pdf" and not content.startswith(b"%PDF-"):
        raise HTTPException(status_code=400, detail="Invalid PDF file")
    if extension == ".docx": validate_docx(content)
    temp_path = None
    try:
        with tempfile.NamedTemporaryFile(delete=False, suffix=extension) as tmp:
            tmp.write(content); temp_path = tmp.name
        result = extract_resume_text(temp_path)
        result["filename"] = filename
        return {"success": True, "message": "Resume text extracted successfully", "data": result}
    except HTTPException: raise
    except ValueError:
        raise HTTPException(status_code=422, detail="The document could not be processed")
    except Exception:
        raise HTTPException(status_code=422, detail="Resume analysis failed")
    finally:
        if temp_path and os.path.exists(temp_path): os.remove(temp_path)
        await file.close()

@app.post("/analyze-certificate", dependencies=[Depends(require_internal_service)])
async def analyze_certificate(file: UploadFile = File(...)):
    filename = Path(file.filename or "").name
    extension = Path(filename).suffix.lower()
    if extension not in {".pdf", ".png", ".jpg", ".jpeg"}:
        raise HTTPException(status_code=400, detail="Only PDF, PNG, JPG and JPEG files are supported")
    content = await file.read(MAX_CERT_SIZE + 1)
    if not content: raise HTTPException(status_code=400, detail="Uploaded file is empty")
    if len(content) > MAX_CERT_SIZE: raise HTTPException(status_code=413, detail="Certificate must not exceed 10 MB")
    if extension == ".pdf" and not content.startswith(b"%PDF-"):
        raise HTTPException(status_code=400, detail="Invalid PDF file")
    if extension in {".png", ".jpg", ".jpeg"}:
        try:
            with Image.open(io.BytesIO(content)) as img: img.verify()
        except Exception:
            raise HTTPException(status_code=400, detail="Invalid image file")
    temp_path = None
    try:
        with tempfile.NamedTemporaryFile(delete=False, suffix=extension) as tmp:
            tmp.write(content); temp_path = tmp.name
        result = extract_certificate_text(temp_path)
        result["filename"] = filename
        return {"success": True, "message": "Certificate text extracted successfully", "data": result}
    except HTTPException: raise
    except Exception:
        raise HTTPException(status_code=422, detail="Certificate OCR failed")
    finally:
        if temp_path and os.path.exists(temp_path): os.remove(temp_path)
        await file.close()
