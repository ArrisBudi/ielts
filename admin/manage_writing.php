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
$tt_col_res = $conn->query("SHOW COLUMNS FROM ielts_writing_prompts LIKE 'test_type'");
if ($tt_col_res && $tt_col_res->num_rows > 0) {
    $has_test_type = true;
}

// Optional image_url support (only if the column exists; guarded add when missing)
$has_image_url = false;
$img_col_res = $conn->query("SHOW COLUMNS FROM ielts_writing_prompts LIKE 'image_url'");
if ($img_col_res && $img_col_res->num_rows > 0) {
    $has_image_url = true;
} else {
    try {
        $altered = @$conn->query("ALTER TABLE ielts_writing_prompts ADD COLUMN image_url VARCHAR(500) DEFAULT NULL");
        if ($altered) {
            $has_image_url = true;
        }
    } catch (Throwable $e) {
        $has_image_url = false;
    }
    if (!$has_image_url) {
        $message = 'Note: image_url column is missing. Please add it via migration to enable Task 1 images.';
        $message_type = 'error';
    }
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
        $task_number = (int)($_POST['task_number'] ?? 1);
        $prompt_text = trim($_POST['prompt_text'] ?? '');
        $topic_category = trim($_POST['topic_category'] ?? '');
        $model_answer = trim($_POST['model_answer'] ?? '');
        $min_words = $task_number === 1 ? 150 : 250;
        $difficulty = $_POST['difficulty'] ?? 'medium';
        $test_type = in_array($_POST['test_type'] ?? 'academic', ['academic', 'general'], true) ? $_POST['test_type'] : 'academic';
        
        if (!empty($prompt_text)) {
            $image_url = null;
            $upload_error = '';
            if (isset($_FILES['image_file']) && is_array($_FILES['image_file']) && ($_FILES['image_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $file = $_FILES['image_file'];
                if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                    $upload_error = 'Image upload failed. Please try again.';
                } elseif (($file['size'] ?? 0) > 5 * 1024 * 1024) {
                    $upload_error = 'Image is too large (max 5MB).';
                } else {
                    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
                    $allowed = ['png', 'jpg', 'jpeg', 'webp', 'gif'];
                    if (!in_array($ext, $allowed, true) || !is_valid_image_upload($file['tmp_name'] ?? '', $ext, $allowed)) {
                        $upload_error = 'Invalid image. Allowed: PNG, JPG, JPEG, WEBP, GIF.';
                    } else {
                        $upload_dir = '../uploads/writing/';
                        if (!is_dir($upload_dir)) {
                            @mkdir($upload_dir, 0755, true);
                        }
                        if (!is_dir($upload_dir) || !is_writable($upload_dir)) {
                            $upload_error = 'Upload directory is not available.';
                        } else {
                            $new_name = bin2hex(random_bytes(8)) . '.' . $ext;
                            $target = $upload_dir . $new_name;
                            if (move_uploaded_file($file['tmp_name'], $target)) {
                                $image_url = 'uploads/writing/' . $new_name;
                            } else {
                                $upload_error = 'Failed to save uploaded image.';
                            }
                        }
                    }
                }
            }
            if ($upload_error !== '') {
                $message = $upload_error;
                $message_type = 'error';
            } else {
                $cols = ['task_number', 'prompt_text', 'topic_category', 'model_answer', 'min_words', 'difficulty'];
                $types = 'isssis';
                $vals = [$task_number, $prompt_text, $topic_category, $model_answer, $min_words, $difficulty];
                if ($has_test_type) {
                    $cols[] = 'test_type';
                    $types .= 's';
                    $vals[] = $test_type;
                }
                if ($has_image_url) {
                    $cols[] = 'image_url';
                    $types .= 's';
                    $vals[] = $image_url;
                }
                $placeholders = implode(', ', array_fill(0, count($cols), '?'));
                $stmt = $conn->prepare("INSERT INTO ielts_writing_prompts (" . implode(', ', $cols) . ") VALUES ({$placeholders})");
                $stmt->bind_param($types, ...$vals);
                if ($stmt->execute()) {
                    $message = 'Writing prompt added successfully.';
                    $message_type = 'success';
                } else {
                    $message = 'Failed to add prompt.';
                    $message_type = 'error';
                }
                $stmt->close();
            }
        }
    } elseif ($action === 'remove_image') {
        $id = (int)($_POST['id'] ?? 0);
        if ($has_image_url && $id > 0) {
            $old_res = $conn->prepare("SELECT image_url FROM ielts_writing_prompts WHERE id = ?");
            $old_res->bind_param("i", $id);
            $old_res->execute();
            $old_row = $old_res->get_result()->fetch_assoc();
            $old_res->close();
            if (!empty($old_row['image_url'])) {
                $old_path = '../' . $old_row['image_url'];
                $real_base = realpath('../uploads/writing');
                $real_old = realpath($old_path);
                if ($real_base && $real_old && strpos($real_old, $real_base . DIRECTORY_SEPARATOR) === 0 && is_file($real_old)) {
                    @unlink($real_old);
                }
            }
            $stmt = $conn->prepare("UPDATE ielts_writing_prompts SET image_url = NULL WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();
            $message = 'Image removed.';
            $message_type = 'success';
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $conn->prepare("UPDATE ielts_writing_prompts SET status = 'archived' WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $message = 'Prompt archived.';
        $message_type = 'success';
        $stmt->close();
    }
    }
}

// Fetch prompts
$filter_task = $_GET['task'] ?? '';
$where = "WHERE status = 'active'";
if ($filter_task === '1' || $filter_task === '2') {
    $where .= " AND task_number = " . (int)$filter_task;
}
$prompts = $conn->query("SELECT * FROM ielts_writing_prompts $where ORDER BY task_number ASC, created_at DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Writing — <?php echo htmlspecialchars($website_title); ?></title>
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
        .task-badge { display: inline-flex; padding: 0.2rem 0.65rem; border-radius: var(--radius-pill); font-size: 0.72rem; font-weight: 700; }
        .task-1 { background: var(--section-writing-bg); color: var(--section-writing); }
        .task-2 { background: var(--section-speaking-bg); color: var(--section-speaking); }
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
                            <i class="fas fa-pen-nib me-2" style="color:var(--section-writing);"></i>Manage Writing
                        </h1>
                        <p style="color:var(--gray-500);font-size:0.88rem;margin:0;">IELTS Academic Writing — Task 1 & Task 2 prompts</p>
                    </div>
                    <div class="d-flex gap-2">
                        <button class="btn-ielts-ghost" data-bs-toggle="modal" data-bs-target="#aiWritingModal" style="border-color:var(--ielts-primary);color:var(--ielts-primary)!important;">
                            <i class="fas fa-robot"></i> AI Generate
                        </button>
                        <button class="btn-ielts-primary" data-bs-toggle="modal" data-bs-target="#addModal">
                            <i class="fas fa-plus"></i> Add Prompt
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
                    <a href="manage_writing.php" class="btn-ielts-ghost <?php echo empty($filter_task) ? 'active' : ''; ?>" style="<?php echo empty($filter_task) ? 'border-color:var(--ielts-primary);color:var(--ielts-primary)!important;background:var(--ielts-primary-subtle);' : ''; ?>">All</a>
                    <a href="manage_writing.php?task=1" class="btn-ielts-ghost <?php echo $filter_task === '1' ? 'active' : ''; ?>" style="<?php echo $filter_task === '1' ? 'border-color:var(--section-writing);color:var(--section-writing)!important;background:var(--section-writing-bg);' : ''; ?>">Task 1</a>
                    <a href="manage_writing.php?task=2" class="btn-ielts-ghost <?php echo $filter_task === '2' ? 'active' : ''; ?>" style="<?php echo $filter_task === '2' ? 'border-color:var(--section-speaking);color:var(--section-speaking)!important;background:var(--section-speaking-bg);' : ''; ?>">Task 2</a>
                </div>

                <!-- Prompts list -->
                <div class="content-card">
                    <div class="card-header-clean">
                        <h5 style="font-weight:700;font-size:0.95rem;margin:0;">Writing Prompts</h5>
                        <span style="font-size:0.82rem;color:var(--gray-500);"><?php echo $prompts ? $prompts->num_rows : 0; ?> total</span>
                    </div>
                    <div style="padding:1rem 1.5rem;">
                        <?php if ($prompts && $prompts->num_rows > 0): ?>
                            <?php while ($p = $prompts->fetch_assoc()): ?>
                                <div class="prompt-card">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <span class="task-badge <?php echo $p['task_number'] == 1 ? 'task-1' : 'task-2'; ?>">
                                            Task <?php echo $p['task_number']; ?> • <?php echo $p['min_words']; ?>+ words
                                        </span>
                                        <div class="d-flex gap-2">
                                            <span class="badge" style="background:var(--gray-100);color:var(--gray-600);font-size:0.7rem;"><?php echo ucfirst($p['difficulty']); ?></span>
                                            <form method="POST" style="display:inline;" onsubmit="return confirm('Archive this prompt?')">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?php echo $p['id']; ?>">
                                                <button type="submit" class="btn btn-sm btn-link text-danger p-0" style="font-size:0.8rem;"><i class="fas fa-trash-alt"></i></button>
                                            </form>
                                        </div>
                                    </div>
                                    <p style="font-size:0.9rem;color:var(--gray-700);margin-bottom:0.5rem;white-space:pre-line;"><?php echo htmlspecialchars(substr($p['prompt_text'], 0, 300)); ?><?php echo strlen($p['prompt_text']) > 300 ? '...' : ''; ?></p>
                                    <?php if ($has_image_url && !empty($p['image_url'])): ?>
                                        <div class="mb-2 d-flex align-items-start gap-2">
                                            <a href="../<?php echo htmlspecialchars($p['image_url']); ?>" target="_blank" rel="noopener">
                                                <img src="../<?php echo htmlspecialchars($p['image_url']); ?>" alt="Task 1 image" style="max-width:220px;max-height:140px;border:1px solid var(--border-color);border-radius:var(--radius-md);object-fit:contain;">
                                            </a>
                                            <form method="POST" style="display:inline;" onsubmit="return confirm('Remove this image?')">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="action" value="remove_image">
                                                <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                                                <button type="submit" class="btn btn-sm btn-link text-danger p-0" style="font-size:0.78rem;"><i class="fas fa-image-slash"></i> Remove image</button>
                                            </form>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($p['topic_category'])): ?>
                                        <span style="font-size:0.75rem;color:var(--gray-400);">Category: <?php echo htmlspecialchars($p['topic_category']); ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="text-center py-4" style="color:var(--gray-400);">
                                <i class="fas fa-pen-nib fa-2x mb-2" style="opacity:0.3;"></i>
                                <p>No writing prompts found. Add one to get started.</p>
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
                    <h5 class="modal-title fw-bold">Add Writing Prompt</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" enctype="multipart/form-data">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="add">
                    <div class="modal-body" style="padding:1.5rem;">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Task Number</label>
                                <select name="task_number" class="form-select" required>
                                    <option value="1">Task 1 — Data Description (150+ words)</option>
                                    <option value="2">Task 2 — Essay (250+ words)</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Topic Category</label>
                                <input type="text" name="topic_category" class="form-control" placeholder="e.g. Education, Technology">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Difficulty</label>
                                <select name="difficulty" class="form-select">
                                    <option value="easy">Easy</option>
                                    <option value="medium" selected>Medium</option>
                                    <option value="hard">Hard</option>
                                </select>
                            </div>
                            <?php if ($has_test_type): ?>
                            <div class="col-md-3">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Test Type</label>
                                <select name="test_type" class="form-select">
                                    <option value="academic" selected>Academic</option>
                                    <option value="general">General Training</option>
                                </select>
                            </div>
                            <?php endif; ?>
                            <div class="col-12">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Prompt Text</label>
                                <textarea name="prompt_text" class="form-control" rows="5" required placeholder="Enter the writing prompt..."></textarea>
                            </div>
                            <?php if ($has_image_url): ?>
                            <div class="col-12">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Task 1 Image <small class="text-muted">(optional, PNG/JPG/JPEG/WEBP/GIF, max 5MB)</small></label>
                                <input type="file" name="image_file" class="form-control" accept="image/png,image/jpeg,image/webp,image/gif">
                            </div>
                            <?php endif; ?>
                            <div class="col-12">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Model Answer (Band 9 sample)</label>
                                <textarea name="model_answer" class="form-control" rows="6" placeholder="Optional: provide a model answer for reference"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer" style="border-top:1px solid var(--border-light);padding:1rem 1.5rem;">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-ielts-primary">
                            <i class="fas fa-plus"></i> Add Prompt
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- AI Generate Modal -->
    <div class="modal fade" id="aiWritingModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content" style="border-radius:var(--radius-xl);border:none;">
                <div class="modal-header" style="border-bottom:1px solid var(--border-light);padding:1.25rem 1.5rem;">
                    <h5 class="modal-title fw-bold"><i class="fas fa-robot text-primary me-2"></i>AI Generate Writing Prompts</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" style="padding:1.5rem;">
                    <form id="aiWritingForm">
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size:0.85rem;">Task Number</label>
                            <select name="task_number" class="form-select" required>
                                <option value="1">Task 1 — Data Description</option>
                                <option value="2">Task 2 — Essay</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size:0.85rem;">Topic Category</label>
                            <input type="text" name="topic_category" class="form-control" placeholder="e.g. Education, Technology, Environment" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size:0.85rem;">Additional Instructions (Optional)</label>
                            <textarea name="prompt" class="form-control" rows="2" placeholder="e.g. Include a difficult question about globalization..."></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size:0.85rem;">Number of Prompts</label>
                            <input type="number" name="jumlah" class="form-control" min="1" max="5" value="1" required>
                        </div>
                    </form>
                    <div id="aiWritingResult" class="mt-3 d-none">
                        <hr>
                        <h6 class="fw-bold text-success mb-2"><i class="fas fa-check-circle me-1"></i> Generated Prompts</h6>
                        <div id="aiWritingContainer" class="d-flex flex-column gap-3"></div>
                    </div>
                </div>
                <div class="modal-footer" style="border-top:1px solid var(--border-light);padding:1rem 1.5rem;">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn-ielts-primary" id="btnGenerateAI" onclick="generateAIWriting()">
                        <i class="fas fa-magic"></i> Generate Now
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function generateAIWriting() {
            const form = document.getElementById('aiWritingForm');
            if(!form.checkValidity()) {
                form.reportValidity();
                return;
            }

            const btn = document.getElementById('btnGenerateAI');
            const originalHtml = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Generating...';
            btn.disabled = true;

            const formData = new FormData(form);

            fetch('ajax_generate_writing.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const resultContainer = document.getElementById('aiWritingResult');
                    const promptsContainer = document.getElementById('aiWritingContainer');
                    promptsContainer.innerHTML = '';
                    
                    data.prompts.forEach((prompt, index) => {
                        const taskNum = formData.get('task_number');
                        const diff = 'medium';
                        promptsContainer.innerHTML += `
                            <div class="card bg-light border">
                                <div class="card-body p-3">
                                    <form method="POST" action="manage_writing.php" class="mb-0">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="action" value="add">
                                        <input type="hidden" name="task_number" value="${taskNum}">
                                        <input type="hidden" name="topic_category" value="${prompt.topic_category}">
                                        <input type="hidden" name="difficulty" value="${diff}">
                                        <div class="mb-2">
                                            <label class="form-label fw-bold mb-1" style="font-size:0.8rem;">Prompt Text</label>
                                            <textarea name="prompt_text" class="form-control" rows="4" required>${prompt.prompt_text}</textarea>
                                        </div>
                                        <div class="mb-2">
                                            <label class="form-label fw-bold mb-1" style="font-size:0.8rem;">Model Answer</label>
                                            <textarea name="model_answer" class="form-control" rows="4">${prompt.model_answer}</textarea>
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
</body>
</html>
