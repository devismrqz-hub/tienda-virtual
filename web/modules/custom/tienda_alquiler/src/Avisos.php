<?php

namespace Drupal\tienda_alquiler;

use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_order\Entity\OrderItemInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Lock\LockBackendInterface;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;

/**
 * Queues WhatsApp notices for customers and the owner and sends them to n8n.
 *
 * Every notice is stored once per event key, so form retries and cron runs
 * never duplicate a message. Delayed notices (review requests) carry a future
 * "creado" timestamp and are only processed once it has passed.
 */
final class Avisos {

  private const DIA = 86400;

  public function __construct(
    private readonly Connection $database,
    private readonly EntityTypeManagerInterface $entities,
    private readonly LockBackendInterface $lock,
    private readonly ClientInterface $http,
    private readonly Reservas $reservas,
    private readonly Pedidos $pedidos,
    private readonly ConfigFactoryInterface $config,
  ) {}

  /**
   * Customer notice: purchase received and set aside for pickup.
   */
  public function registrarCompra(OrderInterface $order): void {
    $contacto = $order->getData('tienda_contacto', []);
    if (empty($contacto['permite_whatsapp'])) {
      return;
    }
    $items = [];
    $importe = NULL;
    foreach ($order->getItems() as $linea) {
      if ($linea->bundle() !== 'tienda_alquiler') {
        $items[] = Pedidos::atributos($linea) + ['cantidad' => (string) $linea->getQuantity()];
        if ($precio = $linea->getTotalPrice()) {
          $importe = $importe ? $importe->add($precio) : $precio;
        }
      }
    }
    if ($items) {
      $this->encolar('compra:' . $order->id(), $contacto['celular'], [
        'tipo' => 'compra_recibida',
        'referencia' => $this->referencia($order),
        'nombre' => $this->primerNombre($contacto),
        'productos' => $items,
        'importe' => $this->pedidos->importe($importe),
        'recojo' => $this->pedidos->puntoRecojo(),
        'pago' => $order->getData('tienda_pago') === 'yape_demo' ? 'yape' : 'tienda',
      ]);
    }
  }

  /**
   * Owner notice: a new order arrived. Sent even if the customer opted out.
   */
  public function registrarPedidoDueno(OrderInterface $order): void {
    $dueno = self::celularDueno();
    if ($dueno === NULL) {
      return;
    }
    $contacto = $order->getData('tienda_contacto', []);
    $items = [];
    foreach ($order->getItems() as $linea) {
      $items[] = Pedidos::atributos($linea) + [
        'cantidad' => (string) $linea->getQuantity(),
        'modalidad' => $linea->bundle() === 'tienda_alquiler' ? 'alquiler' : 'compra',
      ];
    }
    $this->encolar('dueno:' . $order->id(), $dueno, [
      'tipo' => 'dueno_pedido',
      'referencia' => $this->referencia($order),
      'cliente' => trim($contacto['nombre'] ?? ''),
      'celular_cliente' => $contacto['celular'] ?? '',
      'productos' => $items,
      'importe' => $this->pedidos->importe($order->getTotalPrice()),
      'pago' => $order->getData('tienda_pago') === 'yape_demo' ? 'yape' : 'tienda',
      'alquileres_por_confirmar' => count(array_filter($items, fn ($item) => $item['modalidad'] === 'alquiler')),
    ]);
  }

  /**
   * Customer notice about one rental.
   *
   * @param string $tipo
   *   alquiler_confirmado, recojo (reminder the day before), devolucion
   *   (reminder the day before) or resena (review request after return).
   */
  public function registrarAlquiler(array $reserva, string|bool $tipo = 'alquiler_confirmado'): void {
    // Backwards compatible with the former boolean "reminder" flag.
    $tipo = $tipo === TRUE ? 'devolucion' : ($tipo === FALSE ? 'alquiler_confirmado' : $tipo);
    if (empty($reserva['whatsapp']) || empty($reserva['linea_pedido'])) {
      return;
    }
    $linea = $this->entities->getStorage('commerce_order_item')->load($reserva['linea_pedido']);
    if (!$linea instanceof OrderItemInterface) {
      return;
    }
    $cuando = $tipo === 'resena' ? time() + self::DIA : 0;
    $this->encolar($tipo . ':' . $reserva['id'], $reserva['whatsapp'], [
      'tipo' => $tipo,
      'referencia' => 'ALQ-' . $reserva['id'],
      'nombre' => $this->primerNombre(['nombre' => $reserva['cliente'] ?? '']),
      'productos' => [Pedidos::atributos($linea) + ['cantidad' => '1']],
      'importe' => $tipo === 'alquiler_confirmado' ? $this->pedidos->importe($linea->getTotalPrice()) : '',
      'fecha_recojo' => $reserva['recojo'],
      'fecha_devolucion' => $reserva['devolucion'],
      'recojo' => $this->pedidos->puntoRecojo(),
      'pago' => $tipo === 'alquiler_confirmado' ? 'tienda' : '',
      'resena_url' => $tipo === 'resena' ? $this->resenaUrl() : '',
    ], $cuando);
  }

  /**
   * Customer notice: review request two days after a purchase was paid.
   */
  public function registrarResenaPedido(OrderInterface $order): void {
    $contacto = $order->getData('tienda_contacto', []);
    $hayCompras = (bool) array_filter($order->getItems(), fn ($linea) => $linea->bundle() !== 'tienda_alquiler');
    // Rental-only orders get their review request when the rental is returned.
    if (empty($contacto['permite_whatsapp']) || !$hayCompras) {
      return;
    }
    $this->encolar('resena_pedido:' . $order->id(), $contacto['celular'], [
      'tipo' => 'resena',
      'referencia' => $this->referencia($order),
      'nombre' => $this->primerNombre($contacto),
      'productos' => [],
      'resena_url' => $this->resenaUrl(),
    ], time() + 2 * self::DIA);
  }

  /**
   * Daily reminders: pickups and returns due tomorrow.
   */
  public function registrarRecordatorios(): void {
    $manana = (new \DateTimeImmutable(Reservas::hoy()))->modify('+1 day')->format('Y-m-d');
    foreach ($this->reservas->devoluciones($manana) as $reserva) {
      $this->registrarAlquiler($reserva, 'devolucion');
    }
    foreach ($this->reservas->recojos($manana) as $reserva) {
      $this->registrarAlquiler($reserva, 'recojo');
    }
  }

  private function encolar(string $evento, string $celular, array $mensaje, int $cuando = 0): void {
    // The primary key makes notifications stable across form and cron retries.
    $this->database->merge('tienda_aviso')->key('evento', $evento)->insertFields([
      'evento' => $evento,
      'mensaje' => json_encode($mensaje, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
      'destino' => $celular,
      'estado' => 'pendiente',
      'creado' => $cuando ?: time(),
    ])->execute();
  }

  public function procesar(int $limite): void {
    $modo = getenv('TIENDA_AVISOS_MODO');
    if (!in_array($modo, ['demo', 'real'], TRUE) || !$this->lock->acquire('tienda_alquiler.avisos', 90.0)) {
      return;
    }
    try {
      $pendientes = $this->database->select('tienda_aviso', 'e')->fields('e')
        ->condition('estado', 'pendiente')->condition('creado', time(), '<=')
        ->orderBy('creado')->range(0, $limite)->execute();
      foreach ($pendientes as $aviso) {
        [$tipo, $id] = explode(':', $aviso->evento, 2);
        if (!$this->vigente($tipo, (int) $id)) {
          $this->estado($aviso->evento, 'omitido');
          continue;
        }
        // Changing this before calling a live API avoids automatic duplicate
        // sends after an ambiguous network failure.
        if ($modo === 'real') {
          $this->estado($aviso->evento, 'en_revision');
        }
        try {
          $respuesta = $this->http->request('POST', 'http://n8n:5678/webhook/tienda-avisos', [
            'json' => ['evento' => $aviso->evento, 'modo' => $modo,
              'destino' => $modo === 'real' ? $aviso->destino : NULL,
              'mensaje' => json_decode($aviso->mensaje, TRUE, 512, JSON_THROW_ON_ERROR)],
            'allow_redirects' => FALSE,
            'connect_timeout' => 1.0,
            'timeout' => 3.5,
          ]);
          $resultado = json_decode((string) $respuesta->getBody(), TRUE, 512, JSON_THROW_ON_ERROR);
          if (($resultado['estado'] ?? NULL) === ($modo === 'demo' ? 'simulado' : 'enviado')) {
            $this->estado($aviso->evento, $resultado['estado']);
          }
        }
        catch (ConnectException) {
          // n8n is unreachable: leave jobs queued for a later retry. Live jobs
          // stay "en_revision" because their delivery cannot be proven.
          break;
        }
        catch (\Throwable) {
          // n8n answered but rejected this notice (invalid data, workflow
          // error). Mark it so it does not block the notices queued after it.
          if ($modo === 'demo') {
            $this->estado($aviso->evento, 'error');
          }
          continue;
        }
      }
    }
    finally {
      $this->lock->release('tienda_alquiler.avisos');
    }
  }

  /**
   * Whether a queued rental notice still makes sense when it is sent.
   */
  private function vigente(string $tipo, int $id): bool {
    $porReserva = ['devolucion', 'recojo', 'alquiler_confirmado', 'resena'];
    if (!in_array($tipo, $porReserva, TRUE)) {
      return TRUE;
    }
    $reserva = $this->reservas->buscar($id);
    if (!$reserva) {
      return FALSE;
    }
    return match ($tipo) {
      'devolucion' => $reserva['estado'] === 'entregada' && $reserva['devolucion'] >= Reservas::hoy(),
      'recojo' => $reserva['estado'] === 'confirmada' && $reserva['recojo'] >= Reservas::hoy(),
      'alquiler_confirmado' => in_array($reserva['estado'], ['confirmada', 'entregada'], TRUE),
      'resena' => $reserva['estado'] === 'devuelta',
    };
  }

  private function estado(string $evento, string $estado): void {
    $this->database->update('tienda_aviso')->fields(['estado' => $estado])->condition('evento', $evento)->execute();
  }

  private function referencia(OrderInterface $order): string {
    return 'PED-' . ($order->getOrderNumber() ?: $order->id());
  }

  private function primerNombre(array $contacto): string {
    return (string) strtok(trim($contacto['nombre'] ?? ''), ' ');
  }

  private function resenaUrl(): string {
    return (string) $this->config->get('tienda_alquiler.recojo')->get('resena_url');
  }

  /**
   * The owner's WhatsApp number from the environment, digits only.
   */
  public static function celularDueno(): ?string {
    $numero = preg_replace('/\D+/', '', (string) getenv('TIENDA_DUENO_WHATSAPP'));
    return strlen($numero) >= 9 ? $numero : NULL;
  }

  public function recientes(): array {
    return $this->database->select('tienda_aviso', 'e')->fields('e', ['evento', 'mensaje', 'estado'])
      ->orderBy('creado', 'DESC')->range(0, 25)->execute()->fetchAll(\Drupal\Core\Database\Statement\FetchAs::Associative);
  }

}
