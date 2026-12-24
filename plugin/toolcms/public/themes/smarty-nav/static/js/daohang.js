(() => {
    const getCookie = (name) => {
        const prefix = `${name}=`;
        const value = document.cookie.split('; ').find((item) => item.startsWith(prefix));
        return value ? value.substring(prefix.length) : '';
    };

    const setCookie = (name, value) => {
        document.cookie = `${name}=${value};path=/;max-age=31536000`;
    };

    const scrollToTop = () => {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    };

    const loadRemoteIcons = () => {
        document.querySelectorAll('img[data-remote-icon]').forEach((image) => {
            const source = (image.getAttribute('data-remote-icon') || '').trim();
            if (!source || source === image.getAttribute('src')) {
                image.classList.add('loaded');
                return;
            }

            const remote = new Image();
            remote.onload = () => {
                image.src = source;
                image.classList.add('loaded');
            };
            remote.onerror = () => {
                image.classList.add('loaded');
            };
            remote.src = source;
        });
    };

    document.addEventListener('DOMContentLoaded', () => {
        const container = document.querySelector('.dh-container');
        const topButton = document.querySelector('#top');
        const header = document.querySelector('.header-banner');

        document.querySelector('.navbar-left-btn')?.addEventListener('click', () => {
            if (!container) {
                return;
            }

            const isSmall = container.classList.toggle('dhsmall');
            setCookie('open', isSmall ? 'yes' : 'no');
        });

        document.querySelector('.navbar-m-btn')?.addEventListener('click', () => {
            container?.classList.toggle('dhmopen');
        });

        document.querySelector('.sidebar-close')?.addEventListener('click', () => {
            container?.classList.remove('dhmopen');
        });

        const adModal = document.querySelector('#ad-purchase-modal');
        const adSlotId = document.querySelector('#ad-slot-id');
        const adReturnUrl = document.querySelector('#ad-return-url');
        const adSlotText = document.querySelector('#ad-purchase-slot');
        const adHours = document.querySelector('#ad-hours');
        const adTotal = document.querySelector('#ad-purchase-total');
        document.querySelectorAll('[data-ad-image]').forEach((image) => {
            const source = image.getAttribute('data-ad-image');
            const icon = image.closest('.dh-welfare-icon, .article-ad-icon');
            const showFallback = () => {
                icon?.classList.add('ad-image-fallback');
            };
            image.addEventListener('load', () => icon?.classList.add('ad-image-loaded'));
            image.addEventListener('error', showFallback);
            if (!source) {
                image.removeAttribute('src');
                showFallback();
                return;
            }
            if (!image.getAttribute('src')) {
                image.src = source;
            }
            if (image.complete && image.naturalWidth === 0) {
                showFallback();
            }
        });
        let adHourlyPrice = 0;
        const updateAdTotal = () => {
            const hours = Math.min(240, Math.max(1, parseInt(adHours.value || '1', 10)));
            adHours.value = hours;
            adTotal.textContent = `预计支付：￥${(adHourlyPrice * hours).toFixed(2)}`;
        };

        if (adModal && adSlotId && adSlotText && adHours && adTotal) {
            document.querySelectorAll('.ad-slot-card').forEach((card) => {
                card.addEventListener('click', (event) => {
                    event.preventDefault();
                    if (card.dataset.active === '1' && card.dataset.adUrl) {
                        window.open(card.dataset.adUrl, '_blank', 'noopener,noreferrer');
                        return;
                    }
                    adSlotId.value = card.dataset.slotId || '';
                    if (adReturnUrl) {
                        adReturnUrl.value = window.location.pathname + window.location.search;
                    }
                    adHourlyPrice = parseFloat(card.dataset.slotPrice || '0') || 0;
                    adSlotText.textContent = `${card.dataset.slotName || ''} · ￥${adHourlyPrice.toFixed(2)} / 小时`;
                    adHours.value = 1;
                    updateAdTotal();
                    adModal.style.display = 'block';
                    document.querySelector('#ad-title')?.focus();
                });
            });

            adHours.addEventListener('input', updateAdTotal);

            adModal.querySelectorAll('[data-ad-close]').forEach((button) => {
                button.addEventListener('click', () => {
                    adModal.style.display = 'none';
                });
            });

            adModal.addEventListener('click', (event) => {
                if (event.target === adModal) {
                    adModal.style.display = 'none';
                }
            });
        }

        document.querySelector('.tools-night')?.addEventListener('click', () => {
            const night = !document.body.classList.contains('night');
            document.body.classList.toggle('night', night);
            setCookie('night', night ? 'night' : 'day');
        });

        if (getCookie('night') === 'night') {
            document.body.classList.add('night');
        }

        if (getCookie('open') === 'yes' && window.innerWidth > 960) {
            container?.classList.add('dhsmall');
        }

        const scheduleRemoteIcons = window.requestIdleCallback || ((callback) => window.setTimeout(callback, 120));
        scheduleRemoteIcons(loadRemoteIcons);

        topButton?.addEventListener('click', scrollToTop);

        const updateScrollState = () => {
            const scrolled = window.scrollY >= 50;
            if (topButton) {
                topButton.hidden = !scrolled;
            }
            header?.classList.toggle('navbg', scrolled);
        };

        window.addEventListener('scroll', updateScrollState, { passive: true });
        window.addEventListener('resize', () => {
            if (window.innerWidth > 960) {
                container?.classList.remove('dhmopen');
            }
        });

        updateScrollState();
    });
})();
