<?php

declare(strict_types=1);

namespace Drupal\customer_management\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\ReplaceCommand;
use Drupal\Core\Ajax\CloseDialogCommand;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\customer_management\Service\CustomerHistoryService;
use Drupal\customer_management\Service\CustomerManager;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Drupal\customer_management\Service\CustomerListBuilder;
use Drupal\customer_management\Service\CustomerDrawerCredentials;

/**
 * Customer create/edit form.
 */
final class CreateCustomerForm extends FormBase {

  /**
   * The customer manager.
   *
   * @var \Drupal\customer_management\Service\CustomerManager
   */
  protected $customerManager;

  /**
   * The customer history service.
   *
   * @var \Drupal\customer_management\Service\CustomerHistoryService
   */
  protected $customerHistory;

  /**
   * Constructs the form.
   */
  public function __construct(
    CustomerManager $customer_manager,
    CustomerHistoryService $customer_history,
    protected CustomerListBuilder $customerListBuilder,
    protected CustomerDrawerCredentials $drawerCredentials,
  ) {
    $this->customerManager = $customer_manager;
    $this->customerHistory = $customer_history;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('customer_management.manager'),
      $container->get('customer_management.history'),
      $container->get('customer_management.list_builder'),
      $container->get('customer_management.drawer_credentials'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'customer_management_create_customer_form';
  }

  /**
   * Builds the form.
   */
  public function buildForm(array $form, FormStateInterface $form_state, $node = NULL): array {
  
    $customer_nid = $node ? $node->id() : 0;
    $is_edit = $node instanceof NodeInterface && $node->bundle() === 'customer';
    $is_drawer = ($this->getRequest()->query->has('customer_drawer') || (bool) $form_state->get('customer_drawer'));
    if ($node instanceof NodeInterface && !$is_edit) {
      throw new NotFoundHttpException();
    }
    if ($is_drawer) {
      $form_state->set('customer_drawer', TRUE);
    }
    $is_edit = $node instanceof NodeInterface && $node->bundle() === 'customer';

    if ($customer_nid > 0 && !$is_drawer) {
      $tempstoreService = \Drupal::service('tempstore.private')->get('customer_management');
      $new_customer_credentials = $tempstoreService->get('new_customer_credentials_' . $customer_nid);

      if ($new_customer_credentials) {
        $tempstoreService->delete('new_customer_credentials_' . $customer_nid);
        $form['#attached']['drupalSettings']['customerManagement']['newCustomerCredentials'] = [
          'clientId' => $new_customer_credentials['client_id'],
          'hashedKey' => $new_customer_credentials['hashed_key'],
        ];
      }
    }


    $form['customer_nid'] = [
      '#type' => 'hidden',
      '#value' => $is_edit ? (int) $node->id() : 0,
    ];

    $form['customer_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Customer Name'),
      '#default_value' => $form_state->getValue('customer_name') ?? ($is_edit ? $node->label() : ''),
      '#required' => TRUE,
    ];

    $form['contact_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Contact Name'),
      '#default_value' => $form_state->getValue('contact_name') ?? ($is_edit && $node->hasField('field_contact_name') ? (string) $node->get('field_contact_name')->value : ''),
      '#required' => TRUE,
    ];

    $form['contact_email'] = [
      '#type' => 'email',
      '#title' => $this->t('Contact Email'),
      '#maxlength' => 254,
      '#attributes' => ['autocomplete' => 'email'],
      '#default_value' => $form_state->getValue('contact_email') ?? ($is_edit && $node->hasField('field_contact_email') ? (string) $node->get('field_contact_email')->value : ''),
      '#required' => TRUE,
    ];

    $form['contact_phone'] = [
      '#type' => 'tel',
      '#title' => $this->t('Contact Phone'),
      '#maxlength' => 40,
      '#attributes' => ['autocomplete' => 'tel'],
      '#description' => $this->t('Optional. Enter 7 to 15 digits, with an optional country code, spaces, parentheses or hyphens.'),
      '#default_value' => $form_state->getValue('contact_phone') ?? ($is_edit && $node->hasField('field_contact_phone') ? (string) $node->get('field_contact_phone')->value : ''),
      '#required' => FALSE,
    ];

    if ($is_edit) {
      $client_id = $node->hasField('field_customer_client_id') ? (string) $node->get('field_customer_client_id')->value : '';
      $form['client_id'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Client ID'),
        '#default_value' => $client_id,
        '#attributes' => ['readonly' => 'readonly'],
        '#disabled' => TRUE,
      ];

      $form['credentials_notice'] = [
        '#markup' => '<p>' . $this->t('For security, the hashed key cannot be viewed after customer creation. Credentials can be resent to the contact email.') . '</p>',
      ];

      $form['credential_actions'] = [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['hashed-key-actions'],
        ],
      ];

      if ($this->currentUser()->hasPermission('resend customer credentials')) {
        $form['credential_actions']['resend'] = [
          '#type' => 'markup',
          '#markup' => '<a class="button button--small customer-management-action-button rate-sheet-add-client use-ajax" data-dialog-type="modal" data-dialog-options=\'{"width":600}\' href="' . Url::fromRoute('customer_management.resend_credentials', ['node' => $node->id()], $is_drawer ? ['query' => ['customer_drawer' => 1]] : [])->toString() . '">' . $this->t('Resend credentials') . '</a>',
        ];
      }

      if ($this->currentUser()->hasPermission('reset customer hashed key')) {
        $form['credential_actions']['reset'] = [
          '#type' => 'markup',
          '#markup' => '<a class="button button--small customer-management-action-button rate-sheet-add-client use-ajax" data-dialog-type="modal" data-dialog-options=\'{"width":600}\' href="' . Url::fromRoute('customer_management.reset_key', ['node' => $node->id()], $is_drawer ? ['query' => ['customer_drawer' => 1]] : [])->toString() . '">' . $this->t('Reset') . '</a>',
        ];
      }

      $form['history'] = [
        '#type' => 'details',
        '#title' => $this->t('History'),
        '#open' => FALSE,
      ];

      $form['history']['table'] = $this->customerHistory->buildHistoryTable((int) $node->id());
    }

    $form['actions'] = [
      '#type' => 'actions',
      '#attributes' => [
        'data-rate-sheet-submit-wrapper' => '1',
      ],
    ];

    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $is_edit ? $this->t('Save Customer') : $this->t('Create Customer'),
    ];

    // Drupal's modal GET does not automatically make Form API submissions
    // AJAX requests. Keep the normal form submission when accessed directly.
    if ($is_drawer) {
      $form['#prefix'] = '<div id="customer-create-drawer-form">';
      $form['#suffix'] = '</div>';

      $form['actions']['submit']['#ajax'] = [
        'callback' => '::ajaxSubmitCustomer',
        'wrapper' => 'customer-create-drawer-form',
        'progress' => ['type' => 'throbber'],
      ];
    }

     if ($is_drawer) {
      $form['actions']['cancel'] = [
        '#type' => 'button',
        '#value' => $this->t('Cancel'),
        '#attributes' => ['class' => ['dialog-cancel']],
      ];
    }
    else {
      $form['actions']['cancel'] = Link::fromTextAndUrl($this->t('Cancel'), Url::fromRoute('customer_management.list_customer'))->toRenderable();
      $form['actions']['cancel']['#attributes']['class'] = [
        'button',
        'button--small',
        'customer-management-action-button',
        'customer-management-action-button--back',
      ];
    }

    if (!$is_edit) {
      $created_credentials = $form_state->get('created_credentials');
      if (is_array($created_credentials)) {
        $form['created_credentials_modal'] = [
          '#type' => 'container',
          '#attributes' => [
            'class' => ['messages', 'messages--status'],
          ],
        ];
        $form['created_credentials_modal']['markup'] = [
          '#markup' => '<div class="customer-created-credentials"><p><strong>' . $this->t('Customer created successfully.') . '</strong></p><p>' . $this->t('Copy and store this secret now. The hashed key is sensitive.') . '</p><p><strong>' . $this->t('Client ID') . ':</strong> ' . $created_credentials['client_id'] . '</p><p><strong>' . $this->t('Hashed Key') . ':</strong> ' . $created_credentials['hashed_key'] . '</p></div>',
        ];
      }
    }

    $form['#theme'] = 'create_customer';
    $form['#attached']['library'][] = 'zcs_api_attributes/rate-sheet-clients';
    $form['#attached']['library'][] = 'zcs_api_attributes/rate-sheet-ranges';
    $form['#attached']['library'][] = 'customer_management/customer-management-form';
    $form['#attached']['library'][] = 'core/drupal.dialog.ajax';

    if ($is_drawer) {
      $form['#attached']['library'][] =
        'customer_management/drawer-credentials';
    }

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $customer_name = trim((string) $form_state->getValue('customer_name'));
    $contact_name = trim((string) $form_state->getValue('contact_name'));
    $contact_email = trim((string) $form_state->getValue('contact_email'));

    if ($customer_name === '') {
      $form_state->setErrorByName('customer_name', $this->t('Customer name is required.'));
    }

    if ($contact_name === '') {
      $form_state->setErrorByName('contact_name', $this->t('Contact name is required.'));
    }

    if ($contact_email === '' || strlen($contact_email) > 254 || !filter_var($contact_email, FILTER_VALIDATE_EMAIL)) {
      $form_state->setErrorByName('contact_email', $this->t('Please enter a valid contact email.'));
    }

    $phone = trim((string) $form_state->getValue('contact_phone'));
    if ($phone !== '') {
      $digits = preg_replace('/[^0-9]/', '', $phone);
      if (strlen($phone) > 40 || !preg_match('/^\+?[0-9(][0-9() .-]*[0-9)]$/D', $phone) || strlen($digits) < 7 || strlen($digits) > 15) {
        $form_state->setErrorByName('contact_phone', $this->t('Please enter a valid phone number containing 7 to 15 digits.'));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $customer_nid = (int) $form_state->getValue('customer_nid');

    $values = [
      'customer_name' => trim((string) $form_state->getValue('customer_name')),
      'contact_name' => trim((string) $form_state->getValue('contact_name')),
      'contact_email' => trim((string) $form_state->getValue('contact_email')),
      'contact_phone' => trim((string) $form_state->getValue('contact_phone')),
    ];

    /*
    * Update existing customer.
    */

    if ($customer_nid > 0) {
  
      $customer = $this->customerManager->updateCustomer(
        $customer_nid,
        $values
      );

      $this->messenger()->addStatus(
        $this->t(
          'Customer "@name" has been updated.',
          [
            '@name' => $customer->label(),
          ]
        )
      );

      if ($form_state->get('customer_drawer')) {
        $form_state->set('customer_updated_nid', (int) $customer->id());
        return;
      }

      $form_state->setRedirect(
        'customer_management.edit_customer',
        [
          'node' => $customer->id(),
        ]
      );

      return;
    }

    /*
    * Create new customer.
    */
    $result = $this->customerManager->createCustomer($values);
    $customer = $result['node'];
    $tempstoreService = \Drupal::service('tempstore.private')->get('customer_management');
    $tempstoreService->set('new_customer_credentials_' . $customer->id(), [
      'client_id' => $result['client_id'],
      'hashed_key' => $result['hashed_key'],
    ]);

    $this->messenger()->addStatus(
      $this->t(
        'Customer "@name" has been created.',
        [
          '@name' => $customer->label(),
        ]
      )
    );

    if ($form_state->get('customer_drawer')) {
      $form_state->set('customer_created_nid', (int) $customer->id());
      return;
    }

    $form_state->setRedirect(
      'customer_management.edit_customer',
      [
        'node' => $customer->id(),
      ]
    );
  }

  /**
   * Re-renders validation failures in the existing right-side dialog.
   */
  public function ajaxSubmitCustomer(array &$form, FormStateInterface $form_state): AjaxResponse {
    $response = new AjaxResponse();

    if ($form_state->hasAnyErrors()) {
      $errors = $form_state->getErrors();

      // Build inline validation messages.
      $form = $this->buildDrawerValidationErrors($form, $errors);

      // Remove validation messages already handled by the drawer.
      $this->messenger()->deleteByType('error');

      $response->addCommand(
        new ReplaceCommand('#customer-create-drawer-form', $form)
      );

      return $response;
    }

    if ($form_state->get('customer_updated_nid')) {
      $response->addCommand($this->customerListBuilder->refreshCommand());
      $response->addCommand(new CloseDialogCommand());
      return $response;
    }

    $nid = $form_state->get('customer_created_nid');

    if ($nid) {
      // Refresh the customer grid.
      $response->addCommand(
        $this->customerListBuilder->refreshCommand()
      );

      // Display the credentials inside the existing drawer.
      $this->drawerCredentials->appendStep(
        $response,
        (int) $nid
      );

      return $response;
    }

    $response->addCommand(new ReplaceCommand('#customer-create-drawer-form', $form));
    return $response;
  }

  /**
   * Builds inline validation errors for the customer drawer.
   *
   * @param array $form
   *   The customer form render array.
   * @param array $errors
   *   The validation errors keyed by form element name.
   *
   * @return array
   *   The updated form render array.
   */
  private function buildDrawerValidationErrors(array $form, array $errors,): array {
    if (empty($errors)) {
      return $form;
    }

    $form['drawer_errors'] = [
      '#type' => 'container',
      '#weight' => -100,
      '#attributes' => [
        'class' => ['cm-drawer-error-summary'],
        'role' => 'alert',
      ],
      'message' => [
        '#markup' => $this->t(
          'Fix the highlighted fields to continue.'
        ),
      ],
    ];

    $fields = [
      'customer_name',
      'contact_name',
      'contact_email',
      'contact_phone',
    ];

    foreach ($fields as $field_name) {
      if (!isset($errors[$field_name], $form[$field_name])) {
        continue;
      }

      $error_id = 'cm-' . str_replace('_', '-', $field_name) . '-error';

      $form[$field_name]['#attributes']['aria-invalid'] = 'true';
      $form[$field_name]['#attributes']['class'][] = 'cm-invalid-input';

      $described_by = $form[$field_name]['#attributes']['aria-describedby'] ?? '';

      $form[$field_name]['#attributes']['aria-describedby'] = trim(
        $described_by . ' ' . $error_id
      );

      $form[$field_name . '_error'] = [
        '#type' => 'container',
        '#attributes' => [
          'id' => $error_id,
          'class' => ['cm-field-error'],
        ],
        'message' => [
          '#plain_text' => (string) $errors[$field_name],
        ],
      ];
    }

    return $form;
  }

}
