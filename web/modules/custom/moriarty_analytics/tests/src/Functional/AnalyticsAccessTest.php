<?php

declare(strict_types=1);

namespace Drupal\Tests\moriarty_analytics\Functional;

use Drupal\Core\Config\FileStorage;
use Drupal\Core\Url;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\moriarty_analytics\Unit\AnalyticsViewsConfigTest;
use Drupal\group\Entity\Group;
use Drupal\group\Entity\GroupInterface;
use Drupal\group\Entity\GroupRole;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\Entity\Term;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use Drupal\user\UserInterface;

/**
 * Tests who can read the analytics REST exports and the dashboard page.
 *
 * The Analytics content type, its fields, the Partner group type and both
 * REST export Views are imported from the repository's config/sync, so the
 * test runs against the config that "drush cim" deploys (PANTHER2-145/146).
 *
 * @group moriarty_analytics
 */
class AnalyticsAccessTest extends BrowserTestBase {

  /**
   * Records per page used in this test instead of the shipped 1,000.
   *
   * Small enough that a handful of records spans several pages; the shipped
   * value is checked by AnalyticsViewsConfigTest.
   */
  protected const PAGE_SIZE = 3;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'datetime',
    'group',
    'menu_ui',
    'moriarty_analytics',
    'node',
    'rest',
    'serialization',
    'taxonomy',
    'user',
    'views',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Config imported from config/sync, in dependency order.
   */
  protected const SYNC_CONFIG = [
    'node.type.analytics',
    'taxonomy.vocabulary.analytics_attributes',
    'taxonomy.vocabulary.analytics_carrier',
    'taxonomy.vocabulary.analytics_customer',
    'group.type.partner',
    'group.relationship_type.partner-group_membership',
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
    'field.field.node.analytics.field_404_api_volume_in_mil',
    'field.field.node.analytics.field_api_volume_in_mil',
    'field.field.node.analytics.field_attribute',
    'field.field.node.analytics.field_average_api_latency_in_mil',
    'field.field.node.analytics.field_carrier',
    'field.field.node.analytics.field_date',
    'field.field.node.analytics.field_end_customer',
    'field.field.node.analytics.field_error_api_volume_in_mil',
    'field.field.node.analytics.field_est_revenue',
    'field.field.node.analytics.field_partner',
    'field.field.node.analytics.field_success_api_volume_in_mil',
    'views.view.moriarty_analytics_api',
    'views.view.moriarty_analytics_client',
  ];

  /**
   * Node IDs by fixture name (a1..a5 = Alpha, b1..b2 = Beta, n1 = no partner).
   *
   * @var int[]
   */
  protected array $nids = [];

  /**
   * Test users by name.
   *
   * @var \Drupal\user\UserInterface[]
   */
  protected array $users = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Records are stored in UTC; read filter values in UTC too.
    $this->config('system.date')
      ->set('timezone.default', 'UTC')
      ->set('timezone.user.configurable', FALSE)
      ->save();

    $this->importSyncConfig();

    // Roles the Views and the dashboard check.
    Role::create(['id' => 'administrator', 'label' => 'Administrator', 'is_admin' => TRUE])->save();
    $this->createRole(['view moriarty analytics dashboard'], 'carrier_admin', 'Carrier Admin');
    $this->createRole(['view moriarty analytics dashboard'], 'client_admin', 'Client Admin');
    // Term labels in the response need "access content", as on the sites.
    user_role_grant_permissions(RoleInterface::AUTHENTICATED_ID, ['access content']);
    // Partner group members can see their group (its label is the
    // "partner" key), as the "Member" group role does in config/sync.
    GroupRole::create([
      'id' => 'partner-member',
      'label' => 'Member',
      'group_type' => 'partner',
      'scope' => 'individual',
      'permissions' => ['view group'],
    ])->save();

    $this->users['admin'] = $this->createUserWithRole('admin', 'administrator');
    $this->users['carrier'] = $this->createUserWithRole('carrier', 'carrier_admin');
    $this->users['client_a'] = $this->createUserWithRole('client_a', 'client_admin');
    $this->users['client_b'] = $this->createUserWithRole('client_b', 'client_admin');
    $this->users['client_none'] = $this->createUserWithRole('client_none', 'client_admin');
    $this->users['plain'] = $this->drupalCreateUser([], 'plain');

    $alpha = $this->createPartner('Alpha', $this->users['client_a']);
    $beta = $this->createPartner('Beta', $this->users['client_b']);

    $customer = Term::create(['vid' => 'analytics_customer', 'name' => 'Customer One']);
    $customer->save();
    $carrier = Term::create(['vid' => 'analytics_carrier', 'name' => 'Carrier One']);
    $carrier->save();
    $attribute = Term::create(['vid' => 'analytics_attributes', 'name' => 'Attribute One']);
    $attribute->save();
    $terms = [
      'field_end_customer' => $customer->id(),
      'field_carrier' => $carrier->id(),
      'field_attribute' => $attribute->id(),
    ];

    // a2 and a3 share a timestamp, so page order depends on the nid sort.
    $fixtures = [
      'a1' => [$alpha, '2026-11-05T12:00:00', TRUE],
      'a2' => [$alpha, '2026-11-20T12:00:00', TRUE],
      'a3' => [$alpha, '2026-11-20T12:00:00', TRUE],
      'a4' => [$alpha, '2026-12-10T12:00:00', TRUE],
      'a5' => [$alpha, '2026-11-10T12:00:00', FALSE],
      'b1' => [$beta, '2026-11-06T12:00:00', TRUE],
      'b2' => [$beta, '2026-12-11T12:00:00', TRUE],
      'n1' => [NULL, '2026-11-07T12:00:00', TRUE],
    ];
    foreach ($fixtures as $name => [$group, $date, $published]) {
      $node = $this->drupalCreateNode([
        'type' => 'analytics',
        'title' => "Record $name",
        'uid' => $this->users['admin']->id(),
        'status' => $published ? NodeInterface::PUBLISHED : NodeInterface::NOT_PUBLISHED,
        'field_date' => $date,
        'field_partner' => $group?->id(),
        'field_api_volume_in_mil' => 120,
        'field_average_api_latency_in_mil' => 45,
        'field_success_api_volume_in_mil' => '100.00',
        'field_404_api_volume_in_mil' => '15.00',
        'field_error_api_volume_in_mil' => '5.00',
        'field_est_revenue' => '£12.50',
      ] + $terms);
      $this->nids[$name] = (int) $node->id();
    }
  }

  /**
   * Tests anonymous access and dashboard page access.
   */
  public function testPageAndAnonymousAccess(): void {
    foreach (['api/moriarty/analytics/all', 'api/moriarty/analytics/mine'] as $path) {
      $this->drupalGet($path, ['query' => ['_format' => 'json']]);
      $this->assertSession()->statusCodeEquals(403);
    }
    $this->drupalGet('analytics-dashboard');
    $this->assertSession()->statusCodeEquals(403);

    // Logged in without the dashboard permission.
    $this->drupalLogin($this->users['plain']);
    $this->drupalGet('analytics-dashboard');
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet('api/moriarty/analytics/all', ['query' => ['_format' => 'json']]);
    $this->assertSession()->statusCodeEquals(403);

    foreach (['admin', 'carrier', 'client_a'] as $name) {
      $this->drupalLogin($this->users[$name]);
      $this->drupalGet('analytics-dashboard');
      $this->assertSession()->statusCodeEquals(200);
      $this->assertSession()->elementExists('css', '#mx-analytics');
    }
  }

  /**
   * Tests /all for administrators and carrier admins.
   */
  public function testAllEndpoint(): void {
    $published = ['a1', 'a2', 'a3', 'a4', 'b1', 'b2', 'n1'];

    $this->drupalLogin($this->users['admin']);
    $records = $this->fetchAllPages('api/moriarty/analytics/all');
    $this->assertSame($this->expectedNids($published), $this->nidsOf($records), 'Admin gets every published record from every partner.');
    foreach ($records as $record) {
      $keys = array_keys($record);
      sort($keys);
      $this->assertSame(AnalyticsViewsConfigTest::EXPECTED_KEYS, $keys, 'Each record has exactly the 12 keys.');
    }

    $a1 = $this->recordFor($records, 'a1');
    $this->assertSame('Alpha', (string) $a1['partner']);
    $this->assertSame('Customer One', (string) $a1['client']);
    $this->assertSame('Carrier One', (string) $a1['carrier']);
    $this->assertSame('Attribute One', (string) $a1['attribute']);
    $this->assertSame('£12.50', (string) $a1['est_revenue']);
    $this->assertSame((string) strtotime('2026-11-05T12:00:00 UTC'), (string) $a1['timestamp']);
    $this->assertSame('Beta', (string) $this->recordFor($records, 'b1')['partner']);

    // ts_min is inclusive, ts_max exclusive; November only.
    $november = $this->fetchAllPages('api/moriarty/analytics/all', ['ts_min' => '2026-11-01', 'ts_max' => '2026-12-01']);
    $this->assertSame($this->expectedNids(['a1', 'a2', 'a3', 'b1', 'n1']), $this->nidsOf($november));
    $december = $this->fetchAllPages('api/moriarty/analytics/all', ['ts_min' => '2026-12-01']);
    $this->assertSame($this->expectedNids(['a4', 'b2']), $this->nidsOf($december));

    $this->drupalLogin($this->users['carrier']);
    $records = $this->fetchAllPages('api/moriarty/analytics/all');
    $this->assertSame($this->expectedNids($published), $this->nidsOf($records), 'Carrier Admin gets every published record.');
  }

  /**
   * Tests that clients only reach their own Partner group's records.
   */
  public function testClientIsolation(): void {
    $this->drupalLogin($this->users['client_a']);
    $this->drupalGet('api/moriarty/analytics/all', ['query' => ['_format' => 'json']]);
    $this->assertSession()->statusCodeEquals(403);

    $own = $this->expectedNids(['a1', 'a2', 'a3', 'a4']);
    $records = $this->fetchAllPages('api/moriarty/analytics/mine');
    $this->assertSame($own, $this->nidsOf($records), 'Client A gets only Alpha records (published).');
    foreach ($records as $record) {
      $this->assertSame('Alpha', (string) $record['partner']);
    }
    $november = $this->fetchAllPages('api/moriarty/analytics/mine', ['ts_min' => '2026-11-01', 'ts_max' => '2026-12-01']);
    $this->assertSame($this->expectedNids(['a1', 'a2', 'a3']), $this->nidsOf($november));

    // Extra path segments must not widen the scope.
    foreach (['all', (string) $this->users['client_b']->id(), (string) $this->users['admin']->id()] as $suffix) {
      $this->drupalGet('api/moriarty/analytics/mine/' . $suffix, ['query' => ['_format' => 'json']]);
      $status = $this->getSession()->getStatusCode();
      if ($status === 200) {
        $this->assertSame($own, $this->nidsOf($this->decode()), "/mine/$suffix returns only Client A's records.");
      }
      else {
        $this->assertSame(404, $status, "/mine/$suffix is not found.");
      }
    }

    $this->drupalLogin($this->users['client_b']);
    $this->assertSame($this->expectedNids(['b1', 'b2']), $this->nidsOf($this->fetchAllPages('api/moriarty/analytics/mine')));

    $this->drupalLogin($this->users['client_none']);
    $this->drupalGet('api/moriarty/analytics/mine', ['query' => ['_format' => 'json']]);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame([], $this->decode(), 'A user in no Partner group gets an empty list.');
  }

  /**
   * Imports the config this test needs from the repository's config/sync.
   */
  protected function importSyncConfig(): void {
    $source = new FileStorage(AnalyticsViewsConfigTest::syncDirectory());
    $config_manager = $this->container->get('config.manager');
    $entity_type_manager = $this->container->get('entity_type.manager');

    foreach (self::SYNC_CONFIG as $name) {
      $data = $source->read($name);
      $this->assertIsArray($data, "$name exists in config/sync.");
      unset($data['_core']);

      if ($name === 'group.type.partner') {
        // Don't make whoever creates a test group a member of it; membership
        // is what this test controls.
        $data['creator_membership'] = FALSE;
      }
      if (str_starts_with($name, 'views.view.')) {
        $data['display']['rest_export_1']['display_options']['pager']['options']['items_per_page'] = self::PAGE_SIZE;
      }

      $entity_type_id = $config_manager->getEntityTypeIdByName($name);
      $this->assertNotNull($entity_type_id, "$name is a config entity.");
      /** @var \Drupal\Core\Config\Entity\ConfigEntityStorageInterface $storage */
      $storage = $entity_type_manager->getStorage($entity_type_id);
      $storage->createFromStorageRecord($data)->save();
    }

    $this->container->get('router.builder')->rebuild();
    $this->assertSame('/api/moriarty/analytics/all', Url::fromRoute('view.moriarty_analytics_api.rest_export_1')->toString());
    $this->assertSame('/api/moriarty/analytics/mine', Url::fromRoute('view.moriarty_analytics_client.rest_export_1')->toString());
  }

  /**
   * Creates a user with one role.
   */
  protected function createUserWithRole(string $name, string $role): UserInterface {
    $account = $this->drupalCreateUser([], $name);
    $account->addRole($role);
    $account->save();
    return $account;
  }

  /**
   * Creates a Partner group with one member.
   */
  protected function createPartner(string $label, UserInterface $member): GroupInterface {
    $group = Group::create([
      'type' => 'partner',
      'label' => $label,
      'uid' => $this->users['admin']->id(),
    ]);
    $group->save();
    $group->addMember($member, ['group_roles' => ['partner-member']]);
    return $group;
  }

  /**
   * Requests every page of an endpoint and checks paging and order.
   *
   * @param string $path
   *   The endpoint path.
   * @param array $filters
   *   Extra query parameters (ts_min, ts_max).
   *
   * @return array
   *   All records, in response order.
   */
  protected function fetchAllPages(string $path, array $filters = []): array {
    $records = [];
    for ($page = 0; $page < 20; $page++) {
      $this->drupalGet($path, ['query' => ['_format' => 'json', 'page' => $page] + $filters]);
      $this->assertSession()->statusCodeEquals(200);
      $batch = $this->decode();
      $this->assertLessThanOrEqual(self::PAGE_SIZE, count($batch));
      $records = array_merge($records, $batch);
      if (count($batch) < self::PAGE_SIZE) {
        break;
      }
    }

    $nids = array_map(fn(array $record): int => (int) $record['nid'], $records);
    $this->assertSame(count($nids), count(array_unique($nids)), "No record appears on two pages of $path.");

    // Timestamp descending, then nid descending.
    $previous = NULL;
    foreach ($records as $record) {
      $current = [(int) $record['timestamp'], (int) $record['nid']];
      if ($previous !== NULL) {
        $this->assertTrue($current[0] < $previous[0] || ($current[0] === $previous[0] && $current[1] < $previous[1]), "Records of $path are sorted by timestamp, then nid, descending.");
      }
      $previous = $current;
    }
    return $records;
  }

  /**
   * Decodes the current JSON response.
   */
  protected function decode(): array {
    $data = json_decode($this->getSession()->getPage()->getContent(), TRUE);
    $this->assertIsArray($data, 'The response is a JSON array.');
    return $data;
  }

  /**
   * Returns the sorted node IDs of fixture names.
   */
  protected function expectedNids(array $names): array {
    $nids = array_map(fn(string $name): int => $this->nids[$name], $names);
    sort($nids);
    return $nids;
  }

  /**
   * Returns the sorted node IDs of records.
   */
  protected function nidsOf(array $records): array {
    $nids = array_map(fn(array $record): int => (int) $record['nid'], $records);
    sort($nids);
    return $nids;
  }

  /**
   * Returns the record of one fixture.
   */
  protected function recordFor(array $records, string $name): array {
    foreach ($records as $record) {
      if ((int) $record['nid'] === $this->nids[$name]) {
        return $record;
      }
    }
    $this->fail("Record $name is in the response.");
  }

}
