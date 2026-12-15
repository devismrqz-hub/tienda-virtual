<?php

namespace Drupal\tienda_alquiler\Form;

use CommerceGuys\Intl\Formatter\CurrencyFormatterInterface;
use Drupal\commerce_product\Entity\ProductVariationInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\tienda_alquiler\CarritoLineas;
use Drupal\tienda_alquiler\Reservas;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class SolicitudForm extends FormBase {

  public function __construct(
    protected Reservas $reservas,
    protected EntityTypeManagerInterface $entities,
    protected CarritoLineas $carrito,
    protected CurrencyFormatterInterface $prices,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('tienda_alquiler.reservas'),
      $container->get('entity_type.manager'),
      $container->get('tienda_alquiler.carrito_lineas'),
      $container->get('commerce_price.currency_formatter'),
    );
  }

  public function getFormId(): string {
    return 'tienda_alquiler_solicitud';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?int $producto = NULL): array {
    $form_state->set('modelo', $producto);
    $variantes = $this->reservas->variantesPublicas($producto, TRUE);
    $form['#attributes']['class'] = ['tienda-formulario', 'tienda-alquiler-ficha'];
    if (!$variantes) {
      $form['aviso'] = ['#plain_text' => $this->t('No hay tallas habilitadas para alquilar.')];
      return $form;
    }
    $ordenTallas = array_flip(['XXS', 'XS', 'S', 'M', 'L', 'XL', 'XXL', '3XL', 'Única']);
    uasort($variantes, static function (array $a, array $b) use ($ordenTallas): int {
      return (($ordenTallas[$a['nombre']] ?? PHP_INT_MAX) <=> ($ordenTallas[$b['nombre']] ?? PHP_INT_MAX))
        ?: strnatcasecmp($a['nombre'], $b['nombre']);
    });
    $opciones = [];
    foreach ($variantes as $id => $variante) {
      $precio = $variante['precio'];
      $opciones[$id] = $variante['nombre'] . ' · ' . $this->prices->format($precio->getNumber(), $precio->getCurrencyCode());
    }
    $form['mensaje'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('Elige tu talla. Podrás elegir las fechas y cambiar a compra desde el carrito.')];
    $form['variante'] = [
      '#type' => 'select', '#title' => $this->t('Talla del modelo'), '#options' => $opciones,
      '#empty_option' => $this->t('Selecciona una opción'),
      '#default_value' => count($opciones) === 1 ? array_key_first($opciones) : NULL,
      '#required' => TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Añadir alquiler al carrito'), '#button_type' => 'primary'];
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $id = (int) $form_state->getValue('variante');
    if (!isset($this->reservas->variantesPublicas($form_state->get('modelo'), TRUE)[$id])) {
      $form_state->setErrorByName('variante', $this->t('Selecciona una talla habilitada para alquiler.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $variation = $this->entities->getStorage('commerce_product_variation')->load((int) $form_state->getValue('variante'));
    if (!$variation instanceof ProductVariationInterface) {
      $this->messenger()->addError($this->t('Esta talla ya no está disponible.'));
      return;
    }
    try {
      $this->carrito->agregarAlquiler($variation);
    }
    catch (\DomainException $error) {
      $this->messenger()->addWarning($error->getMessage());
    }
    $form_state->setRedirect('commerce_cart.page');
  }

}
