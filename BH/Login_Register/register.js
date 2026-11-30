const registerForm = document.getElementById('registerForm');
const messageBox = document.getElementById('message');
const registerButton = document.getElementById('registerButton');

// SHOW / HIDE PASSWORD CONTROLS
document.querySelectorAll('.toggle-password').forEach(function (button) {
    button.addEventListener('click', function () {
        const target = document.getElementById(this.dataset.target);
        const icon = this.querySelector('i');
        const showing = target.type === 'password';

        target.type = showing ? 'text' : 'password';
        icon.classList.toggle('fa-eye', !showing);
        icon.classList.toggle('fa-eye-slash', showing);
        this.setAttribute('aria-label', showing ? 'Hide password' : 'Show password');
        this.setAttribute('aria-pressed', showing ? 'true' : 'false');
    });
});

// SET MAXIMUM BIRTH DATE TO TODAY
const birthDateInput = document.getElementById('birthDate');
if (birthDateInput) {
    birthDateInput.max = new Date().toISOString().split('T')[0];
}

// DISPLAY MESSAGE
function showMessage(text, type) {
    if (!messageBox) return;
    messageBox.textContent = text;
    messageBox.className = 'message ' + type;
    messageBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

// CLIENT-SIDE VALIDATION BEFORE SUBMITTING TO register.php (PHP + MySQL)
registerForm.addEventListener('submit', function (event) {
    const phone = document.getElementById('phone').value.trim();
    const password = document.getElementById('password').value;
    const confirmPassword = document.getElementById('confirmPassword').value;
    const terms = document.getElementById('terms').checked;

    if (!/^09[0-9]{9}$/.test(phone)) {
        event.preventDefault();
        showMessage('Please enter a valid 11-digit Philippine mobile number starting with 09.', 'error');
        return;
    }

    if (password.length < 8) {
        event.preventDefault();
        showMessage('Password must contain at least 8 characters.', 'error');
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

    registerButton.disabled = true;
    registerButton.textContent = 'CREATING ACCOUNT...';
});

// OPEN AND CLOSE PRIVACY POLICY MODAL
const privacyModal = document.getElementById('privacyModal');
const privacyLink = document.getElementById('privacyLink');
const privacyCloseButtons = [
    document.getElementById('privacyClose'),
    document.getElementById('privacyDone')
];

if (privacyLink && privacyModal) {
    privacyLink.addEventListener('click', function (event) {
        event.preventDefault();
        privacyModal.classList.add('show');
        document.body.style.overflow = 'hidden';
        document.getElementById('privacyClose').focus();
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