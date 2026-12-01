<?php

declare(strict_types=1);

namespace Drupal\customer_management\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\customer_management\Service\CustomerHistoryService;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Read-only customer details in the right-side drawer.
 */
final class CustomerViewController extends ControllerBase {

  public function __construct(
    protected CustomerHistoryService $history,
    protected RequestStack $requestStack,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('customer_management.history'),
      $container->get('request_stack'),
    );
  }

  /**
   * Returns the customer view, without ever exposing secret credentials.
   */
  public function view(NodeInterface $node): array {
    if ($node->bundle() !== 'customer') {
      throw new NotFoundHttpException();
    }
    if (!$node->access('view', $this->currentUser())) {
      throw new AccessDeniedHttpException();
    }

    $value = static function (string $field) use ($node): string {
      return $node->hasField($field) && !$node->get($field)->isEmpty()
        ? (string) $node->get($field)->value
        : '';
    };

    $query = array_intersect_key(
      $this->requestStack->getCurrentRequest()->query->all(),
      array_flip(['q', 'customer_name', 'contact_email', 'page'])
    );

    return [
      '#theme' => 'customer_view_drawer',
      '#customer' => [
        'name' => $node->label(),
        'contact_name' => $value('field_contact_name'),
        'contact_email' => $value('field_contact_email'),
        'contact_phone' => $value('field_contact_phone'),
        'client_id' => $value('field_customer_client_id'),
      ],
      '#history' => $this->history->buildHistoryTable((int) $node->id()),
      '#edit_url' => $this->currentUser()->hasPermission('edit customer')
        ? Url::fromRoute('customer_management.edit_customer', ['node' => $node->id()], ['query' => ['customer_drawer' => 1] + $query])->toString() : NULL,
      '#attached' => [
        'library' => [
          'customer_management/customer-management',
          'customer_management/customer-view-drawer',
        ],
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

}