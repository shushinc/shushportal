<?php

namespace Drupal\customer_management\Controller;

use Drupal\Core\Controller\ControllerBase;
// use Drupal\Core\Entity\EntityTypeManagerInterface;
// use Drupal\Core\Link;
// use Drupal\Core\Pager\PagerManagerInterface;
// use Drupal\Core\Url;
use Drupal\customer_management\Service\CustomerListBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
// use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Customer management list controller.
 */
class CustomerListController extends ControllerBase {

  // /**
  //  * The entity type manager.
  //  *
  //  * @var \Drupal\Core\Entity\EntityTypeManagerInterface
  //  */
  // protected $entityTypeManager;

  // /**
  //  * The pager manager.
  //  *
  //  * @var \Drupal\Core\Pager\PagerManagerInterface
  //  */
  // protected $pagerManager;

  // /**
  //  * The request stack.
  //  *
  //  * @var \Symfony\Component\HttpFoundation\RequestStack
  //  */
  // protected $requestStack;

  // /**
  //  * Constructs the controller.
  //  */
  // public function __construct(
  //   EntityTypeManagerInterface $entity_type_manager,
  //   PagerManagerInterface $pager_manager,
  //   RequestStack $request_stack
  // ) {
  //   $this->entityTypeManager = $entity_type_manager;
  //   $this->pagerManager = $pager_manager;
  //   $this->requestStack = $request_stack;
  // }

  // /**
  //  * {@inheritdoc}
  //  */
  // public static function create(ContainerInterface $container) {
  //   return new static(
  //     $container->get('entity_type.manager'),
  //     $container->get('pager.manager'),
  //     $container->get('request_stack')
  //   );
  // }

  public function __construct(protected CustomerListBuilder $listBuilder) {}

  public static function create(ContainerInterface $container) {
     return new static($container->get('customer_management.list_builder'));
  }

  /**
   * Builds the customer list page.
   */
  public function list(): array {
    return $this->listBuilder->build();
  }

}
