<?php
// AI Helper Functions for IELTS Question Paraphrasing

/**
 * Get active AI provider configuration from site_settings
 */
function getActiveAIProvider()
{
    global $conn;

    try {
        // Get active AI API key from settings
        $result = $conn->query("SELECT setting_value FROM site_settings WHERE setting_key = 'active_ai_api'");
        if ($result->num_rows === 0) {
            throw new Exception("No active AI API configured");
        }

        $active_key = $result->fetch_assoc()['setting_value'];

        // Get the configuration for active API
        $stmt = $conn->prepare("SELECT setting_value FROM site_settings WHERE setting_key = ?");
        $stmt->bind_param("s", $active_key);
        $stmt->execute();
        $config_result = $stmt->get_result();

        if ($config_result->num_rows === 0) {
            throw new Exception("Active AI API configuration not found");
        }

        $config = json_decode($config_result->fetch_assoc()['setting_value'], true);

        if (!$config || !isset($config['provider']) || !isset($config['api_key'])) {
            throw new Exception("Invalid AI configuration");
        }

        return $config;

    } catch (Exception $e) {
        error_log("AI Provider Error: " . $e->getMessage());
        return null;
    }
}

/**
 * Call AI API with prompt
 */
function callAI($prompt, $config, $max_tokens = 2000)
{
    $provider = $config['provider'] ?? '';
    $api_key = $config['api_key'] ?? '';
    $model = $config['llm'] ?? '';
    $base_url = $config['base_url'] ?? '';

    switch (strtolower($provider)) {
        case 'groq':
            return callGroqAPI($prompt, $api_key, $model, $max_tokens);
        case 'openai':
            return callOpenAIAPI($prompt, $api_key, $model, $max_tokens);
        case 'gemini':
            return callGeminiAPI($prompt, $api_key, $model, $max_tokens);
        case 'openrouter':
            return callOpenRouterAPI($prompt, $api_key, $model, $max_tokens);
        case 'custom':
            return callCustomAPI($prompt, $api_key, $model, $max_tokens, $base_url);
        default:
            throw new Exception("Unsupported AI provider: " . $provider);
    }
}

/**
 * Call Custom AI API (OpenAI Compatible)
 */
function callCustomAPI($prompt, $api_key, $model, $max_tokens, $base_url)
{
    if (empty($base_url)) {
        throw new Exception("Base URL is required for custom provider");
    }

    // Ensure URL ends with v1/chat/completions if not provided
    if (!strpos($base_url, '/chat/completions')) {
        $url = rtrim($base_url, '/') . '/v1/chat/completions';
    } else {
        $url = $base_url;
    }

    $data = [
        'model' => $model ?: 'gpt-3.5-turbo',
        'messages' => [
            ['role' => 'user', 'content' => $prompt]
        ],
        'max_tokens' => $max_tokens,
        'temperature' => 0.7
    ];

    $response = makeHttpRequest($url, $api_key, $data);

    if (isset($response['choices'][0]['message']['content'])) {
        return $response['choices'][0]['message']['content'];
    }

    throw new Exception("Invalid Custom API response");
}

/**
 * Call Groq API
 */
function callGroqAPI($prompt, $api_key, $model, $max_tokens)
{
    $url = "https://api.groq.com/openai/v1/chat/completions";

    // Force override decommissioned model
    if ($model === 'llama3-70b-8192') {
        $model = 'llama-3.3-70b-versatile';
    }

    $data = [
        'model' => $model ?: 'llama-3.3-70b-versatile',
        'messages' => [
            ['role' => 'user', 'content' => $prompt]
        ],
        'max_tokens' => $max_tokens,
        'temperature' => 0.7
    ];

    $response = makeHttpRequest($url, $api_key, $data);

    if (isset($response['choices'][0]['message']['content'])) {
        return $response['choices'][0]['message']['content'];
    }

    throw new Exception("Invalid Groq API response");
}

/**
 * Call OpenAI API
 */
function callOpenAIAPI($prompt, $api_key, $model, $max_tokens)
{
    $url = "https://api.openai.com/v1/chat/completions";

    $data = [
        'model' => $model ?: 'gpt-3.5-turbo',
        'messages' => [
            ['role' => 'user', 'content' => $prompt]
        ],
        'max_tokens' => $max_tokens,
        'temperature' => 0.7
    ];

    $response = makeHttpRequest($url, $api_key, $data);

    if (isset($response['choices'][0]['message']['content'])) {
        return $response['choices'][0]['message']['content'];
    }

    throw new Exception("Invalid OpenAI API response");
}

/**
 * Call Gemini API
 */
function callGeminiAPI($prompt, $api_key, $model, $max_tokens)
{
    $model_name = $model ?: 'gemini-pro';
    $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model_name}:generateContent?key={$api_key}";

    $data = [
        'contents' => [
            ['parts' => [['text' => $prompt]]]
        ],
        'generationConfig' => [
            'maxOutputTokens' => $max_tokens,
            'temperature' => 0.7
        ]
    ];

    $response = makeHttpRequest($url, '', $data, false); // Gemini uses key in URL

    if (isset($response['candidates'][0]['content']['parts'][0]['text'])) {
        return $response['candidates'][0]['content']['parts'][0]['text'];
    }

    throw new Exception("Invalid Gemini API response");
}

/**
 * Call OpenRouter API
 */
function callOpenRouterAPI($prompt, $api_key, $model, $max_tokens)
{
    $url = "https://openrouter.ai/api/v1/chat/completions";

    // OpenRouter requires a model, default to a reliable free model
    $default_model = 'meta-llama/llama-3.1-8b-instruct:free';

    $data = [
        'model' => $model ?: $default_model,
        'messages' => [
            ['role' => 'user', 'content' => $prompt]
        ],
        'max_tokens' => $max_tokens,
        'temperature' => 0.7
    ];

    // OpenRouter uses custom headers
    $response = makeHttpRequestWithHeaders($url, $api_key, $data, [
        'HTTP-Referer' => 'https://ielts-practice.app',
        'X-Title' => 'IELTS Academic Question Generator'
    ]);

    if (isset($response['choices'][0]['message']['content'])) {
        return $response['choices'][0]['message']['content'];
    }

    throw new Exception("Invalid OpenRouter API response");
}

/**
 * Make HTTP request to API with custom headers
 */
function makeHttpRequestWithHeaders($url, $api_key, $data, $custom_headers = [])
{
    $ch = curl_init($url);

    $headers = ['Content-Type: application/json'];
    if ($api_key) {
        $headers[] = "Authorization: Bearer {$api_key}";
    }

    // Add custom headers
    foreach ($custom_headers as $key => $value) {
        $headers[] = "{$key}: {$value}";
    }

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 60
    ]);

    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        throw new Exception("CURL Error: " . $error);
    }

    if ($http_code !== 200) {
        error_log("API Error Response: " . $response);
        throw new Exception("HTTP Error: " . $http_code . " - " . $response);
    }

    $decoded = json_decode($response, true);
    if (!$decoded) {
        throw new Exception("Failed to decode API response");
    }

    return $decoded;
}

/**
 * Make HTTP request to API (legacy function for backward compatibility)
 */
function makeHttpRequest($url, $api_key, $data, $use_auth_header = true)
{
    $ch = curl_init($url);

    $headers = ['Content-Type: application/json'];
    if ($use_auth_header && $api_key) {
        $headers[] = "Authorization: Bearer {$api_key}";
    }

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 60
    ]);

    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        throw new Exception("CURL Error: " . $error);
    }

    if ($http_code !== 200) {
        error_log("API Error Response: " . $response);
        throw new Exception("API returned status code: " . $http_code);
    }

    $decoded = json_decode($response, true);
    if (!$decoded) {
        throw new Exception("Failed to decode API response");
    }

    return $decoded;
}

/**
 * Paraphrase a single IELTS question
 */
function paraphraseQuestion($question_data, $variations = 2, $difficulty = 'same')
{
    $config = getActiveAIProvider();
    if (!$config) {
        throw new Exception("AI provider not configured");
    }

    $difficulty_instruction = '';
    switch ($difficulty) {
        case 'easier':
            $difficulty_instruction = 'Make the paraphrased versions slightly easier to understand.';
            break;
        case 'harder':
            $difficulty_instruction = 'Make the paraphrased versions slightly more challenging.';
            break;
        default:
            $difficulty_instruction = 'Maintain the same difficulty level.';
    }

    $prompt = buildParaphrasePrompt($question_data, $variations, $difficulty_instruction);

    try {
        $response = callAI($prompt, $config);
        return parseParaphraseResponse($response, $question_data);
    } catch (Exception $e) {
        error_log("Paraphrase Error: " . $e->getMessage());
        throw $e;
    }
}

/**
 * Build paraphrase prompt for AI
 */
function buildParaphrasePrompt($q, $variations, $difficulty_instruction)
{
    $prompt = <<<PROMPT
You are a IELTS question generator expert. Your task is to paraphrase the following IELTS question while maintaining its educational value and correctness.

Original Question:
{$q['question']}

Options:
A) {$q['option_a']}
B) {$q['option_b']}
C) {$q['option_c']}
D) {$q['option_d']}

Correct Answer: {$q['correct_answer']}

Requirements:
1. Generate exactly {$variations} paraphrased version(s)
2. {$difficulty_instruction}
3. Keep the same correct answer logic
4. Use similar academic vocabulary
5. Maintain professional IELTS style
6. Ensure all options remain plausible

Return ONLY a JSON array in this exact format:
[
  {
    "question": "paraphrased question text",
    "option_a": "paraphrased option A",
    "option_b": "paraphrased option B",
    "option_c": "paraphrased option C",
    "option_d": "paraphrased option D",
    "correct_answer": "{$q['correct_answer']}"
  }
]

Return ONLY the JSON array, no explanations.
PROMPT;

    return $prompt;
}

/**
 * Parse AI response and extract paraphrased questions
 */
function parseParaphraseResponse($response, $original)
{
    // Try to extract JSON from response
    $json_start = strpos($response, '[');
    $json_end = strrpos($response, ']');

    if ($json_start === false || $json_end === false) {
        throw new Exception("No JSON array found in AI response");
    }

    $json_str = substr($response, $json_start, $json_end - $json_start + 1);
    $parsed = json_decode($json_str, true);

    if (!$parsed || !is_array($parsed)) {
        throw new Exception("Failed to parse AI response as JSON");
    }

    // Validate each paraphrased question
    $validated = [];
    foreach ($parsed as $q) {
        if (
            isset($q['question']) && isset($q['option_a']) && isset($q['option_b'])
            && isset($q['option_c']) && isset($q['option_d']) && isset($q['correct_answer'])
        ) {
            $validated[] = $q;
        }
    }

    if (empty($validated)) {
        throw new Exception("No valid paraphrased questions in AI response");
    }

    return $validated;
}

/**
 * Paraphrase multiple questions in batch
 */
function paraphraseQuestionsBatch($questions, $variations = 2, $difficulty = 'same')
{
    $all_paraphrased = [];

    foreach ($questions as $index => $question) {
        try {
            // Skip if question has an error
            if (isset($question['error'])) {
                $all_paraphrased[] = $question;
                continue;
            }

            $paraphrased = paraphraseQuestion($question, $variations, $difficulty);

            // Add original + paraphrased versions
            $all_paraphrased[] = $question; // Keep original
            foreach ($paraphrased as $p) {
                $all_paraphrased[] = $p;
            }

            // Small delay to avoid rate limits
            if ($index < count($questions) - 1) {
                usleep(500000); // 0.5 second delay
            }

        } catch (Exception $e) {
            error_log("Failed to paraphrase question {$index}: " . $e->getMessage());
            // Keep original on error
            $all_paraphrased[] = $question;
        }
    }

    return $all_paraphrased;
}

/**
 * Parse a JSON object from an AI response (strips code fences, extracts first {...}).
 * Returns an associative array or null.
 */
function parseIeltsAIJsonObject($raw)
{
    if (!is_string($raw)) {
        return null;
    }
    $s = trim($raw);
    if ($s === '') {
        return null;
    }
    // Strip markdown code fences
    $s = preg_replace('/^```(?:json)?\s*/i', '', $s);
    $s = preg_replace('/\s*```$/', '', $s);
    $s = trim($s);

    $start = strpos($s, '{');
    $end = strrpos($s, '}');
    if ($start === false || $end === false || $end <= $start) {
        return null;
    }
    $json = substr($s, $start, $end - $start + 1);
    $decoded = json_decode($json, true);
    if (!is_array($decoded)) {
        return null;
    }
    return $decoded;
}

/**
 * Validate and clamp a band number to 0-9. Returns float or null when invalid.
 */
function normalizeIeltsAIBandValue($value)
{
    if (!is_numeric($value)) {
        return null;
    }
    $num = (float)$value;
    if (is_nan($num) || is_infinite($num)) {
        return null;
    }
    if ($num < 0) {
        $num = 0.0;
    } elseif ($num > 9) {
        $num = 9.0;
    }
    return round($num, 1);
}

/**
 * Score an IELTS Writing response with the configured AI provider.
 * Returns an array of criterion scores + feedback, or null on failure.
 */
function scoreIeltsWritingWithAI($prompt_text, $response_text, $task_number)
{
    try {
        $prompt_text = trim((string)$prompt_text);
        $response_text = trim((string)$response_text);
        $task_number = (int)$task_number;

        if ($response_text === '') {
            return null;
        }

        $config = getActiveAIProvider();
        if (!$config) {
            return null;
        }

        $prompt = <<<PROMPT
You are a certified IELTS Writing examiner. Assess the candidate's response using the official IELTS Writing band descriptors (band scores 0-9, in 0.5 increments).

Task number: {$task_number}

Task prompt:
{$prompt_text}

Candidate response:
{$response_text}

Evaluate these criteria:
- task_achievement: Task Achievement / Task Response (TA/TR)
- coherence_cohesion: Coherence and Cohesion (CC)
- lexical_resource: Lexical Resource (LR)
- grammatical_range: Grammatical Range and Accuracy (GRA)
- band_score: overall Writing band (average of the four criteria, rounded to the nearest 0.5)
- feedback: constructive, specific feedback for the candidate in at most 200 words.

Return ONLY a valid JSON object with exactly these keys:
{"task_achievement": 0, "coherence_cohesion": 0, "lexical_resource": 0, "grammatical_range": 0, "band_score": 0, "feedback": "..."}

All numeric values must be between 0 and 9. Do not include markdown or any text outside the JSON object.
PROMPT;

        $raw = callAI($prompt, $config, 1200);
        $data = parseIeltsAIJsonObject($raw);
        if ($data === null) {
            error_log('scoreIeltsWritingWithAI: failed to parse AI JSON');
            return null;
        }

        $ta = normalizeIeltsAIBandValue($data['task_achievement'] ?? null);
        $cc = normalizeIeltsAIBandValue($data['coherence_cohesion'] ?? null);
        $lr = normalizeIeltsAIBandValue($data['lexical_resource'] ?? null);
        $gra = normalizeIeltsAIBandValue($data['grammatical_range'] ?? null);
        $band = normalizeIeltsAIBandValue($data['band_score'] ?? null);

        if ($ta === null || $cc === null || $lr === null || $gra === null || $band === null) {
            error_log('scoreIeltsWritingWithAI: invalid criterion values in AI response');
            return null;
        }

        $feedback = isset($data['feedback']) && is_string($data['feedback']) ? trim($data['feedback']) : '';

        return [
            'task_achievement' => $ta,
            'coherence_cohesion' => $cc,
            'lexical_resource' => $lr,
            'grammatical_range' => $gra,
            'band_score' => $band,
            'feedback' => $feedback,
        ];
    } catch (Throwable $e) {
        error_log('scoreIeltsWritingWithAI failed: ' . $e->getMessage());
        return null;
    }
}

/**
 * Score an IELTS Speaking response (text transcript) with the configured AI provider.
 * Returns an array of criterion scores + feedback, or null on failure/empty transcript.
 */
function scoreIeltsSpeakingWithAI($prompt_text, $response_text, $part_number)
{
    try {
        $prompt_text = trim((string)$prompt_text);
        $response_text = trim((string)$response_text);
        $part_number = (int)$part_number;

        if ($response_text === '') {
            return null;
        }

        $config = getActiveAIProvider();
        if (!$config) {
            return null;
        }

        $prompt = <<<PROMPT
You are a certified IELTS Speaking examiner. Assess the candidate's response transcript using the official IELTS Speaking band descriptors (band scores 0-9, in 0.5 increments).

Part number: {$part_number}

Speaking prompt:
{$prompt_text}

Candidate response (transcript):
{$response_text}

Evaluate these criteria:
- fluency_coherence: Fluency and Coherence (FC)
- lexical_resource: Lexical Resource (LR)
- grammatical_range: Grammatical Range and Accuracy (GRA)
- pronunciation: Pronunciation (inferred from the transcript; state the limitation in feedback if only text is available)
- band_score: overall Speaking band (average of the four criteria, rounded to the nearest 0.5)
- feedback: constructive, specific feedback for the candidate in at most 200 words.

Return ONLY a valid JSON object with exactly these keys:
{"fluency_coherence": 0, "lexical_resource": 0, "grammatical_range": 0, "pronunciation": 0, "band_score": 0, "feedback": "..."}

All numeric values must be between 0 and 9. Do not include markdown or any text outside the JSON object.
PROMPT;

        $raw = callAI($prompt, $config, 1200);
        $data = parseIeltsAIJsonObject($raw);
        if ($data === null) {
            error_log('scoreIeltsSpeakingWithAI: failed to parse AI JSON');
            return null;
        }

        $fc = normalizeIeltsAIBandValue($data['fluency_coherence'] ?? null);
        $lr = normalizeIeltsAIBandValue($data['lexical_resource'] ?? null);
        $gra = normalizeIeltsAIBandValue($data['grammatical_range'] ?? null);
        $pron = normalizeIeltsAIBandValue($data['pronunciation'] ?? null);
        $band = normalizeIeltsAIBandValue($data['band_score'] ?? null);

        if ($fc === null || $lr === null || $gra === null || $pron === null || $band === null) {
            error_log('scoreIeltsSpeakingWithAI: invalid criterion values in AI response');
            return null;
        }

        $feedback = isset($data['feedback']) && is_string($data['feedback']) ? trim($data['feedback']) : '';

        return [
            'fluency_coherence' => $fc,
            'lexical_resource' => $lr,
            'grammatical_range' => $gra,
            'pronunciation' => $pron,
            'band_score' => $band,
            'feedback' => $feedback,
        ];
    } catch (Throwable $e) {
        error_log('scoreIeltsSpeakingWithAI failed: ' . $e->getMessage());
        return null;
    }
}
?>