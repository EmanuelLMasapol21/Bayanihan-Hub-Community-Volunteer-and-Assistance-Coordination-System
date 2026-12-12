document.addEventListener('DOMContentLoaded', function () {
    const registerForm = document.getElementById('registerForm');
    if (!registerForm) return;

    const messageBox = document.getElementById('message');
    const registerButton = document.getElementById('registerButton');

    // SHOW / HIDE PASSWORD CONTROLS
    document.querySelectorAll('.toggle-password').forEach(function (button) {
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

    // SET MAXIMUM BIRTH DATE (AT LEAST 13 YEARS OLD)
    const birthDateInput = document.getElementById('birthDate');
    if (birthDateInput && !birthDateInput.max) {
        const cutoff = new Date();
        cutoff.setFullYear(cutoff.getFullYear() - 13);
        birthDateInput.max = cutoff.toISOString().split('T')[0];
    }

    // DISPLAY MESSAGE
    function showMessage(text, type) {
        if (!messageBox) return;
        messageBox.textContent = text;
        messageBox.className = 'message ' + type;
        messageBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    // CLIENT-SIDE VALIDATION BEFORE SUBMITTING TO register.php
    registerForm.addEventListener('submit', function (event) {
        const firstNameInput = document.getElementById('firstName');
        const lastNameInput = document.getElementById('lastName');
        const middleNameInput = document.getElementById('middleName');
        const addressInput = document.getElementById('address');
        const emailInput = document.getElementById('email');
        const phoneInput = document.getElementById('phone');

        const firstName = (firstNameInput?.value || '').trim();
        const lastName = (lastNameInput?.value || '').trim();
        const middleName = (middleNameInput?.value || '').trim();
        const address = (addressInput?.value || '').trim();
        const email = (emailInput?.value || '').trim().toLowerCase();
        const phone = (phoneInput?.value || '').trim();
        const password = document.getElementById('password')?.value || '';
        const confirmPassword = document.getElementById('confirmPassword')?.value || '';
        const terms = document.getElementById('terms')?.checked || false;

        // Normalize trimmed values back to inputs
        if (firstNameInput) firstNameInput.value = firstName;
        if (lastNameInput) lastNameInput.value = lastName;
        if (middleNameInput) middleNameInput.value = middleName;
        if (addressInput) addressInput.value = address;
        if (emailInput) emailInput.value = email;
        if (phoneInput) phoneInput.value = phone;

        // Prevent whitespace-only required text fields
        if (!firstName || !lastName || !address) {
            event.preventDefault();
            showMessage('Please fill out all required fields without leaving blank spaces.', 'error');
            return;
        }

        if (!/^09[0-9]{9}$/.test(phone)) {
            event.preventDefault();
            showMessage('Please enter a valid 11-digit Philippine mobile number starting with 09.', 'error');
            return;
        }

        // Enforce strong password complexity (min 8 chars, upper, lower, number, symbol)
        const strongPasswordRegex = /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).{8,}$/;
        if (!strongPasswordRegex.test(password)) {
            event.preventDefault();
            showMessage(
                'Password must be at least 8 characters and include an uppercase letter, a lowercase letter, a number, and a special character.',
                'error'
            );
            return;
        }

        if (password !== confirmPassword) {
            event.preventDefault();
            showMessage('Password and Confirm Password do not match.', 'error');
            return;
        }

        if (!terms) {
            event.preventDefault();
            showMessage('Please agree to the Privacy Policy before registering.', 'error');
            return;
        }

        if (registerButton) {
            registerButton.disabled = true;
            registerButton.textContent = 'CREATING ACCOUNT...';
        }
    });

    // OPEN AND CLOSE PRIVACY POLICY MODAL
    const privacyModal = document.getElementById('privacyModal');
    const privacyLink = document.getElementById('privacyLink');
    const privacyClose = document.getElementById('privacyClose');
    const privacyCloseButtons = [
        privacyClose,
        document.getElementById('privacyDone')
    ];

    if (privacyLink && privacyModal) {
        privacyLink.addEventListener('click', function (event) {
            event.preventDefault();
            privacyModal.classList.add('show');
            document.body.style.overflow = 'hidden';
            if (privacyClose) privacyClose.focus();
        });
    }

    function closePrivacyModal() {
        if (!privacyModal) return;
        privacyModal.classList.remove('show');
        document.body.style.overflow = '';
        if (privacyLink) privacyLink.focus();
    }

    privacyCloseButtons.forEach(function (button) {
        if (button) {
            button.addEventListener('click', closePrivacyModal);
        }
    });

    if (privacyModal) {
        privacyModal.addEventListener('click', function (event) {
            if (event.target === privacyModal) {
                closePrivacyModal();
            }
        });
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && privacyModal && privacyModal.classList.contains('show')) {
            closePrivacyModal();
        }
    });
});