const menuToggle = document.getElementById('menuToggle');
    const navContent = document.getElementById('navContent');

    menuToggle.addEventListener('click', function () {
        const isOpen = navContent.classList.toggle('open');

        menuToggle.setAttribute(
            'aria-expanded',
            isOpen ? 'true' : 'false'
        );

        menuToggle.textContent = isOpen ? '✕' : '☰';
    });

    document.querySelectorAll('.nav-links a').forEach(link => {
        link.addEventListener('click', () => {
            navContent.classList.remove('open');
            menuToggle.setAttribute('aria-expanded', 'false');
            menuToggle.textContent = '☰';
        });
    });