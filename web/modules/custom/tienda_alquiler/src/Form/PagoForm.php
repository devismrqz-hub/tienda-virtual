<?php

namespace Drupal\tienda_alquiler\Form;

use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Url;
use Drupal\tienda_alquiler\Pedidos;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class PagoForm extends ConfirmFormBase {

  private int $pedido;

  public function __construct(
    protected EntityTypeManagerInterface $entities,
    protected Pedidos $pedidos,
    protected LockBackendInterface $lock,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('entity_type.manager'), $container->get('tienda_alquiler.pedidos'), $container->get('lock'));
  }

  public function getFormId(): string {
    return 'tienda_alquiler_pago';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?OrderInterface $commerce_order = NULL): array {
    if (!$commerce_order || !$this->pedidos->puedeRegistrarPago($commerce_order)) {
      throw new AccessDeniedHttpException();
    }
    $this->pedido = (int) $commerce_order->id();
    $form = parent::buildForm($form, $form_state);
    $form['#cache']['max-age'] = 0;
    $form['verificacion'] = [
      '#type' => 'item', '#title' => $this->t('Identificación para el recojo'),
      '#plain_text' => $commerce_order->getData('tienda_contacto')['dni'],
      '#weight' => -1,
    ];
    $form['importe'] = [
      '#type' => 'item', '#title' => $this->t('Importe recibido'),
      '#plain_text' => $this->pedidos->importe($commerce_order->getTotalPrice()),
      '#weight' => -1,
    ];
    return $form;
  }

  public function getQuestion() {
    return $this->t('¿Registrar el pago de este pedido?');
  }

  public function getDescription() {
    return $this->t('Confirma después de comprobar el abono o recibir el pago en el local.');
  }

  public function getConfirmText() {
    return $this->t('Registrar pago recibido');
  }

  public function getCancelUrl() {
    return Url::fromRoute('tienda_alquiler.recojos');
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $lock = 'tienda_alquiler.pago.' . $this->pedido;
    if (!$this->lock->acquire($lock)) {
      $this->messenger()->addWarning($this->t('Ya se está actualizando este pedido.'));
      return;
    }
    try {
      $pedido = $this->entities->getStorage('commerce_order')->loadUnchanged($this->pedido);
      if ($pedido instanceof OrderInterface && $this->pedidos->puedeRegistrarPago($pedido)) {
        $pedido->setData('tienda_pago_recibido', ['fecha' => time(), 'uid' => (int) $this->currentUser()->id()]);
        $pedido->save();
        \Drupal::service('tienda_alquiler.avisos')->registrarResenaPedido($pedido);
        $this->messenger()->addStatus($this->t('Pago registrado.'));
      }
      else {
        $this->messenger()->addWarning($this->t('El pedido cambió. Revisa su estado antes de registrar el pago.'));
      }
    }
    finally {
      $this->lock->release($lock);
    }
    $form_state->setRedirect('tienda_alquiler.recojos');
  }

}
