{{--
    Movimiento de la barra: una sola píldora viaja hasta la vista tocada antes de que responda el servidor,
    y al llegar el punto de la marca emite dos ondas. Respeta «reducir movimiento».
--}}
<script data-navigate-once>
    (() => {
        if (window.ctNavMotion) {
            return;
        }
        window.ctNavMotion = true;

        let last = null;

        const reduceMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const boxOf = (link) => ({ left: link.offsetLeft, top: link.offsetTop, width: link.offsetWidth, height: link.offsetHeight });

        const tap = (indicator) => {
            if (reduceMotion()) {
                return;
            }

            indicator.classList.remove('is-tapped');
            void indicator.offsetWidth;
            indicator.classList.add('is-tapped');
        };

        const moveTo = (link, from, tapOnArrival) => {
            const nav = link.closest('.ct-nav');
            const indicator = nav.querySelector('.ct-nav-indicator');
            const to = boxOf(link);

            nav.classList.add('ct-nav-ready');
            indicator.getAnimations().forEach((animation) => animation.cancel());
            Object.assign(indicator.style, { left: `${to.left}px`, top: `${to.top}px`, width: `${to.width}px`, height: `${to.height}px`, opacity: to.width ? 1 : 0 });
            last = to;

            if (! from || ! from.width || reduceMotion() || (from.left === to.left && from.top === to.top)) {
                if (tapOnArrival) {
                    tap(indicator);
                }

                return;
            }

            const animation = indicator.animate([
                { left: `${from.left}px`, width: `${from.width}px` },
                { left: `${to.left}px`, width: `${to.width}px` },
            ], { duration: 460, easing: 'cubic-bezier(.22, 1, .36, 1)' });

            if (tapOnArrival) {
                animation.finished.then(() => tap(indicator)).catch(() => {});
            }
        };

        const sync = (from = null) => {
            const nav = document.querySelector('.ct-nav');
            const active = nav && [...nav.querySelectorAll('.ct-nav-link.is-active')].find((link) => link.offsetWidth);

            if (active) {
                moveTo(active, from, false);
            } else if (nav) {
                nav.classList.remove('ct-nav-ready');
                nav.querySelector('.ct-nav-indicator').style.opacity = 0;
            }
        };

        document.addEventListener('click', (event) => {
            const link = event.target.closest?.('a.ct-nav-link');

            if (! link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }

            link.closest('.ct-nav').querySelectorAll('.ct-nav-link').forEach((other) => other.classList.toggle('is-active', other === link));
            link.closest('.ct-nav').querySelector('.ct-nav-hover').classList.remove('is-visible');
            moveTo(link, last, true);
        }, true);

        // Con mouse, un resalte suave sigue al cursor entre secciones.
        const hoverTo = (link) => {
            const hover = link.closest('.ct-nav').querySelector('.ct-nav-hover');
            const to = boxOf(link);

            // La primera vez aparece en su lugar; después se desliza.
            hover.classList.toggle('is-gliding', hover.classList.contains('is-visible'));
            Object.assign(hover.style, { left: `${to.left}px`, top: `${to.top}px`, width: `${to.width}px`, height: `${to.height}px` });
            hover.classList.add('is-visible');
        };

        document.addEventListener('pointerover', (event) => {
            if (event.pointerType !== 'mouse') {
                return;
            }

            const link = event.target.closest?.('.ct-nav-link');

            if (link && ! link.classList.contains('is-active')) {
                hoverTo(link);
            } else if (link || ! event.target.closest?.('.ct-nav')) {
                document.querySelector('.ct-nav-hover')?.classList.remove('is-visible');
            }
        });

        document.addEventListener('livewire:navigated', () => requestAnimationFrame(() => sync(last)));
        window.addEventListener('resize', () => sync());
        document.fonts?.ready.then(() => sync());
        sync();
    })();
</script>
