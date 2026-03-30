-- ============================================================
-- IELTS Platform Database Migration
-- Transforms TOEFL ITP schema to IELTS Academic
-- Run this AFTER backing up your existing database
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================
-- 1. IELTS LISTENING TABLES
-- 4 Parts, 40 questions total
-- Part 1: Everyday social conversation (2 speakers)
-- Part 2: Everyday social monologue
-- Part 3: Educational/training conversation (up to 4 speakers)
-- Part 4: Academic monologue/lecture
-- ============================================================

CREATE TABLE IF NOT EXISTS ielts_audio (
    id INT AUTO_INCREMENT PRIMARY KEY,
    part_number TINYINT NOT NULL COMMENT '1-4',
    title VARCHAR(255) NOT NULL DEFAULT '',
    audio_url VARCHAR(500) DEFAULT NULL,
    transcript TEXT,
    duration_seconds INT DEFAULT 0,
    context_description TEXT COMMENT 'Description of the situation/context',
    speaker_count TINYINT DEFAULT 1,
    status ENUM('active','draft','archived') DEFAULT 'active',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_part (part_number),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ielts_listening_questions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    audio_id INT NOT NULL,
    question_type ENUM(
        'multiple_choice',
        'matching',
        'plan_map_diagram',
        'form_completion',
        'note_completion',
        'table_completion',
        'flow_chart_completion',
        'summary_completion',
        'sentence_completion',
        'short_answer'
    ) NOT NULL DEFAULT 'multiple_choice',
    question_number INT DEFAULT NULL COMMENT 'Position within section (1-40)',
    question_text TEXT NOT NULL,
    option_a VARCHAR(500) DEFAULT NULL,
    option_b VARCHAR(500) DEFAULT NULL,
    option_c VARCHAR(500) DEFAULT NULL,
    option_d VARCHAR(500) DEFAULT NULL,
    correct_answer VARCHAR(500) NOT NULL COMMENT 'For fill-in types: exact text answer',
    explanation TEXT,
    difficulty ENUM('easy','medium','hard') DEFAULT 'medium',
    question_tag VARCHAR(100) DEFAULT NULL COMMENT 'Skill tag for analytics',
    status ENUM('active','draft','archived') DEFAULT 'active',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (audio_id) REFERENCES ielts_audio(id) ON DELETE CASCADE,
    INDEX idx_audio (audio_id),
    INDEX idx_type (question_type),
    INDEX idx_difficulty (difficulty)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 2. IELTS READING TABLES
-- 3 Passages, 40 questions total
-- Academic: books, journals, magazines, newspapers
-- ============================================================

CREATE TABLE IF NOT EXISTS ielts_passages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    passage_number TINYINT NOT NULL COMMENT '1-3 (difficulty progression)',
    title VARCHAR(255) NOT NULL DEFAULT '',
    content TEXT NOT NULL,
    source VARCHAR(255) DEFAULT NULL,
    topic_category VARCHAR(100) DEFAULT NULL COMMENT 'e.g. Science, History, Social',
    word_count INT DEFAULT 0,
    difficulty ENUM('easy','medium','hard') DEFAULT 'medium',
    test_type ENUM('academic','general') DEFAULT 'academic',
    status ENUM('active','draft','archived') DEFAULT 'active',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_passage_num (passage_number),
    INDEX idx_difficulty (difficulty),
    INDEX idx_type (test_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ielts_reading_questions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    passage_id INT NOT NULL,
    question_type ENUM(
        'multiple_choice',
        'true_false_not_given',
        'yes_no_not_given',
        'matching_information',
        'matching_headings',
        'matching_features',
        'matching_sentence_endings',
        'sentence_completion',
        'summary_completion',
        'note_completion',
        'table_completion',
        'flow_chart_completion',
        'diagram_label',
        'short_answer'
    ) NOT NULL DEFAULT 'multiple_choice',
    question_number INT DEFAULT NULL,
    question_text TEXT NOT NULL,
    option_a VARCHAR(500) DEFAULT NULL,
    option_b VARCHAR(500) DEFAULT NULL,
    option_c VARCHAR(500) DEFAULT NULL,
    option_d VARCHAR(500) DEFAULT NULL,
    correct_answer VARCHAR(500) NOT NULL,
    explanation TEXT,
    difficulty ENUM('easy','medium','hard') DEFAULT 'medium',
    question_tag VARCHAR(100) DEFAULT NULL,
    status ENUM('active','draft','archived') DEFAULT 'active',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (passage_id) REFERENCES ielts_passages(id) ON DELETE CASCADE,
    INDEX idx_passage (passage_id),
    INDEX idx_type (question_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 3. IELTS WRITING TABLES
-- Task 1: Describe a graph/chart/diagram (150+ words)
-- Task 2: Argumentative essay (250+ words)
-- ============================================================

CREATE TABLE IF NOT EXISTS ielts_writing_prompts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    task_number TINYINT NOT NULL COMMENT '1 or 2',
    prompt_text TEXT NOT NULL,
    image_url VARCHAR(500) DEFAULT NULL COMMENT 'Task 1: graph/chart/diagram image path',
    image_description TEXT COMMENT 'Alt text / description of the visual',
    topic_category VARCHAR(100) DEFAULT NULL,
    model_answer TEXT COMMENT 'Band 9 sample answer',
    band_7_sample TEXT COMMENT 'Band 7 sample for comparison',
    key_vocabulary TEXT COMMENT 'JSON array of useful vocabulary',
    assessment_criteria TEXT COMMENT 'JSON: specific marking criteria',
    min_words INT DEFAULT 150,
    difficulty ENUM('easy','medium','hard') DEFAULT 'medium',
    test_type ENUM('academic','general') DEFAULT 'academic',
    status ENUM('active','draft','archived') DEFAULT 'active',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_task (task_number),
    INDEX idx_type (test_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ielts_writing_responses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    test_session VARCHAR(100) NOT NULL,
    prompt_id INT NOT NULL,
    task_number TINYINT NOT NULL,
    response_text TEXT NOT NULL,
    word_count INT DEFAULT 0,
    band_score DECIMAL(2,1) DEFAULT NULL,
    task_achievement DECIMAL(2,1) DEFAULT NULL COMMENT 'TA/TR criterion',
    coherence_cohesion DECIMAL(2,1) DEFAULT NULL COMMENT 'CC criterion',
    lexical_resource DECIMAL(2,1) DEFAULT NULL COMMENT 'LR criterion',
    grammatical_range DECIMAL(2,1) DEFAULT NULL COMMENT 'GRA criterion',
    ai_feedback TEXT COMMENT 'AI-generated feedback',
    submitted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (prompt_id) REFERENCES ielts_writing_prompts(id),
    INDEX idx_user (user_id),
    INDEX idx_session (test_session)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 4. IELTS SPEAKING TABLES
-- Part 1: Introduction & interview (4-5 min)
-- Part 2: Long turn / cue card (3-4 min)
-- Part 3: Two-way discussion (4-5 min)
-- ============================================================

CREATE TABLE IF NOT EXISTS ielts_speaking_prompts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    part_number TINYINT NOT NULL COMMENT '1-3',
    topic VARCHAR(255) NOT NULL,
    prompt_text TEXT NOT NULL,
    follow_up_questions TEXT COMMENT 'JSON array of follow-up Qs (Part 1 & 3)',
    cue_card_points TEXT COMMENT 'JSON array of bullet points (Part 2)',
    preparation_time INT DEFAULT 60 COMMENT 'Seconds for Part 2 prep',
    speaking_time INT DEFAULT 120 COMMENT 'Seconds for response',
    model_answer TEXT,
    key_phrases TEXT COMMENT 'JSON array of useful phrases',
    difficulty ENUM('easy','medium','hard') DEFAULT 'medium',
    status ENUM('active','draft','archived') DEFAULT 'active',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_part (part_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ielts_speaking_responses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    test_session VARCHAR(100) NOT NULL,
    prompt_id INT NOT NULL,
    part_number TINYINT NOT NULL,
    response_text TEXT COMMENT 'Text transcription of response',
    band_score DECIMAL(2,1) DEFAULT NULL,
    fluency_coherence DECIMAL(2,1) DEFAULT NULL,
    lexical_resource DECIMAL(2,1) DEFAULT NULL,
    grammatical_range DECIMAL(2,1) DEFAULT NULL,
    pronunciation DECIMAL(2,1) DEFAULT NULL,
    ai_feedback TEXT,
    submitted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (prompt_id) REFERENCES ielts_speaking_prompts(id),
    INDEX idx_user (user_id),
    INDEX idx_session (test_session)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 5. UPDATE EXISTING TABLES FOR IELTS
-- ============================================================

-- Add band score columns to test_results
ALTER TABLE test_results 
    ADD COLUMN IF NOT EXISTS listening_band DECIMAL(2,1) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS reading_band DECIMAL(2,1) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS writing_band DECIMAL(2,1) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS speaking_band DECIMAL(2,1) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS overall_band DECIMAL(2,1) DEFAULT NULL;

-- Update test_sessions to support IELTS sections
ALTER TABLE test_sessions 
    MODIFY COLUMN current_section VARCHAR(20) DEFAULT 'listening';

-- Update site_settings with IELTS defaults
INSERT INTO site_settings (setting_key, setting_value) VALUES 
    ('website_title', 'IELTS Academic Practice')
ON DUPLICATE KEY UPDATE setting_value = 'IELTS Academic Practice';

INSERT INTO site_settings (setting_key, setting_value) VALUES 
    ('theme_primary', '#C8102E')
ON DUPLICATE KEY UPDATE setting_value = '#C8102E';

INSERT INTO site_settings (setting_key, setting_value) VALUES 
    ('theme_primary_hover', '#A50D24')
ON DUPLICATE KEY UPDATE setting_value = '#A50D24';

INSERT INTO site_settings (setting_key, setting_value) VALUES 
    ('theme_primary_dark', '#1B365D')
ON DUPLICATE KEY UPDATE setting_value = '#1B365D';

INSERT INTO site_settings (setting_key, setting_value) VALUES 
    ('theme_hero_start', '#1B365D')
ON DUPLICATE KEY UPDATE setting_value = '#1B365D';

INSERT INTO site_settings (setting_key, setting_value) VALUES 
    ('theme_hero_end', '#C8102E')
ON DUPLICATE KEY UPDATE setting_value = '#C8102E';

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- SEED DATA: Sample IELTS content for testing
-- ============================================================

-- Sample Listening Audio (Part 1)
INSERT INTO ielts_audio (part_number, title, context_description, speaker_count) VALUES
(1, 'Hotel Reservation', 'A conversation between a hotel receptionist and a guest making a reservation.', 2),
(1, 'Library Registration', 'A student registering at a university library for the first time.', 2),
(2, 'City Tour Information', 'A tour guide giving information about city bus tours available.', 1),
(3, 'Research Project Discussion', 'Two university students discussing their research project plan.', 2),
(4, 'Marine Biology Lecture', 'A university lecture on the impact of climate change on coral reefs.', 1);

-- Sample Listening Questions
INSERT INTO ielts_listening_questions (audio_id, question_type, question_number, question_text, option_a, option_b, option_c, correct_answer, difficulty) VALUES
(1, 'form_completion', 1, 'Guest name: ___', NULL, NULL, NULL, 'Johnson', 'easy'),
(1, 'form_completion', 2, 'Number of nights: ___', NULL, NULL, NULL, '3', 'easy'),
(1, 'multiple_choice', 3, 'What type of room does the guest prefer?', 'Single room', 'Double room', 'Suite', 'B', 'easy'),
(2, 'form_completion', 4, 'Student ID number: ___', NULL, NULL, NULL, 'ST4829', 'easy'),
(2, 'multiple_choice', 5, 'Which faculty is the student from?', 'Engineering', 'Medicine', 'Arts', 'A', 'medium');

-- Sample Reading Passage
INSERT INTO ielts_passages (passage_number, title, content, topic_category, word_count, difficulty) VALUES
(1, 'The History of Chocolate', 
'Chocolate has a long and complex history dating back thousands of years. The earliest evidence of cacao use comes from residues found in ancient Olmec pots dating to around 1900 BCE in what is now southern Mexico. The Olmecs, one of the earliest major civilizations in Mesoamerica, apparently used cacao to create a ceremonial drink.

The Maya, who flourished from about 250 to 900 CE, inherited the tradition of cacao consumption from the Olmecs and developed it further. For the Maya, cacao was not merely a food product but held deep spiritual significance. They believed the cacao tree belonged to the gods and that the pods were a gift from the divine. Cacao beans were used as currency, and a frothy chocolate drink made from roasted cacao beans was served at important ceremonies and celebrations.

When the Aztecs rose to power in the 14th and 15th centuries, they too prized cacao beans highly. The Aztec emperor Montezuma II reportedly drank vast quantities of a bitter chocolate drink called xocolatl, flavored with vanilla and chili peppers. Like the Maya before them, the Aztecs used cacao beans as currency - a turkey, for example, could be purchased for about 100 cacao beans.

The European encounter with chocolate began in 1519 when Spanish conquistador Hernán Cortés arrived in the Aztec capital of Tenochtitlán. Initially, the Spaniards found the bitter drink unpalatable. However, once they began adding sugar and honey to sweeten it, chocolate quickly became popular among the Spanish nobility. For nearly a century, Spain managed to keep chocolate a secret from the rest of Europe.

By the 17th century, chocolate had spread to other European countries and became a fashionable drink among the wealthy elite. Chocolate houses, similar to coffee houses, opened in London, Paris, and Amsterdam. The drink remained a luxury item due to the high cost of importing cacao beans from the Americas.

The Industrial Revolution brought significant changes to chocolate production. In 1828, Dutch chemist Coenraad van Houten invented the cocoa press, which could squeeze the fatty cocoa butter from roasted cacao beans. This innovation made it possible to produce cocoa powder, which could be mixed with liquids to create a smoother, more consistent drink. Van Houten also developed the process of treating cocoa with alkaline salts, known as "Dutching," which reduced the natural bitterness.

The next major breakthrough came in 1847 when Joseph Fry discovered that he could make a moldable chocolate paste by adding melted cocoa butter back into the cocoa powder and sugar. This led to the creation of the first modern chocolate bar. Shortly after, in 1875, Swiss chocolatier Daniel Peter invented milk chocolate by adding condensed milk to the chocolate mixture, a technique perfected with the help of his neighbor Henri Nestlé.

Today, chocolate is one of the most popular food products in the world, with global sales exceeding $130 billion annually. Despite its transformation from a bitter ceremonial drink to a sweet confection, the basic ingredient - cacao - remains essentially the same plant that the Olmecs first cultivated nearly 4,000 years ago.',
'History', 450, 'medium');

-- Sample Reading Questions
INSERT INTO ielts_reading_questions (passage_id, question_type, question_number, question_text, option_a, option_b, option_c, correct_answer, difficulty) VALUES
(1, 'true_false_not_given', 1, 'The Olmecs were the first civilization to use cacao.', NULL, NULL, NULL, 'NOT GIVEN', 'medium'),
(1, 'true_false_not_given', 2, 'The Maya used cacao beans as a form of money.', NULL, NULL, NULL, 'TRUE', 'easy'),
(1, 'true_false_not_given', 3, 'Montezuma preferred his chocolate drink with sugar.', NULL, NULL, NULL, 'FALSE', 'medium'),
(1, 'multiple_choice', 4, 'According to the passage, what was Coenraad van Houten''s main contribution?', 'He created the first chocolate bar', 'He invented the cocoa press', 'He discovered milk chocolate', 'B', 'medium'),
(1, 'sentence_completion', 5, 'The first modern chocolate bar was created by ___', NULL, NULL, NULL, 'Joseph Fry', 'easy');

-- Sample Writing Prompts
INSERT INTO ielts_writing_prompts (task_number, prompt_text, topic_category, min_words, difficulty) VALUES
(1, 'The bar chart below shows the percentage of households with internet access in five different countries between 2005 and 2020.\n\nSummarise the information by selecting and reporting the main features, and make comparisons where relevant.', 'Technology', 150, 'medium'),
(2, 'Some people believe that universities should focus on providing academic knowledge, while others think they should also teach practical skills for employment.\n\nDiscuss both views and give your own opinion.', 'Education', 250, 'medium');

-- Sample Speaking Prompts
INSERT INTO ielts_speaking_prompts (part_number, topic, prompt_text, follow_up_questions, cue_card_points) VALUES
(1, 'Hometown', 'Let''s talk about where you live.', '["Where is your hometown?","What do you like most about living there?","Has your hometown changed much in recent years?","Would you recommend your hometown to visitors?"]', NULL),
(2, 'A Book You Enjoyed', 'Describe a book you have read that you found particularly enjoyable.', NULL, '["What the book was called","What it was about","When you read it","Why you enjoyed it"]'),
(3, 'Reading Habits', 'Let''s discuss reading habits in society.', '["Do you think people read less nowadays than in the past?","What are the advantages of reading books rather than watching films?","How can schools encourage children to read more?","Do you think printed books will disappear in the future?"]', NULL);
-- Missing active_sessions table from login.php
CREATE TABLE IF NOT EXISTS `active_sessions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `session_id` varchar(255) NOT NULL,
  `device_fingerprint` varchar(255) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `user_agent` text NOT NULL,
  `last_activity` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_device` (`user_id`,`device_fingerprint`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Missing packages tables from user/index.php
CREATE TABLE IF NOT EXISTS packages (
    id VARCHAR(50) PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    difficulty VARCHAR(20) DEFAULT 'standard',
    tags VARCHAR(255),
    priority INT DEFAULT 0,
    status VARCHAR(20) DEFAULT 'active',
    price INT NOT NULL DEFAULT 0,
    price_label VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    max_retakes INT DEFAULT 0,
    expiry_days INT DEFAULT 0
);

CREATE TABLE IF NOT EXISTS user_packages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    package_id VARCHAR(50) NOT NULL,
    purchased_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NULL,
    status VARCHAR(20) DEFAULT 'active',
    UNIQUE KEY user_package (user_id, package_id)
);

