/**
 * Apariciones suaves al hacer scroll y estado de la cabecera.
 *
 * Sin JS, con movimiento reducido o sin IntersectionObserver, el contenido
 * queda siempre visible: el estado oculto solo existe bajo html.tienda-js-animar.
 */
((Drupal, once) => {
  const raiz = document.documentElement;
  const reducido = window.matchMedia('(prefers-reduced-motion: reduce)');
  const puedeAnimar = 'IntersectionObserver' in window && !reducido.matches;
  if (puedeAnimar) {
    raiz.classList.add('tienda-js-animar');
  }

  let observador = null;
  if (puedeAnimar) {
    observador = new IntersectionObserver((entradas) => {
      entradas.forEach((entrada) => {
        if (entrada.isIntersecting) {
          entrada.target.classList.add('tienda-visible');
          observador.unobserve(entrada.target);
        }
      });
    }, { rootMargin: '0px 0px -10% 0px' });
  }

  // Si el usuario activa "reducir movimiento" con la página abierta, mostrar todo.
  reducido.addEventListener?.('change', () => {
    if (reducido.matches) {
      raiz.classList.remove('tienda-js-animar');
      observador?.disconnect();
    }
  });

  Drupal.behaviors.tiendaAnimaciones = {
    attach(context) {
      once('tienda-aparecer', '[data-aparecer], [data-aparecer-grupo] > *', context).forEach((elemento) => {
        if (!observador) {
          return;
        }
        const grupo = elemento.parentElement?.hasAttribute('data-aparecer-grupo');
        if (grupo) {
          const indice = Array.prototype.indexOf.call(elemento.parentElement.children, elemento);
          elemento.style.setProperty('--retraso', `${Math.min(indice, 6) * 60}ms`);
        }
        observador.observe(elemento);
      });

      once('tienda-cabecera', '.tienda-cabecera', context).forEach((cabecera) => {
        let pendiente = false;
        const actualizar = () => {
          cabecera.classList.toggle('tienda-cabecera-scroll', window.scrollY > 8);
          pendiente = false;
        };
        window.addEventListener('scroll', () => {
          if (!pendiente) {
            pendiente = true;
            window.requestAnimationFrame(actualizar);
          }
        }, { passive: true });
        actualizar();
      });
    },
  };
})(Drupal, once);
