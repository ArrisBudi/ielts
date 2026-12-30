ALTER TABLE ielts_speaking_responses
    ADD COLUMN IF NOT EXISTS audio_path VARCHAR(255) NULL COMMENT 'Relative path to recorded speaking audio';
