<?php

declare(strict_types=1);

namespace Drupal\customer_management\Service;

use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\ReplaceCommand;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\TempStore\PrivateTempStoreFactory;

/**
 * Displays newly created credentials inside the existing customer drawer.
 */
final class CustomerDrawerCredentials {

  use StringTranslationTrait;

  public function __construct(private PrivateTempStoreFactory $tempStoreFactory) {}

  /**
   * Consumes the current user's one-time credentials and replaces the form.
   */
  public function appendStep(AjaxResponse $response, int $nid): void {
    $store = $this->tempStoreFactory->get('customer_management');
    $key = 'new_customer_credentials_' . $nid;
    $credentials = $store->get($key);
    $build = [
      '#theme' => 'customer_drawer_credentials',
      '#credentials' => is_array($credentials) ? $credentials : [],
      '#cache' => ['max-age' => 0],
      '#attached' => ['library' => ['customer_management/drawer-credentials']],
    ];
    if (is_array($credentials)) {
      $store->delete($key);
    }
    $response->addCommand(new ReplaceCommand('#customer-create-drawer-form', $build));
    $response->headers->set('Cache-Control', 'private, no-store');
  }

}