<style>
/* ieltsonlinetests Modal Recreation */
.iot-modal-content {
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
    color: #2fb9c3;
    font-size: 2.2rem;
    font-weight: 800;
    width: 100%;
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
}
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
    border: 1px solid #f1f5f9;
    box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);
    display: flex;
    flex-direction: column;
}
.iot-mode-icon {
    display: flex;
    justify-content: center;
    margin-bottom: 1rem;
}
.iot-mode-icon i {
    font-size: 3rem;
    color: #2d3e50;
}
.iot-mode-title {
    color: #2d3e50;
    font-size: 1.5rem;
    font-weight: 800;
    text-align: center;
    margin-bottom: 1rem;
}
.iot-mode-desc {
    display: flex;
    gap: 0.75rem;
    font-size: 0.85rem;
    color: #475569;
    margin-bottom: 2rem;
    align-items: flex-start;
}
.iot-mode-desc i {
    color: #2fb9c3;
    font-size: 1.25rem;
    margin-top: 2px;
}
.iot-step-title {
    color: #2d3e50;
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
.iot-custom-check {
    accent-color: #2fb9c3;
    width: 16px;
    height: 16px;
    margin-right: 8px;
    vertical-align: middle;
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
}
.iot-btn-start {
    background: linear-gradient(135deg, #27a2ac, #2fb9c3);
    color: white;
    border: none;
    border-radius: 25px;
    padding: 0.65rem 2.5rem;
    font-weight: 700;
    font-size: 0.95rem;
    margin: auto auto 0 auto;
    transition: all 0.2s;
    box-shadow: 0 4px 12px rgba(47,185,195,0.3);
    text-decoration: none;
    display: inline-block;
}
.iot-btn-start:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(47,185,195,0.4);
    color: white;
}

@media (max-width: 768px) {
    .iot-modal-body {
        flex-direction: column;
    }
}
</style>

<div class="modal fade" id="startTestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content iot-modal-content">
            <div class="iot-modal-header">
                <h5 class="iot-modal-title">Choose a mode</h5>
                <button type="button" class="iot-modal-close" data-bs-dismiss="modal"><i class="fas fa-times"></i></button>
            </div>
            
            <div class="iot-modal-body">
                <!-- Practice Mode -->
                <div class="iot-mode-card">
                    <div class="iot-mode-icon">
                        <img src="https://ieltsonlinetests.com/themes/gavias_aaps/images/practice-mode-icon.svg" height="45" alt="Practice Mode" onerror="this.src='data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'%232d3e50\' stroke-width=\'2\' stroke-linecap=\'round\' stroke-linejoin=\'round\'%3E%3Cpath d=\'M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20\'/%3E%3C/svg%3E';">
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

                        <ul class="iot-checkbox-list">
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
                        <img src="https://ieltsonlinetests.com/themes/gavias_aaps/images/simulation-mode-icon.svg" height="45" alt="Simulation Mode" onerror="this.src='data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'%232d3e50\' stroke-width=\'2\' stroke-linecap=\'round\' stroke-linejoin=\'round\'%3E%3Crect x=\'2\' y=\'3\' width=\'20\' height=\'14\' rx=\'2\' ry=\'2\'/%3E%3Cline x1=\'8\' y1=\'21\' x2=\'16\' y2=\'21\'/%3E%3Cline x1=\'12\' y1=\'17\' x2=\'12\' y2=\'21\'/%3E%3C/svg%3E';">
                    </div>
                    <div class="iot-mode-title">Simulation test mode</div>
                    <div class="iot-mode-desc">
                        <i class="far fa-lightbulb"></i>
                        <span>Simulation test mode is the best option to experience the real IELTS on computer.</span>
                    </div>

                    <div class="iot-step-title">Test information</div>
                    <div style="font-size:0.9rem; color:#475569; margin-bottom: 2rem;">
                        Full parts (32 minutes - 4 parts - 40 questions)
                    </div>

                    <div class="text-center mt-auto">
                        <form action="test.php" method="GET">
                            <input type="hidden" name="type" value="exam">
                            <input type="hidden" name="start" value="1">
                            <input type="hidden" name="section" id="modalExamSection" value="listening">
                            <input type="hidden" name="package" id="modalExamPackage" value="">
                            <button type="submit" class="iot-btn-start">Start Now</button>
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

    // Handle "Full parts" check/uncheck
    cbFull.addEventListener('change', function() {
        if(this.checked) {
            partCbs.forEach(cb => cb.checked = true);
        } else {
            partCbs.forEach(cb => cb.checked = false);
        }
    });

    // Handle individual part unchecking pulling off "Full parts"
    partCbs.forEach(cb => {
        cb.addEventListener('change', function() {
            if(!this.checked) {
                cbFull.checked = false;
            } else {
                // If all parts are checked, check "Full parts"
                const allChecked = Array.from(partCbs).every(c => c.checked);
                if(allChecked) cbFull.checked = true;
            }
        });
    });

    // Handle form submit to join parts
    document.getElementById('practiceForm').addEventListener('submit', function(e) {
        if (!cbFull.checked) {
            // we submit an array natively with parts[]
        }
    });
});

function openStartModal(section, packageId = '') {
    document.getElementById('modalSection').value = section;
    document.getElementById('modalPackage').value = packageId;
    document.getElementById('modalExamSection').value = section;
    document.getElementById('modalExamPackage').value = packageId;
    
    // Default config logic here if section is writing or speaking
    if(section === 'writing') {
        // Adjust part labels for writing
        document.querySelector('.iot-checkbox-list').innerHTML = `
            <li><label><input type="checkbox" class="iot-custom-check" id="cb-full" checked> Full parts (2 Tasks)</label></li>
            <li><label><input type="checkbox" name="parts[]" value="1" class="iot-custom-check cb-part" checked> Task 1</label></li>
            <li><label><input type="checkbox" name="parts[]" value="2" class="iot-custom-check cb-part" checked> Task 2</label></li>
        `;
        document.getElementById('timeLimit').innerHTML = `
            <option value="60" selected>60 mins</option>
            <option value="40">40 mins</option>
            <option value="20">20 mins</option>
            <option value="0">No limit</option>
        `;
    }
    
    var myModal = new bootstrap.Modal(document.getElementById('startTestModal'));
    myModal.show();
}
</script>
