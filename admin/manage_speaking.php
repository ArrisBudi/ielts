<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/security.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$website_title = getWebsiteTitle();
$message = '';
$message_type = '';

// Optional test_type support (only if the column exists)
$has_test_type = false;
$tt_col_res = $conn->query("SHOW COLUMNS FROM ielts_speaking_prompts LIKE 'test_type'");
if ($tt_col_res && $tt_col_res->num_rows > 0) {
    $has_test_type = true;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $message = 'Invalid security token. Please refresh the page and try again.';
        $message_type = 'error';
        $action = null;
    } else {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add') {
        $part_number = (int)($_POST['part_number'] ?? 1);
        $topic = trim($_POST['topic'] ?? '');
        $prompt_text = trim($_POST['prompt_text'] ?? '');
        $follow_up = trim($_POST['follow_up_questions'] ?? '');
        $cue_card = trim($_POST['cue_card_points'] ?? '');
        $model_answer = trim($_POST['model_answer'] ?? '');
        $difficulty = $_POST['difficulty'] ?? 'medium';
        $test_type = in_array($_POST['test_type'] ?? 'academic', ['academic', 'general'], true) ? $_POST['test_type'] : 'academic';

        // Convert line-separated text to JSON arrays
        $follow_up_json = !empty($follow_up) ? json_encode(array_filter(array_map('trim', explode("\n", $follow_up)))) : null;
        $cue_card_json = !empty($cue_card) ? json_encode(array_filter(array_map('trim', explode("\n", $cue_card)))) : null;

        if (!empty($topic) && !empty($prompt_text)) {
            if ($has_test_type) {
                $stmt = $conn->prepare("INSERT INTO ielts_speaking_prompts (part_number, topic, prompt_text, follow_up_questions, cue_card_points, model_answer, difficulty, test_type) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("isssssss", $part_number, $topic, $prompt_text, $follow_up_json, $cue_card_json, $model_answer, $difficulty, $test_type);
            } else {
                $stmt = $conn->prepare("INSERT INTO ielts_speaking_prompts (part_number, topic, prompt_text, follow_up_questions, cue_card_points, model_answer, difficulty) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("issssss", $part_number, $topic, $prompt_text, $follow_up_json, $cue_card_json, $model_answer, $difficulty);
            }
            if ($stmt->execute()) {
                $message = 'Speaking prompt added successfully.';
                $message_type = 'success';
            } else {
                $message = 'Failed to add prompt.';
                $message_type = 'error';
            }
            $stmt->close();
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $conn->prepare("UPDATE ielts_speaking_prompts SET status = 'archived' WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $message = 'Prompt archived.';
        $message_type = 'success';
        $stmt->close();
    }
    }
}

// Fetch prompts
$filter_part = $_GET['part'] ?? '';
$where = "WHERE status = 'active'";
if (in_array($filter_part, ['1','2','3'])) {
    $where .= " AND part_number = " . (int)$filter_part;
}
$prompts = $conn->query("SELECT * FROM ielts_speaking_prompts $where ORDER BY part_number ASC, created_at DESC");
$part_labels = [1 => 'Introduction & Interview', 2 => 'Long Turn (Cue Card)', 3 => 'Two-way Discussion'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Speaking — <?php echo htmlspecialchars($website_title); ?></title>
    <?php if (function_exists('getFaviconHTML')) echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        body { background: var(--bg-body); font-family: var(--font-primary); }
        .main-content { margin-left: 16.66667%; padding: 2rem; min-height: 100vh; }
        @media (max-width: 768px) { .main-content { margin-left: 0; padding: 1rem; padding-top: 5rem; } }
        .content-card { background: #fff; border: 1px solid var(--border-color); border-radius: var(--radius-xl); overflow: hidden; }
        .card-header-clean { padding: 1.15rem 1.5rem; border-bottom: 1px solid var(--border-light); display: flex; justify-content: space-between; align-items: center; }
        .prompt-card { border: 1px solid var(--border-color); border-radius: var(--radius-lg); padding: 1.25rem; margin-bottom: 0.75rem; transition: all 0.2s; }
        .prompt-card:hover { box-shadow: var(--shadow-sm); }
        .part-badge { display: inline-flex; padding: 0.2rem 0.65rem; border-radius: var(--radius-pill); font-size: 0.72rem; font-weight: 700; }
        .part-1 { background: var(--section-listening-bg); color: var(--section-listening); }
        .part-2 { background: var(--section-speaking-bg); color: var(--section-speaking); }
        .part-3 { background: var(--section-reading-bg); color: var(--section-reading); }
        .follow-up-tag { font-size: 0.78rem; background: var(--gray-50); border: 1px solid var(--gray-200); padding: 0.2rem 0.5rem; border-radius: var(--radius-sm); color: var(--gray-600); display: inline-block; margin: 0.15rem; }
    </style>
</head>
<body>
    <div class="container-fluid p-0">
        <div class="row g-0">
            <?php include 'sidebar.php'; ?>
            <div class="col-md-10 offset-md-2 main-content">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h1 style="font-size:1.5rem;font-weight:800;color:var(--gray-900);margin-bottom:0.15rem;">
                            <i class="fas fa-microphone me-2" style="color:var(--section-speaking);"></i>Manage Speaking
                        </h1>
                        <p style="color:var(--gray-500);font-size:0.88rem;margin:0;">IELTS Speaking — Part 1 (Interview), Part 2 (Cue Card), Part 3 (Discussion)</p>
                    </div>
                    <div class="d-flex gap-2">
                        <button class="btn-ielts-ghost" data-bs-toggle="modal" data-bs-target="#aiSpeakingModal" style="border-color:var(--ielts-primary);color:var(--ielts-primary)!important;">
                            <i class="fas fa-robot"></i> AI Generate
                        </button>
                        <button class="btn-ielts-primary" data-bs-toggle="modal" data-bs-target="#addModal">
                            <i class="fas fa-plus"></i> Add Topic
                        </button>
                    </div>
                </div>

                <?php if ($message): ?>
                    <div class="ielts-alert <?php echo $message_type; ?> mb-3">
                        <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>

                <!-- Filter -->
                <div class="d-flex gap-2 mb-3">
                    <a href="manage_speaking.php" class="btn-ielts-ghost" style="<?php echo empty($filter_part) ? 'border-color:var(--ielts-primary);color:var(--ielts-primary)!important;background:var(--ielts-primary-subtle);' : ''; ?>">All</a>
                    <a href="manage_speaking.php?part=1" class="btn-ielts-ghost" style="<?php echo $filter_part === '1' ? 'border-color:var(--section-listening);color:var(--section-listening)!important;background:var(--section-listening-bg);' : ''; ?>">Part 1</a>
                    <a href="manage_speaking.php?part=2" class="btn-ielts-ghost" style="<?php echo $filter_part === '2' ? 'border-color:var(--section-speaking);color:var(--section-speaking)!important;background:var(--section-speaking-bg);' : ''; ?>">Part 2</a>
                    <a href="manage_speaking.php?part=3" class="btn-ielts-ghost" style="<?php echo $filter_part === '3' ? 'border-color:var(--section-reading);color:var(--section-reading)!important;background:var(--section-reading-bg);' : ''; ?>">Part 3</a>
                </div>

                <!-- Topics List -->
                <div class="content-card">
                    <div class="card-header-clean">
                        <h5 style="font-weight:700;font-size:0.95rem;margin:0;">Speaking Topics</h5>
                        <span style="font-size:0.82rem;color:var(--gray-500);"><?php echo $prompts ? $prompts->num_rows : 0; ?> total</span>
                    </div>
                    <div style="padding:1rem 1.5rem;">
                        <?php if ($prompts && $prompts->num_rows > 0): ?>
                            <?php while ($p = $prompts->fetch_assoc()): ?>
                                <div class="prompt-card">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <div>
                                            <span class="part-badge part-<?php echo $p['part_number']; ?>">
                                                Part <?php echo $p['part_number']; ?> — <?php echo $part_labels[$p['part_number']] ?? ''; ?>
                                            </span>
                                        </div>
                                        <div class="d-flex gap-2">
                                            <span class="badge" style="background:var(--gray-100);color:var(--gray-600);font-size:0.7rem;"><?php echo ucfirst($p['difficulty']); ?></span>
                                            <form method="POST" style="display:inline;" onsubmit="return confirm('Archive this topic?')">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?php echo $p['id']; ?>">
                                                <button type="submit" class="btn btn-sm btn-link text-danger p-0" style="font-size:0.8rem;"><i class="fas fa-trash-alt"></i></button>
                                            </form>
                                        </div>
                                    </div>
                                    <h6 style="font-size:0.95rem;font-weight:700;margin-bottom:0.35rem;"><?php echo htmlspecialchars($p['topic']); ?></h6>
                                    <p style="font-size:0.88rem;color:var(--gray-600);margin-bottom:0.5rem;"><?php echo htmlspecialchars($p['prompt_text']); ?></p>
                                    
                                    <?php
                                    $follow_ups = json_decode($p['follow_up_questions'] ?? '[]', true);
                                    $cue_points = json_decode($p['cue_card_points'] ?? '[]', true);
                                    ?>
                                    
                                    <?php if (!empty($cue_points)): ?>
                                        <div style="margin-top:0.5rem;">
                                            <small style="color:var(--gray-500);font-weight:600;">Cue Card Points:</small>
                                            <div class="mt-1">
                                                <?php foreach ($cue_points as $point): ?>
                                                    <span class="follow-up-tag">• <?php echo htmlspecialchars($point); ?></span>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($follow_ups)): ?>
                                        <div style="margin-top:0.5rem;">
                                            <small style="color:var(--gray-500);font-weight:600;">Follow-up Questions (<?php echo count($follow_ups); ?>):</small>
                                            <div class="mt-1">
                                                <?php foreach (array_slice($follow_ups, 0, 3) as $q): ?>
                                                    <span class="follow-up-tag"><?php echo htmlspecialchars($q); ?></span>
                                                <?php endforeach; ?>
                                                <?php if (count($follow_ups) > 3): ?>
                                                    <span class="follow-up-tag" style="color:var(--ielts-primary);">+<?php echo count($follow_ups) - 3; ?> more</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="text-center py-4" style="color:var(--gray-400);">
                                <i class="fas fa-microphone fa-2x mb-2" style="opacity:0.3;"></i>
                                <p>No speaking topics found. Add one to get started.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Modal -->
    <div class="modal fade" id="addModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content" style="border-radius:var(--radius-xl);border:none;">
                <div class="modal-header" style="border-bottom:1px solid var(--border-light);padding:1.25rem 1.5rem;">
                    <h5 class="modal-title fw-bold">Add Speaking Topic</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="add">
                    <div class="modal-body" style="padding:1.5rem;">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Part Number</label>
                                <select name="part_number" class="form-select" required id="partSelect" onchange="toggleFields()">
                                    <option value="1">Part 1 — Interview</option>
                                    <option value="2">Part 2 — Cue Card</option>
                                    <option value="3">Part 3 — Discussion</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Topic</label>
                                <input type="text" name="topic" class="form-control" required placeholder="e.g. Hometown, Travel">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Difficulty</label>
                                <select name="difficulty" class="form-select">
                                    <option value="easy">Easy</option>
                                    <option value="medium" selected>Medium</option>
                                    <option value="hard">Hard</option>
                                </select>
                            </div>
                            <?php if ($has_test_type): ?>
                            <div class="col-md-4">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Test Type</label>
                                <select name="test_type" class="form-select">
                                    <option value="academic" selected>Academic</option>
                                    <option value="general">General Training</option>
                                </select>
                            </div>
                            <?php endif; ?>
                            <div class="col-12">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Prompt Text</label>
                                <textarea name="prompt_text" class="form-control" rows="3" required placeholder="Main instruction / prompt for this part"></textarea>
                            </div>
                            <div class="col-12" id="followUpField">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Follow-up Questions <small class="text-muted">(one per line)</small></label>
                                <textarea name="follow_up_questions" class="form-control" rows="4" placeholder="Where is your hometown?&#10;What do you like about it?&#10;Has it changed recently?"></textarea>
                            </div>
                            <div class="col-12" id="cueCardField" style="display:none;">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Cue Card Points <small class="text-muted">(one per line)</small></label>
                                <textarea name="cue_card_points" class="form-control" rows="4" placeholder="What the book was called&#10;What it was about&#10;When you read it&#10;Why you enjoyed it"></textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Model Answer <small class="text-muted">(optional)</small></label>
                                <textarea name="model_answer" class="form-control" rows="4" placeholder="Sample answer for reference"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer" style="border-top:1px solid var(--border-light);padding:1rem 1.5rem;">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-ielts-primary"><i class="fas fa-plus"></i> Add Topic</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- AI Generate Modal -->
    <div class="modal fade" id="aiSpeakingModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content" style="border-radius:var(--radius-xl);border:none;">
                <div class="modal-header" style="border-bottom:1px solid var(--border-light);padding:1.25rem 1.5rem;">
                    <h5 class="modal-title fw-bold"><i class="fas fa-robot text-primary me-2"></i>AI Generate Speaking Prompts</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" style="padding:1.5rem;">
                    <form id="aiSpeakingForm">
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size:0.85rem;">Part Number</label>
                            <select name="part_number" class="form-select" required>
                                <option value="1">Part 1 — Interview</option>
                                <option value="2">Part 2 — Cue Card Monologue</option>
                                <option value="3">Part 3 — Discussion</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size:0.85rem;">Topic</label>
                            <input type="text" name="topic" class="form-control" placeholder="e.g. Hometown, Work, Technology" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size:0.85rem;">Additional Instructions (Optional)</label>
                            <textarea name="prompt" class="form-control" rows="2" placeholder="e.g. Focus on past tense experiences..."></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size:0.85rem;">Number of Items</label>
                            <input type="number" name="jumlah" class="form-control" min="1" max="5" value="1" required>
                        </div>
                    </form>
                    <div id="aiSpeakingResult" class="mt-3 d-none">
                        <hr>
                        <h6 class="fw-bold text-success mb-2"><i class="fas fa-check-circle me-1"></i> Generated Prompts</h6>
                        <div id="aiSpeakingContainer" class="d-flex flex-column gap-3"></div>
                    </div>
                </div>
                <div class="modal-footer" style="border-top:1px solid var(--border-light);padding:1rem 1.5rem;">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn-ielts-primary" id="btnGenerateAI" onclick="generateAISpeaking()">
                        <i class="fas fa-magic"></i> Generate Now
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function generateAISpeaking() {
            const form = document.getElementById('aiSpeakingForm');
            if(!form.checkValidity()) {
                form.reportValidity();
                return;
            }

            const btn = document.getElementById('btnGenerateAI');
            const originalHtml = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Generating...';
            btn.disabled = true;

            const formData = new FormData(form);

            fetch('ajax_generate_speaking.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const resultContainer = document.getElementById('aiSpeakingResult');
                    const promptsContainer = document.getElementById('aiSpeakingContainer');
                    promptsContainer.innerHTML = '';
                    
                    data.prompts.forEach((prompt, index) => {
                        const partNum = formData.get('part_number');
                        const diff = 'medium';
                        
                        let followUpsText = '';
                        if (prompt.follow_up_questions && prompt.follow_up_questions.length > 0) {
                            followUpsText = prompt.follow_up_questions.join('\n');
                        }
                        
                        let cueCardText = '';
                        if (prompt.cue_card_points && prompt.cue_card_points.length > 0) {
                            cueCardText = prompt.cue_card_points.join('\n');
                        }

                        promptsContainer.innerHTML += `
                            <div class="card bg-light border">
                                <div class="card-body p-3">
                                    <form method="POST" action="manage_speaking.php" class="mb-0">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="action" value="add">
                                        <input type="hidden" name="part_number" value="${partNum}">
                                        <input type="hidden" name="topic" value="${prompt.topic}">
                                        <input type="hidden" name="difficulty" value="${diff}">
                                        <div class="mb-2">
                                            <label class="form-label fw-bold mb-1" style="font-size:0.8rem;">Prompt Text</label>
                                            <textarea name="prompt_text" class="form-control" rows="3" required>${prompt.prompt_text}</textarea>
                                        </div>
                                        ${partNum == 2 ? `
                                        <div class="mb-2">
                                            <label class="form-label fw-bold mb-1" style="font-size:0.8rem;">Cue Card Points</label>
                                            <textarea name="cue_card_points" class="form-control" rows="3">${cueCardText}</textarea>
                                        </div>` : ''}
                                        <div class="mb-2">
                                            <label class="form-label fw-bold mb-1" style="font-size:0.8rem;">Follow-up Questions</label>
                                            <textarea name="follow_up_questions" class="form-control" rows="3">${followUpsText}</textarea>
                                        </div>
                                        <div class="mb-2">
                                            <label class="form-label fw-bold mb-1" style="font-size:0.8rem;">Model Answer</label>
                                            <textarea name="model_answer" class="form-control" rows="3">${prompt.model_answer}</textarea>
                                        </div>
                                        <div class="text-end mt-2">
                                            <button type="submit" class="btn btn-sm btn-success"><i class="fas fa-save me-1"></i>Save Prompt</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        `;
                    });
                    
                    resultContainer.classList.remove('d-none');
                } else {
                    alert('Error generating questions: ' + (data.error || 'Unknown error'));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred during generation.');
            })
            .finally(() => {
                btn.innerHTML = originalHtml;
                btn.disabled = false;
            });
        }
    </script>
    <script>
        function toggleFields() {
            const part = document.getElementById('partSelect').value;
            document.getElementById('cueCardField').style.display = part === '2' ? 'block' : 'none';
            document.getElementById('followUpField').style.display = part !== '2' ? 'block' : 'none';
        }
    </script>
</body>
</html>
