<?php

namespace Drupal\tienda_alquiler\Form;

use Drupal\commerce_order\Entity\OrderItemInterface;
use Drupal\commerce_price\Calculator;
use Drupal\commerce_product\Entity\ProductVariationInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\tienda_alquiler\CarritoLineas;
use Drupal\tienda_alquiler\Pedidos;
use Drupal\tienda_alquiler\Reservas;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class ModalidadForm extends FormBase {

  public function __construct(protected CarritoLineas $carrito, protected Pedidos $pedidos) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('tienda_alquiler.carrito_lineas'), $container->get('tienda_alquiler.pedidos'));
  }

  public function getFormId(): string {
    return 'tienda_alquiler_modalidad_carrito';
  }

  public function access(OrderItemInterface $commerce_order_item): AccessResult {
    return AccessResult::allowedIf(
      $commerce_order_item->getPurchasedEntity() instanceof ProductVariationInterface
        && $this->carrito->carritoDe($commerce_order_item) !== NULL
    )->setCacheMaxAge(0);
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?OrderItemInterface $commerce_order_item = NULL): array {
    if (!$commerce_order_item || !$this->access($commerce_order_item)->isAllowed()) {
      throw new AccessDeniedHttpException();
    }
    $item = $commerce_order_item;
    $variacion = $item->getPurchasedEntity();
    assert($variacion instanceof ProductVariationInterface);
    $opcion = $this->carrito->opcionAlquiler($variacion);
    $esAlquiler = CarritoLineas::alquiler($item);
    $form_state->set('linea', (int) $item->id());
    $form['#cache']['max-age'] = 0;
    $form['#attributes']['class'][] = 'tienda-modalidad-carrito';
    $form['#attached']['library'][] = 'tienda_ternos/checkout';
    $form['#action'] = Url::fromRoute('tienda_alquiler.modalidad', ['commerce_order_item' => $item->id()])->toString();
    $producto = Pedidos::atributos($item);
    $form['articulo'] = [
      '#type' => 'container', '#attributes' => ['class' => ['tienda-modalidad-articulo']],
      'nombre' => ['#type' => 'html_tag', '#tag' => 'strong', '#value' => $this->t('@modelo', ['@modelo' => $producto['modelo']])],
      'detalle' => ['#type' => 'html_tag', '#tag' => 'span', '#value' => $this->t('@color · Talla @talla', ['@color' => $producto['color'], '@talla' => $producto['talla']])],
    ];
    $modos = ['compra' => $this->t('Comprar · @precio', ['@precio' => $this->pedidos->importe($variacion->getPrice())])];
    if ($opcion) {
      $modos['alquiler'] = $this->t('Alquilar · @precio', ['@precio' => $this->pedidos->importe($opcion['precio'])]);
    }
    else {
      $form['aviso'] = ['#plain_text' => $this->t('Esta talla está disponible solo para compra.')];
    }
    $form['modalidad'] = [
      '#type' => 'radios', '#title' => $this->t('Modalidad'), '#options' => $modos,
      '#default_value' => $esAlquiler && $opcion ? 'alquiler' : 'compra', '#required' => TRUE,
    ];
    if ($opcion) {
      $selector = ':input[name="modalidad"]';
      $presente = $item->getData('tienda_periodo', []);
      $form['fechas'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['tienda-modalidad-fechas']],
        '#states' => ['visible' => [$selector => ['value' => 'alquiler']]],
      ];
      foreach (['recojo' => $this->t('Fecha de recojo'), 'devolucion' => $this->t('Fecha de devolución')] as $key => $etiqueta) {
        $form['fechas'][$key] = [
          '#type' => 'date', '#title' => $etiqueta, '#default_value' => $presente[$key] ?? '',
          '#attributes' => ['min' => Reservas::hoy()],
          '#states' => ['required' => [$selector => ['value' => 'alquiler']]],
        ];
      }
      if (!$esAlquiler && Calculator::compare($item->getQuantity(), '1') > 0) {
        $form['fechas']['cantidad'] = ['#plain_text' => $this->t('Se cambiará una unidad a alquiler. Las demás seguirán en compra.')];
      }
    }
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Guardar cambios'), '#button_type' => 'primary'];
    $form['actions']['cancelar'] = [
      '#type' => 'link', '#title' => $this->t('Volver al carrito'), '#url' => Url::fromRoute('commerce_cart.page'),
      '#attributes' => ['class' => ['tienda-boton', 'tienda-boton-secundario']],
    ];
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if ($form_state->getValue('modalidad') !== 'alquiler') {
      return;
    }
    $periodo = $this->periodo($form_state);
    if ($error = Reservas::errorPeriodo($periodo['recojo'], $periodo['devolucion'])) {
      $form_state->setErrorByName($error, $this->t('Elige fechas válidas. La devolución puede ser el día del recojo o después.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $item = \Drupal::entityTypeManager()->getStorage('commerce_order_item')->load($form_state->get('linea'));
    if (!$item instanceof OrderItemInterface || !$this->access($item)->isAllowed()) {
      throw new AccessDeniedHttpException();
    }
    try {
      $this->carrito->guardar($item, $form_state->getValue('modalidad'), $this->periodo($form_state));
      $this->messenger()->addStatus($this->t('Actualizamos el artículo en tu carrito.'));
    }
    catch (\DomainException $error) {
      $this->messenger()->addWarning($error->getMessage());
    }
    $form_state->setRedirect('commerce_cart.page');
  }

  private function periodo(FormStateInterface $form_state): array {
    return [
      'recojo' => (string) $form_state->getValue('recojo'),
      'devolucion' => (string) $form_state->getValue('devolucion'),
    ];
  }

}
