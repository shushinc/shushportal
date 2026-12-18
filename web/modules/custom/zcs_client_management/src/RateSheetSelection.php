<?php

declare(strict_types=1);

namespace Drupal\zcs_client_management;

use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Form\FormStateInterface;

/**
 * Shared staged rate-sheet selection for client invitation and editing.
 *
 * The modal only changes a hidden selection field. Database changes are
 * intentionally deferred until the parent client form is submitted.
 */
final class RateSheetSelection {

  /**
   * Rate sheet statuses that may receive a new client link.
   *
   * Pending stays linkable because sheet and link are approved in parallel;
   * Draft, Rejected and Cancelled sheets would never price.
   */
  private const LINKABLE_SHEET_STATUSES = ['Approved', 'Pending'];

  /**
   * Builds the related rate sheets table and client-side selector.
   */
  public static function build($title, ?int $client_id = NULL): array {
    $statuses = self::statusNames();
    $links = self::latestLinks($client_id);

    $query = \Drupal::database()->select('rate_sheet', 'rs')
      ->fields('rs', ['id', 'name', 'effective_date'])
      ->orderBy('name', 'ASC');
    $sheets = self::restrictToAllowed($query, $links, $statuses)
      ? $query->execute()->fetchAll()
      : [];

    $available = [];
    $selected = [];
    foreach ($sheets as $sheet) {
      $id = (int) $sheet->id;
      $link = $links[$id] ?? NULL;
      $status = $link ? (string) ($statuses[$link->rate_sheet_client_status_id] ?? 'Pending') : '';
      $is_active = $link && (int) $link->active === 1;
      // Approved/Rejected associations are immutable even if inactive.
      $locked = $link && in_array($status, ['Approved', 'Rejected'], TRUE);
      $checked = $is_active || $locked;
      $available[] = [
        'id' => $id,
        'name' => (string) $sheet->name,
        'effective_date' => is_numeric($sheet->effective_date) && (int) $sheet->effective_date > 0
          ? date('m/Y', (int) $sheet->effective_date)
          : '',
        'url' => \Drupal\Core\Url::fromRoute('zcs_api_attributes.rate_sheet.edit', ['id' => $id])->toString(),
        'status' => $status,
        'locked' => $locked,
        'active' => $is_active,
      ];
      if ($checked) {
        $selected[] = $id;
      }
    }

    $element = [
      '#type' => 'fieldset',
      '#tree' => TRUE,
      '#title' => $title,
      '#attributes' => ['class' => ['custom-fieldset', 'client-related-rate-sheets']],
      '#attached' => [
        'drupalSettings' => [
          'zcsClientRelatedRateSheets' => [
            'labels' => [
              'add' => (string) t('Add Rate Sheets'),
              'select' => (string) t('Select Rate Sheets'),
              'filter' => (string) t('Filter rate sheets'),
              'placeholder' => (string) t('Type to filter rate sheets...'),
              'save' => (string) t('Save'),
              'cancel' => (string) t('Cancel'),
              'none' => (string) t('No related rate sheets selected.'),
              'noMatches' => (string) t('No matching rate sheets.'),
              'pending' => (string) t('Pending'),
              'remove' => (string) t('Remove'),
            ],
          ],
        ],
      ],
    ];

    $element['selected_ids'] = [
      '#type' => 'hidden',
      '#default_value' => json_encode($selected),
      '#attributes' => [
        'class' => ['client-related-rate-sheets-value'],
      ],
    ];
    // Picker metadata is presentation-only; persistence always queries the database.
    $element['data'] = [
      '#type' => 'hidden',
      '#default_value' => json_encode($available),
      '#attributes' => [
        'class' => ['client-related-rate-sheets-data'],
      ],
    ];
    $element['interface'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['client-related-rate-sheets-interface']],
      'table' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['client-related-rate-sheets-table-wrap']],
        'markup' => [
          '#markup' => '<table class="client-related-rate-sheets-table"><thead><tr><th>' .
            t('Rate Sheet') . '</th><th>' . t('Effective Date') . '</th><th>' . t('Linking Status') . '</th><th>' .
            t('Actions') . '</th></tr></thead><tbody></tbody></table>',
        ],
      ],
      'add' => [
        '#type' => 'html_tag',
        '#tag' => 'button',
        '#value' => t('Add Rate Sheets'),
        '#weight' => 10,
        '#attributes' => [
          'class' => ['client-related-rate-sheets-open'],
          'type' => 'button',
        ],
      ],
      'note' => [
        '#markup' => '<p class="client-related-rate-sheets-note">' .
          t('Changes to related rate sheets are saved only when you submit the client form.') .
          '</p>',
      ],
    ];

    return $element;
  }

  /**
   * Returns submitted selected IDs, enforcing the available sheet list.
   *
   * Only sheets that exist and are linkable, or that the client already
   * holds, are returned. Run validate() first so refused IDs are reported.
   */
  public static function selectedIds(FormStateInterface $form_state, ?int $client_id = NULL): array {
    $ids = self::submittedIds($form_state);
    if (!$ids) {
      return [];
    }
    $query = \Drupal::database()->select('rate_sheet', 'rs')
      ->fields('rs', ['id'])
      ->condition('rs.id', $ids, 'IN');
    if (!self::restrictToAllowed($query, self::latestLinks($client_id), self::statusNames())) {
      return [];
    }
    return array_map('intval', $query->execute()->fetchCol());
  }

  /**
   * Refuses submitted rate sheets that cannot receive a new link.
   *
   * @param array $element
   *   The rate_sheets form element, used as the error target.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param int|null $client_id
   *   The client being edited, or NULL when creating one.
   */
  public static function validate(array $element, FormStateInterface $form_state, ?int $client_id = NULL): void {
    $ids = self::submittedIds($form_state);
    if (!$ids) {
      return;
    }
    $refused = array_values(array_diff($ids, self::selectedIds($form_state, $client_id)));
    if (!$refused) {
      return;
    }
    // IDs that do not exist are ignored, as before.
    $names = \Drupal::database()->select('rate_sheet', 'rs')
      ->fields('rs', ['name'])
      ->condition('rs.id', $refused, 'IN')
      ->orderBy('name', 'ASC')
      ->execute()
      ->fetchCol();
    if ($names) {
      $form_state->setError($element, t('These rate sheets cannot be linked because they are not Approved or Pending: @names.', [
        '@names' => implode(', ', $names),
      ]));
    }
  }

  /**
   * Applies staged changes, guarding locked statuses on the server.
   */
  public static function save(int $client_id, FormStateInterface $form_state, int $user_id): void {
    $selected = self::selectedIds($form_state, $client_id);
    $database = \Drupal::database();
    $service = \Drupal::service('zcs_api_attributes.rate_sheet_service');
    $approved_id = $service->getRateStatusId('Approved');
    $rejected_id = $service->getRateStatusId('Rejected');
    $pending_id = $service->getRateStatusId('Pending');

    $links = self::latestLinks($client_id);

    $ids = array_unique(array_merge(array_keys($links), $selected));
    foreach ($ids as $id) {
      $id = (int) $id;
      $link = $links[$id] ?? NULL;
      $status_id = $link ? (int) $link->rate_sheet_client_status_id : NULL;
      if ($link && in_array($status_id, array_filter([$approved_id, $rejected_id], static fn ($v) => $v !== NULL), TRUE)) {
        continue;
      }
      $wanted = in_array($id, $selected, TRUE);
      $active = $link && (int) $link->active === 1;

      try {
        if ($wanted && !$active) {
          if ($link) {
            $reactivate = $database->update('client_rate_sheet')
              ->fields(['active' => 1])
              ->condition('id', $link->id)
              ->condition('client_id', $client_id);
            if ($approved_id !== NULL) {
              $reactivate->condition('rate_sheet_client_status_id', $approved_id, '<>');
            }
            if ($rejected_id !== NULL) {
              $reactivate->condition('rate_sheet_client_status_id', $rejected_id, '<>');
            }
            $reactivate->execute();
          }
          else {
            $service->createClientRateSheets($id, [$client_id], $user_id);
          }
        }
        elseif (!$wanted && $active) {
          if ($pending_id !== NULL && $status_id === $pending_id) {
            $database->delete('client_rate_sheet')
              ->condition('id', $link->id)
              ->condition('client_id', $client_id)
              ->condition('rate_sheet_client_status_id', $pending_id)
              ->execute();
          }
          else {
            $query = $database->update('client_rate_sheet')
              ->fields(['active' => 0])
              ->condition('id', $link->id)
              ->condition('client_id', $client_id);
            if ($approved_id !== NULL) {
              $query->condition('rate_sheet_client_status_id', $approved_id, '<>');
            }
            if ($rejected_id !== NULL) {
              $query->condition('rate_sheet_client_status_id', $rejected_id, '<>');
            }
            $query->execute();
          }
        }
      }
      catch (\Exception $e) {
        \Drupal::logger('zcs_client_management')->error('Could not update rate sheet @sheet for client @client: @error', [
          '@sheet' => $id,
          '@client' => $client_id,
          '@error' => $e->getMessage(),
        ]);
        \Drupal::messenger()->addError(t('Could not update related rate sheet @sheet.', ['@sheet' => $id]));
      }
    }
  }

  /**
   * Decodes the submitted selection into unique positive integer IDs.
   */
  private static function submittedIds(FormStateInterface $form_state): array {
    $raw = $form_state->getValue(['rate_sheets', 'selected_ids']);
    $decoded = is_string($raw) ? json_decode($raw, TRUE) : NULL;
    if (!is_array($decoded) || !array_is_list($decoded)) {
      return [];
    }
    // Reject unexpected nested data, rather than allowing PHP type coercion.
    $ids = [];
    foreach ($decoded as $value) {
      if ((is_int($value) || (is_string($value) && ctype_digit($value))) && (int) $value > 0) {
        $ids[] = (int) $value;
      }
    }
    return array_values(array_unique($ids));
  }

  /**
   * Returns status names keyed by rate_sheet_status_lookup ID.
   */
  private static function statusNames(): array {
    return \Drupal::database()->select('rate_sheet_status_lookup', 'lookup')
      ->fields('lookup', ['id', 'status_name'])
      ->execute()
      ->fetchAllKeyed();
  }

  /**
   * Returns the latest client_rate_sheet record per rate sheet for a client.
   */
  private static function latestLinks(?int $client_id): array {
    if (!$client_id) {
      return [];
    }
    $records = \Drupal::database()->select('client_rate_sheet', 'crs')
      ->fields('crs', ['id', 'rate_sheet_id', 'active', 'rate_sheet_client_status_id'])
      ->condition('client_id', $client_id)
      ->orderBy('id', 'DESC')
      ->execute()
      ->fetchAll();

    $links = [];
    foreach ($records as $record) {
      if (!isset($links[$record->rate_sheet_id])) {
        $links[$record->rate_sheet_id] = $record;
      }
    }
    return $links;
  }

  /**
   * Limits a rate_sheet query (alias "rs") to sheets the form may select.
   *
   * A sheet is allowed when its status is linkable, or when the client
   * already holds it (active link, or an Approved/Rejected link, which is
   * locked). Held sheets stay visible whatever the sheet status, so existing
   * links are never hidden or refused.
   *
   * @return bool
   *   FALSE when no sheet can match, so the caller can skip the query.
   */
  private static function restrictToAllowed(SelectInterface $query, array $links, array $statuses): bool {
    $linkable = array_map('intval', array_keys(array_intersect($statuses, self::LINKABLE_SHEET_STATUSES)));

    $held = [];
    foreach ($links as $sheet_id => $link) {
      $status = (string) ($statuses[$link->rate_sheet_client_status_id] ?? 'Pending');
      if ((int) $link->active === 1 || in_array($status, ['Approved', 'Rejected'], TRUE)) {
        $held[] = (int) $sheet_id;
      }
    }

    if (!$linkable && !$held) {
      return FALSE;
    }
    $allowed = $query->orConditionGroup();
    if ($linkable) {
      $allowed->condition('rs.rate_sheet_status_id', $linkable, 'IN');
      if (in_array('Pending', self::LINKABLE_SHEET_STATUSES, TRUE)) {
        // Mirrors RateSheetService::getRateSheetStatus(): no status is Pending.
        $allowed->isNull('rs.rate_sheet_status_id');
      }
    }
    if ($held) {
      $allowed->condition('rs.id', $held, 'IN');
    }
    $query->condition($allowed);
    return TRUE;
  }

}