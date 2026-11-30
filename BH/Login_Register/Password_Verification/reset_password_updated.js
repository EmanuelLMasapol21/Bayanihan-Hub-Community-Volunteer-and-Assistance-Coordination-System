document.querySelectorAll('.password-toggle').forEach(function(button) {
    button.addEventListener('click', function() {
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

document.getElementById('resetForm').addEventListener('submit', event => {

    const password = document.getElementById('password').value;
    const confirmPassword = document.getElementById('confirm_password').value;

    if (password !== confirmPassword) {
        event.preventDefault();
        alert('Password and Confirm New Password do not match.');
    }

});