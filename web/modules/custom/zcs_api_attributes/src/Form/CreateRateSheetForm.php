<?php

namespace Drupal\zcs_api_attributes\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\zcs_api_attributes\Service\RateSheetService;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Link;
use Drupal\Core\Render\Markup;

/**
 * Provides the create rate sheet form.
 * @TODO Every rate sheet starts in the begenning of the month
 *  - Always 1rst day
 *  - Disable the effective date of the form
 */
class CreateRateSheetForm extends FormBase {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The currency list.
   *
   * @var array
   */
  protected $list;

  /**
   * The config factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * The date formatter.
   *
   * @var \Drupal\Core\Datetime\DateFormatterInterface
   */
  protected $dateFormatter;

  /**
   * The database connection.
   *
   * @var \Drupal\Core\Database\Connection
   */
  protected $database;

  /**
   * The rate sheet service.
   *
   * @var \Drupal\zcs_api_attributes\Service\RateSheetService
   */
  protected $rateSheetService;

  /**
   * The messenger service.
   *
   * @var \Drupal\Core\Messenger\MessengerInterface
   */
  protected $messenger;

  /**
   * Constructs a CreateRateSheetForm object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $date_formatter
   *   The date formatter.
   * @param \Drupal\Core\Database\Connection $database
   *  The database connection.
   * @param \Drupal\zcs_api_attributes\Service\RateSheetService $rate_sheet_service
   *   The rate sheet service.
   * @param \Drupal\Core\Messenger\MessengerInterface $messenger
   *   The messenger service.
   */
  public function __construct(
    EntityTypeManagerInterface $entity_type_manager,
    ConfigFactoryInterface $config_factory,
    DateFormatterInterface $date_formatter,
    Connection $database,
    RateSheetService $rate_sheet_service,
    MessengerInterface $messenger
  ) {
    $this->list = require __DIR__ . '/../../resources/currencies.php';
    $this->entityTypeManager = $entity_type_manager;
    $this->configFactory = $config_factory;
    $this->dateFormatter = $date_formatter;
    $this->database = $database;
    $this->rateSheetService = $rate_sheet_service;
    $this->messenger = $messenger;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('config.factory'),
      $container->get('date.formatter'),
      $container->get('database'),
      $container->get('zcs_api_attributes.rate_sheet_service'),
      $container->get('messenger')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'rate_sheet';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->configFactory->get('zcs_custom.settings');
    $defaultCurrency = $config->get('currency') ?? 'en_US';
    $defaultCurrency = $defaultCurrency === 'USD' ? 'en_US' : $defaultCurrency;
    $number = new \NumberFormatter($defaultCurrency, \NumberFormatter::CURRENCY);
    $symbol = $number->getSymbol(\NumberFormatter::CURRENCY_SYMBOL);

    // To fetch currencies.
    $currencies = [];
    foreach ($this->list as $list) {
      if (!empty($list['alphabeticCode'])) {
        $currencies[$list['alphabeticCode']] = $list['currency'] . ' (' . $list['alphabeticCode'] . ')';
      }
    }

    // Rate sheet name.
    $form['name'] = [
      '#type' => 'textfield',
      '#default_value' => '',
      '#description' => $this->t('The rate sheet name.'),
      '#required' => TRUE,
    ];

    // Currencies form select.
    $form['currencies'] = [
      '#type' => 'select',
      '#options' => $currencies,
      '#default_value' => $config->get('currency') ?? 'en_US',
      '#disabled' => TRUE,
      '#weight' => 0,
    ];

    // QA can select any effective day, including past dates.
    $is_qa = $this->currentUser()->hasRole('shush_qa');
    $form['attribute_date'] = [
      '#type' => 'date',
      '#default_value' => $is_qa ? date('Y-m-d') : date('Y-m-01'),
      '#weight' => 1,
      '#attributes' => $is_qa
        ? []
        : ['min' => date('Y-m-01'), 'type' => 'month'],
      '#date_date_format' => $is_qa ? 'Y-m-d' : 'm/Y',
    ];

    // Markup retail.
    $form['retail_markup_percentage'] = [
      '#type' => 'number',
      '#min' => 0,
      '#max' => 100,
      '#step' => 1,
      '#required' => TRUE,
    ];

    $nids = [];

    // Load api attributes.
    $contents = $this->entityTypeManager->getStorage('node')->loadByProperties(['type' => 'api_attributes']);
    if (!empty($contents)) {
      foreach ($contents as $content) {
        $attribute_id = $content->id();
        $nids[] = $attribute_id;
      }
    }

    $form['nodes'] = [
      '#type' => 'hidden',
      '#value' => implode(',', $nids),
    ];

    $form['range_currency_symbol'] = [
      '#type' => 'hidden',
      '#value' => $symbol,
    ];

    $form['rate_sheet_item_ranges_payload'] = [
      '#type' => 'hidden',
      '#default_value' => '',
      '#attributes' => [
        'data-rate-sheet-ranges-payload' => '',
      ],
    ];

    // Client selection fields
    $all_clients = $this->rateSheetService->getAllClients(TRUE);
    
    $form['clients_data'] = [
      '#type' => 'hidden',
      '#value' => json_encode($all_clients),
      '#attributes' => [
        'data-rate-sheet-clients-data' => '',
      ],
    ];

    $form['selected_clients'] = [
      '#type' => 'hidden',
      '#default_value' => '[]',
      '#attributes' => [
        'data-rate-sheet-selected-clients' => '',
      ],
    ];

    // For new rate sheets, there are no locked clients
    $form['locked_clients'] = [
      '#type' => 'hidden',
      '#default_value' => '[]',
      '#attributes' => [
        'data-rate-sheet-locked-clients' => '',
      ],
    ];

    $form['is_approved'] = [
      '#type' => 'value',
      '#value' => FALSE,
    ];

    $form['#theme'] = 'create_rate_sheet';
    $form['#attached']['library'][] = 'zcs_api_attributes/rate-sheet';
    $form['#attached']['library'][] = 'zcs_api_attributes/rate-sheet-ranges';
    $form['#attached']['library'][] = 'zcs_api_attributes/rate-sheet-number-format';
    $form['#attached']['library'][] = 'zcs_api_attributes/rate-sheet-clients';

    $form['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save Rate Sheet'),
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    $values = $form_state->getValues();

    $markup = $values['retail_markup_percentage'] ?? NULL;
    if (!is_numeric($markup) || (float) $markup < 0 || (float) $markup > 100) {
      $form_state->setErrorByName('retail_markup_percentage', $this->t('Enterprise Custom Markup must be between 0 and 100.'));
    }

    // Validate and normalize the rate sheet name before saving.
    $name = trim((string) ($values['name'] ?? ''));
    $form_state->setValue('name', $name);
    if ($name === '') {
      $form_state->setErrorByName('name', $this->t('Rate sheet name is required.'));
    }
    else {
      $query = $this->database->select('rate_sheet', 'rs');
      $query->where('LOWER(TRIM(rs.name)) = LOWER(:rate_sheet_name)', [
        ':rate_sheet_name' => $name,
      ]);
      if ($query->countQuery()->execute()->fetchField()) {
        $form_state->setErrorByName('name', $this->t('A rate sheet with this name already exists. Please choose a different name.'));
      }
    }

    // QA users may select an exact day, including dates in the past.
    $is_qa = $this->currentUser()->hasRole('shush_qa');
    $effective_date = $values['attribute_date'] ?? NULL;
    if (empty($effective_date)) {
      $form_state->setErrorByName('attribute_date', $this->t('Effective date is required.'));
    }
    else {
      $format = $is_qa ? '!Y-m-d' : '!Y-m';
      $effective_date_input = $is_qa
        ? $effective_date
        : substr($effective_date, 0, 7);
      $effectiveDate = \DateTimeImmutable::createFromFormat($format, $effective_date_input);
      $errors = \DateTimeImmutable::getLastErrors();

      if (!$effectiveDate || ($errors !== FALSE && ($errors['warning_count'] || $errors['error_count']))) {
        $form_state->setErrorByName('attribute_date', $this->t('Effective date is invalid.'));
      }
      elseif (!$is_qa && $effectiveDate < new \DateTimeImmutable('first day of this month midnight')) {
        $form_state->setErrorByName('attribute_date', $this->t('Effective date cannot be in the past.'));
      }
    }

    // Validate JSON payload only - ignore form fields
    $payload = $values['rate_sheet_item_ranges_payload'] ?? '';
    if (empty($payload)) {
      $form_state->setErrorByName('rate_sheet_item_ranges_payload', $this->t('Range data is required.'));
      return;
    }

    $decoded = json_decode($payload, TRUE);
    if (json_last_error() !== JSON_ERROR_NONE) {
      $form_state->setErrorByName('rate_sheet_item_ranges_payload', $this->t('Invalid range data format.'));
      return;
    }

    if (!is_array($decoded)) {
      $form_state->setErrorByName('rate_sheet_item_ranges_payload', $this->t('Range data must be an array.'));
      return;
    }

    // Validate range values from the payload (which contains unformatted numbers).
    foreach ($decoded as $attribute_id => $ranges) {
      if (!is_array($ranges)) {
        continue;
      }
      foreach ($ranges as $range_index => $range) {
        if (!is_array($range)) {
          continue;
        }

        // Remove any formatting from the values
        $from = isset($range['from_range']) ? str_replace(',', '', $range['from_range']) : NULL;
        $to = isset($range['to_range']) ? str_replace(',', '', $range['to_range']) : NULL;

        if (!is_numeric($from) || $from < 0) {
          $form_state->setError($form, $this->t('Invalid "from" range value for attribute @id.', ['@id' => $attribute_id]));
        }

        if ($to != -1 && (!is_numeric($to) || floatval($to) < floatval($from))) {
          $form_state->setError($form, $this->t('Invalid "to" range value for attribute @id. Must be greater than "from" or -1 for unbounded.', ['@id' => $attribute_id]));
        }

        $partial_range = isset($range['partial_range']) ? str_replace(',', '', $range['partial_range']) : NULL;
        $success_rate = isset($range['success_rate']) ? str_replace(',', '', $range['success_rate']) : NULL;

        if (!is_numeric($partial_range) || (float) $partial_range < 0) {
          $form_state->setError($form, $this->t('Partial Tx Unit Price for attribute @id cannot be negative.', ['@id' => $attribute_id]));
        }

        if (!is_numeric($success_rate) || (float) $success_rate < 0) {
          $form_state->setError($form, $this->t('Successful Tx Unit Price for attribute @id cannot be negative.', ['@id' => $attribute_id]));
        }

      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $values = $form_state->getValues();
    $payload = $values['rate_sheet_item_ranges_payload'] ?? '';
    $submitted_ranges = [];

    // Parse the JSON payload.
    if (!empty($payload)) {
      $decoded_payload = json_decode($payload, TRUE);
      if (json_last_error() === JSON_ERROR_NONE && is_array($decoded_payload)) {
        $submitted_ranges = $decoded_payload;
      }
    }

    $nids = array_filter(explode(',', $values['nodes'] ?? ''));

    try {

      $currency = array_filter($this->list, function ($currency) use ($values) {
        return $currency['alphabeticCode'] === $values['currencies'];
      });

      // Clean all numeric values from formatting
      $cleaned_ranges = [];
      foreach ($submitted_ranges as $attribute_id => $ranges) {
        $cleaned_ranges[$attribute_id] = [];
        foreach ($ranges as $range_index => $range) {
          $cleaned_ranges[$attribute_id][$range_index] = [
            'from_range' => str_replace(',', '', $range['from_range'] ?? '0'),
            'to_range' => str_replace(',', '', $range['to_range'] ?? '0'),
            'partial_range' => str_replace(',', '', $range['partial_range'] ?? '0'),
            'success_rate' => str_replace(',', '', $range['success_rate'] ?? '0'),
          ];
        }
      }

      $is_qa = $this->currentUser()->hasRole('shush_qa');
      $effective_date_input = (string) $values['attribute_date'];
      $effectiveDate = \DateTimeImmutable::createFromFormat(
        $is_qa ? '!Y-m-d' : '!Y-m',
        $is_qa ? $effective_date_input : substr($effective_date_input, 0, 7)
      );

      $rate_sheet_id = $this->rateSheetService->createRateSheet([
        'name' => $values['name'],
        'currency' => reset($currency)['alphabeticCode'],
        'markup_retail' => $values['retail_markup_percentage'],
        'effective_date' => $effectiveDate->getTimestamp(),
        'attribute_ids' => $nids,
        'ranges' => $cleaned_ranges,
        'client_ids' => [],
      ]);

      if ($rate_sheet_id) {
        $userMails = [];
        $users = $this->entityTypeManager->getStorage('user')->loadByProperties(
          ['roles' => [
            'financial_rate_sheet_approval_level_1',
            'financial_rate_sheet_approval_level_2',
          ], 'status' => 1]
        );
        foreach ($users as $user) {
          if ($user) {
            $userMails[] = $user->mail->value;
          }
        }

        $mailManager = \Drupal::service('plugin.manager.mail');

        $modulePath = \Drupal::service('extension.path.resolver')->getPath('module', 'zcs_api_attributes');
        $path = $modulePath . '/templates/rate_sheet_approval_mail.html.twig';

        $rendered = \Drupal::service('twig')->load($path)->render([
          'user' => $this->entityTypeManager->getStorage('user')->load($this->currentUser()->id())->mail->value,
          'effective_date' => $values['attribute_date'],
          'approval' => Link::createFromRoute('Approval', 'zcs_api_attributes.rate_sheet_list')->toString(),
          'site_name' => $this->config('system.site')->get('name'),
        ]);

        $params['message'] = Markup::create(nl2br($rendered));
        $langcode = \Drupal::currentUser()->getPreferredLangcode();
        $send = TRUE;

        foreach ($userMails as $mail) {
          $emails[] = $mailManager->mail('zcs_api_attributes', 'rate_sheet', $mail, $langcode, $params, NULL, $send);
        }

        $this->messenger->addStatus($this->t('Rate sheet "@name" has been created successfully. An email notification has been sent.', [
          '@name' => $values['name'],
        ]));

        $form_state->setRedirect('zcs_api_attributes.rate_sheet_list');
      }
      else {
        $this->messenger->addError($this->t('Failed to create rate sheet. Please try again.'));
      }
    }
    catch (\Exception $e) {
      $this->messenger->addError($this->t('An error occurred while creating the rate sheet: @message', [
        '@message' => $e->getMessage(),
      ]));
    }
  }

}
