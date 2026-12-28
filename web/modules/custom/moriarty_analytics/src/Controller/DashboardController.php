<?php

namespace Drupal\moriarty_analytics\Controller;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Renders the analytics dashboard page.
 */
class DashboardController extends ControllerBase {

  /**
   * Constructs a DashboardController.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   */
  public function __construct(ConfigFactoryInterface $config_factory) {
    $this->configFactory = $config_factory;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('config.factory')
    );
  }

  /**
   * Builds the dashboard page.
   *
   * @return array
   *   A render array.
   */
  public function build(): array {
    $config = $this->config('moriarty_analytics.settings');

    return [
      '#theme' => 'moriarty_analytics_dashboard',
      '#title' => $this->t('Analytics'),
      '#attached' => [
        'library' => ['moriarty_analytics/dashboard'],
        'drupalSettings' => [
          'moriartyAnalytics' => [
            'endpointAll' => (string) $config->get('endpoint_all'),
            'endpointMine' => (string) $config->get('endpoint_mine'),
            'currency' => (string) $config->get('currency'),
            'timezone' => (string) $config->get('timezone'),
            'excludePartner' => (string) $config->get('exclude_partner'),
            'excludeNoPartner' => (bool) $config->get('exclude_no_partner'),
            'serverPageSize' => (int) $config->get('server_page_size'),
            'maxPages' => (int) $config->get('max_pages'),
            'chunkDays' => (int) $config->get('chunk_days'),
            'defaultPeriod' => (string) $config->get('default_period'),
            'theme' => (string) $config->get('theme'),
            'pageSize' => (int) $config->get('page_size'),
          ],
        ],
      ],
      '#cache' => [
        'tags' => $config->getCacheTags(),
        'contexts' => ['user.permissions'],
      ],
    ];
  }

}
