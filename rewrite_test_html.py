import re

with open('user/test.php', 'r') as f:
    content = f.read()

# Find the split point (<!DOCTYPE html>)
split_idx = content.find('<!DOCTYPE html>')
if split_idx == -1:
    print("Could not find html start")
    exit(1)

php_logic = content[:split_idx]

html_template = """<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test Interface - <?php echo htmlspecialchars($website_title); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; }
        body { 
            background: #fff; color: #333; font-family: 'Inter', sans-serif; 
            margin: 0; display: flex; flex-direction: column; height: 100vh; overflow: hidden; 
        }
        a { text-decoration: none; color: inherit; }
        
        /* Fixed Header */
        .test-header {
            background: #fff;
            height: 60px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 1.5rem;
            flex-shrink: 0;
            z-index: 100;
        }
        .th-left { display: flex; align-items: center; gap: 1rem; }
        .th-left img { height: 32px; }
        .th-left .pkg-title { font-weight: 600; color: #1e293b; font-size: 1rem; border-left: 1px solid #e2e8f0; padding-left: 1rem; }
        
        .th-center { display: flex; align-items: center; gap: 0.5rem; color: #0f766e; font-weight: 600; font-size: 1.1rem; }
        
        .th-right { display: flex; align-items: center; gap: 1rem; }
        .btn-action { 
            border: 1px solid #d1d5db; background: #fff; color: #4b5563; 
            padding: 0.4rem 1rem; border-radius: 6px; font-weight: 500; 
            font-size: 0.85rem; cursor: pointer; transition: 0.2s;
        }
        .btn-action:hover { background: #f3f4f6; color: #111; }
        
        .btn-submit { background: #2563eb; color: #fff; border: 1px solid #2563eb; }
        .btn-submit:hover { background: #1d4ed8; color: #fff; border-color: #1d4ed8; }
        
        /* Main Application Area (Row layout for reading, Column for listening) */
        .test-body-wrapper {
            display: flex;
            flex: 1;
            overflow: hidden;
            background: #f8fafc;
        }
        
        .reading-passage-panel {
            width: 50%;
            background: #fff;
            border-right: 1px solid #e2e8f0;
            overflow-y: auto;
            padding: 2rem;
            display: <?php echo ($section == 'reading' && $passage) ? 'block' : 'none'; ?>;
        }
        
        .test-main {
            flex: 1;
            overflow-y: auto;
            position: relative;
            background: #fff;
            padding: 2rem;
        }
        
        /* Audio Player section */
        .audio-container {
            max-width: <?php echo ($section == 'reading') ? '100%' : '800px'; ?>;
            margin: 0 auto 2rem auto;
            background: #f1f5f9;
            padding: 1.25rem;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
        }
        
        /* Standard Red italic Instructions */
        .directions { 
            color: #b91c1c; font-style: italic; font-size: 0.95rem; 
            font-weight: 500; margin-bottom: 2rem; max-width: 800px; margin-left: auto; margin-right: auto; 
        }
        .directions b { font-weight: 700; display: block; margin-bottom: 0.4rem; font-style: normal; }
        
        /* Questions */
        .q-card { max-width: 800px; margin: 0 auto 2.5rem auto; }
        .q-title { font-weight: 700; color: #1e293b; margin-bottom: 1rem; font-size: 1.1rem; }
        .q-text { font-size: 1.05rem; margin-bottom: 1rem; line-height: 1.6; color: #334155; }
        
        .q-options { display: flex; flex-direction: column; gap: 0.5rem; margin-top: 1rem; }
        .q-option { display: flex; align-items: flex-start; gap: 0.75rem; padding: 0.5rem 0; cursor: pointer; }
        .q-option input[type="radio"] { 
            width: 1.2rem; height: 1.2rem; cursor: pointer; margin-top: 0.2rem; 
            accent-color: #0f766e;
        }
        .q-option label { cursor: pointer; font-size: 1rem; color: #1e293b; line-height: 1.5; }
        
        /* Bottom Fixed Navigation */
        .test-footer {
            background: #1e293b;
            height: 60px;
            display: flex;
            align-items: center;
            flex-shrink: 0;
            z-index: 100;
        }
        .footer-parts {
            display: flex; height: 100%; border-right: 1px solid rgba(255,255,255,0.1);
        }
        .f-part {
            padding: 0 1.5rem; display: flex; align-items: center; justify-content: center;
            color: rgba(255,255,255,0.6); font-size: 0.9rem; font-weight: 600;
            border-right: 1px solid rgba(255,255,255,0.1); cursor: pointer;
            transition: 0.2s;
        }
        .f-part.active, .f-part:hover { background: rgba(255,255,255,0.1); color: #fff; }
        
        .footer-questions {
            display: flex; align-items: center; gap: 0.4rem; padding: 0 1.5rem;
            overflow-x: auto; flex: 1;
        }
        .footer-questions::-webkit-scrollbar { display: none; }
        
        .fq-node {
            width: 40px; height: 40px; border-radius: 4px;
            display: flex; align-items: center; justify-content: center;
            background: rgba(255,255,255,0.05); color: #94a3b8;
            font-size: 0.85rem; font-weight: 600; border: 1px solid transparent;
            cursor: pointer; flex-shrink: 0; text-decoration: none;
        }
        .fq-node:hover { background: rgba(255,255,255,0.1); color: #fff; }
        .fq-node.active { background: #0ea5e9; color: #fff; border-color: #0ea5e9; }
        .fq-node.answered { border-color: #0ea5e9; color: #0ea5e9; }
        .fq-node.answered.active { background: #0ea5e9; color: #fff; }
    </style>
</head>
<body>

    <!-- Header -->
    <header class="test-header">
        <div class="th-left">
            <img src="../assets/images/logo_dark.svg" alt="Logo" onerror="this.src='../assets/images/logo.png'">
            <div class="pkg-title"><?php echo htmlspecialchars($section_titles[$section]); ?> <?php echo ucfirst($test_type); ?> Mode</div>
        </div>
        <div class="th-center">
            <i class="fas fa-clock"></i> <span id="mainTimer"><?php echo gmdate('i:s', $remaining_time); ?></span>
        </div>
        <div class="th-right">
            <button class="btn-action" onclick="window.location.href='index.php'"><i class="fas fa-pause me-1"></i> Pause</button>
            <button class="btn-action btn-submit" onclick="document.getElementById('saveForm').submit()"><i class="fas fa-check me-1"></i> Submit Section</button>
        </div>
    </header>

    <!-- Main Wrapper -->
    <div class="test-body-wrapper">
        
        <?php if ($section == 'reading' && $passage): ?>
        <aside class="reading-passage-panel">
            <h2 style="font-size:1.5rem; font-weight:700; margin-top:0; color:#1e293b;"><?php echo htmlspecialchars($passage['title'] ?? $passage['judul'] ?? 'Reading Passage'); ?></h2>
            <div style="font-size:1.05rem; line-height:1.8; color:#334155; margin-top:1.5rem;">
                <?php echo nl2br(htmlspecialchars($passage['content'] ?? $passage['isi_teks'] ?? '')); ?>
            </div>
        </aside>
        <?php endif; ?>

        <main class="test-main">
            <!-- Audio -->
            <?php if ($section == 'listening' && $audio): ?>
                <div class="audio-container">
                    <div style="font-size:0.9rem; color:#475569; margin-bottom:0.8rem; font-weight:600;">
                        <i class="fas fa-volume-up"></i> <?php echo htmlspecialchars($audio['title'] ?? $audio['audio_file'] ?? 'Audio Segment'); ?>
                    </div>
                    <?php 
                    $audio_src = $audio['audio_url'] ?? $audio['audio_file'] ?? '';
                    if (!empty($audio_src)): 
                        $audio_path = (strpos($audio_src, 'http') === 0) ? $audio_src : '../uploads/audio/' . $audio_src;
                    ?>
                        <audio controls class="w-100" style="width: 100%; border-radius: 6px;">
                            <source src="<?php echo htmlspecialchars($audio_path); ?>" type="audio/mpeg">
                        </audio>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <!-- Directions -->
            <div class="directions">
                <?php if ($section == 'listening'): ?>
                    <b>Questions <?php echo $question_num; ?>-<?php echo min($question_num + 3, $total_questions); ?></b>
                    Choose the correct letter, A, B, C or D.
                <?php elseif ($section == 'reading'): ?>
                    <b>Questions <?php echo $question_num; ?>-<?php echo min($question_num + 2, $total_questions); ?></b>
                    Choose the correct letter, A, B, C or D based on the text.
                <?php else: ?>
                    <b>Task <?php echo $question['task_number'] ?? $question_num; ?></b>
                    Follow the instructions below.
                <?php endif; ?>
            </div>

            <!-- Question Area -->
            <div class="q-card">
                <form method="POST" id="saveForm">
                    <input type="hidden" name="question_id" value="<?php echo isset($question['id_soal']) ? $question['id_soal'] : $question['id']; ?>">
                    <input type="hidden" name="section" value="<?php echo $section; ?>">

                    <div class="q-text">
                        <span style="font-weight:700; display:inline-block; margin-right:0.5rem;"><?php echo $question_num; ?></span>
                        <?php if ($section == 'writing' || $section == 'speaking'): ?>
                            <?php echo nl2br(htmlspecialchars($question['prompt_text'] ?? $question['topic'] ?? '')); ?>
                        <?php else: ?>
                            <?php echo html_entity_decode($question['question_text'] ?? $question['pertanyaan'] ?? ''); ?>
                        <?php endif; ?>
                    </div>

                    <?php if ($section == 'writing' || $section == 'speaking'): ?>
                        <textarea name="answer" id="textAnswer" style="width:100%; height:300px; padding:1.25rem; font-size:1.05rem; border:1px solid #cbd5e1; border-radius:8px; line-height:1.6; font-family:'Inter', sans-serif; margin-top:1.5rem;" placeholder="Type your answer here..." oninput="autoSaveText()"><?php echo htmlspecialchars($user_answer); ?></textarea>
                        <div style="text-align:right; color:#64748b; font-size:0.85rem; margin-top:0.5rem;" id="wordCount">Words: 0</div>
                    <?php else: ?>
                        <div class="q-options">
                            <?php foreach (['A', 'B', 'C', 'D'] as $opt):
                                $opt_val = $question['option_' . strtolower($opt)] ?? $question['opsi_' . strtolower($opt)] ?? null;
                                if (!$opt_val) continue; 
                                $is_selected = ($user_answer == $opt);
                            ?>
                                <div class="q-option">
                                    <input type="radio" name="answer" id="opt_<?php echo $opt; ?>" value="<?php echo $opt; ?>" <?php echo $is_selected ? 'checked' : ''; ?> onchange="saveAnswer('<?php echo $opt; ?>')">
                                    <label for="opt_<?php echo $opt; ?>"><?php echo htmlspecialchars($opt_val); ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div style="margin-top: 3rem; display:flex; gap:1rem;">
                        <?php if ($question_num > 1): ?>
                            <a href="test.php?section=<?php echo $section; ?>&q=<?php echo $question_num-1; ?>&type=<?php echo $test_type.$pkg_url; ?>" class="btn-action">Previous</a>
                        <?php endif; ?>
                        <?php if ($question_num < $total_questions): ?>
                            <a href="test.php?section=<?php echo $section; ?>&q=<?php echo $question_num+1; ?>&type=<?php echo $test_type.$pkg_url; ?>" class="btn-action btn-submit" style="padding:0.6rem 1.5rem; text-decoration:none;">Next</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </main>
    </div>

    <!-- Bottom Footer Map -->
    <footer class="test-footer">
        <div class="footer-parts">
            <?php 
                $num_parts = ($section == 'reading') ? 3 : (($section == 'listening') ? 4 : 1);
                for ($p=1; $p<=$num_parts; $p++):
            ?>
                <div class="f-part <?php echo ($p==1) ? 'active' : ''; ?>">Part <?php echo $p; ?></div>
            <?php endfor; ?>
        </div>
        <div class="footer-questions" id="qMapWrap">
            <?php for ($i=1; $i<=$total_questions; $i++): 
                $is_answered = !empty($progress_map[$i]);
                $is_current = ($i == $question_num);
                $cls = 'fq-node';
                if ($is_answered) $cls .= ' answered';
                if ($is_current) $cls .= ' active';
            ?>
                <a href="test.php?section=<?php echo $section; ?>&q=<?php echo $i; ?>&type=<?php echo $test_type.$pkg_url; ?>" class="<?php echo $cls; ?>" id="nav_q_<?php echo $i; ?>"><?php echo $i; ?></a>
            <?php endfor; ?>
        </div>
    </footer>

    <script>
        let remainingTime = <?php echo $remaining_time; ?>;
        const mainTimer = document.getElementById('mainTimer');

        setInterval(() => {
            if(remainingTime <= 0) {
                document.getElementById('saveForm').submit();
            } else {
                remainingTime--;
                const m = Math.floor(remainingTime / 60).toString().padStart(2, '0');
                const s = (remainingTime % 60).toString().padStart(2, '0');
                mainTimer.textContent = `${m}:${s}`;
            }
        }, 1000);

        function saveAnswer(val) {
            const qId = document.querySelector('input[name="question_id"]').value;
            const sec = document.querySelector('input[name="section"]').value;
            fetch('save_answer.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: `question_id=${qId}&answer=${encodeURIComponent(val)}&section=${sec}`
            }).then(r=>r.json()).then(d=>{
                const navBtn = document.getElementById('nav_q_<?php echo $question_num; ?>');
                if (navBtn && !navBtn.classList.contains('answered')) navBtn.classList.add('answered');
            });
        }
        
        let saveTimeout;
        function autoSaveText() {
            clearTimeout(saveTimeout);
            const val = document.getElementById('textAnswer').value;
            document.getElementById('wordCount').textContent = `Words: ${val.trim().split(/\\s+/).filter(x=>x.length>0).length}`;
            saveTimeout = setTimeout(() => { saveAnswer(val); }, 1000);
        }
        if(document.getElementById('textAnswer')) autoSaveText();
    </script>
</body>
</html>
"""

with open('user/test.php', 'w') as f:
    f.write(php_logic + html_template)

print("test.php successfully rewritten!")
