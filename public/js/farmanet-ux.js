(() => {
    const SCROLL_STORAGE_KEY = 'farmanet:scroll-restore';
    const SCROLL_TTL_MS = 15000;

    if ('scrollRestoration' in history) {
        history.scrollRestoration = 'manual';
    }

    function showFloatingToast(text, variant = 'success') {
        const stack = document.getElementById('farmanet-toast-stack');
        if (!stack || !text) return;

        const palette = {
            success: 'bg-emerald-950/95 border-emerald-500/40 text-emerald-50',
            warning: 'bg-amber-950/95 border-amber-400/50 text-amber-50',
            error: 'bg-red-950/95 border-red-400/50 text-red-50',
        };

        const toast = document.createElement('div');
        toast.className = `pointer-events-auto rounded-xl border px-4 py-3 text-xs font-semibold shadow-2xl backdrop-blur flex items-start justify-between gap-3 transition-all duration-200 ${palette[variant] || palette.success}`;

        const span = document.createElement('span');
        span.className = 'leading-relaxed';
        span.textContent = text.trim();

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'opacity-70 hover:opacity-100 font-bold text-xs shrink-0';
        closeBtn.textContent = '✕';
        closeBtn.addEventListener('click', () => toast.remove());

        toast.append(span, closeBtn);
        stack.appendChild(toast);

        while (stack.children.length > 3) {
            stack.firstElementChild.remove();
        }

        setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transform = 'translateY(6px)';
            setTimeout(() => toast.remove(), 220);
        }, 3800);
    }

    function mirrorFlashAlertsToToast(alertContainer, forceToast = false) {
        if (!alertContainer) return;
        if (!forceToast && window.scrollY < 110) return;

        alertContainer.querySelectorAll(':scope > div').forEach(banner => {
            const msgEl = banner.querySelector('span');
            const text = (msgEl ? msgEl.textContent : banner.textContent || '').replace('✕', '').trim();
            if (!text) return;

            let variant = 'success';
            if (banner.className.includes('bg-red-')) variant = 'error';
            else if (banner.className.includes('bg-amber-')) variant = 'warning';

            showFloatingToast(text, variant);
        });
    }

    // 1. Restaurar posición exacta de scroll tras acciones tradicionales en cualquier módulo
    try {
        const rawSaved = sessionStorage.getItem(SCROLL_STORAGE_KEY);
        if (rawSaved) {
            sessionStorage.removeItem(SCROLL_STORAGE_KEY);
            const saved = JSON.parse(rawSaved);
            const freshEnough = saved && (Date.now() - Number(saved.ts || 0)) < SCROLL_TTL_MS;
            if (freshEnough && saved.pathname === window.location.pathname && !window.location.hash && Number(saved.scrollY) > 0) {
                window.scrollTo(0, Number(saved.scrollY));
                requestAnimationFrame(() => {
                    window.scrollTo(0, Number(saved.scrollY));
                    mirrorFlashAlertsToToast(document.getElementById('global-flash-alerts'), false);
                });
            }
        }
    } catch {
        // Ignorar si sessionStorage está restringido en modo privado
    }

    function saveScrollPosition() {
        try {
            sessionStorage.setItem(SCROLL_STORAGE_KEY, JSON.stringify({
                pathname: window.location.pathname,
                scrollY: Math.round(window.scrollY || 0),
                ts: Date.now(),
            }));
        } catch {
            // Continuar normalmente sin persistencia en sessionStorage
        }
    }

    // Guardar scroll en envíos de formularios normales y enlaces de filtro del mismo módulo
    document.addEventListener('submit', event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (form.hasAttribute('data-pos-async') || form.hasAttribute('data-csrf-url')) return;
        const action = form.getAttribute('action') || '';
        if (action.includes('/logout') || action.includes('/export')) return;

        saveScrollPosition();
    }, { capture: true });

    // Bloqueo global anti-doble clic en formularios transaccionales estándar (evita registros duplicados por pulsación repetida)
    document.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (form.hasAttribute('data-pos-async') || form.hasAttribute('data-csrf-url')) return;

        const method = (form.getAttribute('method') || 'GET').toUpperCase();
        if (method !== 'POST') return;

        if (form.dataset.submittingLock === '1') {
            event.preventDefault();
            return;
        }

        form.dataset.submittingLock = '1';
        requestAnimationFrame(() => {
            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(btn => {
                btn.disabled = true;
                btn.classList.add('opacity-70', 'cursor-wait');
            });
        });
    });

    window.addEventListener('pageshow', () => {
        document.querySelectorAll('form[data-submitting-lock="1"]').forEach(form => {
            delete form.dataset.submittingLock;
            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(btn => {
                btn.disabled = false;
                btn.classList.remove('opacity-70', 'cursor-wait');
            });
        });
    });

    document.addEventListener('click', event => {
        const link = event.target.closest?.('a[href]');
        if (!link || link.hasAttribute('data-pos-async-link') || link.target === '_blank' || link.hasAttribute('download')) return;
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

        try {
            const url = new URL(link.href, window.location.origin);
            if (url.origin === window.location.origin && url.pathname === window.location.pathname && !url.hash && url.search !== window.location.search) {
                saveScrollPosition();
            }
        } catch {
            // URL relativa no estándar; ignorar
        }
    });

    // 2. Motor Asíncrono sin Recarga para el Punto de Venta (POS)
    let activePosController = null;

    function syncCsrfTokenFromDoc(doc) {
        const nextToken = doc.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        if (!nextToken) return;

        const currentMeta = document.querySelector('meta[name="csrf-token"]');
        if (currentMeta) currentMeta.setAttribute('content', nextToken);

        document.querySelectorAll('input[name="_token"]').forEach(input => {
            input.value = nextToken;
        });
    }

    function applyPosDomPatch(doc, mode) {
        syncCsrfTokenFromDoc(doc);

        // Actualizar alertas superiores y mostrar notificación flotante inmediata
        const currentAlerts = document.getElementById('global-flash-alerts');
        const nextAlerts = doc.getElementById('global-flash-alerts');
        if (currentAlerts && nextAlerts) {
            currentAlerts.innerHTML = nextAlerts.innerHTML;
            mirrorFlashAlertsToToast(currentAlerts, true);
        }

        // Actualizar columna del carrito preservando su scroll interno e inputs de factura
        const currentCart = document.getElementById('pos-cart-column');
        const nextCart = doc.getElementById('pos-cart-column');
        if (currentCart && nextCart) {
            const prevScrollEl = document.getElementById('pos-cart-items-scroll');
            const prevCartScroll = prevScrollEl ? prevScrollEl.scrollTop : 0;

            const prevDocType = currentCart.querySelector('[data-checkout-document] select')?.value;
            const prevInvoiceValues = {};
            currentCart.querySelectorAll('[data-invoice-fields] input').forEach(inp => {
                if (inp.name) prevInvoiceValues[inp.name] = inp.value;
            });

            currentCart.innerHTML = nextCart.innerHTML;

            const newScrollEl = document.getElementById('pos-cart-items-scroll');
            if (newScrollEl) newScrollEl.scrollTop = prevCartScroll;

            if (prevDocType === 'FACTURA') {
                const newDocSelect = currentCart.querySelector('[data-checkout-document] select');
                if (newDocSelect) newDocSelect.value = 'FACTURA';
                currentCart.querySelectorAll('[data-invoice-fields] input').forEach(inp => {
                    if (inp.name && prevInvoiceValues[inp.name]) {
                        inp.value = prevInvoiceValues[inp.name];
                    }
                });
            }

            if (typeof window.bindPosInvoiceToggles === 'function') {
                window.bindPosInvoiceToggles(currentCart);
            }
        }

        // Sincronizar selector de medicamentos controlados dentro del modal de envío a Q.F.
        const currentIspModalSelect = document.querySelector('#modal-cola-isp select[name="id_medicamento"]');
        const nextIspModalSelect = doc.querySelector('#modal-cola-isp select[name="id_medicamento"]');
        if (currentIspModalSelect && nextIspModalSelect) {
            currentIspModalSelect.innerHTML = nextIspModalSelect.innerHTML;
        }

        // Actualizar catálogo y precios si cambió convenio, filtro de categoría o pestaña
        if (mode === 'catalog' || mode === 'both') {
            const nextCatalogJson = doc.getElementById('pos-catalog-json');
            if (nextCatalogJson && typeof window.syncPosCatalogData === 'function') {
                try {
                    window.syncPosCatalogData(JSON.parse(nextCatalogJson.textContent || '[]'));
                } catch {
                    // Conservar catálogo previo en caso de JSON inválido
                }
            }

            const pairsToSwap = [
                ['#catalog-grid', '#catalog-grid'],
                ['#catalog-empty-msg', '#catalog-empty-msg'],
                ['#catalog-visible-counter', '#catalog-visible-counter'],
                ['#pos-catalog-filters', '#pos-catalog-filters'],
                ['#pos-catalog-column nav[aria-label="Tipo de producto"]', '#pos-catalog-column nav[aria-label="Tipo de producto"]'],
            ];

            for (const [curSel, nextSel] of pairsToSwap) {
                const curNode = document.querySelector(curSel);
                const nextNode = doc.querySelector(nextSel);
                if (curNode && nextNode) {
                    curNode.replaceWith(nextNode);
                }
            }

            if (typeof window.filterCatalogInPage === 'function') {
                window.filterCatalogInPage();
            }
        }
    }

    async function executePosAsyncRequest(url, fetchOptions, mode, triggerEl) {
        if (activePosController) {
            activePosController.abort();
        }
        const controller = new AbortController();
        activePosController = controller;

        const submitBtn = triggerEl instanceof HTMLFormElement
            ? triggerEl.querySelector('button[type="submit"]')
            : null;

        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.classList.add('opacity-70');
        }

        try {
            const response = await fetch(url, {
                ...fetchOptions,
                credentials: 'same-origin',
                signal: controller.signal,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-Farmanet-Async': '1',
                    'X-Current-Url': window.location.href,
                    ...(fetchOptions.headers || {}),
                },
            });

            if (response.redirected && new URL(response.url, window.location.origin).pathname === '/login') {
                window.location.assign(response.url);
                return;
            }

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const html = await response.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            if (!doc.getElementById('pos-cart-column')) {
                window.location.assign(response.url || url);
                return;
            }

            applyPosDomPatch(doc, mode);

            // Cerrar desplegable de autocompletado si el usuario agregó desde sugerencias
            const dropdown = document.getElementById('autocomplete-dropdown');
            if (dropdown && triggerEl?.closest?.('#autocomplete-dropdown')) {
                dropdown.classList.add('hidden');
            }

            // Limpiar lector de código de barras para el siguiente disparo láser
            if (triggerEl?.id === 'pos-barcode-form') {
                const codeInput = document.getElementById('pos-barcode-input');
                const qtyInput = document.getElementById('pos-barcode-qty');
                if (codeInput) {
                    codeInput.value = '';
                    codeInput.focus();
                }
                if (qtyInput) qtyInput.value = '1';
            }
        } catch (error) {
            if (error?.name === 'AbortError') return;
            // Respaldo progresivo: ante error de red recargar de forma segura conservando scroll
            saveScrollPosition();
            if (triggerEl instanceof HTMLFormElement) {
                triggerEl.submit();
            } else {
                window.location.assign(url);
            }
        } finally {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.classList.remove('opacity-70');
            }
            if (activePosController === controller) {
                activePosController = null;
            }
        }
    }

    document.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-pos-async')) return;

        event.preventDefault();
        const mode = form.getAttribute('data-pos-async') || 'cart';
        const method = (form.getAttribute('method') || 'GET').toUpperCase();

        if (method === 'GET') {
            const targetUrl = new URL(form.action, window.location.origin);
            const params = new URLSearchParams(new FormData(form));
            for (const [k, v] of [...params.entries()]) {
                if (v === '') params.delete(k);
            }
            targetUrl.search = params.toString();
            window.history.replaceState({}, '', targetUrl.toString());
            void executePosAsyncRequest(targetUrl.toString(), { method: 'GET' }, mode, form);
        } else {
            void executePosAsyncRequest(form.action, {
                method: 'POST',
                body: new FormData(form),
            }, mode, form);
        }
    });

    document.addEventListener('click', event => {
        const link = event.target.closest?.('a[data-pos-async-link]');
        if (!link) return;
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

        event.preventDefault();
        const mode = link.getAttribute('data-pos-async-link') || 'catalog';
        window.history.replaceState({}, '', link.href);
        void executePosAsyncRequest(link.href, { method: 'GET' }, mode, link);
    });
})();
