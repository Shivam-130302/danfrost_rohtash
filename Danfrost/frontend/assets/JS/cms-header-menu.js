(function () {
    function setEnquiryPopupOpen(isOpen) {
        const popup = document.getElementById('contactPopup');
        if (!popup) return;
        popup.style.display = isOpen ? 'block' : 'none';
        popup.setAttribute('aria-hidden', String(!isOpen));
        document.body.style.overflow = isOpen ? 'hidden' : '';
    }

    document.addEventListener('click', function (event) {
        const openButton = event.target.closest('[data-open-enquiry]');
        if (openButton) {
            event.preventDefault();
            setEnquiryPopupOpen(true);
            return;
        }

        const popup = document.getElementById('contactPopup');
        if (popup && (event.target === popup || event.target.closest('#contactPopup .close'))) {
            setEnquiryPopupOpen(false);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') setEnquiryPopupOpen(false);
    });

    function initializeHeaderMenus() {
        document.querySelectorAll('.main-header').forEach(function (header) {
            const toggle = header.querySelector('.menu-toggle');
            const navigation = header.querySelector('.site-navigation');
            const menu = header.querySelector('.menu');
            if (!toggle || !navigation || !menu || toggle.dataset.cmsMenuReady === 'true') return;

            toggle.dataset.cmsMenuReady = 'true';
            toggle.setAttribute('aria-expanded', 'false');
            toggle.addEventListener('click', function (event) {
                event.stopImmediatePropagation();
                const isOpen = menu.classList.toggle('show');
                toggle.classList.toggle('active', isOpen);
                toggle.classList.toggle('is-open', isOpen);
                toggle.setAttribute('aria-expanded', String(isOpen));
                navigation.classList.toggle('active', isOpen);
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializeHeaderMenus, { once: true });
    } else {
        initializeHeaderMenus();
    }
})();
