<?php

namespace Drupal\moriarty_analytics\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Settings for the Moriarty analytics dashboard.
 */
class SettingsForm extends ConfigFormBase {

  /**
   * Periods the dashboard can open with.
   */
  const PERIODS = ['24h', '7d', '30d'];

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'moriarty_analytics_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['moriarty_analytics.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('moriarty_analytics.settings');

    $form['data'] = [
      '#type' => 'details',
      '#title' => $this->t('Data source'),
      '#open' => TRUE,
    ];
    $form['data']['endpoint_all'] = [
      '#type' => 'textfield',
      '#title' => $this->t('All-clients endpoint'),
      '#description' => $this->t('Path of the REST export for Administrator and Carrier Admin users.'),
      '#default_value' => $config->get('endpoint_all'),
      '#required' => TRUE,
    ];
    $form['data']['endpoint_mine'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Own-client endpoint'),
      '#description' => $this->t('Path of the REST export scoped to the logged-in user. Used when the all-clients endpoint returns 403.'),
      '#default_value' => $config->get('endpoint_mine'),
      '#required' => TRUE,
    ];
    $form['data']['server_page_size'] = [
      '#type' => 'number',
      '#title' => $this->t('REST export page size'),
      '#description' => $this->t('Must equal "Items per page" on both REST export Views (1000).'),
      '#default_value' => $config->get('server_page_size'),
      '#min' => 1,
      '#required' => TRUE,
    ];
    $form['data']['max_pages'] = [
      '#type' => 'number',
      '#title' => $this->t('Maximum pages per request chunk'),
      '#default_value' => $config->get('max_pages'),
      '#min' => 1,
      '#required' => TRUE,
    ];
    $form['data']['chunk_days'] = [
      '#type' => 'number',
      '#title' => $this->t('Days per request chunk'),
      '#default_value' => $config->get('chunk_days'),
      '#min' => 1,
      '#max' => 31,
      '#required' => TRUE,
    ];

    $form['display'] = [
      '#type' => 'details',
      '#title' => $this->t('Display'),
      '#open' => TRUE,
    ];
    $form['display']['currency'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Currency'),
      '#description' => $this->t('ISO 4217 code used to format Est. revenue, for example GBP or USD.'),
      '#default_value' => $config->get('currency'),
      '#size' => 3,
      '#maxlength' => 3,
      '#required' => TRUE,
    ];
    $form['display']['timezone'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Reporting timezone'),
      '#description' => $this->t('IANA name such as UTC or Europe/London. Records are stored in UTC, so UTC gives every viewer the same totals. Leave empty to use each viewer\'s own timezone.'),
      '#default_value' => $config->get('timezone'),
    ];
    $form['display']['default_period'] = [
      '#type' => 'select',
      '#title' => $this->t('Default period'),
      '#options' => [
        '24h' => $this->t('Last 24 hours'),
        '7d' => $this->t('Last 7 days'),
        '30d' => $this->t('Last 30 days'),
      ],
      '#default_value' => $config->get('default_period'),
    ];
    $form['display']['theme'] = [
      '#type' => 'select',
      '#title' => $this->t('Colour theme'),
      '#options' => [
        'auto' => $this->t('Automatic (page or device setting)'),
        'light' => $this->t('Light'),
        'dark' => $this->t('Dark'),
      ],
      '#default_value' => $config->get('theme'),
    ];
    $form['display']['page_size'] = [
      '#type' => 'number',
      '#title' => $this->t('Records per table page'),
      '#default_value' => $config->get('page_size'),
      '#min' => 5,
      '#max' => 500,
      '#required' => TRUE,
    ];

    $form['exclusions'] = [
      '#type' => 'details',
      '#title' => $this->t('Exclusions'),
      '#open' => TRUE,
    ];
    $form['exclusions']['exclude_partner'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Leave out partners matching'),
      '#description' => $this->t('Regular expression, case-insensitive, for test accounts to remove from every total, chart and export. Leave empty to keep all partners.'),
      '#default_value' => $config->get('exclude_partner'),
    ];
    $form['exclusions']['exclude_no_partner'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Leave out records with no partner'),
      '#default_value' => $config->get('exclude_no_partner'),
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    parent::validateForm($form, $form_state);

    foreach (['endpoint_all', 'endpoint_mine'] as $key) {
      if (!preg_match('@^/[A-Za-z0-9/_\-.]*$@', (string) $form_state->getValue($key))) {
        $form_state->setErrorByName($key, $this->t('Enter a site-relative path that starts with /.'));
      }
    }

    $currency = strtoupper(trim((string) $form_state->getValue('currency')));
    if (!preg_match('/^[A-Z]{3}$/', $currency)) {
      $form_state->setErrorByName('currency', $this->t('Enter a three-letter ISO 4217 currency code.'));
    }
    $form_state->setValue('currency', $currency);

    $timezone = trim((string) $form_state->getValue('timezone'));
    if ($timezone !== '' && $timezone !== 'UTC' && !in_array($timezone, \DateTimeZone::listIdentifiers(), TRUE)) {
      $form_state->setErrorByName('timezone', $this->t('Enter a valid timezone name, such as Europe/London.'));
    }
    $form_state->setValue('timezone', $timezone);

    $pattern = (string) $form_state->getValue('exclude_partner');
    // Validate with the same flag the dashboard uses. The pattern runs in the
    // browser, so it only needs to compile here.
    if ($pattern !== '' && @preg_match('/' . str_replace('/', '\/', $pattern) . '/i', '') === FALSE) {
      $form_state->setErrorByName('exclude_partner', $this->t('Enter a valid regular expression.'));
    }

    if (!in_array($form_state->getValue('default_period'), self::PERIODS, TRUE)) {
      $form_state->setErrorByName('default_period', $this->t('Choose a period from the list.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $this->config('moriarty_analytics.settings')
      ->set('endpoint_all', $form_state->getValue('endpoint_all'))
      ->set('endpoint_mine', $form_state->getValue('endpoint_mine'))
      ->set('server_page_size', (int) $form_state->getValue('server_page_size'))
      ->set('max_pages', (int) $form_state->getValue('max_pages'))
      ->set('chunk_days', (int) $form_state->getValue('chunk_days'))
      ->set('currency', $form_state->getValue('currency'))
      ->set('timezone', $form_state->getValue('timezone'))
      ->set('default_period', $form_state->getValue('default_period'))
      ->set('theme', $form_state->getValue('theme'))
      ->set('page_size', (int) $form_state->getValue('page_size'))
      ->set('exclude_partner', $form_state->getValue('exclude_partner'))
      ->set('exclude_no_partner', (bool) $form_state->getValue('exclude_no_partner'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
