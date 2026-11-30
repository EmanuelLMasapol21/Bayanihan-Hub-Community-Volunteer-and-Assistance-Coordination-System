const historyRecords = Array.isArray(window.SERVER_ATTENDANCE_HISTORY)
    ? [...window.SERVER_ATTENDANCE_HISTORY]
    : [];

const video = document.getElementById('cameraVideo');
const placeholder = document.getElementById('cameraPlaceholder');
const scanLine = document.getElementById('scanLine');
const statusMessage = document.getElementById('statusMessage');
const startButton = document.getElementById('startCamera');
const stopButton = document.getElementById('stopCamera');
const submitCodeButton = document.getElementById('submitCode');

let cameraStream = null;
let scanTimer = null;
let detector = null;
let scanLocked = false;
let isSubmitting = false;

function showMessage(message, type = 'info') {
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
    const input = document.getElementById('manualCode');
    if (input) {
        input.value = code;
        input.focus();
    }
}

function extractActivityCode(rawInput) {
    let text = String(rawInput || '').trim();
    if (!text) return '';

    // Support JSON-encoded QR payloads if present
    if (text.startsWith('{') && text.endsWith('}')) {
        try {
            const parsed = JSON.parse(text);
            text = String(parsed.qr_code || parsed.code || parsed.activity_code || text).trim();
        } catch (e) {
            // Use raw text if not valid JSON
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
    submitCodeButton.disabled = true;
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

        document.getElementById('manualCode').value = '';
        showMessage(result.message, 'success');
        stopCamera();

    } catch (error) {
        showMessage('Network or server error while recording attendance. Please try again.', 'error');
    } finally {
        isSubmitting = false;
        submitCodeButton.disabled = false;
    }
}

async function startCamera() {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        showMessage(
            'Camera access is unavailable in this browser. Use the manual activity code field instead.',
            'error'
        );
        return;
    }

    if (!('BarcodeDetector' in window)) {
        showMessage(
            'QR scanning is not supported by this browser. Use the manual activity code field instead.',
            'error'
        );
        return;
    }

    try {
        const supported = await BarcodeDetector.getSupportedFormats();

        if (!supported.includes('qr_code')) {
            throw new Error('QR code detection is not supported by this browser.');
        }

        detector = new BarcodeDetector({ formats: ['qr_code'] });

        cameraStream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: { ideal: 'environment' } },
            audio: false
        });

        video.srcObject = cameraStream;
        await video.play();

        video.style.display = 'block';
        placeholder.style.display = 'none';
        scanLine.style.display = 'block';

        startButton.disabled = true;
        stopButton.disabled = false;

        showMessage('Camera is active. Point it at an activity QR code.', 'info');

        scanTimer = setInterval(scanFrame, 350);

    } catch (error) {
        showMessage(
            error.message || 'Unable to start the camera. Check camera permission and try again.',
            'error'
        );
        stopCamera();
    }
}

async function scanFrame() {
    if (!detector || video.readyState < 2 || scanLocked || isSubmitting) {
        return;
    }

    try {
        const codes = await detector.detect(video);

        if (codes.length && codes[0].rawValue) {
            scanLocked = true;
            await checkIn(codes[0].rawValue, 'QR Scan');

            setTimeout(() => {
                scanLocked = false;
            }, 1500);
        }

    } catch (error) {
        // Continue scanning if a frame cannot be read.
    }
}

function stopCamera() {
    if (scanTimer) {
        clearInterval(scanTimer);
        scanTimer = null;
    }

    if (cameraStream) {
        cameraStream.getTracks().forEach(track => track.stop());
        cameraStream = null;
    }

    video.pause();
    video.srcObject = null;
    video.style.display = 'none';

    placeholder.style.display = 'block';
    scanLine.style.display = 'none';

    startButton.disabled = false;
    stopButton.disabled = true;
}

startButton.addEventListener('click', startCamera);

stopButton.addEventListener('click', () => {
    stopCamera();
    showMessage('Camera stopped.', 'info');
});

submitCodeButton.addEventListener('click', () => {
    checkIn(document.getElementById('manualCode').value, 'Manual');
});

document.getElementById('manualCode').addEventListener('keydown', event => {
    if (event.key === 'Enter') {
        event.preventDefault();
        checkIn(event.target.value, 'Manual');
    }
});

renderHistory();

window.addEventListener('pagehide', stopCamera);