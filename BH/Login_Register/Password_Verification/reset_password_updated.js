document.addEventListener('DOMContentLoaded', function () {
    // SHOW / HIDE PASSWORD CONTROLS
    document.querySelectorAll('.password-toggle').forEach(function (button) {
        button.addEventListener('click', function () {
            const target = document.getElementById(this.dataset.target);
            if (!target) return;

            const icon = this.querySelector('i');
            const showing = target.type === 'password';

            target.type = showing ? 'text' : 'password';
            if (icon) {
                icon.classList.toggle('fa-eye', !showing);
                icon.classList.toggle('fa-eye-slash', showing);
            }
            this.setAttribute('aria-label', showing ? 'Hide password' : 'Show password');
            this.setAttribute('aria-pressed', showing ? 'true' : 'false');
        });
    });

    const resetForm = document.getElementById('resetForm');
    if (!resetForm) return;

    const resetBtn = document.getElementById('resetBtn');

    // RE-ENABLE BUTTON IF USER NAVIGATES BACK
    window.addEventListener('pageshow', function (event) {
        if (event.persisted && resetBtn) {
            resetBtn.disabled = false;
            resetBtn.textContent = 'RESET PASSWORD';
        }
    });

    // INLINE ERROR DISPLAY HELPER
    function showError(text) {
        let alertBox = resetForm.previousElementSibling;
        if (!alertBox || alertBox.getAttribute('role') !== 'alert') {
            alertBox = document.createElement('div');
            alertBox.setAttribute('role', 'alert');
            alertBox.setAttribute('aria-live', 'polite');
            alertBox.style.cssText = 'padding:10px 14px; margin-bottom:14px; border-radius:6px; background:#fdecea; border-left:4px solid #c62828; color:#b71c1c; font-size:14px;';
            resetForm.parentNode.insertBefore(alertBox, resetForm);
        }
        alertBox.textContent = text;
    }

    // CLIENT-SIDE VALIDATION BEFORE SUBMITTING TO reset_password_updated.php
    resetForm.addEventListener('submit', function (event) {
        const password = document.getElementById('password')?.value || '';
        const confirmPassword = document.getElementById('confirm_password')?.value || '';

        const strongPasswordRegex = /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).{8,}$/;
        if (!strongPasswordRegex.test(password)) {
            event.preventDefault();
            showError('New password must be at least 8 characters and include an uppercase letter, a lowercase letter, a number, and a special character.');
            return;
        }

        if (password !== confirmPassword) {
            event.preventDefault();
            showError('New Password and Confirm New Password do not match.');
            return;
        }

        if (resetBtn) {
            resetBtn.disabled = true;
            resetBtn.textContent = 'RESETTING...';
        }
    });
});