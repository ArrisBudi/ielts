<style>
/* ===== IOT Choose-a-Mode Modal ===== */
.iot-modal-overlay {
    border-radius: 20px;
    border: none;
    background: linear-gradient(180deg, #f8fcfd 0%, #ffffff 100%);
    box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
    padding: 2rem;
}
.iot-modal-header {
    border-bottom: none;
    text-align: center;
    position: relative;
    padding-bottom: 1.5rem;
}
.iot-modal-title {
    color: var(--iot-teal);
    font-size: 2rem;
    font-weight: 800;
    width: 100%;
    font-family: var(--font-display);
}
.iot-modal-close {
    position: absolute;
    right: -10px;
    top: -10px;
    background: none;
    border: none;
    font-size: 1.5rem;
    color: #64748b;
    cursor: pointer;
    transition: color 0.2s;
}
.iot-modal-close:hover { color: #1e293b; }
.iot-modal-body {
    display: flex;
    gap: 2rem;
    padding: 0;
}
.iot-mode-card {
    flex: 1;
    background: white;
    border-radius: 20px;
    padding: 2rem;
    border: 2px solid #f1f5f9;
    box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);
    display: flex;
    flex-direction: column;
    transition: all 0.3s cubic-bezier(0.16, 1, 0.3, 1);
}
.iot-mode-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 32px rgba(0,0,0,0.1);
    border-color: var(--iot-teal-light);
}
.iot-mode-icon {
    display: flex;
    justify-content: center;
    margin-bottom: 1rem;
}
.iot-mode-icon img {
    height: 45px;
}
.iot-mode-icon .icon-fallback {
    width: 50px; height: 50px;
    border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.5rem;
}
.iot-mode-title {
    color: var(--iot-navy);
    font-size: 1.35rem;
    font-weight: 800;
    text-align: center;
    margin-bottom: 1rem;
    font-family: var(--font-display);
}
.iot-mode-desc {
    display: flex;
    gap: 0.75rem;
    font-size: 0.85rem;
    color: #475569;
    margin-bottom: 2rem;
    align-items: flex-start;
    line-height: 1.5;
}
.iot-mode-desc i {
    color: var(--iot-teal);
    font-size: 1.25rem;
    margin-top: 2px;
    flex-shrink: 0;
}
.iot-step-title {
    color: var(--iot-navy);
    font-weight: 700;
    font-size: 0.95rem;
    margin-bottom: 1rem;
}
.iot-checkbox-list {
    list-style: none;
    padding: 0;
    margin-bottom: 1.5rem;
}
.iot-checkbox-list li {
    margin-bottom: 0.75rem;
    font-size: 0.9rem;
    color: #333;
}
.iot-checkbox-list li label {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    cursor: pointer;
}
.iot-custom-check {
    accent-color: var(--iot-teal);
    width: 18px;
    height: 18px;
    cursor: pointer;
    border-radius: 4px;
    flex-shrink: 0;
}
.iot-select {
    width: 100%;
    padding: 0.75rem 1rem;
    border-radius: 25px;
    border: 1px solid #e2e8f0;
    color: #64748b;
    font-size: 0.9rem;
    appearance: none;
    background: url('data:image/svg+xml;utf8,<svg width="14" height="8" viewBox="0 0 14 8" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M1 1L7 7L13 1" stroke="%2394A3B8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>') no-repeat right 1rem center;
    margin-bottom: 2rem;
    outline: none;
    transition: border-color 0.2s;
}
.iot-select:focus { border-color: var(--iot-teal); }

.iot-btn-start {
    background: linear-gradient(135deg, var(--iot-teal-hover), var(--iot-teal));
    color: white;
    border: none;
    border-radius: 25px;
    padding: 0.65rem 2.5rem;
    font-weight: 700;
    font-size: 0.95rem;
    margin: auto auto 0 auto;
    transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
    box-shadow: 0 4px 12px rgba(47,185,195,0.3);
    text-decoration: none;
    display: inline-block;
    cursor: pointer;
}
.iot-btn-start:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(47,185,195,0.4);
    color: white;
}
.iot-btn-start.sim-btn {
    background: linear-gradient(135deg, #27A2AC, var(--iot-teal));
}

.iot-test-info {
    font-size: 0.9rem;
    color: #475569;
    margin-bottom: 2rem;
    line-height: 1.6;
}

@media (max-width: 768px) {
    .iot-modal-body { flex-direction: column; }
    .iot-mode-card { padding: 1.5rem; }
}
</style>

<div class="modal fade" id="startTestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content iot-modal-overlay">
            <div class="iot-modal-header">
                <h5 class="iot-modal-title">Choose a mode</h5>
                <button type="button" class="iot-modal-close" data-bs-dismiss="modal"><i class="fas fa-times"></i></button>
            </div>
            
            <div class="iot-modal-body">
                <!-- Practice Mode -->
                <div class="iot-mode-card">
                    <div class="iot-mode-icon">
                        <div class="icon-fallback" style="background: #EFF6FF; color: var(--iot-navy);">
                            <i class="fas fa-book-reader"></i>
                        </div>
                    </div>
                    <div class="iot-mode-title">Practice mode</div>
                    <div class="iot-mode-desc">
                        <i class="far fa-lightbulb"></i>
                        <span>Practice mode is suitable for improving accuracy and time spent on each part.</span>
                    </div>
                    
                    <div class="iot-step-title">1. Choose part/task(s) you want to practice:</div>
                    <form id="practiceForm" action="test.php" method="GET">
                        <input type="hidden" name="type" value="practice_test">
                        <input type="hidden" name="start" value="1">
                        <input type="hidden" name="section" id="modalSection" value="listening">
                        <input type="hidden" name="package" id="modalPackage" value="">

                        <ul class="iot-checkbox-list" id="practicePartList">
                            <li><label><input type="checkbox" class="iot-custom-check" id="cb-full" checked> Full parts (4 parts - 40 questions)</label></li>
                            <li><label><input type="checkbox" name="parts[]" value="1" class="iot-custom-check cb-part" checked> Part 1 (10 questions)</label></li>
                            <li><label><input type="checkbox" name="parts[]" value="2" class="iot-custom-check cb-part" checked> Part 2 (10 questions)</label></li>
                            <li><label><input type="checkbox" name="parts[]" value="3" class="iot-custom-check cb-part" checked> Part 3 (10 questions)</label></li>
                            <li><label><input type="checkbox" name="parts[]" value="4" class="iot-custom-check cb-part" checked> Part 4 (10 questions)</label></li>
                        </ul>

                        <div class="iot-step-title">2. Choose a time limit:</div>
                        <select id="timeLimit" name="duration" class="iot-select">
                            <option value="40">40 mins</option>
                            <option value="32" selected>32 mins</option>
                            <option value="20">20 mins</option>
                            <option value="0">No limit</option>
                        </select>

                        <div class="text-center mt-auto">
                            <button type="submit" class="iot-btn-start">Start Now</button>
                        </div>
                    </form>
                </div>

                <!-- Simulation Mode -->
                <div class="iot-mode-card">
                    <div class="iot-mode-icon">
                        <div class="icon-fallback" style="background: var(--iot-teal-light); color: var(--iot-navy);">
                            <i class="fas fa-desktop"></i>
                        </div>
                    </div>
                    <div class="iot-mode-title">Simulation test mode</div>
                    <div class="iot-mode-desc">
                        <i class="far fa-lightbulb"></i>
                        <span>Simulation test mode is the best option to experience the real IELTS on computer.</span>
                    </div>

                    <div class="iot-step-title">Test information</div>
                    <div class="iot-test-info" id="simTestInfo">
                        Full parts (30 minutes - 4 parts - 40 questions)
                    </div>

                    <div class="text-center mt-auto">
                        <form action="test.php" method="GET">
                            <input type="hidden" name="type" value="exam">
                            <input type="hidden" name="start" value="1">
                            <input type="hidden" name="section" id="modalExamSection" value="listening">
                            <input type="hidden" name="package" id="modalExamPackage" value="">
                            <button type="submit" class="iot-btn-start sim-btn">Start Now</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const cbFull = document.getElementById('cb-full');
    const partCbs = document.querySelectorAll('.cb-part');

    if (cbFull) {
        cbFull.addEventListener('change', function() {
            partCbs.forEach(cb => cb.checked = this.checked);
        });

        partCbs.forEach(cb => {
            cb.addEventListener('change', function() {
                if(!this.checked) {
                    cbFull.checked = false;
                } else {
                    cbFull.checked = Array.from(partCbs).every(c => c.checked);
                }
            });
        });
    }
});

// Section-specific configuration for IELTS
const sectionConfig = {
    listening: {
        parts: `
            <li><label><input type="checkbox" class="iot-custom-check" id="cb-full" checked> Full parts (4 parts - 40 questions)</label></li>
            <li><label><input type="checkbox" name="parts[]" value="1" class="iot-custom-check cb-part" checked> Part 1 (10 questions)</label></li>
            <li><label><input type="checkbox" name="parts[]" value="2" class="iot-custom-check cb-part" checked> Part 2 (10 questions)</label></li>
            <li><label><input type="checkbox" name="parts[]" value="3" class="iot-custom-check cb-part" checked> Part 3 (10 questions)</label></li>
            <li><label><input type="checkbox" name="parts[]" value="4" class="iot-custom-check cb-part" checked> Part 4 (10 questions)</label></li>
        `,
        timeOptions: `
            <option value="40">40 mins</option>
            <option value="30" selected>30 mins</option>
            <option value="20">20 mins</option>
            <option value="0">No limit</option>
        `,
        simInfo: 'Full parts (30 minutes - 4 parts - 40 questions)'
    },
    reading: {
        parts: `
            <li><label><input type="checkbox" class="iot-custom-check" id="cb-full" checked> Full parts (3 passages - 40 questions)</label></li>
            <li><label><input type="checkbox" name="parts[]" value="1" class="iot-custom-check cb-part" checked> Passage 1 (13 questions)</label></li>
            <li><label><input type="checkbox" name="parts[]" value="2" class="iot-custom-check cb-part" checked> Passage 2 (13 questions)</label></li>
            <li><label><input type="checkbox" name="parts[]" value="3" class="iot-custom-check cb-part" checked> Passage 3 (14 questions)</label></li>
        `,
        timeOptions: `
            <option value="60" selected>60 mins</option>
            <option value="40">40 mins</option>
            <option value="20">20 mins</option>
            <option value="0">No limit</option>
        `,
        simInfo: 'Full parts (60 minutes - 3 passages - 40 questions)'
    },
    writing: {
        parts: `
            <li><label><input type="checkbox" class="iot-custom-check" id="cb-full" checked> Full parts (2 Tasks)</label></li>
            <li><label><input type="checkbox" name="parts[]" value="1" class="iot-custom-check cb-part" checked> Task 1 — Data/Chart Description (150+ words, 20 mins)</label></li>
            <li><label><input type="checkbox" name="parts[]" value="2" class="iot-custom-check cb-part" checked> Task 2 — Essay (250+ words, 40 mins)</label></li>
        `,
        timeOptions: `
            <option value="60" selected>60 mins</option>
            <option value="40">40 mins</option>
            <option value="20">20 mins</option>
            <option value="0">No limit</option>
        `,
        simInfo: 'Full parts (60 minutes - 2 tasks)'
    },
    speaking: {
        parts: `
            <li><label><input type="checkbox" class="iot-custom-check" id="cb-full" checked> Full parts (3 Parts)</label></li>
            <li><label><input type="checkbox" name="parts[]" value="1" class="iot-custom-check cb-part" checked> Part 1 — Introduction & Interview (4-5 mins)</label></li>
            <li><label><input type="checkbox" name="parts[]" value="2" class="iot-custom-check cb-part" checked> Part 2 — Individual Long Turn / Cue Card (3-4 mins)</label></li>
            <li><label><input type="checkbox" name="parts[]" value="3" class="iot-custom-check cb-part" checked> Part 3 — Two-way Discussion (4-5 mins)</label></li>
        `,
        timeOptions: `
            <option value="15" selected>15 mins</option>
            <option value="11">11 mins</option>
            <option value="0">No limit</option>
        `,
        simInfo: 'Full parts (11-14 minutes - 3 parts)'
    }
};

function openStartModal(section, packageId = '') {
    document.getElementById('modalSection').value = section;
    document.getElementById('modalPackage').value = packageId;
    document.getElementById('modalExamSection').value = section;
    document.getElementById('modalExamPackage').value = packageId;
    
    const partList = document.getElementById('practicePartList');
    const timeLimit = document.getElementById('timeLimit');
    const simTestInfo = document.getElementById('simTestInfo');
    
    // Get config for the selected section (default to listening)
    const config = sectionConfig[section] || sectionConfig.listening;
    
    partList.innerHTML = config.parts;
    timeLimit.innerHTML = config.timeOptions;
    simTestInfo.textContent = config.simInfo;
    
    // Re-bind checkbox events
    const newFull = document.getElementById('cb-full');
    const newParts = document.querySelectorAll('.cb-part');
    if (newFull) {
        newFull.addEventListener('change', function() {
            newParts.forEach(cb => cb.checked = this.checked);
        });
        newParts.forEach(cb => {
            cb.addEventListener('change', function() {
                if (!this.checked) newFull.checked = false;
                else newFull.checked = Array.from(newParts).every(c => c.checked);
            });
        });
    }
    
    var myModal = new bootstrap.Modal(document.getElementById('startTestModal'));
    myModal.show();
}
</script>
