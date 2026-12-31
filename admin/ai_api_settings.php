<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/security.php';

$website_title = getWebsiteTitle();

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// Function to get setting value
function getSetting($key, $default = '')
{
    global $conn;
    $stmt = $conn->prepare("SELECT setting_value FROM site_settings WHERE setting_key = ?");
    $stmt->bind_param("s", $key);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        return $result->fetch_assoc()['setting_value'];
    }
    return $default;
}

// Function to save setting
function saveSetting($key, $value)
{
    global $conn;
    $stmt = $conn->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    $stmt->bind_param("ss", $key, $value);
    return $stmt->execute();
}

$error = '';
$success = '';

// Default configurations
$defaults = [
    'groq' => ['provider' => 'groq', 'api_key' => '', 'llm' => 'llama-3.3-70b-versatile'],
    'openai' => ['provider' => 'openai', 'api_key' => '', 'llm' => 'gpt-3.5-turbo'],
    'gemini' => ['provider' => 'gemini', 'api_key' => '', 'llm' => 'gemini-pro'],
    'openrouter' => ['provider' => 'openrouter', 'api_key' => '', 'llm' => 'meta-llama/llama-3.1-8b-instruct:free']
];

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!csrf_verify()) {
        $error = "Invalid security token. Please refresh the page and try again.";
    } else {
    $active_provider = $_POST['active_provider'] ?? 'groq';
    $allowed_providers = ['groq', 'openai', 'gemini', 'openrouter'];
    if (!in_array($active_provider, $allowed_providers, true)) {
        $active_provider = 'groq';
    }

    // Save Active Provider
    if (saveSetting('active_ai_api', 'ai_config_' . $active_provider)) {
        $success = "Settings updated successfully!";
    } else {
        $error = "Failed to update active provider.";
    }

    // Save provider configs; preserve stored API key when the field is submitted empty
    foreach ($allowed_providers as $provider) {
        $existingJson = getSetting('ai_config_' . $provider);
        $existing = $existingJson ? json_decode($existingJson, true) : null;
        if (!is_array($existing)) {
            $existing = $defaults[$provider];
        }
        $postedKey = trim($_POST[$provider . '_api_key'] ?? '');
        $apiKey = ($postedKey !== '') ? $postedKey : ($existing['api_key'] ?? '');
        $model = trim($_POST[$provider . '_model'] ?? ($existing['llm'] ?? $defaults[$provider]['llm']));

        $config = [
            'provider' => $provider,
            'api_key' => $apiKey,
            'llm' => $model,
        ];
        saveSetting('ai_config_' . $provider, json_encode($config));
    }
    }
}

// Get Current Settings
$active_api_key = getSetting('active_ai_api', 'ai_config_groq');
$active_provider = str_replace('ai_config_', '', $active_api_key);

$configs = [];
foreach (['groq', 'openai', 'gemini', 'openrouter'] as $p) {
    $json = getSetting('ai_config_' . $p);
    $configs[$p] = $json ? json_decode($json, true) : $defaults[$p];
}

// Provider metadata for display
$provider_meta = [
    'groq' => ['label' => 'Groq', 'desc' => 'Ultra-fast inference', 'icon' => 'fas fa-bolt', 'color' => '#f97316', 'bg' => '#fff7ed', 'badge' => 'Recommended'],
    'openai' => ['label' => 'OpenAI', 'desc' => 'GPT models', 'icon' => 'fas fa-brain', 'color' => '#10b981', 'bg' => '#ecfdf5', 'badge' => ''],
    'gemini' => ['label' => 'Google Gemini', 'desc' => 'Google AI', 'icon' => 'fas fa-gem', 'color' => '#3b82f6', 'bg' => '#eff6ff', 'badge' => ''],
    'openrouter' => ['label' => 'OpenRouter', 'desc' => 'Multi-provider', 'icon' => 'fas fa-route', 'color' => '#8b5cf6', 'bg' => '#f5f3ff', 'badge' => 'Free Tier']
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI API Settings - <?php echo htmlspecialchars($website_title); ?></title>
    <?php echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        /* Hallmark · pre-emit critique: P4 H5 E4 S4 R5 V4
         * genre: editorial operations board · theme: existing IELTS tokens (preserved)
         * responsive: verified target 320 / 375 / 414 / 768 / 1100
         */
        html, body { overflow-x: clip; }
        h1, h2, h3, h4, h5, h6 { font-style: normal; }
        body { background-color: var(--bg-body); font-family: var(--font-primary); }
        .main-content { margin-left: 16.66667%; padding: 2rem 2.25rem 2.75rem; min-height: 100vh; }
        @media (max-width: 768px) {
            .main-content { margin-left: 0; padding: 1rem; padding-top: 5rem; }
        }

        .ai-admin {
            --adm-surface: var(--bg-card);
            --adm-line: var(--border-color);
            --adm-line-soft: var(--border-light);
            --adm-ink: var(--gray-900);
            --adm-ink-2: var(--gray-600);
            --adm-muted: var(--gray-500);
            --adm-faint: var(--gray-400);
            --adm-accent: var(--ielts-primary-strong);
            --adm-accent-hover: var(--ielts-primary-strong-hover);
            --adm-on-accent: var(--bg-card);
            --adm-radius: var(--radius-lg);
            --adm-danger-bg: #FEF2F2;
            --adm-danger-ink: #B91C1C;
            --adm-success-bg: #ECFDF5;
            --adm-success-ink: #047857;
            --adm-warn-bg: #FFFBEB;
            --adm-warn-ink: #B45309;
            --adm-info-bg: #EFF6FF;
            --adm-info-ink: #1D4ED8;
            --prov-groq-ink: #F97316;
            --prov-groq-bg: #FFF7ED;
            --prov-openai-ink: #10B981;
            --prov-openai-bg: #ECFDF5;
            --prov-gemini-ink: #3B82F6;
            --prov-gemini-bg: #EFF6FF;
            --prov-openrouter-ink: #8B5CF6;
            --prov-openrouter-bg: #F5F3FF;
            max-width: 100%;
        }

        .ai-admin .adm-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 1.25rem; flex-wrap: wrap; margin-bottom: 1.4rem; }
        .ai-admin .adm-eyebrow { margin: 0 0 0.35rem; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--adm-accent); }
        .ai-admin .adm-title { margin: 0; font-family: var(--font-display); font-size: clamp(1.6rem, 2.8vw, 2rem); font-weight: 800; letter-spacing: -0.02em; line-height: 1.05; color: var(--adm-ink); }
        .ai-admin .adm-sub { margin: 0.5rem 0 0; color: var(--adm-muted); font-size: 0.9rem; }

        /* Content Card */
        .ai-admin .content-card {
            background: var(--adm-surface);
            border: 1px solid var(--adm-line);
            border-radius: var(--adm-radius);
            padding: 1.5rem;
            margin-bottom: 1.25rem;
            box-shadow: var(--shadow-xs);
        }

        .ai-admin .section-title {
            font-family: var(--font-display);
            font-size: 1.02rem;
            font-weight: 700;
            color: var(--adm-ink);
            margin: 0 0 1.15rem;
            padding-bottom: 0.85rem;
            border-bottom: 1px solid var(--adm-line-soft);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .ai-admin .section-title .icon-box {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.9rem;
            flex-shrink: 0;
        }
        .ai-admin .icon-box.icon-info { background: var(--adm-info-bg); color: var(--adm-info-ink); }
        .ai-admin .icon-box.icon-neutral { background: var(--gray-100); color: var(--adm-muted); }

        /* Provider Cards */
        .ai-admin .provider-card {
            border: 2px solid var(--adm-line);
            border-radius: 12px;
            padding: 1.25rem;
            cursor: pointer;
            transition: border-color 0.15s var(--ease-out), background 0.15s var(--ease-out);
            background: var(--adm-surface);
            position: relative;
        }
        .ai-admin .provider-card:hover {
            border-color: var(--gray-300);
            background: var(--gray-50);
        }
        .ai-admin .provider-card.active {
            border-color: var(--adm-accent);
            background: var(--ielts-primary-subtle);
            box-shadow: 0 0 0 3px var(--ielts-primary-subtle);
        }
        .ai-admin .provider-card .provider-icon {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            margin-bottom: 0.75rem;
        }
        .ai-admin .provider-card .provider-name {
            font-size: 0.9rem;
            font-weight: 700;
            color: var(--adm-ink);
            margin-bottom: 0.15rem;
        }
        .ai-admin .provider-card .provider-desc {
            font-size: 0.72rem;
            color: var(--adm-faint);
        }
        .ai-admin .provider-card .check-icon {
            position: absolute;
            top: 0.75rem;
            right: 0.75rem;
            width: 22px;
            height: 22px;
            border-radius: 50%;
            background: var(--adm-accent);
            color: var(--adm-on-accent);
            display: none;
            align-items: center;
            justify-content: center;
            font-size: 0.65rem;
        }
        .ai-admin .provider-card.active .check-icon { display: flex; }
        .ai-admin .provider-card .badge-tag {
            font-size: 0.62rem;
            font-weight: 700;
            padding: 0.15rem 0.5rem;
            border-radius: 6px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            display: inline-block;
            margin-top: 0.5rem;
        }
        .ai-admin .prov-groq { background: var(--prov-groq-bg); color: var(--prov-groq-ink); }
        .ai-admin .prov-openai { background: var(--prov-openai-bg); color: var(--prov-openai-ink); }
        .ai-admin .prov-gemini { background: var(--prov-gemini-bg); color: var(--prov-gemini-ink); }
        .ai-admin .prov-openrouter { background: var(--prov-openrouter-bg); color: var(--prov-openrouter-ink); }
        .ai-admin .prov-ink-groq { color: var(--prov-groq-ink); }
        .ai-admin .prov-ink-openai { color: var(--prov-openai-ink); }
        .ai-admin .prov-ink-gemini { color: var(--prov-gemini-ink); }
        .ai-admin .prov-ink-openrouter { color: var(--prov-openrouter-ink); }

        /* Hidden radio */
        .ai-admin .provider-card input[type="radio"] {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }
        .ai-admin .provider-card:focus-within { outline: 2px solid var(--adm-accent); outline-offset: 2px; }

        /* Tab overrides */
        .ai-admin .config-tabs {
            border-bottom: 1px solid var(--adm-line);
            gap: 0.25rem;
            flex-wrap: wrap;
        }
        .ai-admin .config-tabs .nav-link {
            border: none;
            border-bottom: 2px solid transparent;
            color: var(--adm-muted);
            font-weight: 600;
            font-size: 0.82rem;
            padding: 0.6rem 1rem;
            border-radius: 0;
            margin-bottom: -1px;
            transition: color 0.15s var(--ease-out), border-color 0.15s var(--ease-out);
        }
        .ai-admin .config-tabs .nav-link:hover {
            color: var(--adm-ink);
            background: transparent;
        }
        .ai-admin .config-tabs .nav-link.active {
            color: var(--adm-accent);
            border-bottom-color: var(--adm-accent);
            background: transparent;
        }
        .ai-admin .config-tabs .nav-link:focus-visible { outline: 2px solid var(--adm-accent); outline-offset: 2px; }
        .ai-admin .badge-active-provider {
            background: var(--adm-success-bg);
            color: var(--adm-success-ink);
            font-size: 0.6rem;
            margin-left: 0.35rem;
        }

        /* Config fields */
        .ai-admin .config-field { margin-bottom: 1.25rem; }
        .ai-admin .config-field label {
            font-size: 0.72rem;
            font-weight: 700;
            color: var(--adm-muted);
            text-transform: uppercase;
            letter-spacing: 0.06em;
            margin-bottom: 0.4rem;
        }
        .ai-admin .config-field .form-text { font-size: 0.75rem; color: var(--adm-faint); }
        .ai-admin .form-text.text-success { color: var(--adm-success-ink) !important; }
        .ai-admin .form-text.text-warning { color: var(--adm-warn-ink) !important; }

        .ai-admin .form-control,
        .ai-admin .form-select {
            border-radius: 10px;
            border: 1px solid var(--adm-line);
            color: var(--adm-ink);
            font-size: 0.88rem;
            padding: 0.55rem 0.75rem;
        }
        .ai-admin .form-control:focus,
        .ai-admin .form-select:focus {
            border-color: var(--adm-accent);
            box-shadow: 0 0 0 3px var(--ielts-primary-subtle);
        }

        /* API key field with toggle */
        .ai-admin .api-key-wrapper { position: relative; }
        .ai-admin .api-key-wrapper .toggle-visibility {
            position: absolute;
            right: 0.75rem;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--adm-faint);
            cursor: pointer;
            padding: 0.25rem;
            font-size: 0.85rem;
            transition: color 0.15s var(--ease-out);
        }
        .ai-admin .api-key-wrapper .toggle-visibility:hover { color: var(--adm-ink-2); }
        .ai-admin .api-key-wrapper .toggle-visibility:focus-visible { outline: 2px solid var(--adm-accent); outline-offset: 2px; border-radius: 6px; }

        /* Buttons */
        .ai-admin .btn { border-radius: 10px; font-weight: 600; font-size: 0.84rem; transition: background 0.15s var(--ease-out), border-color 0.15s var(--ease-out), color 0.15s var(--ease-out); }
        .ai-admin .btn-outline-secondary { color: var(--adm-ink-2); border-color: var(--adm-line); background: var(--adm-surface); }
        .ai-admin .btn-outline-secondary:hover { background: var(--gray-100); color: var(--adm-ink); border-color: var(--adm-line); }
        .ai-admin .btn:focus-visible,
        .ai-admin a:focus-visible { outline: 2px solid var(--adm-accent); outline-offset: 2px; }

        .ai-admin .btn-save {
            background: var(--adm-accent);
            color: var(--adm-on-accent);
            border: 1px solid var(--adm-accent);
            padding: 0.75rem 2rem;
            border-radius: 12px;
            font-weight: 600;
            font-size: 0.9rem;
            transition: background 0.15s var(--ease-out), border-color 0.15s var(--ease-out);
        }
        .ai-admin .btn-save:hover,
        .ai-admin .btn-save:focus-visible {
            background: var(--adm-accent-hover);
            border-color: var(--adm-accent-hover);
            color: var(--adm-on-accent);
        }

        .ai-admin .alert { border-radius: 12px; border: 1px solid transparent; font-size: 0.86rem; }
        .ai-admin .alert-danger { background: var(--adm-danger-bg); color: var(--adm-danger-ink); }
        .ai-admin .alert-success { background: var(--adm-success-bg); color: var(--adm-success-ink); }

        @media (max-width: 640px) {
            .ai-admin .content-card { padding: 1.1rem; }
            .ai-admin .config-tabs .nav-link { padding: 0.5rem 0.7rem; font-size: 0.78rem; }
            .ai-admin .btn-save { width: 100%; }
        }
        @media (prefers-reduced-motion: reduce) {
            .ai-admin .btn, .ai-admin .btn-save, .ai-admin .provider-card { transition: none; }
        }
    </style>
</head>
<body class="ai-admin">
    <div class="container-fluid p-0">
        <div class="row g-0">
            <?php include 'sidebar.php'; ?>

            <div class="col-md-10 offset-md-2 main-content">

                <!-- Header -->
                <div class="adm-head">
                    <div>
                        <p class="adm-eyebrow">Settings &middot; AI providers</p>
                        <h1 class="adm-title">AI API Settings</h1>
                        <p class="adm-sub">Configure AI providers and API keys for question generation</p>
                    </div>
                    <a href="index.php" class="btn btn-outline-secondary px-3">
                        <i class="fas fa-arrow-left me-2"></i>Dashboard
                    </a>
                </div>

                <?php if ($success): ?>
                    <div class="alert alert-success py-3 rounded-3 border-0 shadow-sm d-flex align-items-center mb-4" role="alert">
                        <i class="fas fa-check-circle fs-4 me-3"></i>
                        <div><?php echo $success; ?></div>
                        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-danger py-3 rounded-3 border-0 shadow-sm d-flex align-items-center mb-4" role="alert">
                        <i class="fas fa-exclamation-triangle fs-4 me-3"></i>
                        <div><?php echo $error; ?></div>
                        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <form method="POST">
                    <?php echo csrf_field(); ?>
                    <!-- Active Provider Selection -->
                    <div class="content-card">
                        <div class="section-title">
                            <span class="icon-box icon-info">
                                <i class="fas fa-check-circle"></i>
                            </span>
                            Active AI Provider
                        </div>
                        <div class="row g-3">
                            <?php foreach ($provider_meta as $key => $meta): ?>
                                <div class="col-md-3 col-sm-6">
                                    <label class="d-block">
                                        <div class="provider-card <?php echo $active_provider === $key ? 'active' : ''; ?>" onclick="selectProvider('<?php echo $key; ?>')">
                                            <div class="check-icon"><i class="fas fa-check"></i></div>
                                            <input class="form-check-input" type="radio" name="active_provider"
                                                id="provider_<?php echo $key; ?>" value="<?php echo $key; ?>"
                                                <?php echo $active_provider === $key ? 'checked' : ''; ?>>
                                            <div class="provider-icon prov-<?php echo $key; ?>">
                                                <i class="<?php echo $meta['icon']; ?>"></i>
                                            </div>
                                            <div class="provider-name"><?php echo $meta['label']; ?></div>
                                            <div class="provider-desc"><?php echo $meta['desc']; ?></div>
                                            <?php if ($meta['badge']): ?>
                                                <span class="badge-tag prov-<?php echo $key; ?>">
                                                    <?php echo $meta['badge']; ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Provider Configurations -->
                    <div class="content-card">
                        <div class="section-title">
                            <span class="icon-box icon-neutral">
                                <i class="fas fa-sliders-h"></i>
                            </span>
                            Provider Configuration
                        </div>

                        <ul class="nav config-tabs mb-4" id="configTabs" role="tablist">
                            <?php $first = true; foreach ($provider_meta as $key => $meta): ?>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link <?php echo $first ? 'active' : ''; ?>"
                                        data-bs-toggle="tab" data-bs-target="#tab_<?php echo $key; ?>" type="button">
                                        <i class="<?php echo $meta['icon']; ?> me-1 prov-ink-<?php echo $key; ?>"></i>
                                        <?php echo $meta['label']; ?>
                                        <?php if ($active_provider === $key): ?>
                                            <span class="badge rounded-pill badge-active-provider">ACTIVE</span>
                                        <?php endif; ?>
                                    </button>
                                </li>
                            <?php $first = false; endforeach; ?>
                        </ul>

                        <div class="tab-content">
                            <?php $first = true; foreach ($provider_meta as $key => $meta): ?>
                                <div class="tab-pane fade <?php echo $first ? 'show active' : ''; ?>" id="tab_<?php echo $key; ?>">
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="config-field">
                                                <label class="form-label d-flex align-items-center gap-2">
                                                    <i class="fas fa-key prov-ink-<?php echo $key; ?>"></i>
                                                    API Key
                                                </label>
                                                <div class="api-key-wrapper">
                                                    <input type="password" class="form-control" name="<?php echo $key; ?>_api_key"
                                                        id="<?php echo $key; ?>_api_key"
                                                        value=""
                                                        placeholder="<?php echo !empty($configs[$key]['api_key']) ? '•••••• (tersimpan) — leave blank to keep' : 'Enter your ' . htmlspecialchars($meta['label']) . ' API key...'; ?>">
                                                    <button type="button" class="toggle-visibility"
                                                        onclick="toggleKey('<?php echo $key; ?>_api_key')">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                </div>
                                                <?php if (!empty($configs[$key]['api_key'])): ?>
                                                    <div class="form-text text-success"><i class="fas fa-check-circle me-1"></i>API key is configured</div>
                                                <?php else: ?>
                                                    <div class="form-text text-warning"><i class="fas fa-exclamation-circle me-1"></i>No API key set</div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="config-field">
                                                <label class="form-label d-flex align-items-center gap-2">
                                                    <i class="fas fa-microchip prov-ink-<?php echo $key; ?>"></i>
                                                    Model
                                                </label>
                                                <input type="text" class="form-control" name="<?php echo $key; ?>_model"
                                                    value="<?php echo htmlspecialchars($configs[$key]['llm'] ?? $defaults[$key]['llm']); ?>">
                                                <div class="form-text">Default: <?php echo $defaults[$key]['llm']; ?></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php $first = false; endforeach; ?>
                        </div>
                    </div>

                    <!-- Save Button -->
                    <div class="text-end">
                        <button type="submit" class="btn-save">
                            <i class="fas fa-save me-2"></i>Save All Settings
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function selectProvider(key) {
            document.querySelectorAll('.provider-card').forEach(c => c.classList.remove('active'));
            const radio = document.getElementById('provider_' + key);
            radio.checked = true;
            radio.closest('.provider-card').classList.add('active');
        }

        function toggleKey(inputId) {
            const input = document.getElementById(inputId);
            const icon = input.nextElementSibling.querySelector('i');
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.replace('fa-eye', 'fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.replace('fa-eye-slash', 'fa-eye');
            }
        }

        // Auto-dismiss alerts
        setTimeout(() => {
            document.querySelectorAll('.alert-dismissible .btn-close').forEach(btn => btn.click());
        }, 5000);
    </script>
</body>
</html>
