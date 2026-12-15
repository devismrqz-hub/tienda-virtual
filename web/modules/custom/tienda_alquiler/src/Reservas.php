<?php

namespace Drupal\tienda_alquiler;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\PagerSelectExtender;
use Drupal\Core\Database\Statement\FetchAs;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;

/**
 * Stores rental inventory and applies guarded reservation transitions.
 */
final class Reservas {

  public const ESTADOS = [
    'pendiente' => 'Pendiente',
    'confirmada' => 'Confirmada',
    'entregada' => 'Entregada',
    'devuelta' => 'Devuelta',
    'cancelada' => 'Cancelada',
  ];

  public const ACCIONES = [
    'confirmar' => 'Confirmar',
    'cancelar' => 'Cancelar',
    'entregar' => 'Registrar entrega',
    'devolver' => 'Registrar devolución',
  ];

  private const TRANSICIONES = [
    'pendiente' => ['confirmar' => 'confirmada', 'cancelar' => 'cancelada'],
    'confirmada' => ['entregar' => 'entregada', 'cancelar' => 'cancelada'],
    'entregada' => ['devolver' => 'devuelta'],
  ];

  public function __construct(
    private readonly Connection $database,
    private readonly EntityTypeManagerInterface $entities,
    private readonly CacheTagsInvalidatorInterface $cacheTags,
  ) {}

  public static function hoy(): string {
    return (new \DateTimeImmutable('now', new \DateTimeZone('America/Lima')))->format('Y-m-d');
  }

  public function ejemplares(): array {
    return $this->database->select('tienda_ejemplar', 'e')
      ->fields('e')->orderBy('codigo')->execute()->fetchAllAssoc('id', FetchAs::Associative);
  }

  /**
   * Groups rental units by published Commerce variation.
   */
  public function variantesPublicas(?int $modelo = NULL, bool $conPrecio = FALSE): array {
    $unidades = $this->ejemplares();
    $ids = array_column($unidades, 'variacion');
    $variaciones = $this->entities->getStorage('commerce_product_variation')->loadMultiple($ids);
    $opciones = [];
    foreach ($unidades as $unidad) {
      $variacion = $variaciones[$unidad['variacion']] ?? NULL;
      $producto = $variacion?->getProduct();
      if ($variacion && $variacion->isPublished() && $producto && $producto->isPublished()
        && ($modelo === NULL || (int) $producto->id() === $modelo)
        && $variacion->access('view')) {
        $id = (int) $variacion->id();
        $precio = $variacion->hasField('field_precio_alquiler') ? $variacion->get('field_precio_alquiler')->first()?->toPrice() : NULL;
        if ($conPrecio && (!$precio || !$variacion->getProduct()->getStores())) {
          continue;
        }
        $atributos = array_map(static fn($valor) => $valor->label(), $variacion->getAttributeValues());
        $opciones[$id]['nombre'] = $modelo !== NULL && $atributos ? implode(' · ', $atributos) : $variacion->label();
        $opciones[$id]['modelo'] = $producto->label();
        $opciones[$id]['precio'] = $precio;
        $opciones[$id]['ejemplares'][] = (int) $unidad['id'];
      }
    }
    uasort($opciones, static fn(array $a, array $b) => strnatcasecmp($a['nombre'], $b['nombre']));
    return $opciones;
  }

  public function agregarEjemplar(string $codigo, int $variacion): void {
    $this->database->insert('tienda_ejemplar')->fields([
      'codigo' => $codigo,
      'variacion' => $variacion,
    ])->execute();
    $this->cacheTags->invalidateTags(['tienda_alquiler_inventario']);
  }

  public function solicitar(int $ejemplar, string $cliente, string $correo, string $recojo, string $devolucion, ?string $whatsapp = NULL, ?int $linea = NULL): int {
    return (int) $this->database->insert('tienda_reserva')->fields([
      'ejemplar' => $ejemplar,
      'cliente' => $cliente,
      'correo' => $correo,
      'whatsapp' => $whatsapp,
      'linea_pedido' => $linea,
      'recojo' => $recojo,
      'devolucion' => $devolucion,
      'estado' => 'pendiente',
      'creado' => time(),
    ])->execute();
  }

  public function listado(): array {
    $query = $this->database->select('tienda_reserva', 'r')->extend(PagerSelectExtender::class)->limit(30);
    $query->innerJoin('tienda_ejemplar', 'e', 'r.ejemplar = e.id');
    return $query->fields('r')->fields('e', ['codigo'])->orderBy('r.id', 'DESC')
      ->execute()->fetchAll(FetchAs::Associative);
  }

  public function buscar(int $id): array|false {
    return $this->database->select('tienda_reserva', 'r')->fields('r')
      ->condition('id', $id)->execute()->fetchAssoc();
  }

  public function estadosDePedido(array $lineas): array {
    if (!$lineas) {
      return [];
    }
    return $this->database->select('tienda_reserva', 'r')->fields('r', ['id', 'linea_pedido', 'estado'])
      ->condition('linea_pedido', $lineas, 'IN')->execute()->fetchAllAssoc('linea_pedido', FetchAs::Associative);
  }

  public function acciones(string $estado): array {
    return array_intersect_key(self::ACCIONES, self::TRANSICIONES[$estado] ?? []);
  }

  public function disponible(int $ejemplar, string $recojo, string $devolucion): bool {
    return !$this->conflicto($ejemplar, $recojo, $devolucion);
  }

  public static function errorPeriodo(string $recojo, string $devolucion): ?string {
    $hoy = self::hoy();
    $limite = (new \DateTimeImmutable($hoy))->modify('+1 year')->format('Y-m-d');
    foreach (['recojo' => $recojo, 'devolucion' => $devolucion] as $nombre => $valor) {
      $fecha = \DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
      if (!$fecha || $fecha->format('Y-m-d') !== $valor || $valor < $hoy || $valor > $limite) {
        return $nombre;
      }
    }
    return $devolucion < $recojo ? 'devolucion' : NULL;
  }

  public function elegirEjemplar(array $ejemplares, string $recojo, string $devolucion, array $seleccionados = []): ?int {
    foreach ($ejemplares as $ejemplar) {
      $cruce = FALSE;
      foreach ($seleccionados[$ejemplar] ?? [] as $periodo) {
        if ($periodo['recojo'] <= $devolucion && $periodo['devolucion'] >= $recojo) {
          $cruce = TRUE;
          break;
        }
      }
      if (!$cruce && $this->disponible($ejemplar, $recojo, $devolucion)) {
        return $ejemplar;
      }
    }
    return NULL;
  }

  public function recojos(string $fecha): array {
    return $this->database->select('tienda_reserva', 'r')->fields('r')
      ->condition('estado', 'confirmada')->condition('recojo', $fecha)
      ->isNotNull('whatsapp')->isNotNull('linea_pedido')->execute()->fetchAll(FetchAs::Associative);
  }

  public function devoluciones(string $fecha): array {
    return $this->database->select('tienda_reserva', 'r')->fields('r')
      ->condition('estado', 'entregada')->condition('devolucion', $fecha)
      ->isNotNull('whatsapp')->isNotNull('linea_pedido')->execute()->fetchAll(FetchAs::Associative);
  }

  private function conflicto(int $ejemplar, string $recojo, string $devolucion, bool $bloquear = FALSE): bool {
    $query = $this->database->select('tienda_reserva', 'r');
    $solapamiento = $query->andConditionGroup()
      ->condition('recojo', $devolucion, '<=')
      ->condition('devolucion', $recojo, '>=');
    $atraso = $query->andConditionGroup()
      ->condition('estado', 'entregada')
      ->condition('devolucion', self::hoy(), '<');
    $query->addField('r', 'id');
    $query->condition('ejemplar', $ejemplar)
      ->condition('estado', ['confirmada', 'entregada'], 'IN')
      ->condition($query->orConditionGroup()->condition($solapamiento)->condition($atraso))
      ->range(0, 1);
    if ($bloquear) {
      $query->forUpdate();
    }
    return (bool) $query->execute()->fetchField();
  }

  public function cambiar(int $id, string $accion): void {
    $anterior = $this->buscar($id);
    if (!$anterior) {
      throw new \DomainException('La solicitud ya no existe.');
    }
    $variacion = $this->database->select('tienda_ejemplar', 'e')->fields('e', ['variacion'])
      ->condition('id', $anterior['ejemplar'])->execute()->fetchField();
    $transaccion = $this->database->startTransaction();
    try {
      // Lock all interchangeable units before reading or changing a reservation.
      $unidades = $this->database->select('tienda_ejemplar', 'e')->fields('e', ['id'])
        ->condition('variacion', $variacion)->orderBy('id')->forUpdate()->execute()->fetchCol();
      $unidades = array_map('intval', $unidades);
      $reserva = $this->database->select('tienda_reserva', 'r')->fields('r')
        ->condition('id', $id)->forUpdate()->execute()->fetchAssoc();
      $unidad = (int) ($reserva['ejemplar'] ?? 0);
      if (!in_array($unidad, $unidades, TRUE)) {
        throw new \DomainException('La solicitud o el ejemplar ya no existen.');
      }
      $estado = self::TRANSICIONES[$reserva['estado']][$accion] ?? NULL;
      if (!$estado) {
        throw new \DomainException('La acción ya no está disponible para este estado.');
      }
      if ($accion === 'confirmar') {
        if ($reserva['recojo'] < self::hoy()) {
          throw new \DomainException('La fecha de recojo ya pasó.');
        }
        $candidatos = array_unique([$unidad, ...$unidades]);
        $disponible = NULL;
        foreach ($candidatos as $candidato) {
          if (!$this->conflicto($candidato, $reserva['recojo'], $reserva['devolucion'], TRUE)) {
            $disponible = $candidato;
            break;
          }
        }
        if ($disponible === NULL) {
          throw new \DomainException('No queda un ejemplar de esta talla libre en esas fechas.');
        }
        $unidad = $disponible;
      }
      if ($accion === 'entregar') {
        $hoy = self::hoy();
        if ($hoy < $reserva['recojo'] || $hoy > $reserva['devolucion']) {
          throw new \DomainException('Registra la entrega dentro del periodo reservado.');
        }
        $fuera = $this->database->select('tienda_reserva', 'r')->fields('r', ['id'])
          ->condition('ejemplar', $unidad)->condition('estado', 'entregada')
          ->range(0, 1)->forUpdate()->execute()->fetchField();
        if ($fuera) {
          throw new \DomainException('Este ejemplar aún tiene una entrega sin devolución registrada.');
        }
      }
      $this->database->update('tienda_reserva')->fields(['estado' => $estado, 'ejemplar' => $unidad])
        ->condition('id', $id)->execute();
    }
    catch (\Throwable $error) {
      $transaccion->rollBack();
      throw $error;
    }
    unset($transaccion);
  }

}
