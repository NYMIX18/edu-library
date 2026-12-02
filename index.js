const menuButton = document.querySelector('.menu-toggle');
const navLinks = document.querySelector('.nav-links');

menuButton?.addEventListener('click', () => {
    const isOpen = menuButton.getAttribute('aria-expanded') === 'true';
    menuButton.setAttribute('aria-expanded', String(!isOpen));
    navLinks?.classList.toggle('open', !isOpen);
});

navLinks?.querySelectorAll('a').forEach((link) => {
    link.addEventListener('click', () => {
        menuButton?.setAttribute('aria-expanded', 'false');
        navLinks.classList.remove('open');
    });
});

const revealObserver = new IntersectionObserver((entries) => {
    entries.forEach((entry) => {
        if (entry.isIntersecting) {
            entry.target.classList.add('visible');
            revealObserver.unobserve(entry.target);
        }
    });
}, { threshold: 0.12 });

document.querySelectorAll('.reveal').forEach((element) => revealObserver.observe(element));

const counterObserver = new IntersectionObserver((entries) => {
    entries.forEach((entry) => {
        if (!entry.isIntersecting) return;

        const counter = entry.target;
        const target = Number(counter.dataset.count);
        const suffix = target === 24 ? '/7' : '+';
        let start = 0;

        const timer = window.setInterval(() => {
            start += Math.ceil(target / 40);
            if (start >= target) {
                counter.textContent = `${target}${suffix}`;
                window.clearInterval(timer);
            } else {
                counter.textContent = `${start}${target === 1200 ? '+' : ''}`;
            }
        }, 25);

        counterObserver.unobserve(counter);
    });
}, { threshold: 0.7 });

document.querySelectorAll('.counter').forEach((counter) => counterObserver.observe(counter));

const passwordToggle = document.querySelector('.password-toggle');
const passwordInput = document.querySelector('#password');

passwordToggle?.addEventListener('click', () => {
    const showing = passwordInput?.type === 'text';
    if (passwordInput) passwordInput.type = showing ? 'password' : 'text';
    passwordToggle.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
    passwordToggle.textContent = showing ? '◉' : '○';
});