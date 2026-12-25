export function initSocialProofModule() {
    const toastEl = document.getElementById('dunesSocialProofToast');
    if (!toastEl) return;

    const MOBILE_ENABLED = toastEl.dataset.mobileEnabled !== '0';
    const INITIAL_DELAY_MS = parseInt(toastEl.dataset.initialDelay || '8000', 10) || 8000;
    const DISPLAY_DURATION_MS = parseInt(toastEl.dataset.duration || '6000', 10) || 6000;
    const INTERVAL_MS = parseInt(toastEl.dataset.interval || '24000', 10) || 24000;

    if (!MOBILE_ENABLED && window.innerWidth < 640) {
        return;
    }

    let dismissed = false;
    try { dismissed = sessionStorage.getItem('dunes_sp_dismissed') === '1'; } catch {}
    if (dismissed) {
        return;
    }

    let items = [];
    let currentIndex = 0;
    let hideTimeout = null;
    let nextTimeout = null;
    let isHovered = false;
    let cardMounted = false;

    function ensureCardMounted() {
        if (cardMounted) return;
        const tpl = document.getElementById('dunesSocialProofCardTpl');
        if (tpl && tpl.content) {
            toastEl.appendChild(tpl.content.cloneNode(true));
            tpl.remove();
        }
        cardMounted = true;

        const closeBtn = document.getElementById('socialProofCloseBtn');
        closeBtn?.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            dismissed = true;
            hideToast();
            try { sessionStorage.setItem('dunes_sp_dismissed', '1'); } catch {}
            clearTimeout(nextTimeout);
            clearTimeout(hideTimeout);
        });
    }

    toastEl.addEventListener('mouseenter', function () {
        isHovered = true;
        if (hideTimeout) clearTimeout(hideTimeout);
    });

    toastEl.addEventListener('mouseleave', function () {
        isHovered = false;
        if (toastEl.classList.contains('opacity-100')) {
            hideTimeout = setTimeout(hideToast, 2500);
        }
    });

    function showToast() {
        if ((!MOBILE_ENABLED && window.innerWidth < 640) || dismissed) {
            return;
        }
        if (document.hidden) {
            nextTimeout = setTimeout(showToast, INTERVAL_MS);
            return;
        }
        if (!items.length) return;

        ensureCardMounted();

        const imgEl = document.getElementById('spTourImage');
        const nameEl = document.getElementById('spCustomerName');
        const linkEl = document.getElementById('spTourLink');
        const timeEl = document.getElementById('spTimeAgo');

        const item = items[currentIndex % items.length];
        currentIndex++;

        if (nameEl) nameEl.textContent = item.name || 'Guest';
        if (linkEl) {
            linkEl.textContent = item.tour || 'Dubai Desert Safari';
            linkEl.href = item.url || '#';
        }
        if (imgEl && item.image) {
            imgEl.src = item.image;
        }
        if (timeEl) {
            timeEl.textContent = '';
            const clk = document.createElement('i');
            clk.className = 'bi bi-clock me-1';
            timeEl.appendChild(clk);
            timeEl.appendChild(document.createTextNode(String(item.time_ago || 'Just now')));
        }

        toastEl.style.display = 'block';
        void toastEl.offsetWidth;
        toastEl.classList.remove('opacity-0', 'translate-y-6', 'scale-95', 'pointer-events-none');
        toastEl.classList.add('opacity-100', 'translate-y-0', 'scale-100', 'pointer-events-auto');

        hideTimeout = setTimeout(function () {
            if (!isHovered) {
                hideToast();
            }
        }, DISPLAY_DURATION_MS);
    }

    function hideToast() {
        toastEl.classList.remove('opacity-100', 'translate-y-0', 'scale-100', 'pointer-events-auto');
        toastEl.classList.add('opacity-0', 'translate-y-6', 'scale-95', 'pointer-events-none');
        setTimeout(function () {
            if (toastEl.classList.contains('opacity-0')) {
                toastEl.style.display = 'none';
            }
        }, 500);

        const jitter = Math.floor(Math.random() * 4000);
        nextTimeout = setTimeout(showToast, INTERVAL_MS + jitter);
    }

    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            clearTimeout(hideTimeout);
            clearTimeout(nextTimeout);
        } else if (!dismissed && items.length) {
            nextTimeout = setTimeout(showToast, INITIAL_DELAY_MS);
        }
    });

    const fetchProof = () => {
        setTimeout(function () {
            fetch('/ajax.php?action=get_social_proof', {
                headers: { 'Accept': 'application/json' }
            })
                .then(res => res.json())
                .then(data => {
                    if (data && data.success && Array.isArray(data.items) && data.items.length) {
                        items = data.items;
                        items.sort(() => 0.5 - Math.random());
                        nextTimeout = setTimeout(showToast, INITIAL_DELAY_MS);
                    }
                })
                .catch(() => {});
        }, 1200);
    };

    if (document.readyState === 'complete') {
        fetchProof();
    } else {
        window.addEventListener('load', fetchProof, { once: true });
    }
}
