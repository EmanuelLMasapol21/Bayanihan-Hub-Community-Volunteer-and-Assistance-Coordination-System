const otpFields = [...document.querySelectorAll('.otp-grid input')];

otpFields.forEach((field, index) => {

    field.addEventListener('input', () => {
        field.value = field.value.replace(/\D/g, '').slice(0, 1);

        if (field.value && otpFields[index + 1]) {
            otpFields[index + 1].focus();
        }
    });

    field.addEventListener('keydown', event => {
        if (
            event.key === 'Backspace' &&
            !field.value &&
            otpFields[index - 1]
        ) {
            otpFields[index - 1].focus();
        }
    });

    field.addEventListener('paste', event => {
        const digits = (
            event.clipboardData.getData('text') || ''
        ).replace(/\D/g, '').slice(0, 6);

        if (digits) {
            event.preventDefault();

            digits.split('').forEach((digit, i) => {
                if (otpFields[i]) {
                    otpFields[i].value = digit;
                }
            });

            otpFields[Math.min(digits.length, 5)].focus();
        }
    });

});