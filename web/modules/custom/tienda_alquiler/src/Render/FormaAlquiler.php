<?php

namespace Drupal\tienda_alquiler\Render;

use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\tienda_alquiler\Form\SolicitudForm;

final class FormaAlquiler implements TrustedCallbackInterface {

  public function __construct(private readonly FormBuilderInterface $forms) {}

  public static function trustedCallbacks(): array {
    return ['build'];
  }

  public function build(int $productId): array {
    return $this->forms->getForm(SolicitudForm::class, $productId);
  }

}
