(function (Drupal, once, EmblaCarousel) {
  'use strict';

  const cleanup = new WeakMap();
  const previewDelay = 10000;

  function setupCarousel(catalog, viewport, reduced, listener) {
    if (!catalog.hasAttribute('data-catalogo-carrusel') || !EmblaCarousel) return;

    const previous = catalog.querySelector('[data-catalogo-anterior]');
    const next = catalog.querySelector('[data-catalogo-siguiente]');
    catalog.classList.add('tienda-catalogo-activo');
    const carousel = EmblaCarousel(viewport, { align: 'start', loop: true, slidesToScroll: 1 });

    function updateControls() {
      const canScroll = carousel.canScrollNext() || carousel.canScrollPrev();
      previous.hidden = next.hidden = !canScroll;
    }

    carousel.on('reInit', updateControls);
    updateControls();
    previous.addEventListener('click', () => carousel.scrollPrev(reduced.matches), listener);
    next.addEventListener('click', () => carousel.scrollNext(reduced.matches), listener);
    return () => carousel.destroy();
  }

  function setupPhotoViewer(catalog, reduced, listener) {
    const dialog = catalog.querySelector('[data-visor-fotos]');
    if (typeof dialog?.showModal !== 'function') return;

    const mobile = window.matchMedia('(hover: none), (max-width: 760px)');
    const links = [...catalog.querySelectorAll('[data-catalogo-foto]')];
    const title = dialog.querySelector('[data-visor-titulo]');
    const canvas = dialog.querySelector('[data-visor-imagen]');
    const index = dialog.querySelector('[data-visor-indice]');
    const detail = dialog.querySelector('[data-visor-ficha]');
    const previous = dialog.querySelector('[data-visor-anterior]');
    const next = dialog.querySelector('[data-visor-siguiente]');
    let photos = [];
    let position = 0;
    let timer;
    let opener;

    function stopRotation() {
      window.clearInterval(timer);
    }

    function show(positionToShow) {
      position = (positionToShow + photos.length) % photos.length;
      const photo = photos[position];
      const image = new Image();
      image.src = photo.currentSrc || photo.src;
      image.alt = photo.alt;
      canvas.replaceChildren(image);
      if (!reduced.matches) image.animate?.([{ opacity: .55 }, { opacity: 1 }], 210);
      index.textContent = Drupal.t('@position de @total', {
        '@position': position + 1,
        '@total': photos.length,
      });
    }

    function changeManually(step) {
      stopRotation();
      show(position + step);
    }

    function updateLinks() {
      links.forEach((link) => {
        if (mobile.matches) link.setAttribute('aria-haspopup', 'dialog');
        else link.removeAttribute('aria-haspopup');
        const name = { '@product': link.dataset.catalogoFoto };
        link.setAttribute('aria-label', mobile.matches
          ? Drupal.t('Abrir fotos de @product', name)
          : Drupal.t('Ver ficha de @product', name));
      });
      catalog.classList.toggle('tienda-visor-disponible', mobile.matches);
      if (!mobile.matches && dialog.open) dialog.close();
    }

    links.forEach((link) => {
      link.addEventListener('click', (event) => {
        if (event.defaultPrevented || !mobile.matches || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const images = [...link.querySelectorAll('img[src]')];
        if (!images.length) return;
        event.preventDefault();
        photos = images;
        opener = link;
        title.textContent = link.dataset.catalogoFoto;
        detail.href = link.href;
        previous.hidden = next.hidden = photos.length < 2;
        show(0);
        dialog.showModal();
        stopRotation();
        if (photos.length > 1) {
          timer = window.setInterval(() => {
            if (dialog.open && !document.hidden) show(position + 1);
          }, previewDelay);
        }
      }, listener);
    });

    previous.addEventListener('click', () => changeManually(-1), listener);
    next.addEventListener('click', () => changeManually(1), listener);
    dialog.querySelector('[data-visor-cerrar]').addEventListener('click', () => dialog.close(), listener);
    dialog.addEventListener('click', (event) => {
      if (event.target === dialog) dialog.close();
    }, listener);
    dialog.addEventListener('close', () => {
      stopRotation();
      canvas.replaceChildren();
      opener?.focus({ preventScroll: true });
    }, listener);
    dialog.addEventListener('keydown', (event) => {
      if (photos.length < 2 || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
      event.preventDefault();
      changeManually(event.key === 'ArrowLeft' ? -1 : 1);
    }, listener);
    mobile.addEventListener('change', updateLinks, listener);
    updateLinks();

    return () => {
      stopRotation();
      if (dialog.open) dialog.close();
    };
  }

  Drupal.behaviors.tiendaCatalogo = {
    attach(context) {
      once('tienda-catalogo', '[data-catalogo-productos]', context).forEach((catalog) => {
        const viewport = catalog.querySelector('.tienda-catalogo-visor');
        if (!viewport) return;
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
        const events = new AbortController();
        const listener = { signal: events.signal };
        const destroyCarousel = setupCarousel(catalog, viewport, reduced, listener);
        const destroyViewer = setupPhotoViewer(catalog, reduced, listener);
        cleanup.set(catalog, () => {
          destroyViewer?.();
          destroyCarousel?.();
          events.abort();
        });
      });
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload') return;
      once.remove('tienda-catalogo', '[data-catalogo-productos]', context).forEach((catalog) => cleanup.get(catalog)?.());
    },
  };
})(Drupal, once, window.EmblaCarousel);

/**
 * Filtros del catálogo: los selectores aplican el filtro al cambiar.
 */
((Drupal, once) => {
  Drupal.behaviors.tiendaFiltros = {
    attach(context) {
      once('tienda-filtros', '.tienda-filtros [data-filtro-auto]', context).forEach((select) => {
        select.addEventListener('change', () => select.form.requestSubmit ? select.form.requestSubmit() : select.form.submit());
      });
    },
  };
})(Drupal, once);
