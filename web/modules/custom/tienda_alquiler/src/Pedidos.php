<?php

namespace Drupal\tienda_alquiler;

use CommerceGuys\Intl\Formatter\CurrencyFormatterInterface;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_order\Entity\OrderItemInterface;
use Drupal\commerce_price\Price;
use Drupal\commerce_product\Entity\ProductVariationInterface;
use Drupal\Core\Config\ConfigFactoryInterface;

final class Pedidos {

  public function __construct(
    private readonly Reservas $reservas,
    private readonly CurrencyFormatterInterface $prices,
    private readonly ConfigFactoryInterface $config,
  ) {}

  public static function celular(string $valor): ?string {
    $numero = preg_replace('/[\s().-]+/', '', trim($valor));
    if (preg_match('/^9\d{8}$/D', $numero)) {
      $numero = '+51' . $numero;
    }
    return preg_match('/^\+[1-9]\d{7,14}$/D', $numero) ? $numero : NULL;
  }

  public static function atributos(OrderItemInterface $linea): array {
    $variante = $linea->getPurchasedEntity();
    $producto = $variante instanceof ProductVariationInterface ? $variante->getProduct() : NULL;
    $atributos = $variante instanceof ProductVariationInterface ? $variante->getAttributeValues() : [];
    return [
      'modelo' => $producto ? preg_replace('/ — Demo$/u', '', $producto->label()) : $linea->getTitle(),
      'color' => ($producto && $producto->hasField('field_color_tienda') ? $producto->get('field_color_tienda')->value : NULL) ?: 'Consultar en tienda',
      'talla' => isset($atributos['attribute_talla']) ? $atributos['attribute_talla']->label() : 'Única',
    ];
  }

  public function puntoRecojo(): array {
    $config = $this->config->get('tienda_alquiler.recojo');
    return ['direccion' => $config->get('direccion'), 'horario' => $config->get('horario'),
      'yape' => (string) $config->get('pago_yape'), 'cuenta' => (string) $config->get('pago_cuenta')];
  }

  public function importe(?Price $precio): string {
    return $precio ? $this->prices->format($precio->getNumber(), $precio->getCurrencyCode()) : '';
  }

  public function resumen(OrderInterface $pedido): array {
    $grupos = ['compra' => ['titulo' => 'Compras', 'lineas' => [], 'precio' => NULL], 'alquiler' => ['titulo' => 'Alquileres', 'lineas' => [], 'precio' => NULL]];
    foreach ($pedido->getItems() as $linea) {
      $grupo = $linea->bundle() === 'tienda_alquiler' ? 'alquiler' : 'compra';
      $importe = $linea->getTotalPrice();
      $grupos[$grupo]['lineas'][] = self::atributos($linea) + [
        'cantidad' => $linea->getQuantity(),
        'importe' => $this->importe($importe),
        'periodo' => $linea->getData('tienda_periodo'),
      ];
      if ($importe) {
        $subtotal = $grupos[$grupo]['precio'];
        $grupos[$grupo]['precio'] = $subtotal ? $subtotal->add($importe) : $importe;
      }
    }
    foreach ($grupos as &$grupo) {
      $grupo['subtotal'] = $this->importe($grupo['precio']);
      unset($grupo['precio']);
    }
    unset($grupo);
    return [
      '#theme' => 'tienda_checkout_resumen',
      '#grupos' => $grupos,
      '#total' => $this->importe($pedido->getTotalPrice()),
      '#cache' => ['max-age' => 0],
    ];
  }

  public static function huella(OrderInterface $pedido): string {
    $lineas = [];
    foreach ($pedido->getItems() as $linea) {
      $lineas[$linea->id()] = [$linea->getQuantity(), $linea->getTotalPrice()?->toArray(), $linea->getData('tienda_periodo')];
    }
    return hash('sha256', serialize([$lineas, $pedido->getTotalPrice()?->toArray()]));
  }

  /**
   * Revalidates each rental and avoids reusing a unit for overlapping lines.
   */
  public function seleccionarAlquileres(OrderInterface $pedido): array {
    $alquileres = [];
    $asignados = [];
    $variantes = NULL;
    foreach ($pedido->getItems() as $linea) {
      $variante = $linea->getPurchasedEntity();
      if (!$variante instanceof ProductVariationInterface || !$variante->isPublished() || !$variante->getProduct()?->isPublished()) {
        throw new \DomainException('Un producto de tu carrito dejó de estar disponible. Actualiza el carrito.');
      }
      if (!CarritoLineas::alquiler($linea)) {
        continue;
      }
      if (CarritoLineas::requiereFechas($linea)) {
        throw new \DomainException('Elige las fechas de todos los alquileres desde el carrito antes de finalizar.');
      }
      $variantes ??= $this->reservas->variantesPublicas(NULL, TRUE);
      $opcion = $variantes[(int) $variante->id()] ?? NULL;
      $periodo = $linea->getData('tienda_periodo', []);
      $recojo = $periodo['recojo'] ?? '';
      $devolucion = $periodo['devolucion'] ?? '';
      if (!$opcion || \Drupal\commerce_price\Calculator::compare($linea->getQuantity(), '1') !== 0
        || !$opcion['precio']->equals($linea->getUnitPrice())
        || Reservas::errorPeriodo($recojo, $devolucion)) {
        throw new \DomainException('Un alquiler cambió de importe, fechas o disponibilidad. Quítalo del carrito y agrégalo de nuevo.');
      }
      $ejemplar = $this->reservas->elegirEjemplar($opcion['ejemplares'], $recojo, $devolucion, $asignados);
      if (!$ejemplar) {
        throw new \DomainException('No hay un ejemplar libre para todas las fechas de tu carrito. Elige otra talla o periodo.');
      }
      $asignados[$ejemplar][] = $periodo;
      $alquileres[(int) $linea->id()] = $periodo + ['ejemplar' => $ejemplar];
    }
    return $alquileres;
  }

  public function registrarAlquileres(array $alquileres, array $contacto): void {
    foreach ($alquileres as $linea => $alquiler) {
      $this->reservas->solicitar(
        $alquiler['ejemplar'],
        $contacto['nombre'],
        $contacto['correo'],
        $alquiler['recojo'],
        $alquiler['devolucion'],
        $contacto['permite_whatsapp'] ? $contacto['celular'] : NULL,
        $linea,
      );
    }
  }

  public function puedeRegistrarPago(OrderInterface $pedido): bool {
    if (!$pedido->hasItems() || in_array($pedido->getState()->getId(), ['draft', 'canceled'], TRUE)
      || !$pedido->getData('tienda_contacto') || $pedido->getData('tienda_pago_recibido')) {
      return FALSE;
    }
    $estados = $this->estadoAlquileres($pedido);
    foreach ($estados as $estado) {
      if (!in_array($estado, ['confirmada', 'entregada', 'devuelta'], TRUE)) {
        return FALSE;
      }
    }
    return TRUE;
  }

  public function estadoAlquileres(OrderInterface $pedido): array {
    $lineas = [];
    foreach ($pedido->getItems() as $linea) {
      if ($linea->bundle() === 'tienda_alquiler') {
        $lineas[] = $linea->id();
      }
    }
    $estados = $this->reservas->estadosDePedido($lineas);
    $resultado = [];
    foreach ($lineas as $id) {
      $reserva = $estados[$id] ?? NULL;
      $resultado[$reserva ? 'ALQ-' . $reserva['id'] : "Artículo $id"] = $reserva['estado'] ?? 'pendiente';
    }
    return $resultado;
  }

}
