<?php

namespace Drupal\tienda_alquiler\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\tienda_alquiler\Reservas;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;

final class TiendaController extends ControllerBase {

  private const CATEGORIAS = [
    '' => 'Todos', 'ternos' => 'Ternos y smokings', 'camisas' => 'Camisas',
    'accesorios' => 'Corbatas y michis', 'zapatos' => 'Zapatos', 'sacos' => 'Sacos y chalecos',
  ];

  private const ORDENES = ['' => 'Más recientes', 'precio_asc' => 'Precio: menor a mayor', 'precio_desc' => 'Precio: mayor a menor'];

  public function __construct(
    private readonly EntityTypeManagerInterface $entities,
    private readonly Reservas $reservas,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('entity_type.manager'), $container->get('tienda_alquiler.reservas'));
  }

  public function redirigirAlquiler(): RedirectResponse {
    $id = \Drupal::request()->query->all()['modelo'] ?? '';
    if (is_string($id) && ctype_digit($id)) {
      $producto = $this->entities->getStorage('commerce_product')->load($id);
      if ($producto && $producto->isPublished() && $producto->access('view')) {
        return new RedirectResponse($producto->toUrl('canonical', ['query' => ['modalidad' => 'alquiler']])->toString());
      }
    }
    return $this->redirect('tienda_alquiler.catalogo');
  }

  public function portada(bool $portada = TRUE): array {
    $storage = $this->entities->getStorage('commerce_product');
    $query = $storage->getQuery()->accessCheck(TRUE)->condition('status', 1);
    $parametros = \Drupal::request()->query->all();
    $texto = fn (string $clave): string => !$portada && is_string($parametros[$clave] ?? NULL) ? trim(mb_substr($parametros[$clave], 0, 60)) : '';
    $categoria = $texto('categoria');
    $categoria = isset(self::CATEGORIAS[$categoria]) ? $categoria : '';
    if ($categoria && \Drupal::entityTypeManager()->getStorage('field_storage_config')->load('commerce_product.field_categoria_tienda')) {
      $query->condition('field_categoria_tienda', $categoria);
    }
    $filtros = ['q' => $texto('q'), 'talla' => $texto('talla'), 'color' => $texto('color'), 'orden' => $texto('orden')];
    $filtros['orden'] = isset(self::ORDENES[$filtros['orden']]) ? $filtros['orden'] : '';
    if ($filtros['q'] !== '') {
      $query->condition('title', $filtros['q'], 'CONTAINS');
    }
    if ($filtros['color'] !== '' && \Drupal::entityTypeManager()->getStorage('field_storage_config')->load('commerce_product.field_color_tienda')) {
      $query->condition('field_color_tienda', $filtros['color']);
    }
    $ids = $query->sort('created', $portada ? 'ASC' : 'DESC')->sort('product_id')->execute();

    // The catalog is small, so filters on variations and price sorting run in
    // PHP over published products before paginating.
    $candidatos = [];
    foreach ($storage->loadMultiple($ids) as $producto) {
      $variacion = $producto->getDefaultVariation();
      if (!$variacion || !$variacion->isPublished() || !$producto->access('view')) {
        continue;
      }
      if ($filtros['talla'] !== '' && !in_array($filtros['talla'], self::tallas($producto), TRUE)) {
        continue;
      }
      $candidatos[] = [$producto, $variacion];
    }
    if (in_array($filtros['orden'], ['precio_asc', 'precio_desc'], TRUE)) {
      $signo = $filtros['orden'] === 'precio_desc' ? -1 : 1;
      usort($candidatos, fn ($a, $b) => $signo * ((float) $a[1]->getPrice()?->getNumber() <=> (float) $b[1]->getPrice()?->getNumber()));
    }
    $total = count($candidatos);
    $pagina = \Drupal::service('pager.manager')->createPager($total, 12)->getCurrentPage();
    $productos = [];
    foreach (array_slice($candidatos, $pagina * 12, 12) as [$producto, $variacion]) {
      $fotos = [];
      foreach ([$producto, $variacion] as $entidad) {
        foreach ($entidad->getFields() as $campo) {
          if ($campo->getFieldDefinition()->getType() === 'image' && !$campo->isEmpty() && $campo->access('view')) {
            foreach ($campo as $imagen) {
              if ($imagen->entity) {
                $fotos[] = $imagen->view(['label' => 'hidden', 'type' => 'image', 'settings' => ['image_style' => 'tienda_tarjeta', 'image_loading' => ['attribute' => 'lazy']]]);
              }
              if (count($fotos) === 2) {
                break;
              }
            }
            if (!$fotos) {
              continue;
            }
            break 2;
          }
        }
      }
      $productos[] = [
        'nombre' => $producto->label(),
        'url' => $producto->toUrl()->toString(),
        'sku' => $variacion->getSku(),
        'precio' => $variacion->get('price')->view(['label' => 'hidden']),
        'fotos' => $fotos,
      ];
    }

    return [
      'portada' => ['#theme' => 'tienda_portada', '#productos' => $productos, '#portada' => $portada,
        '#categorias' => self::CATEGORIAS, '#categoria' => $categoria, '#filtros' => $filtros, '#total' => $total,
        '#opciones' => $portada ? [] : ['tallas' => $this->opcionesTalla(), 'colores' => $this->opcionesColor(), 'ordenes' => self::ORDENES]],
      'paginas' => ['#type' => 'pager'],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Names of the sizes offered by a product's published variations.
   */
  private static function tallas(ProductInterface $producto): array {
    $tallas = [];
    foreach ($producto->getVariations() as $variacion) {
      if ($variacion->isPublished() && $variacion->hasField('attribute_talla') && ($valor = $variacion->get('attribute_talla')->entity)) {
        $tallas[] = $valor->label();
      }
    }
    return $tallas;
  }

  private function opcionesTalla(): array {
    $valores = $this->entities->getStorage('commerce_product_attribute_value')->loadByProperties(['attribute' => 'talla']);
    usort($valores, fn ($a, $b) => $a->getWeight() <=> $b->getWeight());
    $nombres = array_values(array_unique(array_map(fn ($valor) => $valor->label(), $valores)));
    return array_combine($nombres, $nombres);
  }

  private function opcionesColor(): array {
    if (!\Drupal::entityTypeManager()->getStorage('field_storage_config')->load('commerce_product.field_color_tienda')) {
      return [];
    }
    $colores = \Drupal::database()->select('commerce_product__field_color_tienda', 'c')
      ->fields('c', ['field_color_tienda_value'])->distinct()->orderBy('field_color_tienda_value')
      ->execute()->fetchCol();
    $colores = array_filter(array_map('trim', $colores));
    return array_combine($colores, $colores);
  }

  /**
   * Real catalog data for the chat assistant: matching models, sizes and rentals.
   *
   * GET /api/tienda/stock?q=texto libre del cliente
   */
  public function stock(): JsonResponse {
    $consulta = \Drupal::request()->query->all()['q'] ?? '';
    $consulta = is_string($consulta) ? mb_strtolower(mb_substr($consulta, 0, 400)) : '';
    $plano = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $consulta) ?: $consulta;
    $talla = NULL;
    if (preg_match('/\btalla\s+([a-z0-9]{1,4})\b/', $plano, $m) || preg_match('/\b(xxl|xl|xs)\b/', $plano, $m)) {
      $talla = mb_strtoupper($m[1]);
    }
    $ignorar = ['tienen', 'tiene', 'hay', 'quiero', 'busco', 'para', 'talla', 'tallas', 'precio', 'cuanto', 'cuesta',
      'disponible', 'disponibles', 'stock', 'alquilar', 'alquiler', 'comprar', 'compra', 'algun', 'alguna', 'tienda',
      'necesito', 'como', 'este', 'esta', 'unos', 'unas', 'modelo', 'modelos', 'color', 'hola', 'gracias', 'boda', 'evento'];
    $palabras = array_values(array_unique(array_filter(
      preg_split('/[^a-z0-9]+/', $plano) ?: [],
      fn ($p) => strlen($p) >= 4 && !in_array($p, $ignorar, TRUE),
    )));
    // Plural to singular so "ternos" finds "Terno".
    $palabras = array_map(fn ($p) => preg_replace('/(es|s)$/', '', $p) ?: $p, array_slice($palabras, 0, 5));
    if (!$palabras) {
      return new JsonResponse(['productos' => [], 'talla' => $talla]);
    }
    $storage = $this->entities->getStorage('commerce_product');
    $query = $storage->getQuery()->accessCheck(TRUE)->condition('status', 1);
    $alguna = $query->orConditionGroup();
    foreach ($palabras as $palabra) {
      $alguna->condition('title', $palabra, 'CONTAINS');
    }
    $ids = $query->condition($alguna)->sort('created', 'DESC')->range(0, 20)->execute();
    $productos = [];
    foreach ($storage->loadMultiple($ids) as $producto) {
      $variacion = $producto->getDefaultVariation();
      if (!$variacion || !$variacion->getPrice() || !$producto->access('view')) {
        continue;
      }
      $tallas = self::tallas($producto);
      $alquiler = array_values(array_map(fn ($opcion) => $opcion['nombre'], $this->reservas->variantesPublicas((int) $producto->id(), TRUE)));
      $titulo = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', mb_strtolower($producto->label())) ?: '';
      $productos[] = [
        'nombre' => preg_replace('/ — Demo$/u', '', $producto->label()),
        'url' => $producto->toUrl()->toString(),
        'precio' => \Drupal::service('commerce_price.currency_formatter')->format($variacion->getPrice()->getNumber(), $variacion->getPrice()->getCurrencyCode()),
        'tallas' => $tallas,
        'alquiler' => $alquiler,
        'coincidencias' => count(array_filter($palabras, fn ($p) => str_contains($titulo, $p))),
        'tiene_talla' => !$talla || in_array($talla, $tallas, TRUE) || in_array($talla, $alquiler, TRUE),
      ];
    }
    // Keep only the best matches ("camisa blanca" should not list every shirt).
    $mejor = $productos ? max(array_column($productos, 'coincidencias')) : 0;
    $productos = array_values(array_filter($productos, fn ($p) => $p['coincidencias'] === $mejor));
    $conTalla = array_values(array_filter($productos, fn ($p) => $p['tiene_talla']));
    $sinTalla = $talla && !$conTalla && $productos;
    $productos = array_slice($sinTalla ? $productos : $conTalla, 0, 4);
    foreach ($productos as &$producto) {
      unset($producto['coincidencias'], $producto['tiene_talla']);
    }
    return new JsonResponse(['productos' => $productos, 'talla' => $talla, 'talla_no_disponible' => $sinTalla]);
  }

  public function gestion(): array {
    $filas = [];
    foreach ($this->reservas->listado() as $reserva) {
      $acciones = [];
      foreach ($this->reservas->acciones($reserva['estado']) as $accion => $etiqueta) {
        $acciones[] = Link::createFromRoute($etiqueta, 'tienda_alquiler.accion', ['reserva' => $reserva['id'], 'accion' => $accion])->toRenderable();
      }
      if (!empty($reserva['whatsapp'])) {
        $url = Url::fromUri('https://wa.me/' . ltrim($reserva['whatsapp'], '+'), [
          'query' => ['text' => (string) $this->t('Hola, te escribimos de Tienda de Ternos por tu solicitud de alquiler n.º @id.', ['@id' => $reserva['id']])],
          'attributes' => ['target' => '_blank', 'rel' => 'noopener noreferrer'],
        ]);
        $acciones[] = Link::fromTextAndUrl($this->t('Escribir por WhatsApp'), $url)->toRenderable();
      }
      $filas[] = [
        $reserva['id'],
        $reserva['codigo'],
        $reserva['cliente'],
        $reserva['correo'],
        $reserva['recojo'],
        $reserva['devolucion'],
        Reservas::ESTADOS[$reserva['estado']],
        ['data' => ['#theme' => 'item_list', '#items' => $acciones]],
      ];
    }
    $unidades = [];
    foreach ($this->reservas->ejemplares() as $unidad) {
      $unidades[] = $unidad['codigo'];
    }
    return [
      'registrar' => [
        '#type' => 'link',
        '#title' => 'Registrar un ejemplar',
        '#url' => Url::fromRoute('tienda_alquiler.ejemplar'),
        '#attributes' => ['class' => ['button', 'button--primary']],
      ],
      'unidades' => ['#theme' => 'item_list', '#title' => 'Ejemplares registrados', '#items' => $unidades, '#empty' => 'Aún no hay ejemplares.'],
      'reservas' => [
        '#type' => 'table',
        '#caption' => 'Solicitudes de alquiler',
        '#header' => ['N.º', 'Ejemplar', 'Cliente', 'Correo', 'Recojo', 'Devolución', 'Estado', 'Acciones'],
        '#rows' => $filas,
        '#empty' => 'Aún no hay solicitudes.',
      ],
      'paginas' => ['#type' => 'pager'],
      '#cache' => ['max-age' => 0],
    ];
  }

}
