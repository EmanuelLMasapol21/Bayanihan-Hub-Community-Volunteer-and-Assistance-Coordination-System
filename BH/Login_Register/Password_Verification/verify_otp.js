document.addEventListener('DOMContentLoaded', function () {
    const otpFields = [...document.querySelectorAll('.otp-grid input')];
    const otpForm = document.getElementById('otpForm');
    const verifyBtn = document.getElementById('verifyBtn');

    if (otpFields.length > 0) {
        otpFields[0].focus();
    }

    otpFields.forEach((field, index) => {
        field.addEventListener('input', () => {
            field.value = field.value.replace(/\D/g, '').slice(0, 1);

            if (field.value && otpFields[index + 1]) {
                otpFields[index + 1].focus();
            }
        });

        field.addEventListener('keydown', (event) => {
            if (event.key === 'Backspace' && !field.value && otpFields[index - 1]) {
                otpFields[index - 1].focus();
            } else if (event.key === 'ArrowLeft' && otpFields[index - 1]) {
                event.preventDefault();
                otpFields[index - 1].focus();
            } else if (event.key === 'ArrowRight' && otpFields[index + 1]) {
                event.preventDefault();
                otpFields[index + 1].focus();
            }
        });

        field.addEventListener('paste', (event) => {
            const digits = (event.clipboardData?.getData('text') || '')
                .replace(/\D/g, '')
                .slice(0, 6);

            if (digits) {
                event.preventDefault();

                digits.split('').forEach((digit, i) => {
                    if (otpFields[i]) {
                        otpFields[i].value = digit;
                    }
                });

                otpFields[Math.min(digits.length, otpFields.length - 1)].focus();
            }
        });
    });

    if (otpForm && verifyBtn) {
        otpForm.addEventListener('submit', function () {
            verifyBtn.disabled = true;
            verifyBtn.textContent = 'VERIFYING...';
        });

        window.addEventListener('pageshow', function (event) {
            if (event.persisted) {
                verifyBtn.disabled = false;
                verifyBtn.textContent = 'VERIFY OTP';
            }
        });
    }
});