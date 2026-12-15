(function (Drupal, once) {
  'use strict';

  function intentions(message) {
    const normalized = message.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    return {
      rent: /alquil|reserv|disponib|devolu|arriend/.test(normalized),
      size: /talla|medid|ajuste/.test(normalized),
    };
  }

  Drupal.behaviors.tiendaChat = {
    attach(context) {
      once('tienda-chat', '[data-tienda-chat]', context).forEach((chat) => {
        const launcher = chat.querySelector('[data-tienda-chat-launch]');
        const panel = chat.querySelector('.tienda-chat-panel');
        const close = chat.querySelector('.tienda-chat-cerrar');
        const log = chat.querySelector('.tienda-chat-log');
        const status = chat.querySelector('.tienda-chat-estado');
        const form = panel.querySelector('form');
        const input = form.elements.mensaje;
        const shortcuts = [...panel.querySelectorAll('[data-consulta]')];
        const buttons = [...shortcuts, form.querySelector('[type="submit"]')];
        const viewport = window.visualViewport;
        let waiting = false;

        function fitViewport() {
          if (!viewport) return;
          const inset = Math.max(0, window.innerHeight - viewport.height - viewport.offsetTop);
          chat.style.setProperty('--chat-viewport', viewport.height + 'px');
          chat.style.setProperty('--chat-keyboard', inset + 'px');
          chat.style.setProperty('--chat-top', viewport.offsetTop + 'px');
        }

        function setOpen(open) {
          panel.hidden = !open;
          launcher.setAttribute('aria-expanded', String(open));
          if (open) {
            viewport?.addEventListener('resize', fitViewport);
            viewport?.addEventListener('scroll', fitViewport);
            fitViewport();
            close.focus({ preventScroll: true });
            log.scrollTop = log.scrollHeight;
          }
          else {
            viewport?.removeEventListener('resize', fitViewport);
            viewport?.removeEventListener('scroll', fitViewport);
            launcher.focus({ preventScroll: true });
          }
        }

        function addLink(group, label, href) {
          const link = document.createElement('a');
          link.textContent = label;
          link.href = href;
          link.addEventListener('click', () => setOpen(false));
          group.append(link);
        }

        function addGuide(group) {
          const guide = document.createElement('details');
          const title = document.createElement('summary');
          title.textContent = 'Cómo tomar mis medidas';
          const steps = document.createElement('p');
          steps.textContent = 'Pecho: mide alrededor de la parte más ancha. Cintura: mide donde se ajusta el pantalón. Anota ambos valores en centímetros y compártelos en la prueba del terno.';
          guide.append(title, steps);
          group.append(guide);
        }

        function appendMessage(text, kind, actions, links = []) {
          const bubble = document.createElement('div');
          bubble.className = 'tienda-chat-mensaje ' + kind;
          const message = document.createElement('p');
          message.textContent = text;
          bubble.append(message);
          if (actions) {
            const group = document.createElement('div');
            group.className = 'tienda-chat-acciones';
            if (actions.size) addGuide(group);
            links.filter((item) => item && typeof item.texto === 'string' && typeof item.url === 'string' && item.url.startsWith('/') && !item.url.startsWith('//'))
              .slice(0, 4).forEach((item) => addLink(group, item.texto, item.url));
            addLink(group, 'Ver catálogo', chat.dataset.catalogo);
            if (actions.rent) addLink(group, 'Ir al carrito', chat.dataset.carrito);
            bubble.append(group);
          }
          log.append(bubble);
          log.scrollTop = log.scrollHeight;
        }

        async function send(text) {
          if (!text || waiting) return;
          waiting = true;
          buttons.forEach((button) => { button.disabled = true; });
          appendMessage(text, 'tienda-nuestro-mensaje');
          status.textContent = 'Buscando respuesta…';
          const controller = new AbortController();
          const timeout = window.setTimeout(() => controller.abort(), 15000);
          try {
            const response = await fetch(Drupal.url('chat-api'), {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({ message: text }),
              signal: controller.signal,
            });
            if (!response.ok) throw new Error('El servidor no respondió correctamente');
            const result = await response.json();
            if (typeof result.reply !== 'string' || !result.reply.trim()) throw new Error('Respuesta vacía');
            appendMessage(result.reply, 'tienda-respuesta', intentions(text) || (Array.isArray(result.enlaces) && result.enlaces.length ? {} : null), Array.isArray(result.enlaces) ? result.enlaces : []);
          }
          catch {
            appendMessage('El asistente no pudo responder. Intenta otra vez o continúa desde estas opciones.', 'tienda-respuesta', { rent: true });
          }
          finally {
            window.clearTimeout(timeout);
            status.textContent = '';
            waiting = false;
            buttons.forEach((button) => { button.disabled = false; });
          }
        }

        launcher.addEventListener('click', () => setOpen(panel.hidden));
        close.addEventListener('click', () => setOpen(false));
        panel.addEventListener('keydown', (event) => {
          if (event.key === 'Escape') setOpen(false);
        });
        form.addEventListener('submit', (event) => {
          event.preventDefault();
          const text = input.value.trim();
          if (!text || waiting) return;
          input.value = '';
          void send(text);
        });
        shortcuts.forEach((button) => {
          button.addEventListener('click', () => {
            log.focus({ preventScroll: true });
            void send(button.dataset.consulta);
          });
        });
      });
    },
  };
})(Drupal, once);
