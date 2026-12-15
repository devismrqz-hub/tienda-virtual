<?php

namespace Drupal\tienda_alquiler;

use Drupal\commerce_cart\CartManagerInterface;
use Drupal\commerce_cart\CartProviderInterface;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_order\Entity\OrderItemInterface;
use Drupal\commerce_price\Calculator;
use Drupal\commerce_product\Entity\ProductVariationInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Lock\LockBackendInterface;

final class CarritoLineas {

  public function __construct(
    private readonly CartProviderInterface $carts,
    private readonly CartManagerInterface $manager,
    private readonly EntityTypeManagerInterface $entities,
    private readonly Reservas $reservas,
    private readonly Connection $database,
    private readonly LockBackendInterface $lock,
  ) {}

  public function carritoDe(OrderItemInterface $item): ?OrderInterface {
    $carrito = $this->carts->getCarts()[$item->getOrderId()] ?? NULL;
    return $carrito && $carrito->getState()->getId() === 'draft' && $carrito->hasItem($item) ? $carrito : NULL;
  }

  public function opcionAlquiler(ProductVariationInterface $variation): ?array {
    $producto = $variation->getProduct();
    return $producto ? ($this->reservas->variantesPublicas((int) $producto->id(), TRUE)[(int) $variation->id()] ?? NULL) : NULL;
  }

  public static function alquiler(OrderItemInterface $item): bool {
    return $item->bundle() === 'tienda_alquiler';
  }

  public static function requiereFechas(OrderItemInterface $item): bool {
    $periodo = $item->getData('tienda_periodo', []);
    return self::alquiler($item) && (empty($periodo['recojo']) || empty($periodo['devolucion']));
  }

  private function crearAlquiler(ProductVariationInterface $variation, array $opcion, array $periodo): OrderItemInterface {
    $item = $this->entities->getStorage('commerce_order_item')->create([
      'type' => 'tienda_alquiler', 'purchased_entity' => $variation->id(), 'quantity' => '1',
    ]);
    $item->setTitle('Alquiler · ' . $variation->label(), TRUE);
    $item->setUnitPrice($opcion['precio'], TRUE);
    $item->setData('tienda_periodo', $periodo);
    return $item;
  }

  public function agregarAlquiler(ProductVariationInterface $variation): void {
    $opcion = $this->opcionAlquiler($variation);
    if (!$opcion) {
      throw new \DomainException('Esta talla ya no está disponible para alquiler.');
    }
    $variation_type = $this->entities->getStorage('commerce_order_item_type')->load($variation->getOrderItemTypeId());
    $stores = $variation->getStores();
    $carrito = $this->carts->getCart($variation_type->getOrderTypeId(), reset($stores))
      ?: $this->carts->createCart($variation_type->getOrderTypeId(), reset($stores));
    $this->modificar($carrito, function (OrderInterface $current) use ($variation, $opcion): void {
      foreach ($current->getItems() as $item) {
        if (self::requiereFechas($item) && (int) $item->getPurchasedEntityId() === (int) $variation->id()) {
          throw new \DomainException('Esa talla ya está en tu carrito. Elige sus fechas para continuar.');
        }
      }
      $this->manager->addOrderItem($current, $this->crearAlquiler($variation, $opcion, []), FALSE);
    });
  }

  public function validarPeriodo(OrderInterface $carrito, OrderItemInterface $item, array $opcion, array $periodo): bool {
    $seleccionados = [];
    foreach ($carrito->getItems() as $otra) {
      if (!self::alquiler($otra) || (int) $otra->id() === (int) $item->id()
        || (int) $otra->getPurchasedEntityId() !== (int) $item->getPurchasedEntityId() || self::requiereFechas($otra)) {
        continue;
      }
      $fechas = $otra->getData('tienda_periodo');
      $asignado = $this->reservas->elegirEjemplar($opcion['ejemplares'], $fechas['recojo'], $fechas['devolucion'], $seleccionados);
      if (!$asignado) {
        return FALSE;
      }
      $seleccionados[$asignado][] = $fechas;
    }
    return (bool) $this->reservas->elegirEjemplar($opcion['ejemplares'], $periodo['recojo'], $periodo['devolucion'], $seleccionados);
  }

  public function guardar(OrderItemInterface $item, string $modo, array $periodo): void {
    $carrito = $this->carritoDe($item);
    if (!$carrito) {
      throw new \DomainException('Este artículo ya no está en tu carrito.');
    }
    $this->modificar($carrito, function (OrderInterface $current) use ($item, $modo, $periodo): void {
      $linea = $this->entities->getStorage('commerce_order_item')->loadUnchanged($item->id());
      if (!$linea instanceof OrderItemInterface || !$current->hasItem($linea)) {
        throw new \DomainException('Este artículo ya no está en tu carrito.');
      }
      $variacion = $linea->getPurchasedEntity();
      if (!$variacion instanceof ProductVariationInterface || !$variacion->isPublished() || !$variacion->getProduct()?->isPublished()) {
        throw new \DomainException('Este artículo ya no está disponible.');
      }
      if ($modo === 'compra' && self::alquiler($linea)) {
        if (!$variacion->getPrice() || !$variacion->access('view')) {
          throw new \DomainException('Esta talla ya no está disponible para compra.');
        }
        $this->manager->addEntity($current, $variacion, $linea->getQuantity(), TRUE, FALSE);
        $this->manager->removeOrderItem($current, $linea);
      }
      if ($modo === 'alquiler') {
        $opcion = $this->opcionAlquiler($variacion);
        if (!$opcion || Reservas::errorPeriodo($periodo['recojo'], $periodo['devolucion'])
          || !$this->validarPeriodo($current, $linea, $opcion, $periodo)) {
          throw new \DomainException('Esta talla no está disponible en esas fechas.');
        }
        if (self::alquiler($linea)) {
          $linea->setData('tienda_periodo', $periodo);
          $linea->setUnitPrice($opcion['precio'], TRUE);
          $this->manager->updateOrderItem($current, $linea);
        }
        else {
          $this->manager->addOrderItem($current, $this->crearAlquiler($variacion, $opcion, $periodo), FALSE, FALSE);
          if (Calculator::compare($linea->getQuantity(), '1') > 0) {
            $linea->setQuantity(Calculator::subtract($linea->getQuantity(), '1'));
            $this->manager->updateOrderItem($current, $linea);
          }
          else {
            $this->manager->removeOrderItem($current, $linea);
          }
        }
      }
    });
  }

  private function modificar(OrderInterface $carrito, callable $accion): void {
    $id = $carrito->id();
    $lock = "tienda_alquiler.checkout.$id";
    if (!$this->lock->acquire($lock, 30.0)) {
      throw new \DomainException('Estamos actualizando tu carrito. Intenta de nuevo.');
    }
    $transaccion = $this->database->startTransaction();
    try {
      $current = $this->entities->getStorage('commerce_order')->loadUnchanged($id);
      if (!$current instanceof OrderInterface || $current->getState()->getId() !== 'draft' || !$current->get('cart')->value) {
        throw new \DomainException('El carrito ya no está disponible.');
      }
      $accion($current);
      unset($transaccion);
    }
    catch (\Throwable $error) {
      $transaccion->rollBack();
      throw $error;
    }
    finally {
      $this->lock->release($lock);
    }
  }

}
