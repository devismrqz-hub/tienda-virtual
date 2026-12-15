<?php

use Drupal\commerce_price\Price;
use Drupal\commerce_product\Entity\Product;
use Drupal\commerce_product\Entity\ProductAttribute;
use Drupal\commerce_product\Entity\ProductAttributeValue;
use Drupal\commerce_product\Entity\ProductVariation;
use Drupal\commerce_store\Entity\Store;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\Core\Entity\Entity\EntityViewDisplay;

$siteName = \Drupal::config('system.site')->get('name');
$academico = $siteName === 'Tienda de Ternos' && getenv('TIENDA_SEMBRAR_DEMO_EC2') === '1';
if ($siteName !== 'Tienda de Ternos - Local' && !$academico) {
  throw new \RuntimeException('Ejecuta este script en la tienda de demostración.');
}

\Drupal::service('commerce_price.currency_importer')->import('PEN');
$stores = Store::loadMultiple();
$store = reset($stores);
if (!$store) {
  $store = Store::create([
    'type' => 'online',
    'name' => 'Tienda de Ternos (demostración)',
    'uid' => 1,
    'mail' => 'tienda@example.test',
    'default_currency' => 'PEN',
    'timezone' => 'America/Lima',
    'address' => ['country_code' => 'PE', 'locality' => 'Lima', 'address_line1' => 'Dirección de demostración'],
    'is_default' => TRUE,
  ]);
  $store->save();
}

$productConfig = DRUPAL_ROOT . '/' . \Drupal::service('extension.list.module')->getPath('commerce_product') . '/config/install/';
if (!FieldStorageConfig::loadByName('commerce_product', 'body')) {
  FieldStorageConfig::create(Yaml::decode(file_get_contents($productConfig . 'field.storage.commerce_product.body.yml')))->save();
}
if (!FieldConfig::loadByName('commerce_product', 'default', 'body')) {
  FieldConfig::create(Yaml::decode(file_get_contents($productConfig . 'field.field.commerce_product.default.body.yml')))
    ->setLabel('Descripción')->save();
}
if (!EntityViewDisplay::load('commerce_product.default.default')) {
  EntityViewDisplay::create(Yaml::decode(file_get_contents($productConfig . 'core.entity_view_display.commerce_product.default.default.yml')))->save();
}

$field = 'field_fotos_terno';
$fieldStorage = FieldStorageConfig::loadByName('commerce_product', $field);
if (!$fieldStorage) {
  $fieldStorage = FieldStorageConfig::create([
    'field_name' => $field,
    'entity_type' => 'commerce_product',
    'type' => 'image',
    'cardinality' => -1,
  ]);
  $fieldStorage->save();
}
if (!FieldConfig::loadByName('commerce_product', 'default', $field)) {
  FieldConfig::create([
    'field_storage' => $fieldStorage,
    'bundle' => 'default',
    'label' => 'Fotos del terno',
    'settings' => ['file_extensions' => 'jpg jpeg png webp', 'file_directory' => 'ternos'],
  ])->save();
}
\Drupal::service('entity_display.repository')->getFormDisplay('commerce_product', 'default')
  ->setComponent('body', ['type' => 'text_textarea_with_summary', 'weight' => 2])
  ->setComponent($field, ['type' => 'image_image', 'weight' => 3])->save();
$directory = 'public://ternos-demo';
\Drupal::service('file_system')->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY);
$themePath = \Drupal::service('extension.list.theme')->getPath('tienda_ternos');
$fileRepository = \Drupal::service('file.repository');

$attribute = ProductAttribute::load('talla') ?? ProductAttribute::create(['id' => 'talla', 'label' => 'Talla']);
if ($attribute->isNew()) {
  $attribute->save();
}
\Drupal::service('commerce_product.attribute_field_manager')->createField($attribute, 'default');
$sizes = [];
foreach ([...range(44, 58, 2), ...range(39, 43), 'S', 'M', 'L', 'XL', 'Única'] as $size) {
  $matches = \Drupal::entityTypeManager()->getStorage('commerce_product_attribute_value')
    ->loadByProperties(['attribute' => 'talla', 'name' => $size]);
  $value = reset($matches) ?: ProductAttributeValue::create(['attribute' => 'talla', 'name' => $size]);
  if ($value->isNew()) {
    $value->save();
  }
  $sizes[$size] = $value->id();
}

$storage = \Drupal::entityTypeManager()->getStorage('commerce_product_variation');
$modelColors = [
  'negro' => 'Negro', 'azul' => 'Azul marino', 'gris' => 'Gris', 'smoking-negro' => 'Negro',
  'smoking-marfil' => 'Marfil', 'smoking-azul' => 'Azul medianoche', 'smoking-burdeos' => 'Burdeos',
  'lino-arena' => 'Arena', 'verde-oliva' => 'Verde oliva', 'gris-raya' => 'Gris carbón', 'marron-chocolate' => 'Chocolate',
  'camisa-blanca' => 'Blanco', 'camisa-celeste' => 'Celeste', 'corbata-burdeos' => 'Burdeos', 'michi-negro' => 'Negro',
  'oxford-negro' => 'Negro', 'derby-marron' => 'Marrón', 'saco-marino' => 'Azul marino', 'chaleco-gris' => 'Gris carbón',
];
foreach ([
  ['DEMO-NEG', 'Terno negro clásico — Demo', '350.00', 'negro', [48, 44, 46, 50, 52, 54, 56, 58], 'Un conjunto de dos piezas para ceremonias y eventos de noche.'],
  ['DEMO-AZU', 'Terno azul marino — Demo', '420.00', 'azul', [50, 46, 48, 52, 54, 56], 'Un conjunto azul marino para bodas y eventos de día o de noche.'],
  ['DEMO-GRI', 'Terno gris formal — Demo', '390.00', 'gris', [48, 44, 46, 50, 52, 54], 'Un conjunto gris de dos piezas para graduaciones y eventos formales.'],
  ['DEMO-SNE', 'Smoking negro de gala — Demo', '560.00', 'smoking-negro', [44, 46, 48, 50, 52, 54, 56, 58], 'Smoking de solapa redonda satinada para una gala de noche.'],
  ['DEMO-SMA', 'Smoking marfil — Demo', '590.00', 'smoking-marfil', [46, 48, 50, 52, 54], 'Chaqueta marfil con solapas negras, corbatín y pantalón oscuro.'],
  ['DEMO-SAZ', 'Smoking azul medianoche — Demo', '575.00', 'smoking-azul', [46, 48, 50, 52, 54, 56], 'Azul profundo con solapas negras de punta para un evento formal.'],
  ['DEMO-SBU', 'Smoking burdeos — Demo', '610.00', 'smoking-burdeos', [48, 50, 52, 54], 'Conjunto burdeos con solapas de satén negro y corbatín.'],
  ['DEMO-LAR', 'Terno de lino arena — Demo', '470.00', 'lino-arena', [44, 46, 48, 50, 52, 54, 56], 'Conjunto claro de dos piezas para bodas de día y eventos al aire libre.'],
  ['DEMO-VOL', 'Terno verde oliva — Demo', '485.00', 'verde-oliva', [46, 48, 50, 52, 54], 'Terno verde oliva de corte recto con solapa clásica.'],
  ['DEMO-GRA', 'Terno cruzado gris a rayas — Demo', '530.00', 'gris-raya', [46, 48, 50, 52, 54, 56, 58], 'Chaqueta cruzada y pantalón gris carbón con raya fina.'],
  ['DEMO-MCH', 'Terno chocolate de tres piezas — Demo', '550.00', 'marron-chocolate', [46, 48, 50, 52, 54, 56, 58], 'Conjunto chocolate con chaleco, pensado para celebraciones de tarde.'],
  ['DEMO-CBL', 'Camisa blanca clásica — Demo', '129.00', 'camisa-blanca', ['S', 'M', 'L', 'XL'], 'Camisa de vestir blanca con cuello abierto y puño de botón.', 'camisas'],
  ['DEMO-CCL', 'Camisa celeste slim — Demo', '139.00', 'camisa-celeste', ['S', 'M', 'L', 'XL'], 'Camisa celeste entallada para combinar con ternos de día.', 'camisas'],
  ['DEMO-CBU', 'Corbata burdeos — Demo', '49.00', 'corbata-burdeos', ['Única'], 'Corbata larga de textura satinada en burdeos.', 'accesorios'],
  ['DEMO-MNE', 'Michi negro satinado — Demo', '39.00', 'michi-negro', ['Única'], 'Corbatín negro ajustable para smoking y conjuntos de gala.', 'accesorios'],
  ['DEMO-ONE', 'Zapatos Oxford negros — Demo', '249.00', 'oxford-negro', range(39, 44), 'Zapato formal negro con cordones cerrados.', 'zapatos'],
  ['DEMO-DMA', 'Zapatos Derby marrones — Demo', '239.00', 'derby-marron', range(39, 44), 'Zapato marrón de cordones abiertos para conjuntos de día.', 'zapatos'],
  ['DEMO-SAM', 'Saco azul marino — Demo', '275.00', 'saco-marino', range(46, 56, 2), 'Saco de dos botones con solapa clásica.', 'sacos'],
  ['DEMO-CGR', 'Chaleco gris — Demo', '149.00', 'chaleco-gris', ['S', 'M', 'L', 'XL'], 'Chaleco gris carbón de cinco botones para completar un conjunto.', 'sacos'],
] as $modelo) {
  [$prefix, $title, $price, $color, $modelSizes, $description] = $modelo;
  $categoria = $modelo[6] ?? 'ternos';
  $precioAlquiler = match ($categoria) {
    'ternos' => new Price((string) (ceil((float) $price * .35 / 5) * 5), 'PEN'),
    'camisas' => new Price('45.00', 'PEN'),
    'accesorios' => new Price($prefix === 'DEMO-MNE' ? '15.00' : '20.00', 'PEN'),
    'zapatos' => new Price('75.00', 'PEN'),
    'sacos' => new Price($prefix === 'DEMO-SAM' ? '95.00' : '50.00', 'PEN'),
  };
  $existing = $storage->loadByProperties(['sku' => $prefix . '-' . $modelSizes[0]]);
  $variation = reset($existing);
  $product = ($variation ?: NULL)?->getProduct();
  if (!$product) {
    $product = Product::create([
      'type' => 'default', 'title' => $title, 'status' => 1, 'uid' => 1,
      'stores' => [$store],
    ]);
  }
  if ($product->get('body')->isEmpty()) {
    $product->set('body', ['value' => $description . ' Las fotografías y el precio son de demostración.', 'format' => 'plain_text']);
  }
  if ($product->hasField('field_color_tienda') && $product->get('field_color_tienda')->isEmpty()) {
    $product->set('field_color_tienda', $modelColors[$color]);
  }
  if ($product->hasField('field_categoria_tienda') && $product->get('field_categoria_tienda')->isEmpty()) {
    $product->set('field_categoria_tienda', $categoria);
  }
  if ($product->get($field)->isEmpty()) {
    foreach (['frente' => 'Vista frontal', 'perfil' => 'Vista lateral', 'detalle' => 'Detalle de la tela'] as $angle => $alt) {
      $filename = $color . '-' . $angle . '.jpg';
      $source = DRUPAL_ROOT . '/' . $themePath . '/images/demo/' . $filename;
      if (!is_file($source)) {
        continue;
      }
      $file = $fileRepository->writeData(file_get_contents($source), $directory . '/' . $filename, FileExists::Replace);
      $product->get($field)->appendItem(['target_id' => $file->id(), 'alt' => $alt . ' · ' . $title]);
    }
  }
  foreach ($modelSizes as $size) {
    $sku = $prefix . '-' . $size;
    $matches = $storage->loadByProperties(['sku' => $sku]);
    $variation = reset($matches) ?: ProductVariation::create([
      'type' => 'default', 'sku' => $sku, 'status' => 1, 'price' => new Price($price, 'PEN'),
    ]);
    $guardar = $variation->isNew();
    if ($variation->get('attribute_talla')->isEmpty()) {
      $variation->set('attribute_talla', $sizes[$size]);
      $guardar = TRUE;
    }
    if ($precioAlquiler && $variation->hasField('field_precio_alquiler') && $variation->get('field_precio_alquiler')->isEmpty()) {
      $variation->set('field_precio_alquiler', $precioAlquiler->toArray());
      $guardar = TRUE;
    }
    if ($guardar) {
      $variation->save();
    }
    $product->addVariation($variation);
    $code = $sku . '-01';
    if ($precioAlquiler && !\Drupal::database()->select('tienda_ejemplar', 'e')->condition('codigo', $code)->countQuery()->execute()->fetchField()) {
      \Drupal::service('tienda_alquiler.reservas')->agregarEjemplar($code, (int) $variation->id());
    }
  }
  $product->save();
  echo $title . " listo.\n";
}
