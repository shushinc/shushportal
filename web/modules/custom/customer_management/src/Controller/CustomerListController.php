<?php

namespace Drupal\customer_management\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Link;
use Drupal\Core\Pager\PagerManagerInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Customer management list controller.
 */
class CustomerListController extends ControllerBase {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The pager manager.
   *
   * @var \Drupal\Core\Pager\PagerManagerInterface
   */
  protected $pagerManager;

  /**
   * The request stack.
   *
   * @var \Symfony\Component\HttpFoundation\RequestStack
   */
  protected $requestStack;

  /**
   * Constructs the controller.
   */
  public function __construct(
    EntityTypeManagerInterface $entity_type_manager,
    PagerManagerInterface $pager_manager,
    RequestStack $request_stack
  ) {
    $this->entityTypeManager = $entity_type_manager;
    $this->pagerManager = $pager_manager;
    $this->requestStack = $request_stack;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('pager.manager'),
      $container->get('request_stack')
    );
  }

  /**
   * Builds the customer list page.
   */
  public function list() {
    $request = $this->requestStack->getCurrentRequest();
    $search_name = trim((string) $request->query->get('customer_name', ''));
    $search_email = trim((string) $request->query->get('contact_email', ''));
    $search = trim((string) $request->query->get('q', ''));
    $limit = 20;

    $storage = $this->entityTypeManager->getStorage('node');
    $query = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'customer')
      ->sort('created', 'DESC');

    if ($search_name !== '') {
      $query->condition('title', '%' . $search_name . '%', 'LIKE');
    }

    if ($search_email !== '') {
      $query->condition('field_contact_email.value', '%' . $search_email . '%', 'LIKE');
    }

    if ($search !== '') {
      $conditions = $query->orConditionGroup()
        ->condition('title', $search, 'CONTAINS')
        ->condition('field_contact_name.value', $search, 'CONTAINS')
        ->condition('field_contact_email.value', $search, 'CONTAINS')
        ->condition('field_customer_client_id.value', $search, 'CONTAINS');
      $query->condition($conditions);
    }

    $count_query = clone $query;
    $total = (int) $count_query->count()->execute();

    $pager = $this->pagerManager->createPager($total, $limit);
    $query->range($pager->getCurrentPage() * $limit, $limit);

    $nids = $query->execute();
    $nodes = $storage->loadMultiple($nids);

    $rows = [];
    foreach ($nodes as $node) {

      $actions = [];
      $view_url = Url::fromRoute('entity.node.canonical', ['node' => $node->id()]);
      foreach ([
        'edit_customer' => $this->t('Edit customer'),
        'resend_credentials' => $this->t('Email credentials to contact'),
        'reset_key' => $this->t('Rotate secret key…'),
      ] as $route => $title) {
        $url = Url::fromRoute('customer_management.' . $route, ['node' => $node->id()]);
        if ($url->access($this->currentUser())) {
          $actions[] = [
            'title' => $title,
            'url' => $url->toString(),
            'ajax' => $route !== 'edit_customer',
            'class' => $route === 'reset_key' ? 'cm-danger' : '',
          ];
        }
      }

      $rows[] = [
        'name' => $node->label(),
        'view_url' => $view_url->access($this->currentUser()) ? $view_url->toString() : NULL,
        'contact_name' => $node->hasField('field_contact_name') ? (string) $node->get('field_contact_name')->value : '',
        'contact_email' => $node->hasField('field_contact_email') ? (string) $node->get('field_contact_email')->value : '',
        'client_id' => $node->hasField('field_customer_client_id') ? (string) $node->get('field_customer_client_id')->value : '',
        'actions' => $actions,
      ];
    }

    $data = [
      'link' => $this->currentUser()->hasPermission('create customer') ? Link::fromTextAndUrl($this->t('Add customer'), 
        Url::fromRoute('customer_management.add_customer', [], [
        'query' => [
          'customer_drawer' => 1,
        ],
      ]))->toRenderable() : NULL,
      'search' => [
        'q' => $search,
        'customer_name' => $search_name,
        'contact_email' => $search_email,
        'action' => Url::fromRoute('customer_management.list_customer')->toString(),
      ],
      'final' => $rows,
      'total' => $total,
      'pager' => [
        '#type' => 'pager',
      ],
    ];

    return [
      '#theme' => 'customers_list',
      '#content' => $data,
      '#attached' => [
        'library' => [
          'core/drupal.dialog.ajax',
          'customer_management/customer-management',
          'zcs_api_attributes/attributes-page',
          'zcs_api_attributes/rate-sheet-review',
        ],
      ],
    ];
  }

}
