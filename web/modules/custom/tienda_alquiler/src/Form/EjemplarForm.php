<?php

namespace Drupal\tienda_alquiler\Form;

use Drupal\Core\Database\IntegrityConstraintViolationException;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\tienda_alquiler\Reservas;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class EjemplarForm extends FormBase {

  public function __construct(
    protected EntityTypeManagerInterface $entities,
    protected Reservas $reservas,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('entity_type.manager'), $container->get('tienda_alquiler.reservas'));
  }

  public function getFormId(): string {
    return 'tienda_alquiler_ejemplar';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['sku'] = ['#type' => 'textfield', '#title' => 'SKU de la variante en Commerce', '#required' => TRUE, '#maxlength' => 255];
    $form['codigo'] = [
      '#type' => 'textfield', '#title' => 'Código del ejemplar físico', '#required' => TRUE, '#maxlength' => 64,
      '#description' => 'Ejemplo TER-NEG-48-01. Asigna un código distinto a cada terno físico.',
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => 'Registrar', '#button_type' => 'primary'];
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $codigo = strtoupper(trim((string) $form_state->getValue('codigo')));
    if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{0,63}$/D', $codigo)) {
      $form_state->setErrorByName('codigo', 'Usa letras, números, guiones o guiones bajos.');
    }
    $sku = trim((string) $form_state->getValue('sku'));
    $variaciones = $this->entities->getStorage('commerce_product_variation')->loadByProperties(['sku' => $sku]);
    $variacion = reset($variaciones);
    if (!$variacion || !$variacion->getProduct()) {
      $form_state->setErrorByName('sku', 'El SKU debe pertenecer a una variante de un producto de Commerce.');
      return;
    }
    $form_state->set('variacion', (int) $variacion->id())->setValue('codigo', $codigo);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    try {
      $this->reservas->agregarEjemplar((string) $form_state->getValue('codigo'), (int) $form_state->get('variacion'));
      $this->messenger()->addStatus('Ejemplar registrado.');
      $form_state->setRedirect('tienda_alquiler.gestion');
    }
    catch (IntegrityConstraintViolationException) {
      $this->messenger()->addError('Ya existe un ejemplar con ese código.');
      $form_state->setRebuild();
    }
  }

}
