<?php

namespace Drupal\tienda_alquiler\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\tienda_alquiler\Reservas;
use Drupal\tienda_alquiler\Avisos;
use Drupal\Core\Database\Connection;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class AccionForm extends ConfirmFormBase {

  private int $reserva;
  private string $accion;

  public function __construct(protected Reservas $reservas, protected Avisos $avisos, protected Connection $database) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('tienda_alquiler.reservas'), $container->get('tienda_alquiler.avisos'), $container->get('database'));
  }

  public function getFormId(): string {
    return 'tienda_alquiler_accion';
  }

  public function buildForm(array $form, FormStateInterface $form_state, $reserva = NULL, $accion = NULL): array {
    $solicitud = $this->reservas->buscar((int) $reserva);
    if (!$solicitud || !array_key_exists($accion, $this->reservas->acciones($solicitud['estado']))) {
      throw new NotFoundHttpException();
    }
    $this->reserva = (int) $reserva;
    $this->accion = $accion;
    return parent::buildForm($form, $form_state);
  }

  public function getQuestion() {
    return $this->t('¿Aplicar «@accion» a la solicitud @id?', ['@accion' => Reservas::ACCIONES[$this->accion], '@id' => $this->reserva]);
  }

  public function getCancelUrl(): Url {
    return Url::fromRoute('tienda_alquiler.gestion');
  }

  public function getConfirmText() {
    return $this->t('Aplicar');
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $transaction = $this->database->startTransaction();
    try {
      $this->reservas->cambiar($this->reserva, $this->accion);
      if ($this->accion === 'confirmar' && ($reserva = $this->reservas->buscar($this->reserva))) {
        $this->avisos->registrarAlquiler($reserva);
      }
      elseif ($this->accion === 'devolver' && ($reserva = $this->reservas->buscar($this->reserva))) {
        $this->avisos->registrarAlquiler($reserva, 'resena');
      }
      unset($transaction);
      $this->messenger()->addStatus('Solicitud actualizada.');
    }
    catch (\DomainException $error) {
      $transaction->rollBack();
      $this->messenger()->addError($error->getMessage());
    }
    catch (\Throwable $error) {
      $transaction->rollBack();
      throw $error;
    }
    $this->avisos->procesar(1);
    $form_state->setRedirect('tienda_alquiler.gestion');
  }

}
