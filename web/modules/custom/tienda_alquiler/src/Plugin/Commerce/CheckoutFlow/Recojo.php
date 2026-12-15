<?php

namespace Drupal\tienda_alquiler\Plugin\Commerce\CheckoutFlow;

use Drupal\commerce_checkout\Attribute\CommerceCheckoutFlow;
use Drupal\commerce_cart\CartSessionInterface;
use Drupal\commerce_checkout\Plugin\Commerce\CheckoutFlow\CheckoutFlowBase;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\tienda_alquiler\Avisos;
use Drupal\tienda_alquiler\Pedidos;
use Drupal\tienda_alquiler\Reservas;
use Symfony\Component\DependencyInjection\ContainerInterface;

#[CommerceCheckoutFlow(id: 'tienda_recojo', label: new TranslatableMarkup('Recojo en tienda'))]
final class Recojo extends CheckoutFlowBase {

  protected Pedidos $pedidos;
  protected Avisos $avisos;
  protected Connection $database;
  protected LockBackendInterface $lock;
  protected CartSessionInterface $cartSession;

  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $plugin = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $plugin->pedidos = $container->get('tienda_alquiler.pedidos');
    $plugin->avisos = $container->get('tienda_alquiler.avisos');
    $plugin->database = $container->get('database');
    $plugin->lock = $container->get('lock');
    $plugin->cartSession = $container->get('commerce_cart.cart_session');
    return $plugin;
  }

  public function getSteps() {
    $steps = parent::getSteps();
    $steps['complete']['label'] = $this->t('Solicitud registrada');
    $steps['complete']['next_label'] = $this->t('Registrar pedido');
    return ['datos' => ['label' => $this->t('Finalizar pedido')]] + $steps;
  }

  protected function isStepVisible($step_id) {
    return $step_id !== 'payment' && parent::isStepVisible($step_id);
  }

  public function buildForm(array $form, FormStateInterface $form_state, $step_id = NULL) {
    $form = parent::buildForm($form, $form_state, $step_id);
    $order = $this->getOrder();
    $form['#attributes']['class'][] = 'tienda-checkout';
    $form['#cache']['max-age'] = 0;
    $form['#attached']['library'][] = 'tienda_ternos/checkout';
    $form['resumen'] = $this->pedidos->resumen($order) + ['#weight' => -20];
    $payment = $order->getData('tienda_pago', 'local');
    $qrDemo = getenv('TIENDA_YAPE_DEMO') === '1';
    $demo = getenv('TIENDA_AVISOS_MODO') === 'demo';
    $form['recojo'] = [
      '#theme' => 'tienda_checkout_recojo',
      '#local' => $this->pedidos->puntoRecojo(),
      '#completo' => $step_id === 'complete',
      '#pedido' => $order->getOrderNumber() ?: $order->id(),
      '#alquileres' => $step_id === 'complete'
        ? array_map(static fn(string $estado): string => Reservas::ESTADOS[$estado], $this->pedidos->estadoAlquileres($order)) : [],
      '#pago' => $payment,
      '#pagado' => (bool) $order->getData('tienda_pago_recibido'),
      '#demo' => $demo,
      '#importe' => $this->pedidos->importe($order->getTotalPrice()),
      '#qr' => $qrDemo && $payment === 'yape_demo' && !$order->getData('tienda_pago_recibido') ? base_path() . \Drupal::service('extension.list.theme')->getPath('tienda_ternos') . '/images/yape-demo.png' : NULL,
      '#weight' => -30,
    ];
    if ($step_id === 'complete') {
      return $form;
    }

    $form['datos'] = ['#type' => 'container', '#attributes' => ['class' => ['tienda-checkout-datos']], '#weight' => -10];
    $form['datos']['nombre'] = [
      '#type' => 'textfield', '#title' => $this->t('Nombre completo'), '#maxlength' => 100, '#required' => TRUE,
      '#attributes' => ['autocomplete' => 'name'],
    ];
    $form['datos']['celular'] = [
      '#type' => 'tel', '#title' => $this->t('Celular'), '#maxlength' => 28, '#required' => TRUE,
      '#attributes' => ['autocomplete' => 'tel', 'placeholder' => '9XX XXX XXX'],
    ];
    $form['datos']['dni'] = [
      '#type' => 'textfield', '#title' => $this->t('DNI'), '#maxlength' => 8, '#required' => TRUE,
      '#description' => $this->t('Usamos el número para identificar tu pedido al recogerlo.'),
      '#attributes' => ['inputmode' => 'numeric', 'pattern' => '[0-9]{8}', 'autocomplete' => 'off'],
    ];
    $form['datos']['correo'] = [
      '#type' => 'email', '#title' => $this->t('Correo (opcional)'), '#maxlength' => 254,
      '#attributes' => ['autocomplete' => 'email'],
    ];
    $form['datos']['permite_whatsapp'] = [
      '#type' => 'checkbox', '#title' => $this->t('Acepto recibir avisos de este pedido por WhatsApp.'),
      '#description' => $demo ? $this->t('En esta demostración n8n prepara el aviso sin enviarlo al celular.') : '',
    ];
    $opciones = ['local' => $this->t('Pagar al recoger en tienda')];
    if ($qrDemo) {
      $opciones['yape_demo'] = $this->t('Ver QR de Yape de demostración');
    }
    $form['datos']['pago'] = [
      '#type' => 'radios', '#title' => $this->t('Forma de pago'),
      '#default_value' => 'local', '#options' => $opciones, '#required' => TRUE,
    ];
    $form['actions']['carrito'] = [
      '#type' => 'link', '#title' => $this->t('Volver al carrito'),
      '#url' => Url::fromRoute('commerce_cart.page'),
      '#attributes' => ['class' => ['tienda-boton', 'tienda-boton-secundario']],
      '#weight' => -1,
    ];
    $form_state->set('tienda_huella', Pedidos::huella($order));
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state) {
    if ($form['#step_id'] !== 'datos') {
      return;
    }
    if (!Pedidos::celular((string) $form_state->getValue(['datos', 'celular']))) {
      $form_state->setError($form['datos']['celular'], $this->t('Ingresa un número válido, como un celular peruano de 9 dígitos.'));
    }
    if (!preg_match('/^\d{8}$/D', trim((string) $form_state->getValue(['datos', 'dni'])))) {
      $form_state->setError($form['datos']['dni'], $this->t('Escribe los 8 dígitos del DNI.'));
    }
    try {
      $this->pedidos->seleccionarAlquileres($this->getOrder());
    }
    catch (\DomainException $error) {
      $form_state->setError($form['datos'], $error->getMessage());
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state) {
    if ($form['#step_id'] !== 'datos') {
      return;
    }
    $id = $this->getOrder()->id();
    $lock = "tienda_alquiler.checkout.$id";
    if (!$this->lock->acquire($lock, 30.0)) {
      \Drupal::messenger()->addWarning($this->t('El pedido se está registrando. Espera un momento y recarga la página.'));
      return;
    }
    $order = $this->entityTypeManager->getStorage('commerce_order')->loadUnchanged($id);
    assert($order instanceof OrderInterface);
    try {
      if ($order->getState()->getId() !== 'draft') {
        $form_state->setRedirect('commerce_checkout.form', ['commerce_order' => $id, 'step' => 'complete']);
        return;
      }
      if (!$order->hasItems() || $form_state->get('tienda_huella') !== Pedidos::huella($order)) {
        \Drupal::messenger()->addWarning($this->t('Tu carrito cambió. Revisa el resumen antes de continuar.'));
        $form_state->setRedirect('commerce_cart.page');
        return;
      }
      $values = $form_state->getValue('datos');
      $contact = [
        'nombre' => trim($values['nombre']),
        'correo' => trim($values['correo'] ?? ''),
        'celular' => Pedidos::celular($values['celular']),
        'dni' => trim($values['dni']),
        'permite_whatsapp' => !empty($values['permite_whatsapp']),
      ];
      $rentals = $this->pedidos->seleccionarAlquileres($order);
      $this->setOrder($order);
      $activeCart = $this->cartSession->hasCartId($id, CartSessionInterface::ACTIVE);
      $transaction = $this->database->startTransaction();
      try {
        $order->setEmail($contact['correo']);
        $order->setData('tienda_contacto', $contact);
        $order->setData('tienda_pago', $values['pago']);
        $this->pedidos->registrarAlquileres($rentals, $contact);
        parent::submitForm($form, $form_state);
        $this->avisos->registrarCompra($order);
        $this->avisos->registrarPedidoDueno($order);
      }
      catch (\Throwable $error) {
        $transaction->rollBack();
        if ($activeCart && !$this->cartSession->hasCartId($id, CartSessionInterface::ACTIVE)) {
          $this->cartSession->deleteCartId($id, CartSessionInterface::COMPLETED);
          $this->cartSession->addCartId($id, CartSessionInterface::ACTIVE);
        }
        throw $error;
      }
      unset($transaction);
      $this->avisos->procesar(1);
    }
    catch (\DomainException $error) {
      \Drupal::messenger()->addError($error->getMessage());
      $form_state->setRedirect('commerce_cart.page');
    }
    finally {
      $this->lock->release($lock);
    }
  }

}
