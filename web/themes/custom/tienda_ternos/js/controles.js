(function (Drupal, once) {
  'use strict';

  let pendingSizeFocus;

  Drupal.behaviors.tiendaControles = {
    attach(context) {
      once('tienda-tallas', '.tienda-ficha select[name$="[attribute_talla]"]', context).forEach((select) => {
        const options = [...select.options].filter((option) => option.value);
        if (!select.value || !options.length || select.multiple) return;
        if (options.every((option) => /^\d+$/.test(option.text.trim()))) {
          options.sort((a, b) => Number(a.text) - Number(b.text));
        }
        const label = select.labels[0];
        if (!label) return;

        const group = document.createElement('div');
        group.className = 'tienda-tallas';
        group.setAttribute('role', 'group');
        label.id ||= select.id + '-etiqueta';
        group.setAttribute('aria-labelledby', label.id);
        const update = () => {
          for (const button of group.children) {
            button.setAttribute('aria-pressed', String(button.dataset.value === select.value));
          }
        };

        options.forEach((option) => {
          const button = document.createElement('button');
          button.type = 'button';
          button.textContent = option.text;
          button.dataset.value = option.value;
          button.disabled = option.disabled;
          button.addEventListener('click', () => {
            if (select.value === option.value) return;
            pendingSizeFocus = { selector: select.dataset.drupalSelector, at: Date.now() };
            select.value = option.value;
            update();
            select.dispatchEvent(new Event('change', { bubbles: true }));
          });
          group.append(button);
        });

        select.insertAdjacentElement('afterend', group);
        select.hidden = true;
        label.addEventListener('click', (event) => {
          event.preventDefault();
          group.querySelector('[aria-pressed="true"]')?.focus();
        });
        select.addEventListener('change', update);
        update();
        if (pendingSizeFocus?.selector === select.dataset.drupalSelector && Date.now() - pendingSizeFocus.at < 5000) {
          pendingSizeFocus = undefined;
          const active = document.activeElement;
          if (active === document.body || active === select) group.querySelector('[aria-pressed="true"]')?.focus();
        }
      });

      once('tienda-cantidad', '.cart-form input.quantity-edit-input[type="number"]', context).forEach((input) => {
        if (input.disabled || input.readOnly || input.step === 'any') return;
        const control = document.createElement('div');
        control.className = 'tienda-cantidad';
        input.before(control);
        const button = (text, label, method) => {
          const item = document.createElement('button');
          item.type = 'button';
          item.textContent = text;
          item.setAttribute('aria-label', label);
          item.addEventListener('click', () => {
            input[method]();
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
          });
          return item;
        };
        control.append(button('−', 'Reducir cantidad', 'stepDown'), input, button('+', 'Aumentar cantidad', 'stepUp'));
      });

      once('tienda-toast', '[data-tienda-toast]', context).forEach((toast) => {
        document.querySelector('.tienda-carrito-cantidad')?.classList.add('tienda-pulso');
        const close = toast.querySelector('button');
        close.hidden = false;
        close.addEventListener('click', () => {
          toast.hidden = true;
          document.querySelector('[data-panel="compra"] input[type="submit"], .tienda-cabecera nav a[href$="/cart"]')?.focus();
        });
      });
    },
  };
})(Drupal, once);
