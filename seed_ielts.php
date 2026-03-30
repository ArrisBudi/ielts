<?php
require_once 'includes/config.php';

echo "Seeding IELTS Dummy Data...\n";

// 1. Listening Data (40 questions, 4 sections)
$conn->query("DELETE FROM ielts_listening_questions");
$conn->query("DELETE FROM ielts_audio");

for ($part = 1; $part <= 4; $part++) {
    // 1 audio per part
    $conn->query("INSERT INTO ielts_audio (part_number, audio_file, transcript) VALUES ($part, 'dummy.mp3', 'This is a dummy transcript for Part $part')");
    $audio_id = $conn->insert_id;
    
    // 10 questions per part
    for ($q = 1; $q <= 10; $q++) {
        $q_num = (($part - 1) * 10) + $q;
        $stmt = $conn->prepare("INSERT INTO ielts_listening_questions (audio_id, question_number, question_type, question_text, option_a, option_b, option_c, option_d, correct_answer) VALUES (?, ?, 'multiple_choice', ?, 'A', 'B', 'C', 'D', 'A')");
        $q_text = "Dummy Listening Question $q_num for Part $part";
        $stmt->bind_param("iis", $audio_id, $q_num, $q_text);
        $stmt->execute();
    }
}
echo "Listening Data seeded.\n";

// 2. Reading Data (40 questions, 3 passages)
$conn->query("DELETE FROM ielts_reading_questions");
$conn->query("DELETE FROM ielts_passages");

$q_num = 1;
for ($part = 1; $part <= 3; $part++) {
    $q_count = ($part == 3) ? 14 : 13; // 13 + 13 + 14 = 40
    
    $conn->query("INSERT INTO ielts_passages (passage_number, title, content) VALUES ($part, 'Dummy Passage $part', 'This is the dummy text for reading passage $part.')");
    $passage_id = $conn->insert_id;
    
    for ($q = 1; $q <= $q_count; $q++) {
        $stmt = $conn->prepare("INSERT INTO ielts_reading_questions (passage_id, question_number, question_type, question_text, option_a, option_b, option_c, correct_answer) VALUES (?, ?, 'multiple_choice', ?, 'True', 'False', 'Not Given', 'True')");
        $q_text = "Dummy Reading Question $q_num for Passage $part";
        $stmt->bind_param("iis", $passage_id, $q_num, $q_text);
        $stmt->execute();
        $q_num++;
    }
}
echo "Reading Data seeded.\n";

// 3. Writing Data
$conn->query("DELETE FROM ielts_writing_prompts");
$conn->query("INSERT INTO ielts_writing_prompts (task_number, prompt_text, topic_category, min_words) VALUES (1, 'The chart below shows dummy data. Summarize the information.', 'Data', 150)");
$conn->query("INSERT INTO ielts_writing_prompts (task_number, prompt_text, topic_category, min_words) VALUES (2, 'Some people think dummy data is good. Discuss both views.', 'Education', 250)");
echo "Writing Data seeded.\n";

// 4. Speaking Data
$conn->query("DELETE FROM ielts_speaking_prompts");
$conn->query("INSERT INTO ielts_speaking_prompts (part_number, topic, prompt_text, follow_up_questions) VALUES (1, 'Hometown', 'Let\'s talk about your hometown.', '[\"Where do you live?\", \"Do you like it?\"]')");
$conn->query("INSERT INTO ielts_speaking_prompts (part_number, topic, prompt_text, cue_card_points) VALUES (2, 'A book you enjoyed', 'Describe a book you enjoyed reading.', '[\"What it was\", \"Why you liked it\"]')");
$conn->query("INSERT INTO ielts_speaking_prompts (part_number, topic, prompt_text, follow_up_questions) VALUES (3, 'Literature', 'Let\'s discuss books in general.', '[\"Are physical books dying out?\", \"Why do people read?\"]')");
echo "Speaking Data seeded.\n";

echo "All complete!\n";
