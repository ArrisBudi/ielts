<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../includes/security.php';

// Soft CSRF check: reject only when a CSRF token is actually supplied.
$csrf_candidate = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (is_string($csrf_candidate) && $csrf_candidate !== '' && !csrf_verify($csrf_candidate)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$part_number = (int)($_POST['part_number'] ?? 1);
$topic = trim($_POST['topic'] ?? 'General');
$num_prompts = (int)($_POST['jumlah'] ?? 1);
$additional_prompt = trim($_POST['prompt'] ?? '');

$active_api = getSiteSetting('active_ai_api', '');
if (!$active_api) {
    echo json_encode(['success' => false, 'error' => 'No active AI API configured.']);
    exit;
}

$api_data = json_decode(getSiteSetting($active_api, ''), true);
$provider = $api_data['provider'] ?? '';
$api_key = $api_data['api_key'] ?? '';
$model = $api_data['llm'] ?? '';

if (empty($api_key) || empty($model)) {
    echo json_encode(['success' => false, 'error' => 'API key or model not configured.']);
    exit;
}

$system_prompt = "You are an expert IELTS Speaking examiner. Generate $num_prompts IELTS Academic Speaking Part $part_number task items for the topic: $topic.\n\n$additional_prompt\n\nRespond with a single valid JSON object. The object must contain an array \"prompts\". Each prompt object must have the following keys:\n- \"prompt_text\": \"The main question or cue card instruction...\"\n- \"follow_up_questions\": [\"Follow up question 1\", \"Follow up question 2\"]\n- \"cue_card_points\": [\"Point 1 to cover\", \"Point 2 to cover\"] (only fill this if it's Part 2, otherwise empty array)\n- \"model_answer\": \"A band 9 model answer/response...\"\n- \"topic\": \"$topic\"\nDo not include any text outside the JSON object.";

$user_prompt = "Topic: $topic\nTask: IELTS Speaking Part $part_number";

$response_data = [];
$error = '';

try {
    switch (strtolower($provider)) {
        case 'openai':
            $response_data = callOpenAI($api_key, $model, $system_prompt, $user_prompt);
            break;
        case 'gemini':
            $response_data = callGemini($api_key, $model, $system_prompt, $user_prompt);
            break;
        case 'groq':
            $response_data = callGroq($api_key, $model, $system_prompt, $user_prompt);
            break;
        case 'openrouter':
            $response_data = callOpenRouter($api_key, $model, $system_prompt, $user_prompt);
            break;
        default:
            throw new Exception("Unsupported API provider: {$provider}");
    }

    if (!$response_data['success']) {
        throw new Exception($response_data['error']);
    }

    $json_string = $response_data['data'];
    
    // Cleanup AI markdown formatting
    $json_string = preg_replace('/```json/i', '', $json_string);
    $json_string = preg_replace('/```/i', '', $json_string);
    $json_string = trim($json_string);

    $decoded_response = json_decode($json_string, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        $json_start = strpos($json_string, '{');
        $json_end = strrpos($json_string, '}');
        if ($json_start !== false && $json_end !== false) {
            $json_string = substr($json_string, $json_start, $json_end - $json_start + 1);
            $decoded_response = json_decode($json_string, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                 throw new Exception('Invalid JSON format in API response. Error: ' . json_last_error_msg());
            }
        } else {
            throw new Exception('Invalid JSON format in API response. Error: ' . json_last_error_msg());
        }
    }

    if (!isset($decoded_response['prompts']) || !is_array($decoded_response['prompts'])) {
        throw new Exception('The "prompts" key was not found or is not an array.');
    }

    echo json_encode(['success' => true, 'prompts' => $decoded_response['prompts']]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

// Helper functions
function makeCurlRequest($url, $data, $headers, $provider = 'openai', $retries = 3) {
    $attempt = 0;
    while ($attempt < $retries) {
        $attempt++;
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($data),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT => 'IELTS-App/1.0',
            CURLOPT_FOLLOWLOCATION => true,
        ]);
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);

        if ($curl_error) {
            if ($attempt < $retries) { sleep(2); continue; }
            return ['success' => false, 'error' => 'cURL Error: ' . $curl_error];
        }

        if ($http_code !== 200) {
            if ($attempt < $retries && in_array($http_code, [429, 500, 502, 503, 504])) { sleep(3); continue; }
            return ['success' => false, 'error' => "HTTP Error $http_code: " . substr($response, 0, 200)];
        }

        $decoded = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) return ['success' => false, 'error' => 'Invalid JSON response from API.'];

        $content = '';
        if ($provider === 'gemini') {
            $content = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';
        } else {
            $content = $decoded['choices'][0]['message']['content'] ?? '';
        }

        if (empty($content)) return ['success' => false, 'error' => 'Empty content in API response.'];
        return ['success' => true, 'data' => $content];
    }
    return ['success' => false, 'error' => 'Maximum retry attempts reached.'];
}

function callOpenAI($api_key, $model, $system_prompt, $user_prompt) {
    $url = 'https://api.openai.com/v1/chat/completions';
    $data = [
        'model' => $model,
        'messages' => [
            ['role' => 'system', 'content' => $system_prompt],
            ['role' => 'user', 'content' => $user_prompt]
        ],
        'response_format' => ['type' => 'json_object'],
        'temperature' => 0.7
    ];
    $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $api_key];
    return makeCurlRequest($url, $data, $headers);
}

function callGemini($api_key, $model, $system_prompt, $user_prompt) {
    $url = "https://generativelanguage.googleapis.com/v1beta/models/$model:generateContent?key=$api_key";
    $data = ['contents' => [['parts' => [['text' => $system_prompt . "\n\n" . $user_prompt]]]], 'generationConfig' => ['temperature' => 0.7, 'response_mime_type' => 'application/json']];
    $headers = ['Content-Type: application/json'];
    return makeCurlRequest($url, $data, $headers, 'gemini');
}

function callGroq($api_key, $model, $system_prompt, $user_prompt) {
    $url = 'https://api.groq.com/openai/v1/chat/completions';
    $data = [
        'model' => $model,
        'messages' => [
            ['role' => 'system', 'content' => $system_prompt],
            ['role' => 'user', 'content' => $user_prompt]
        ],
        'response_format' => ['type' => 'json_object'],
        'temperature' => 0.7
    ];
    $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $api_key];
    return makeCurlRequest($url, $data, $headers);
}

function callOpenRouter($api_key, $model, $system_prompt, $user_prompt) {
    $url = 'https://openrouter.ai/api/v1/chat/completions';
    $data = [
        'model' => $model,
        'messages' => [
            ['role' => 'system', 'content' => $system_prompt],
            ['role' => 'user', 'content' => $user_prompt]
        ],
        'response_format' => ['type' => 'json_object'],
        'temperature' => 0.7
    ];
    $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $api_key, 'HTTP-Referer: ' . ($_SERVER['HTTP_HOST'] ?? 'localhost'), 'X-Title: IELTS Generator'];
    return makeCurlRequest($url, $data, $headers);
}
