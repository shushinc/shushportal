<?php

declare(strict_types=1);

namespace Drupal\Tests\moriarty_analytics\Unit;

use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;

/**
 * Checks the shipped analytics REST export Views config (PANTHER2-145).
 *
 * These are the settings that keep one client from reading another client's
 * billing data and that keep the dashboard's paging correct. The functional
 * test proves the behaviour on a test site; this test fails fast, without a
 * database, if someone exports a View with one of these settings changed.
 *
 * @group moriarty_analytics
 */
class AnalyticsViewsConfigTest extends UnitTestCase {

  /**
   * The 12 keys every record must have, in no particular order.
   */
  public const EXPECTED_KEYS = [
    'api_volume',
    'attribute',
    'avg_latency',
    'carrier',
    'client',
    'est_revenue',
    'full_billable',
    'half_billable',
    'nid',
    'no_billable',
    'partner',
    'timestamp',
  ];

  /**
   * Field storages each View reads.
   */
  protected const FIELD_STORAGES = [
    'field.storage.node.field_404_api_volume_in_mil',
    'field.storage.node.field_api_volume_in_mil',
    'field.storage.node.field_attribute',
    'field.storage.node.field_average_api_latency_in_mil',
    'field.storage.node.field_carrier',
    'field.storage.node.field_date',
    'field.storage.node.field_end_customer',
    'field.storage.node.field_error_api_volume_in_mil',
    'field.storage.node.field_est_revenue',
    'field.storage.node.field_partner',
    'field.storage.node.field_success_api_volume_in_mil',
  ];

  /**
   * Returns the repository's config/sync directory.
   */
  public static function syncDirectory(): string {
    // tests/src/Unit -> module -> custom -> modules -> web -> repository root.
    return dirname(__DIR__, 7) . '/config/sync';
  }

  /**
   * Reads one config file from config/sync.
   *
   * @param string $name
   *   The config name, without ".yml".
   *
   * @return array
   *   The decoded config.
   */
  protected function readSyncConfig(string $name): array {
    $file = static::syncDirectory() . '/' . $name . '.yml';
    $this->assertFileExists($file);
    $data = Yaml::decode((string) file_get_contents($file));
    $this->assertIsArray($data, "$name.yml parses to an array.");
    return $data;
  }

  /**
   * Data provider: each View and what its REST export must look like.
   */
  public static function viewProvider(): array {
    return [
      'admin export (/all)' => [
        'moriarty_analytics_api',
        'api/moriarty/analytics/all',
        ['administrator', 'carrier_admin'],
      ],
      'client export (/mine)' => [
        'moriarty_analytics_client',
        'api/moriarty/analytics/mine',
        ['authenticated'],
      ],
    ];
  }

  /**
   * Tests the settings both REST exports must share.
   *
   * @dataProvider viewProvider
   */
  public function testRestExport(string $id, string $path, array $roles): void {
    $view = $this->readSyncConfig("views.view.$id");
    $this->assertSame($id, $view['id'], 'Config id matches the file name.');
    $this->assertSame('node_field_data', $view['base_table']);
    $this->assertTrue($view['status']);

    $default = $view['display']['default']['display_options'];
    $export = $view['display']['rest_export_1'];
    $this->assertSame('rest_export', $export['display_plugin']);
    $options = $export['display_options'];

    // Path, authentication and format.
    $this->assertSame($path, $options['path']);
    $this->assertSame(['cookie'], $options['auth']);
    $this->assertSame(['json' => 'json'], $options['style']['options']['formats']);

    // Access: exactly these roles, on the default display, not overridden.
    $this->assertArrayNotHasKey('access', $options, 'The export does not override access.');
    $this->assertSame('role', $default['access']['type']);
    $granted = array_keys(array_filter($default['access']['options']['role']));
    sort($granted);
    $this->assertSame($roles, $granted);

    // No contextual filters on any display: they would add path arguments
    // that can change which records are returned.
    foreach ($view['display'] as $display_id => $display) {
      $this->assertEmpty($display['display_options']['arguments'] ?? [], "No contextual filters on $display_id.");
    }

    // Paging: 1,000 per page, sorted by Timestamp then nid, both descending.
    $this->assertSame('mini', $options['pager']['type']);
    $this->assertSame(1000, $options['pager']['options']['items_per_page']);
    $this->assertArrayNotHasKey('sorts', $options, 'The export does not override sorts.');
    $sorts = [];
    foreach ($default['sorts'] as $sort) {
      $sorts[] = [$sort['table'], $sort['field'], $sort['order']];
    }
    $this->assertSame([
      ['node__field_date', 'field_date_value', 'DESC'],
      ['node_field_data', 'nid', 'DESC'],
    ], $sorts);

    // Only published Analytics records.
    $this->assertSame('1', (string) $default['filters']['status']['value']);
    $this->assertSame(['analytics' => 'analytics'], $default['filters']['type']['value']);

    // Exposed date range: ts_min inclusive, ts_max exclusive.
    $exposed = [];
    foreach ($default['filters'] as $filter) {
      if (!empty($filter['exposed'])) {
        $exposed[$filter['expose']['identifier']] = [$filter['field'], $filter['operator']];
      }
    }
    ksort($exposed);
    $this->assertSame([
      'ts_max' => ['field_date_value', '<'],
      'ts_min' => ['field_date_value', '>='],
    ], $exposed);

    // Exactly the 12 response keys, no title.
    $this->assertArrayNotHasKey('title', $default['fields']);
    $keys = [];
    foreach ($options['row']['options']['field_options'] as $field_id => $field_options) {
      $this->assertArrayHasKey($field_id, $default['fields'], "Aliased field $field_id is a View field.");
      $keys[] = $field_options['alias'] !== '' ? $field_options['alias'] : $field_id;
    }
    $this->assertCount(12, $default['fields']);
    sort($keys);
    $this->assertSame(self::EXPECTED_KEYS, $keys);

    // Dependencies cover every field storage, the bundle, roles and modules,
    // so "drush cim" imports the View only after what it needs.
    $config_deps = $view['dependencies']['config'];
    foreach (self::FIELD_STORAGES as $storage) {
      $this->assertContains($storage, $config_deps);
    }
    $this->assertContains('node.type.analytics', $config_deps);
    foreach ($roles as $role) {
      $this->assertContains("user.role.$role", $config_deps);
    }
    foreach (['datetime', 'node', 'rest', 'serialization', 'user'] as $module) {
      $this->assertContains($module, $view['dependencies']['module']);
    }
  }

  /**
   * Tests that /mine is scoped to the logged-in user's Partner groups.
   */
  public function testClientExportScope(): void {
    $view = $this->readSyncConfig('views.view.moriarty_analytics_client');
    $default = $view['display']['default']['display_options'];

    // Node -> Partner group -> membership -> user, all required (inner joins),
    // so records without a matching membership are dropped.
    $relationships = $default['relationships'];
    $this->assertSame('none', $relationships['field_partner']['relationship']);
    $this->assertSame('field_partner', $relationships['group_relationship_id']['relationship']);
    $this->assertSame('group_relationship_id', $relationships['gc__user']['relationship']);
    foreach (['field_partner', 'group_relationship_id', 'gc__user'] as $id) {
      $this->assertTrue($relationships[$id]['required'], "Relationship $id is required.");
    }
    $this->assertSame(['group_membership'], array_keys(array_filter($relationships['group_relationship_id']['group_relation_plugins'])));
    $this->assertSame(['group_membership'], array_keys(array_filter($relationships['gc__user']['group_relation_plugins'])));

    // "User: Current" = yes, on the membership's user, not exposed.
    $filter = $default['filters']['uid_current'];
    $this->assertSame('user_current', $filter['plugin_id']);
    $this->assertSame('gc__user', $filter['relationship']);
    $this->assertSame('=', $filter['operator']);
    $this->assertSame('1', (string) $filter['value']);
    $this->assertFalse($filter['exposed']);

    // Results vary per user, so they must be cached per user.
    $this->assertContains('user', $view['display']['rest_export_1']['cache_metadata']['contexts']);
    $this->assertContains('group', $view['dependencies']['module']);
  }

  /**
   * Tests the modules, settings and permissions the dashboard relies on.
   */
  public function testDashboardSupportConfig(): void {
    $extension = $this->readSyncConfig('core.extension');
    foreach (['rest', 'serialization', 'moriarty_analytics'] as $module) {
      $this->assertArrayHasKey($module, $extension['module'], "$module is enabled by drush cim.");
    }

    // The dashboard stops paging when a page has fewer records than
    // server_page_size, so it must equal the Views' items per page.
    $installed = Yaml::decode((string) file_get_contents(dirname(__DIR__, 3) . '/config/install/moriarty_analytics.settings.yml'));
    $synced = $this->readSyncConfig('moriarty_analytics.settings');
    foreach (['config/install' => $installed, 'config/sync' => $synced] as $where => $settings) {
      $this->assertSame(1000, $settings['server_page_size'], "server_page_size in $where matches the Views pager.");
      $this->assertSame('/api/moriarty/analytics/all', $settings['endpoint_all'], "endpoint_all in $where.");
      $this->assertSame('/api/moriarty/analytics/mine', $settings['endpoint_mine'], "endpoint_mine in $where.");
    }

    foreach (['carrier_admin', 'client_admin'] as $role) {
      $config = $this->readSyncConfig("user.role.$role");
      $this->assertContains('view moriarty analytics dashboard', $config['permissions'], "$role can open the dashboard.");
    }
  }

}
