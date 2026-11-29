const loginForm = document.getElementById('loginForm');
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
if (savedEmail) {
    if (!emailInput.value) {
        emailInput.value = savedEmail;
    }
    rememberEmail.checked = true;
}

// VALIDATE AND SUBMIT TO login.php (PHP + MySQL handles login)
loginForm.addEventListener('submit', function (event) {
    const email = emailInput.value.trim().toLowerCase();
    const password = passwordInput.value;

    if (!email || !password) {
        event.preventDefault();
        showMessage('Please enter your email address and password.', 'error');
        return;
    }

    if (rememberEmail.checked) {
        localStorage.setItem('bayanihanHubRememberedEmail', email);
    } else {
        localStorage.removeItem('bayanihanHubRememberedEmail');
    }

    loginButton.disabled = true;
    loginButton.textContent = 'PLEASE WAIT...';
});