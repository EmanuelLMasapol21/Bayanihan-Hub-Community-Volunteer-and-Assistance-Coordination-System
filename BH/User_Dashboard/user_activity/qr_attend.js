const historyRecords = Array.isArray(window.SERVER_ATTENDANCE_HISTORY)
    ? [...window.SERVER_ATTENDANCE_HISTORY]
    : [];

const cameraBox = document.getElementById('cameraBox');
const placeholder = document.getElementById('cameraPlaceholder');
const scanLine = document.getElementById('scanLine');
const statusMessage = document.getElementById('statusMessage');
const startButton = document.getElementById('startCamera');
const stopButton = document.getElementById('stopCamera');
const submitCodeButton = document.getElementById('submitCode');
const manualCodeInput = document.getElementById('manualCode');

let html5QrScanner = null;
let scanLocked = false;
let isSubmitting = false;

function showMessage(message, type = 'info') {
    if (!statusMessage) return;
    statusMessage.textContent = message;
    statusMessage.className = 'status-message ' + type;
}

function escapeHTML(value) {
    return String(value ?? '').replace(/[&<>"']/g, char => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    }[char]));
}

function renderHistory() {
    const list = document.getElementById('historyList');
    if (!list) return;

    if (!historyRecords.length) {
        list.innerHTML = '<p class="history-empty">No attendance records yet.</p>';
        return;
    }

    list.innerHTML = historyRecords.map(record => `
        <div class="history-row">
            <div>
                <strong>${escapeHTML(record.activity)}</strong>
                <small>
                    Activity Code: ${escapeHTML(record.code)}
                    · Record ID: ${escapeHTML(record.displayId || '')}
                    · Method: ${escapeHTML(record.method || 'QR Scan')}
                </small>
            </div>
            <div>
                <strong>${escapeHTML(record.date)}</strong>
                <small>${escapeHTML(record.time)}</small>
            </div>
        </div>
    `).join('');
}

function fillManualCode(code) {
    if (manualCodeInput) {
        manualCodeInput.value = String(code || '').toUpperCase();
        manualCodeInput.focus();
        showMessage(`Code ${manualCodeInput.value} filled in. Press Check In to record attendance.`, 'info');
    }
}

function extractActivityCode(rawInput) {
    let text = String(rawInput || '').trim();
    if (!text) return '';

    if (text.startsWith('{') && text.endsWith('}')) {
        try {
            const parsed = JSON.parse(text);
            text = String(parsed.qr_code || parsed.code || parsed.activity_code || text).trim();
        } catch (e) {
            // Keep raw text if not valid JSON
        }
    }

    return text.toUpperCase();
}

async function checkIn(rawCode, method = 'Manual') {
    if (isSubmitting) return;

    const code = extractActivityCode(rawCode);

    if (!code) {
        showMessage('Please scan or enter an activity QR code.', 'error');
        return;
    }

    isSubmitting = true;
    if (submitCodeButton) submitCodeButton.disabled = true;
    showMessage('Recording attendance...', 'info');

    try {
        const bodyData = new URLSearchParams();
        bodyData.append('ajax_action', 'check_in');
        bodyData.append('qr_code', code);
        bodyData.append('method', method);

        const response = await fetch('qr_attend.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
            },
            body: bodyData.toString()
        });

        const result = await response.json();

        if (!result.success) {
            showMessage(result.message || 'Unable to record attendance.', 'error');
            return;
        }

        if (result.record) {
            historyRecords.unshift(result.record);
            renderHistory();

            const matchedCode = String(result.record.code || code).toUpperCase();
            document.querySelectorAll('.activity-item').forEach(item => {
                if (String(item.dataset.code || '').toUpperCase() === matchedCode && !item.querySelector('.checked-in')) {
                    const label = document.createElement('span');
                    label.className = 'checked-in';
                    label.textContent = '✓ Attendance recorded';
                    item.appendChild(label);
                }
            });
        }

        if (manualCodeInput) manualCodeInput.value = '';
        showMessage(result.message, 'success');
        await stopCamera();

    } catch (error) {
        showMessage('Network or server error while recording attendance. Please try again.', 'error');
    } finally {
        isSubmitting = false;
        if (submitCodeButton) submitCodeButton.disabled = false;
    }
}

async function startCamera() {
    if (typeof Html5Qrcode === 'undefined') {
        showMessage('QR scanner library failed to load. Check your internet connection or use manual entry.', 'error');
        return;
    }

    if (html5QrScanner) return;

    let readerEl = document.getElementById('qrReaderContainer');
    if (!readerEl) {
        readerEl = document.createElement('div');
        readerEl.id = 'qrReaderContainer';
        readerEl.style.width = '100%';
        cameraBox.insertBefore(readerEl, placeholder);
    }

    placeholder.style.display = 'none';
    if (scanLine) scanLine.style.display = 'none';
    startButton.disabled = true;
    stopButton.disabled = false;
    showMessage('Starting camera...', 'info');

    try {
        html5QrScanner = new Html5Qrcode('qrReaderContainer');
        await html5QrScanner.start(
            { facingMode: 'environment' },
            { fps: 10, qrbox: { width: 220, height: 220 } },
            async (decodedText) => {
                if (scanLocked || isSubmitting) return;
                scanLocked = true;
                await checkIn(decodedText, 'QR Scan');
                setTimeout(() => { scanLocked = false; }, 1500);
            },
            () => {}
        );
        showMessage('Camera is active. Point it at an activity QR code.', 'info');
    } catch (error) {
        html5QrScanner = null;
        placeholder.style.display = 'block';
        startButton.disabled = false;
        stopButton.disabled = true;
        showMessage(
            'Camera access failed. Allow camera permission (requires localhost or HTTPS) or enter the code manually.',
            'error'
        );
    }
}

async function stopCamera() {
    const scanner = html5QrScanner;
    html5QrScanner = null;

    if (scanner) {
        try {
            await scanner.stop();
            scanner.clear();
        } catch (e) {}
    }

    const readerEl = document.getElementById('qrReaderContainer');
    if (readerEl) readerEl.remove();

    if (placeholder) placeholder.style.display = 'block';
    if (scanLine) scanLine.style.display = 'none';
    if (startButton) startButton.disabled = false;
    if (stopButton) stopButton.disabled = true;
}

if (startButton) {
    startButton.addEventListener('click', startCamera);
}

if (stopButton) {
    stopButton.addEventListener('click', async () => {
        await stopCamera();
        showMessage('Camera stopped.', 'info');
    });
}

if (submitCodeButton) {
    submitCodeButton.addEventListener('click', () => {
        checkIn(manualCodeInput ? manualCodeInput.value : '', 'Manual');
    });
}

if (manualCodeInput) {
    manualCodeInput.addEventListener('keydown', event => {
        if (event.key === 'Enter') {
            event.preventDefault();
            checkIn(event.target.value, 'Manual');
        }
    });
}

renderHistory();

window.addEventListener('pagehide', stopCamera);