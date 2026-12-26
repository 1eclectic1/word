/**
 * word-learn.js - Client-side interaction logic
 * (Telemetry completely removed – now handled server-side)
 *
 * Final version with all fixes:
 * - permanent readonly + inputmode=none (no Android soft keyboard)
 * - no .focus() calls from virtual keyboard
 * - physical keyboard handled at document level
 * - active row identified by .active-row class
 * - robust color cycling in Solve mode
 * - correct auto-scroll only when real history exists
 */

document.addEventListener('DOMContentLoaded', () => {
    if (document.body.dataset.solved === '1') {
        // board already locked by PHP
    }

    const form = document.getElementById('wordle-form');
    if (!form) return;

    // Guard any native submit
    form.addEventListener('submit', (e) => {
        const word = syncCurrentGuess();
        if (word.length !== 5) {
            e.preventDefault();
            alert('Please enter a full 5-letter word.');
            return;
        }
        if (document.body.dataset.solved === '1') {
            e.preventDefault();
        }
    });

    // ---------- helpers ----------
    function getActiveInputs() {
        const activeRow = document.querySelector('.word-row.active-row');
        if (!activeRow) return [];
        return Array.from(activeRow.querySelectorAll('.letter-box'));
    }

    // ---------- Virtual keyboard ----------
    document.querySelectorAll('.key').forEach(keyButton => {
        keyButton.addEventListener('click', (e) => {
            e.preventDefault();
            if (document.body.dataset.solved === '1') return;

            const action = keyButton.getAttribute('data-key');
            const inputs = getActiveInputs();
            if (inputs.length === 0) return;

            if (action === 'delete') {
                for (let i = inputs.length - 1; i >= 0; i--) {
                    if (inputs[i].value !== '') {
                        inputs[i].value = '';
                        break;
                    }
                }
                return;
            }

            if (action === 'enter') {
                submitIfComplete();
                return;
            }

            // Letter key
            const letter = action.toUpperCase();
            for (let i = 0; i < inputs.length; i++) {
                if (inputs[i].value === '') {
                    inputs[i].value = letter;
                    break;
                }
            }
        });
    });

    // ---------- Physical keyboard ----------
    document.addEventListener('keydown', (e) => {
        if (document.body.dataset.solved === '1') return;

        if (e.target.tagName === 'INPUT' && !e.target.classList.contains('letter-box')) {
            return;
        }

        const inputs = getActiveInputs();
        if (inputs.length === 0) return;

        if (e.key === 'Enter') {
            e.preventDefault();
            submitIfComplete();
            return;
        }

        if (e.key === 'Backspace') {
            e.preventDefault();
            for (let i = inputs.length - 1; i >= 0; i--) {
                if (inputs[i].value !== '') {
                    inputs[i].value = '';
                    break;
                }
            }
            return;
        }

        if (/^[a-zA-Z]$/.test(e.key)) {
            e.preventDefault();
            const letter = e.key.toUpperCase();
            for (let i = 0; i < inputs.length; i++) {
                if (inputs[i].value === '') {
                    inputs[i].value = letter;
                    break;
                }
            }
        }
    });

    // ---------- Solver mode: cycle colors ----------
    function cycleColor(box) {
        if (!box || !box.classList.contains('letter-box')) return;

        const r = box.getAttribute('data-row');
        const c = box.getAttribute('data-col');
        const hidden = document.getElementById(`color-${r}-${c}`);
        if (!hidden) return;

        const cycle = ['gray', 'green', 'yellow'];
        const currentIdx = cycle.indexOf(hidden.value);
        const nextIdx = (currentIdx + 1) % cycle.length;
        const nextState = cycle[nextIdx];

        box.classList.remove('state-gray', 'state-yellow', 'state-green');
        box.classList.add(`state-${nextState}`);
        hidden.value = nextState;
    }

    function setupColorCycling() {
        document.querySelectorAll('.letter-box[data-clickable="true"]').forEach(box => {
            box.style.pointerEvents = 'auto';
            box.style.cursor = 'pointer';

            ['click', 'pointerdown', 'touchstart', 'mousedown'].forEach(evt => {
                box.addEventListener(evt, (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    cycleColor(box);
                }, true);
            });
        });

        // Fallback on the row
        const activeRow = document.querySelector('.word-row.active-row');
        if (activeRow) {
            activeRow.addEventListener('click', (e) => {
                const box = e.target.closest('.letter-box[data-clickable="true"]');
                if (box) {
                    e.preventDefault();
                    cycleColor(box);
                }
            }, true);
        }
    }

    setupColorCycling();

    // ---------- Suggestions toggle ----------
    const toggleBtn = document.getElementById('toggle-suggestions-btn');
    const predictionsContent = document.getElementById('predictions-content');

    if (toggleBtn && predictionsContent) {
        const isHidden = localStorage.getItem('hideSuggestions') === 'true';
        if (isHidden) {
            predictionsContent.style.display = 'none';
            toggleBtn.textContent = 'Show Suggestions';
            toggleBtn.classList.add('btn-disabled');
        }

        toggleBtn.addEventListener('click', () => {
            const currentlyHidden = predictionsContent.style.display === 'none';
            if (currentlyHidden) {
                predictionsContent.style.display = 'block';
                toggleBtn.textContent = 'Hide Suggestions';
                toggleBtn.classList.remove('btn-disabled');
                localStorage.setItem('hideSuggestions', 'false');
            } else {
                predictionsContent.style.display = 'none';
                toggleBtn.textContent = 'Show Suggestions';
                toggleBtn.classList.add('btn-disabled');
                localStorage.setItem('hideSuggestions', 'true');
            }
        });
    }

    // ---------- Auto-scroll to suggestions (only when real history exists) ----------
    const panel = document.getElementById('predictions');
    const completedRows = document.querySelectorAll('.word-row:not(.active-row)');
    const hasRealHistory = Array.from(completedRows).some(row => {
        return Array.from(row.querySelectorAll('.letter-box')).some(box => box.value.trim() !== '');
    });

    if (panel && hasRealHistory && localStorage.getItem('hideSuggestions') !== 'true') {
        setTimeout(() => {
            panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }, 100);
    }
});

// ===== GLOBAL HELPERS =====

function syncCurrentGuess() {
    const activeRow = document.querySelector('.word-row.active-row');
    if (!activeRow) return '';

    let word = '';
    activeRow.querySelectorAll('.letter-box').forEach(box => {
        word += (box.value || '').trim().toUpperCase();
    });
    return word.toLowerCase();
}

function submitIfComplete() {
    const form = document.getElementById('wordle-form');
    if (!form) return;

    const word = syncCurrentGuess();

    if (word.length !== 5) {
        alert('Please enter a full 5-letter word.');
        return;
    }

    if (document.body.dataset.solved === '1') {
        return;
    }

    document.activeElement?.blur();

    const currentGuessInput = document.getElementById('current-guess');
    if (currentGuessInput) {
        currentGuessInput.value = word;
    }

    form.submit();
}

function triggerReset() {
    const actionInput = document.getElementById('form-action');
    if (actionInput) {
        actionInput.value = 'clear';
    }
    const form = document.getElementById('wordle-form');
    if (form) form.submit();
}
