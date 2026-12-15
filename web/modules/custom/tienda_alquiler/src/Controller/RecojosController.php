<?php

namespace Drupal\tienda_alquiler\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Link;
use Drupal\tienda_alquiler\Avisos;
use Drupal\tienda_alquiler\Pedidos;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class RecojosController extends ControllerBase {

  public function __construct(
    private readonly Pedidos $pedidos,
    private readonly Avisos $avisos,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('tienda_alquiler.pedidos'), $container->get('tienda_alquiler.avisos'));
  }

  public function listado(): array {
    $storage = $this->entityTypeManager()->getStorage('commerce_order');
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('checkout_flow', 'tienda_recojo')
      ->condition('state', 'draft', '<>')->sort('placed', 'DESC')->pager(25)->execute();
    $filas = [];
    foreach ($storage->loadMultiple($ids) as $pedido) {
      $contacto = $pedido->getData('tienda_contacto', []);
      $estado = $pedido->getState()->getId() === 'canceled' ? 'Cancelado'
        : ($pedido->getData('tienda_pago_recibido') ? 'Pago recibido' : 'Pendiente');
      $filas[] = [
        'PED-' . ($pedido->getOrderNumber() ?: $pedido->id()),
        $contacto['nombre'] ?? '',
        $this->pedidos->importe($pedido->getTotalPrice()),
        $estado,
        ['data' => $this->pedidos->puedeRegistrarPago($pedido)
          ? Link::createFromRoute('Registrar pago', 'tienda_alquiler.pago', ['commerce_order' => $pedido->id()])->toRenderable()
          : ['#plain_text' => $estado === 'Pendiente' ? 'Revisa los alquileres asociados.' : '']],
      ];
    }
    $avisos = [];
    foreach ($this->avisos->recientes() as $registro) {
      $mensaje = json_decode($registro['mensaje'], TRUE);
      $items = [];
      foreach ($mensaje['productos'] ?? [] as $producto) {
        $items[] = $producto['modelo'] . ' · ' . $producto['color'] . ' · Talla ' . $producto['talla'];
      }
      $avisos[] = [$mensaje['referencia'] ?? '', str_replace('_', ' ', $mensaje['tipo'] ?? ''), implode('; ', $items), $registro['estado']];
    }
    return [
      'gestion_alquiler' => Link::createFromRoute('Gestionar alquileres', 'tienda_alquiler.gestion')->toRenderable(),
      'pedidos' => [
        '#type' => 'table', '#caption' => 'Pedidos registrados',
        '#header' => ['Pedido', 'Cliente', 'Importe', 'Pago', 'Acciones'], '#rows' => $filas,
        '#empty' => 'Aún no hay pedidos para recojo.',
      ],
      'paginador' => ['#type' => 'pager'],
      'avisos' => [
        '#type' => 'table', '#caption' => 'Avisos de WhatsApp recientes',
        '#header' => ['Referencia', 'Aviso', 'Productos', 'Estado de envío'], '#rows' => $avisos,
        '#empty' => 'Aún no hay avisos.',
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

}
