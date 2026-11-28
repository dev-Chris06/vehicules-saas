const motionEnabled = () => !window.matchMedia('(prefers-reduced-motion: reduce)').matches;

if ('IntersectionObserver' in window && motionEnabled()) {
    const observer = new IntersectionObserver((entries) => {
        for (const entry of entries) {
            if (entry.isIntersecting) {
                entry.target.dataset.motion = 'ready';
                observer.unobserve(entry.target);
            }
        }
    }, {threshold: .12});
    document.querySelectorAll('[data-reveal]').forEach((item) => observer.observe(item));
}

document.addEventListener('submit', (event) => {
    const message = event.submitter?.dataset.confirm ?? event.target.closest('form[data-confirm]')?.dataset.confirm;
    if (message && !window.confirm(message)) {
        event.preventDefault();
        return;
    }
}, true);

document.addEventListener('submit', (event) => {
    const button = event.submitter;
    if (!event.defaultPrevented && button?.matches('.button')) {
        button.setAttribute('data-submit-feedback', '');
        button.setAttribute('data-submitting', '');
        button.setAttribute('aria-busy', 'true');
        if (button.dataset.waitLabel) {
            button.dataset.normalLabel = button.textContent;
            button.textContent = button.dataset.waitLabel;
        }
    }
});

window.addEventListener('pageshow', () => {
    document.querySelectorAll('[data-submitting]').forEach((button) => {
        button.removeAttribute('data-submitting');
        button.removeAttribute('aria-busy');
        if (button.dataset.normalLabel) {
            button.textContent = button.dataset.normalLabel;
            delete button.dataset.normalLabel;
        }
    });
});

document.querySelectorAll('[data-file-summary]').forEach((input) => {
    const summary = document.getElementById(input.dataset.fileSummary);
    if (!summary) return;

    input.addEventListener('change', () => {
        const count = input.files.length;
        summary.textContent = count === 0 ? 'Aucune photo choisie.' : (count === 1 ? '1 photo prête à envoyer.' : `${count} photos prêtes à envoyer.`);
        summary.classList.toggle('has-files', count > 0);
        if (motionEnabled()) {
            summary.getAnimations().forEach((animation) => animation.cancel());
            summary.animate([{opacity: .25, transform: 'translateY(6px)'}, {opacity: 1, transform: 'none'}], {duration: 320});
        }
    });
});
