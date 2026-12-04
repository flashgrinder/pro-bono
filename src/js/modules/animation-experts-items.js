function expertsItemsAnimation(container = document) {
    const cards = Array.from(container.querySelectorAll('.js-expert-item'));

    function updateQuoteArea(card) {
        if (!card.classList.contains('is-active')) return;
        const info = card.querySelector('.experts__item-info');
        const photo = card.querySelector('.experts__item-pic');
        if (!info || !photo) return;
        const cardTop = card.getBoundingClientRect().top + card.clientTop;
        const contentBottom = Math.max(info.getBoundingClientRect().bottom, photo.getBoundingClientRect().bottom);
        card.style.setProperty('--expert-quote-top', Math.max(0, Math.ceil(contentBottom - cardTop + 10)) + 'px');
    }

    cards.forEach(card => {
        const info = card.querySelector('.experts__item-info');
        const photo = card.querySelector('.experts__item-pic');
        card.addEventListener('click', event => {
            if (event.target.closest('.experts__item-phrase, a, button, input, select, textarea')) {
                event.stopPropagation();
                return;
            }
            const selection = window.getSelection();
            if (selection && !selection.isCollapsed && card.contains(selection.anchorNode)) {
                event.stopPropagation();
                return;
            }
            card.classList.toggle('is-active');
            updateQuoteArea(card);
            event.stopPropagation();
        });
        card.addEventListener('transitionend', event => {
            if (event.target === info || event.target === photo) updateQuoteArea(card);
        });
        if (typeof ResizeObserver !== 'undefined') {
            const observer = new ResizeObserver(() => updateQuoteArea(card));
            observer.observe(card);
            if (info) observer.observe(info);
            if (photo) observer.observe(photo);
        }
    });

    window.addEventListener('resize', () => cards.forEach(updateQuoteArea));
    window.addEventListener('click', () => {
        const current = container.querySelector('.js-expert-item.is-active');
        const selection = window.getSelection();
        if (current && !(selection && !selection.isCollapsed && current.contains(selection.anchorNode))) {
            current.classList.remove('is-active');
        }
    });
}

export default expertsItemsAnimation;
