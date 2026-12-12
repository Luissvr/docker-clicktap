{{--
    Movimiento del sidebar: una sola píldora viaja hasta el ítem tocado antes de que responda el servidor,
    y al llegar el punto azul de la marca emite dos ondas. Respeta «reducir movimiento».
--}}
<script data-navigate-once>
    (() => {
        if (window.ctSidebarMotion) {
            return;
        }
        window.ctSidebarMotion = true;

        const reduceMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        let pendingFrom = null;
        let startedByTap = false;
        let resizeObserver = null;

        const sidebarNav = () => document.querySelector('.fi-main-sidebar .fi-sidebar-nav');

        const indicatorFor = (nav) => {
            let indicator = nav.querySelector(':scope > .ct-nav-indicator');

            if (! indicator) {
                indicator = document.createElement('div');
                indicator.className = 'ct-nav-indicator';
                indicator.setAttribute('aria-hidden', 'true');
                indicator.innerHTML = '<span class="ct-nav-dot"></span>';
                nav.prepend(indicator);
            }

            return indicator;
        };

        const boxOf = (nav, button) => {
            const navBox = nav.getBoundingClientRect();
            const buttonBox = button.getBoundingClientRect();

            return { top: buttonBox.top - navBox.top + nav.scrollTop, height: buttonBox.height };
        };

        const currentBox = (indicator) => {
            const top = parseFloat(indicator.style.top);
            const height = parseFloat(indicator.style.height);

            return Number.isFinite(top) && Number.isFinite(height) && height > 0 ? { top, height } : null;
        };

        const place = (indicator, box) => {
            indicator.style.top = `${box.top}px`;
            indicator.style.height = `${box.height}px`;
        };

        const tap = (indicator) => {
            if (reduceMotion()) {
                return;
            }

            indicator.classList.remove('is-tapped');
            void indicator.offsetWidth;
            indicator.classList.add('is-tapped');
        };

        const glide = (indicator, from, to, tapOnArrival) => {
            indicator.getAnimations().forEach((animation) => animation.cancel());
            place(indicator, to);

            if (! from || reduceMotion() || Math.abs(from.top - to.top) < 1) {
                if (tapOnArrival) {
                    tap(indicator);
                }

                return;
            }

            const goingDown = to.top > from.top;
            const fromBottom = from.top + from.height;
            const toBottom = to.top + to.height;
            const lead = 0.74;
            const trail = 0.2;
            const midTop = from.top + (to.top - from.top) * (goingDown ? trail : lead);
            const midBottom = fromBottom + (toBottom - fromBottom) * (goingDown ? lead : trail);
            const animation = indicator.animate([
                { top: `${from.top}px`, height: `${from.height}px` },
                { top: `${midTop}px`, height: `${midBottom - midTop}px`, offset: 0.42 },
                { top: `${to.top}px`, height: `${to.height}px` },
            ], { duration: 460, easing: 'cubic-bezier(.22, 1, .36, 1)' });

            if (tapOnArrival) {
                animation.finished.then(() => tap(indicator)).catch(() => {});
            }
        };

        const follow = (nav, indicator) => {
            resizeObserver?.disconnect();
            const groups = nav.querySelector('.fi-sidebar-nav-groups');

            if (! groups || ! ('ResizeObserver' in window)) {
                return;
            }

            let firstCall = true;
            resizeObserver = new ResizeObserver(() => {
                if (firstCall) {
                    firstCall = false;

                    return;
                }

                const target = nav.querySelector('.fi-sidebar-item.ct-pending > .fi-sidebar-item-button')
                    ?? nav.querySelector('.fi-sidebar-item.fi-active > .fi-sidebar-item-button');

                if (target && ! indicator.getAnimations().length) {
                    place(indicator, boxOf(nav, target));
                }
            });
            resizeObserver.observe(groups);
        };

        const sync = (from = null, tapOnArrival = false) => {
            const nav = sidebarNav();

            if (! nav) {
                return;
            }

            const indicator = indicatorFor(nav);
            const active = nav.querySelector('.fi-sidebar-item.fi-active > .fi-sidebar-item-button');

            if (! active) {
                indicator.classList.remove('is-visible');
                nav.classList.remove('ct-nav-ready');

                return;
            }

            nav.classList.add('ct-nav-ready');
            indicator.classList.add('is-visible');
            glide(indicator, from, boxOf(nav, active), tapOnArrival);
            follow(nav, indicator);
        };

        document.addEventListener('click', (event) => {
            const button = event.target.closest?.('.fi-main-sidebar .fi-sidebar-item-button');

            if (! button || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }

            const nav = sidebarNav();

            if (! nav || ! nav.contains(button)) {
                return;
            }

            const indicator = indicatorFor(nav);
            nav.querySelectorAll('.fi-sidebar-item.ct-pending').forEach((item) => item.classList.remove('ct-pending'));
            button.closest('.fi-sidebar-item')?.classList.add('ct-pending');
            nav.classList.add('ct-nav-ready');
            indicator.classList.add('is-visible');

            const to = boxOf(nav, button);
            glide(indicator, currentBox(indicator), to, true);
            pendingFrom = to;
            startedByTap = true;
        }, true);

        document.addEventListener('livewire:navigating', () => {
            if (pendingFrom) {
                return;
            }

            const indicator = sidebarNav()?.querySelector(':scope > .ct-nav-indicator');
            pendingFrom = indicator ? currentBox(indicator) : null;
            startedByTap = false;
        });

        /**
         * Filament recuerda un solo «abierto» para todas las pantallas: en el teléfono el cajón aparecería
         * tapando la página. Al cargar en pantalla chica se cierra y se guarda la preferencia de escritorio.
         */
        const fitSidebarToViewport = () => {
            const store = window.Alpine?.store('sidebar');

            if (! store) {
                return;
            }

            if (window.matchMedia('(max-width: 1023px)').matches) {
                if (store.isOpen) {
                    localStorage.setItem('ct-sidebar-desktop', 'open');
                    store.close();
                }

                return;
            }

            if (localStorage.getItem('ct-sidebar-desktop') === 'open') {
                localStorage.removeItem('ct-sidebar-desktop');
                store.open();
            }
        };

        // Precarga al pasar el cursor (Livewire `wire:navigate.hover`): la vista ya
        // viene en camino cuando se hace clic. El atributo se cambia justo después
        // de reemplazar la página y antes de que Alpine la inicialice, así cada
        // enlace queda con un solo manejador de navegación.
        document.addEventListener('alpine:navigating', (event) => {
            event.detail?.onSwap?.(() => {
                document.querySelectorAll('.fi-sidebar a[wire\\:navigate], .fi-page-sub-navigation-tabs a[wire\\:navigate]').forEach((link) => {
                    link.removeAttribute('wire:navigate');
                    link.setAttribute('wire:navigate.hover', '');
                });
            });
        });

        document.addEventListener('livewire:navigated', () => {
            fitSidebarToViewport();
            const from = pendingFrom;
            const tapOnArrival = ! startedByTap;
            pendingFrom = null;
            startedByTap = false;
            requestAnimationFrame(() => sync(from, tapOnArrival && from !== null));
        });

        window.addEventListener('resize', () => sync());
        document.addEventListener('transitionend', (event) => {
            if (event.target instanceof Element && event.target.classList.contains('fi-sidebar') && event.propertyName === 'width') {
                sync();
            }
        });

        sync();
    })();
</script>
