<?php

namespace Drupal\customer_management\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Render\RendererInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Drupal\customer_management\Service\CustomerListBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
// use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Customer management list controller.
 */
class CustomerListController extends ControllerBase {

  public function __construct(protected CustomerListBuilder $listBuilder, protected RendererInterface $renderer) {}

  public static function create(ContainerInterface $container) {
    return new static($container->get('customer_management.list_builder'), $container->get('renderer'));
  }

  /**
   * Builds the customer list page.
   */
  public function list(): array {
    return $this->listBuilder->build();
  }

  /**
   * Returns the existing list markup for live search.
   */
  public function search(): JsonResponse {
    $build = $this->listBuilder->build();
    $html = (string) $this->renderer->renderRoot($build);
    return new JsonResponse(['html' => $html], 200, ['Cache-Control' => 'private, no-store']);
  }

}
