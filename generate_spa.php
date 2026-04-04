<?php
$top_file = 'user/test_new.php';
$content = file_get_contents($top_file);

$html = <<<HTML
// Replace the \$question logic with \$all_questions
\$all_questions = getAllQuestionsForSection(\$_SESSION['test_session'], \$section);
\$selected_parts_json = json_encode(isset(\$_GET['parts']) ? \$_GET['parts'] : ['1','2','3','4']);
\$progress_map_json = json_encode(\$progress_map);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test Interface - <?php echo htmlspecialchars(\$website_title); ?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <style>
        :root {
            --primary: #2fb9c3;
            --primary-hover: #27a2ac;
            --navy: #2d3e50;
            --bg: #f8f9fa;
            --text-main: #333;
            --gray-light: #e2e8f0;
            --gray-text: #64748b;
        }
        body {
            margin: 0;
            background: var(--bg);
            font-family: 'Inter', sans-serif;
            color: var(--text-main);
            overflow-x: hidden;
            padding-top: 70px;
            padding-bottom: 90px;
        }
        /* Top Navigation */
        .test-header {
            position: fixed;
            top: 0; left: 0; right: 0;
            height: 70px;
            background: white;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 2rem;
            z-index: 1000;
        }
        .header-logo {
            font-size: 1.5rem;
            font-weight: 800;
            color: var(--navy);
            text-decoration: none;
        }
        .header-logo span { color: var(--primary); }
        .timer-container {
            display: flex;
            align-items: center;
            gap: 10px;
            color: var(--navy);
            font-weight: 600;
            font-size: 1.1rem;
        }
        .timer-container i { color: var(--primary); font-size: 1.5rem; }
        .header-actions {
            display: flex;
            align-items: center;
            gap: 1.5rem;
        }
        .save-status {
            color: #10B981;
            font-size: 0.9rem;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 5px;
            opacity: 0;
            transition: opacity 0.3s;
        }
        .save-status.show { opacity: 1; }
        .icon-btn {
            background: none; border: none; color: var(--navy);
            font-size: 1.2rem; cursor: pointer; padding: 5px;
        }
        .btn-review {
            border: 1px solid var(--gray-light);
            background: white; border-radius: 20px;
            padding: 0.4rem 1rem; color: var(--navy); font-weight: 600;
        }
        .btn-submit {
            background: var(--primary); color: white;
            border: none; border-radius: 20px;
            padding: 0.5rem 1.5rem; font-weight: 600;
            display: flex; align-items: center; gap: 8px; cursor: pointer;
        }
        .btn-submit:hover { background: var(--primary-hover); }

        /* Main Container */
        .main-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 2rem 1rem;
        }
        
        .part-container {
            background: white;
            padding: 2rem;
            border-radius: 12px;
            border: 1px solid var(--gray-light);
            margin-bottom: 2rem;
            box-shadow: 0 4px 6px rgba(0,0,0,0.02);
        }
        .part-header {
            font-size: 1.5rem;
            color: var(--navy);
            font-weight: 700;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid var(--gray-light);
        }
        .question-group-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
        }
        .q-range {
            color: var(--primary);
            font-size: 1.2rem;
            font-weight: 700;
        }
        .btn-listen {
            border: 1px solid var(--gray-light);
            border-radius: 20px;
            padding: 0.3rem 0.8rem;
            font-size: 0.85rem;
            background: #f8fafc;
            color: var(--navy);
            cursor: pointer;
            font-weight: 500;
            display: flex; align-items: center; gap: 5px;
        }
        .btn-listen:hover { background: var(--gray-light); }

        .directions {
            font-style: italic;
            margin-bottom: 1rem;
            font-size: 0.95rem;
        }
        .limit-rules {
            color: #dc2626; /* red */
            font-weight: 700;
            font-style: italic;
        }
        .table-responsive { overflow-x: auto; margin-bottom: 2rem; }
        .test-table {
            width: 100%; border-collapse: collapse; border: 1px solid var(--gray-light);
        }
        .test-table th, .test-table td {
            border: 1px solid var(--gray-light);
            padding: 1rem;
            vertical-align: middle;
        }
        .test-table th { background: #f8fafc; text-align: left; font-weight: 600; }
        
        .q-circle {
            background: var(--primary);
            color: white;
            width: 24px; height: 24px;
            border-radius: 50%;
            display: inline-flex; justify-content: center; align-items: center;
            font-size: 0.8rem; font-weight: 700;
            margin-right: 8px;
        }
        .test-input {
            border: 1px solid #cbd5e1;
            border-radius: 20px;
            padding: 0.4rem 1rem;
            font-family: inherit;
            font-size: 0.95rem;
            outline: none;
            width: 200px;
            transition: all 0.2s;
        }
        .test-input:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(47,185,195,0.2); }
        .test-input.is-filled { background: #f0fdfa; }

        /* Audio Player Bar */
        .global-audio-bar {
            position: fixed;
            top: 70px; left: 0; right: 0;
            background: #f8fafc;
            border-bottom: 1px solid var(--gray-light);
            padding: 0.75rem 2rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            z-index: 999;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            display: none; /* hidden until listen is clicked */
        }
        .audio-controls { display: flex; align-items: center; gap: 10px; }
        .play-btn {
            background: var(--primary); color: white;
            border: none; border-radius: 50%; width: 36px; height: 36px;
            display: flex; align-items: center; justify-content: center; cursor: pointer;
        }
        .skip-btn {
            background: none; border: 1px solid var(--gray-text); color: var(--navy);
            border-radius: 50%; width: 30px; height: 30px;
            display: flex; align-items: center; justify-content: center; cursor: pointer; font-size: 0.7rem;
        }
        .time-display { font-size: 0.85rem; font-weight: 500; color: var(--navy); min-width: 90px; }
        .seek-bar { flex: 1; accent-color: var(--primary); cursor: pointer; }

        /* Floating Nav */
        .floating-nav {
            position: fixed;
            right: 2rem; bottom: 120px;
            display: flex; flex-direction: column; gap: 10px;
            z-index: 100;
        }
        .nav-circle {
            width: 45px; height: 45px;
            background: white; border: 2px solid var(--primary); color: var(--primary);
            border-radius: 50%; display: flex; align-items: center; justify-content: center;
            font-size: 1.2rem; cursor: pointer; transition: all 0.2s; text-decoration: none;
        }
        .nav-circle:hover { background: var(--primary); color: white; }

        /* Bottom Pagination / Navigator */
        .bottom-navigator {
            position: fixed;
            bottom: 0; left: 0; right: 0;
            background: white;
            border-top: 1px solid var(--gray-light);
            height: 80px;
            display: flex;
            align-items: stretch;
            z-index: 1000;
        }
        .nav-part-box {
            flex: 1; border-right: 1px solid var(--gray-light);
            display: flex; flex-direction: column; justify-content: center; align-items: center;
            cursor: pointer; position: relative; transition: all 0.2s;
            padding: 0.5rem;
        }
        .nav-part-box:last-child { border-right: none; }
        .nav-part-box.active { background: #f8fafc; border-top: 3px solid var(--primary); margin-top: -1px; }
        .nav-part-title { font-weight: 700; color: var(--navy); margin-bottom: 5px; }
        .nav-part-stats { font-size: 0.8rem; color: var(--gray-text); }
        .nav-q-bubbles { display: flex; flex-wrap: wrap; gap: 4px; justify-content: center; margin-top: 5px; display: none; }
        .nav-part-box.active .nav-part-title, .nav-part-box.active .nav-part-stats { display: none; }
        .nav-part-box.active .nav-q-bubbles { display: flex; }
        
        .nav-bubble {
            width: 22px; height: 22px; border-radius: 50%;
            border: 1px solid #cbd5e1; font-size: 0.7rem;
            display: flex; align-items: center; justify-content: center;
            color: var(--gray-text); background: white; text-decoration: none;
        }
        .nav-bubble.answered {
            background: var(--primary);
            border-color: var(--primary);
            color: white;
            font-weight: bold;
        }
    </style>
</head>
<body>

    <!-- Header -->
    <header class="test-header">
        <a href="index.php" class="header-logo">IELTS<span>Practice</span></a>
        
        <div class="timer-container">
            <i class="far fa-clock"></i>
            <span id="headerTimer"><?php echo gmdate('i:s', \$remaining_time); ?></span> remaining
        </div>

        <div class="header-actions">
            <div class="save-status" id="saveStatus">Saved <i class="fas fa-check"></i></div>
            <button class="icon-btn"><i class="fas fa-edit"></i></button>
            <button class="icon-btn" onclick="toggleFullScreen()"><i class="fas fa-expand"></i></button>
            <button class="icon-btn"><i class="fas fa-bars"></i></button>
            <button class="btn-review"><i class="fas fa-search me-1"></i> Review</button>
            <button class="btn-submit" onclick="submitTest()"><i class="far fa-paper-plane"></i> Submit</button>
        </div>
    </header>

    <!-- Global Audio Player (Hidden Initially) -->
    <div class="global-audio-bar" id="audioBar">
        <div class="audio-controls">
            <button class="skip-btn" onclick="skipAudio(-5)"><i class="fas fa-undo"></i> 5</button>
            <button class="play-btn" id="playBtn" onclick="togglePlay()"><i class="fas fa-play"></i></button>
            <button class="skip-btn" onclick="skipAudio(5)"><i class="fas fa-redo"></i> 5</button>
        </div>
        <div class="time-display" id="audioTime">00:00 / 00:00</div>
        <input type="range" class="seek-bar" id="audioSeek" value="0" step="0.1">
        <button class="icon-btn"><i class="fas fa-volume-up"></i></button>
        <audio id="globalAudio" src=""></audio>
    </div>

    <!-- Main Content -->
    <div class="main-container">
        <?php
        // Organize questions by Part
        \$parts = [];
        // Assuming 40 questions -> 10 per part
        foreach (\$all_questions as \$q) {
            \$q_num = \$q['question_order'];
            \$part_id = ceil(\$q_num / 10);
            if (\$part_id > 4) \$part_id = 4;
            
            if (!isset(\$parts[\$part_id])) {
                \$parts[\$part_id] = [
                    'questions' => [],
                    'audio_id' => \$q['audio_id'] ?? null,
                    'audio_url' => '', // fetch later
                    'passage_id' => \$q['passage_id'] ?? null
                ];
            }
            \$parts[\$part_id]['questions'][] = \$q;
        }

        // Output each part block
        foreach (\$parts as \$p_num => \$p_data) {
            // Check if this part is selected
            \$is_hidden = !in_array(\$p_num, json_decode(\$selected_parts_json, true)) ? 'style="display:none;"' : '';
            
            // Get audio URL if listening
            \$audio_url = '';
            if (\$section == 'listening' && \$p_data['audio_id']) {
                \$stmt = \$conn->prepare("SELECT audio_file FROM ielts_audio WHERE id = ?");
                \$stmt->bind_param("i", \$p_data['audio_id']);
                \$stmt->execute();
                \$res = \$stmt->get_result()->fetch_assoc();
                if (\$res) \$audio_url = \$res['audio_file'];
            }
            
            echo "<div class='part-container' data-part='{\$p_num}' {\$is_hidden} id='partBlock{\$p_num}'>";
            echo "<div class='part-header'>Part {\$p_num}</div>";
            
            \$min_q = \$p_data['questions'][0]['question_order'];
            \$max_q = \$p_data['questions'][count(\$p_data['questions'])-1]['question_order'];
            
            echo "<div class='question-group-header'>";
            echo "<div class='q-range'>Questions {\$min_q}-{\$max_q}</div>";
            if (\$section == 'listening' && !empty(\$audio_url)) {
                echo "<button class='btn-listen' onclick='loadAudio(\"{\$audio_url}\")'><i class='fas fa-headphones'></i> Listen from here</button>";
            }
            echo "</div>";
            
            echo "<div class='directions'>Complete the notes below.</div>";
            echo "<div class='limit-rules'>NO MORE THAN THREE WORDS AND/OR A NUMBER</div>";

            // Render Questions as a simple list with pill inputs
            echo "<div class='table-responsive'><table class='test-table'>";
            foreach (\$p_data['questions'] as \$q) {
                \$q_num = \$q['question_order'];
                // Check if answered
                \$ans = '';
                if (!empty(\$progress_map[\$q_num])) { 
                    // To maintain state over refresh, query jawaban_user (omitted for brevity, let's assume empty for SPA since it relies on JS, actually we SHOULD prepopulate it)
                    // For now, let's just use what's in progress_map boolean. 
                    // Realistically we need the exact answer text.
                }
                
                // Get answer from DB
                \$stmt = \$conn->prepare("SELECT jawaban FROM jawaban_user WHERE test_session=? AND id_soal=?");
                \$stmt->bind_param("si", \$_SESSION['test_session'], \$q['id']);
                \$stmt->execute();
                \$ansDb = \$stmt->get_result()->fetch_assoc();
                \$val = \$ansDb ? htmlspecialchars(\$ansDb['jawaban'], ENT_QUOTES) : '';
                \$filled_class = \$ansDb ? 'is-filled' : '';
                
                echo "<tr>";
                echo "<td>{\$q['question_text']}</td>";
                echo "<td><div class='q-circle'>{\$q_num}</div> <input type='text' class='test-input {\$filled_class}' data-qid='{\$q['id']}' data-qnum='{\$q_num}' data-part='{\$p_num}' value='{\$val}' placeholder='Test Answer'></td>";
                echo "</tr>";
            }
            echo "</table></div>";
            
            echo "</div>"; // end part container
        }
        ?>
    </div>

    <!-- Floating Navigation -->
    <div class="floating-nav">
        <a href="#" onclick="navToPrevPart(); return false;" class="nav-circle"><i class="fas fa-chevron-left"></i></a>
        <a href="#" onclick="navToNextPart(); return false;" class="nav-circle"><i class="fas fa-chevron-right"></i></a>
    </div>

    <!-- Bottom Navigator -->
    <div class="bottom-navigator">
        <?php
        for (\$i = 1; \$i <= 4; \$i++) {
            \$is_hidden = !in_array(\$i, json_decode(\$selected_parts_json, true)) ? 'style="display:none;"' : '';
            \$active_class = (\$i == 1) ? 'active' : '';
            
            echo "<div class='nav-part-box {\$active_class}' data-targetpart='{\$i}' {\$is_hidden} onclick='activatePart({\$i})'>";
            echo "<div class='nav-part-title'>Part {\$i}</div>";
            echo "<div class='nav-part-stats' id='statsP{\$i}'>0 of 10 questions</div>";
            echo "<div class='nav-q-bubbles'>";
            
            // Build 10 bubbles
            \$start = (\$i-1)*10 + 1;
            \$end = \$i*10;
            for (\$j = \$start; \$j <= \$end; \$j++) {
                \$ansDb2 = false; // Simplified
                \$ans_class = '';
                if(isset(\$progress_map[\$j]) && \$progress_map[\$j]) {
                    \$stmt = \$conn->prepare("SELECT id FROM jawaban_user WHERE test_session=? AND section=? AND id_soal=(SELECT id FROM test_questions WHERE test_session=? AND question_order=?)");
                    \$stmt->bind_param("sssi", \$_SESSION['test_session'], \$section, \$_SESSION['test_session'], \$j);
                    \$stmt->execute();
                    if(\$stmt->get_result()->num_rows > 0) \$ans_class = 'answered';
                }
                echo "<a href='#q{\$j}' class='nav-bubble {\$ans_class}' id='bubble{\$j}'>{\$j}</a>";
            }
            
            echo "</div>"; // end nav-q-bubbles
            echo "</div>"; // end nav-part-box
        }
        ?>
    </div>

    <form id="submitForm" action="test.php" method="POST" style="display:none;">
        <input type="hidden" name="action" value="submit_test">
        <input type="hidden" name="section" value="<?php echo \$section; ?>">
    </form>

    <script>
        const testSession = "<?php echo \$_SESSION['test_session']; ?>";
        const section = "<?php echo \$section; ?>";
        const testType = "<?php echo \$test_type; ?>";
        let saveTimeout;
        
        // Auto-save logic
        $('.test-input').on('keyup', function() {
            clearTimeout(saveTimeout);
            const input = $(this);
            const val = input.val();
            const qid = input.data('qid');
            const qnum = input.data('qnum');
            
            if(val.trim() !== '') {
                input.addClass('is-filled');
                \$('#bubble'+qnum).addClass('answered');
            } else {
                input.removeClass('is-filled');
                \$('#bubble'+qnum).removeClass('answered');
            }
            
            updatePartStats(input.data('part'));

            saveTimeout = setTimeout(() => {
                \$('#saveStatus').removeClass('show');
                $.ajax({
                    url: 'save_answer_ajax.php',
                    method: 'POST',
                    data: {
                        question_id: qid, answer: val, section: section, test_type: testType, question_num: qnum
                    },
                    success: function(res) {
                        if(res.status === 'success') {
                            \$('#saveStatus').addClass('show');
                            setTimeout(() => \$('#saveStatus').removeClass('show'), 2000);
                        }
                    }
                });
            }, 800);
        });

        // Initialize Stats
        function updatePartStats(partNum) {
            const total = \$('input[data-part="'+partNum+'"]').length;
            const filled = \$('input[data-part="'+partNum+'"].is-filled').length;
            \$('#statsP'+partNum).text(filled + " of " + total + " questions");
        }
        for(let i=1; i<=4; i++) updatePartStats(i);

        // Navigator Control
        let currentPart = 1;
        function activatePart(pId) {
            currentPart = pId;
            $('.nav-part-box').removeClass('active');
            $('.nav-part-box[data-targetpart="'+pId+'"]').addClass('active');
            
            // Scroll to part blocker
            $('html, body').animate({
                scrollTop: $("#partBlock" + pId).offset().top - 90
            }, 400);
        }

        // Float Nav
        function navToNextPart() {
            let next = currentPart + 1;
            if(next > 4) next = 4;
            activatePart(next);
        }
        function navToPrevPart() {
            let prev = currentPart - 1;
            if(prev < 1) prev = 1;
            activatePart(prev);
        }

        // Audio Player
        const audioEl = document.getElementById('globalAudio');
        function loadAudio(src) {
            $('#audioBar').slideDown();
            audioEl.src = src;
            audioEl.play();
            $('#playBtn').html('<i class="fas fa-pause"></i>');
        }
        function togglePlay() {
            if(audioEl.paused) {
                audioEl.play();
                $('#playBtn').html('<i class="fas fa-pause"></i>');
            } else {
                audioEl.pause();
                $('#playBtn').html('<i class="fas fa-play"></i>');
            }
        }
        function skipAudio(seconds) {
            audioEl.currentTime += seconds;
        }
        audioEl.addEventListener('timeupdate', () => {
            const cur = Math.floor(audioEl.currentTime);
            const total = Math.floor(audioEl.duration || 0);
            $('#audioTime').text(formatTime(cur) + ' / ' + formatTime(total));
            $('#audioSeek').val((cur / total) * 100 || 0);
        });
        $('#audioSeek').on('input', function() {
            const val = $(this).val();
            audioEl.currentTime = (val / 100) * audioEl.duration;
        });

        function formatTime(sec) {
            let m = Math.floor(sec / 60);
            let s = sec % 60;
            return m + ':' + (s < 10 ? '0'+s : s);
        }

        // Submit Test
        function submitTest() {
            if(confirm("Are you sure you want to submit your test answers?")) {
                let form = $('<form method="POST" action="test.php"><input type="hidden" name="action" value="submit_test"><input type="hidden" name="section" value="'+section+'"></form>');
                $('body').append(form);
                form.submit();
            }
        }

        // Timer countdown
        let timeRemaining = <?php echo \$remaining_time; ?>;
        setInterval(() => {
            if(timeRemaining > 0) {
                timeRemaining--;
                $('#headerTimer').text(formatTime(timeRemaining));
            } else {
                submitTest();
            }
        }, 1000);

        function toggleFullScreen() {
            if (!document.fullscreenElement) {
                document.documentElement.requestFullscreen();
            } else {
                if (document.exitFullscreen) {
                    document.exitFullscreen();
                }
            }
        }
    </script>
</body>
</html>
HTML;

file_put_contents($top_file, $html, FILE_APPEND);
echo "New test generated.";
?>
