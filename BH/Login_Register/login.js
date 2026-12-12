document.addEventListener('DOMContentLoaded', function () {
    const loginForm = document.getElementById('loginForm');
    if (!loginForm) return;

    const messageBox = document.getElementById('message');
    const emailInput = document.getElementById('email');
    const passwordInput = document.getElementById('password');
    const rememberEmail = document.getElementById('rememberEmail');
    const loginButton = document.getElementById('loginButton');

    // DISPLAY CLIENT-SIDE MESSAGE
    function showMessage(text, type) {
        if (!messageBox) return;
        messageBox.textContent = text;
        messageBox.className = 'message ' + type;
    }

    // RESTORE REMEMBERED EMAIL (UI convenience only)
    const savedEmail = localStorage.getItem('bayanihanHubRememberedEmail');
    if (savedEmail && emailInput) {
        if (!emailInput.value) {
            emailInput.value = savedEmail;
        }
        if (rememberEmail) {
            rememberEmail.checked = true;
        }
    }

    // RE-ENABLE BUTTON IF USER NAVIGATES BACK (bfcache)
    window.addEventListener('pageshow', function (event) {
        if (event.persisted && loginButton) {
            loginButton.disabled = false;
            loginButton.textContent = 'LOGIN TO ACCOUNT';
        }
    });

    // VALIDATE AND SUBMIT TO login.php
    loginForm.addEventListener('submit', function (event) {
        const email = (emailInput?.value || '').trim().toLowerCase();
        const password = passwordInput?.value || '';

        if (!email || !password) {
            event.preventDefault();
            showMessage('Please enter your email address and password.', 'error');
            return;
        }

        // Basic email format validation before hitting the server
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            event.preventDefault();
            showMessage('Please enter a valid email address.', 'error');
            return;
        }

        if (emailInput) {
            emailInput.value = email;
        }

        if (rememberEmail) {
            if (rememberEmail.checked) {
                localStorage.setItem('bayanihanHubRememberedEmail', email);
            } else {
                localStorage.removeItem('bayanihanHubRememberedEmail');
            }
        }

        if (loginButton) {
            loginButton.disabled = true;
            loginButton.textContent = 'PLEASE WAIT...';
        }
    });
});