ALTER TABLE assessment_attempts
ADD UNIQUE KEY uq_assessment_application
(assessment_id, application_id);