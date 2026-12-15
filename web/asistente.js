const form = document.querySelector('#formulario');
const input = document.querySelector('#mensaje');
const log = document.querySelector('#conversacion');
const buttons = [...document.querySelectorAll('main button')];
let sending = false;

function appendMessage(message, author) {
  const item = document.createElement('li');
  item.className = author;
  item.textContent = message;
  log.append(item);
  log.scrollTop = log.scrollHeight;
}

async function sendMessage(message) {
  if (!message || sending) return;

  sending = true;
  buttons.forEach((button) => { button.disabled = true; });
  appendMessage(message, 'cliente');

  try {
    const response = await fetch('chat-api', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ message }),
      signal: AbortSignal.timeout(15000),
    });
    if (!response.ok) throw new Error('Error del asistente');
    const result = await response.json();
    if (typeof result.reply !== 'string' || !result.reply) throw new Error('Respuesta vacía');
    appendMessage(result.reply, 'tienda');
  } catch {
    appendMessage('El asistente no está disponible por el momento. Intenta nuevamente en unos minutos.', 'tienda');
  } finally {
    sending = false;
    buttons.forEach((button) => { button.disabled = false; });
    input.focus();
  }
}

form.addEventListener('submit', (event) => {
  event.preventDefault();
  if (sending) return;
  const message = input.value.trim();
  if (!message) return;
  input.value = '';
  void sendMessage(message);
});

document.querySelectorAll('[data-mensaje]').forEach((button) => {
  button.addEventListener('click', () => void sendMessage(button.dataset.mensaje));
});
