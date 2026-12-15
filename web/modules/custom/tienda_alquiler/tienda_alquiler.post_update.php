<?php

/**
 * Configures pickup checkout for existing Commerce installations.
 */
function tienda_alquiler_post_update_recojo_en_tienda(): void {
  \Drupal::moduleHandler()->loadInclude('tienda_alquiler', 'install');
  tienda_alquiler_configurar_recojo();
}

/**
 * Creates the WebP image styles used by the storefront.
 */
function tienda_alquiler_post_update_estilos_webp(): void {
  $origen = new \Drupal\Core\Config\FileStorage(\Drupal::service('extension.list.module')->getPath('tienda_alquiler') . '/config/install');
  $estilos = \Drupal::entityTypeManager()->getStorage('image_style');
  foreach (['tienda_tarjeta', 'tienda_ficha', 'tienda_miniatura'] as $nombre) {
    if (!$estilos->load($nombre)) {
      $estilos->createFromStorageRecord($origen->read('image.style.' . $nombre))->save();
    }
  }
}

/**
 * Adds payment and review settings used by WhatsApp notices.
 */
function tienda_alquiler_post_update_datos_de_pago(): void {
  $config = \Drupal::configFactory()->getEditable('tienda_alquiler.recojo');
  foreach (['pago_yape', 'pago_cuenta', 'resena_url'] as $clave) {
    if ($config->get($clave) === NULL) {
      $config->set($clave, '');
    }
  }
  $config->save();
}
