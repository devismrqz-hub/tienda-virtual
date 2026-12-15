(function (Drupal, once, EmblaCarousel) {
  'use strict';

  const galleries = new WeakMap();

  Drupal.behaviors.tiendaGaleria = {
    attach(context) {
      once('tienda-galeria', '[data-tienda-galeria]', context).forEach((gallery) => {
        const thumbs = [...gallery.querySelectorAll('[data-foto]')];
        if (thumbs.length < 2 || !EmblaCarousel) return;

        const viewport = gallery.querySelector('.tienda-galeria-visor');
        const previous = gallery.querySelector('[data-foto-anterior]');
        const next = gallery.querySelector('[data-foto-siguiente]');
        const index = gallery.querySelector('.tienda-galeria-indice');
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
        const events = new AbortController();

        gallery.classList.add('tienda-galeria-activa');
        gallery.querySelector('.tienda-galeria-pie').hidden = false;
        gallery.querySelector('.tienda-galeria-flechas').hidden = false;
        const carousel = EmblaCarousel(viewport, { loop: false });
        galleries.set(gallery, () => {
          events.abort();
          carousel.destroy();
          gallery.classList.remove('tienda-galeria-activa');
          gallery.querySelector('.tienda-galeria-pie').hidden = true;
          gallery.querySelector('.tienda-galeria-flechas').hidden = true;
        });

        function update() {
          const current = carousel.selectedScrollSnap();
          thumbs.forEach((thumb, position) => {
            thumb.setAttribute('aria-current', String(position === current));
          });
          carousel.slideNodes().forEach((slide, position) => {
            slide.setAttribute('aria-hidden', String(position !== current));
          });
          previous.setAttribute('aria-disabled', String(!carousel.canScrollPrev()));
          next.setAttribute('aria-disabled', String(!carousel.canScrollNext()));
          const label = Drupal.t('@current de @total', {
            '@current': current + 1,
            '@total': thumbs.length,
          });
          if (index.textContent !== label) index.textContent = label;
        }

        previous.addEventListener('click', () => carousel.scrollPrev(reducedMotion.matches), { signal: events.signal });
        next.addEventListener('click', () => carousel.scrollNext(reducedMotion.matches), { signal: events.signal });
        thumbs.forEach((thumb, position) => {
          thumb.addEventListener('click', () => carousel.scrollTo(position, reducedMotion.matches), { signal: events.signal });
        });
        gallery.addEventListener('keydown', (event) => {
          if (event.key === 'ArrowLeft') carousel.scrollPrev(reducedMotion.matches);
          else if (event.key === 'ArrowRight') carousel.scrollNext(reducedMotion.matches);
          else return;
          event.preventDefault();
        }, { signal: events.signal });
        carousel.on('select', update).on('reInit', update);
        update();
      });
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload') return;
      once.remove('tienda-galeria', '[data-tienda-galeria]', context).forEach((gallery) => {
        galleries.get(gallery)?.();
        galleries.delete(gallery);
      });
    },
  };

  Drupal.behaviors.tiendaModalidad = {
    attach(context) {
      once('tienda-modalidad', '[data-tienda-modalidad]', context).forEach((selector) => {
        const options = selector.querySelector('.tienda-modalidad-opciones');
        if (!options) return;
        const buttons = [...options.querySelectorAll('[data-modalidad]')];
        const panels = [...selector.querySelectorAll('[data-panel]')];

        function select(mode) {
          buttons.forEach((button) => {
            button.setAttribute('aria-pressed', String(button.dataset.modalidad === mode));
          });
          panels.forEach((panel) => {
            panel.hidden = panel.dataset.panel !== mode;
          });
        }

        options.hidden = false;
        const requested = new URLSearchParams(window.location.search).get('modalidad');
        select(requested === 'alquiler' && panels.some((panel) => panel.dataset.panel === 'alquiler') ? 'alquiler' : 'compra');
        buttons.forEach((button) => {
          button.addEventListener('click', () => select(button.dataset.modalidad));
        });
      });
    },
  };
})(Drupal, once, window.EmblaCarousel);
