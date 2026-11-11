
from resume_parser import extract_resume_text

resume_path = "test_files/sample_resume.docx"

result = extract_resume_text(resume_path)

print("RESUME EXTRACTION SUCCESSFUL")
print("Filename:", result["filename"])
print("File type:", result["file_type"])
print("Character count:", result["character_count"])

print("\nEXTRACTED RESUME TEXT:")
print(result["text"])
