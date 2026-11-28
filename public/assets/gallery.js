document.querySelectorAll('[data-gallery]').forEach((gallery) => {
    const main = gallery.querySelector('[data-gallery-main]');
    const image = main.querySelector('img');
    let previousAnimation;

    gallery.addEventListener('click', (event) => {
        const choice = event.target.closest('[data-gallery-thumb]');
        if (!choice || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        event.preventDefault();
        if (choice.getAttribute('aria-current') === 'true') {
            return;
        }
        gallery.querySelector('[data-gallery-thumb][aria-current]')?.removeAttribute('aria-current');
        choice.setAttribute('aria-current', 'true');
        main.href = choice.href;
        image.src = choice.href;
        image.alt = choice.querySelector('img').alt;

        previousAnimation?.cancel();
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            image.decode().then(() => {
                if (image.currentSrc === choice.href && choice.getAttribute('aria-current') === 'true') {
                    previousAnimation = image.animate([{opacity: .45, transform: 'scale(1.025)'}, {opacity: 1, transform: 'none'}],
                        {duration: 340, easing: 'cubic-bezier(.2,.7,.25,1)'});
                }
            }).catch(() => {});
        }
    });
});
