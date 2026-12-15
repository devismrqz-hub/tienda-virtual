<?php

namespace Drupal\tienda_alquiler\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Pickup point, payment details and review link used in WhatsApp notices.
 */
final class AjustesForm extends ConfigFormBase {

  public function getFormId(): string {
    return 'tienda_alquiler_ajustes';
  }

  protected function getEditableConfigNames(): array {
    return ['tienda_alquiler.recojo'];
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('tienda_alquiler.recojo');
    $form['direccion'] = ['#type' => 'textfield', '#title' => $this->t('Dirección del local'), '#default_value' => $config->get('direccion'), '#required' => TRUE, '#maxlength' => 160];
    $form['horario'] = ['#type' => 'textfield', '#title' => $this->t('Horario de atención'), '#default_value' => $config->get('horario'), '#required' => TRUE, '#maxlength' => 160];
    $form['pago_yape'] = ['#type' => 'textfield', '#title' => $this->t('Número de Yape'), '#default_value' => $config->get('pago_yape'), '#maxlength' => 15,
      '#description' => $this->t('Aparece en los avisos de WhatsApp. Déjalo vacío para no mostrarlo.')];
    $form['pago_cuenta'] = ['#type' => 'textfield', '#title' => $this->t('Cuenta para transferencias'), '#default_value' => $config->get('pago_cuenta'), '#maxlength' => 120,
      '#description' => $this->t('Por ejemplo: BCP 191-0000000-0-00 a nombre de Tienda de Ternos.')];
    $form['resena_url'] = ['#type' => 'url', '#title' => $this->t('Enlace para dejar una reseña'), '#default_value' => $config->get('resena_url'),
      '#description' => $this->t('Por ejemplo, el enlace de reseñas de Google de tu negocio. Si está vacío, el aviso pide responder el mensaje.')];
    return parent::buildForm($form, $form_state);
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $yape = preg_replace('/\s+/', '', (string) $form_state->getValue('pago_yape'));
    if ($yape !== '' && !preg_match('/^\+?\d{9,12}$/', $yape)) {
      $form_state->setErrorByName('pago_yape', $this->t('Escribe solo el número de celular de Yape.'));
    }
    $form_state->setValue('pago_yape', $yape);
    parent::validateForm($form, $form_state);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $config = $this->config('tienda_alquiler.recojo');
    foreach (['direccion', 'horario', 'pago_yape', 'pago_cuenta', 'resena_url'] as $clave) {
      $config->set($clave, trim((string) $form_state->getValue($clave)));
    }
    $config->save();
    parent::submitForm($form, $form_state);
  }

}
