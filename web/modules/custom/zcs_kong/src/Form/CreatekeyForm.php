<?php

declare(strict_types=1);

namespace Drupal\zcs_kong\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\user\Entity\Role;
use Drupal\Component\Utility\Crypt;
use Drupal\Core\Url;
use Drupal\Core\Link;
use Drupal\Core\Site\Settings;
use Drupal\user\Entity\User;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Drupal\Component\Serialization\Json;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Render\Markup;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\HtmlCommand;
use Drupal\Core\Ajax\AddClassCommand;
use Drupal\Core\Ajax\InvokeCommand;

/**
 * Provides a zcs_kong api key form.
 */
final class CreateKeyForm extends FormBase {



  protected $request;

  public function __construct(RequestStack $request_stack) {
    $this->request = $request_stack->getCurrentRequest();
  }

  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('request_stack')
    );
  }



  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'zcs_kong_key_create_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
   
    $form['client_validation_message'] = [
      '#type' => 'markup',
      '#markup' => '<div id="client_validation_message" class="zcs_validation_message"></div>',
      '#weight' => -100,
    ];

    // JWKS tooltip text.
    $tooltip_text = "Enter the HTTPS URL of your application's JSON Web Key Set (JWKS). These public keys are used to verify your signed client assertions.";
  
  
   if (\Drupal::currentUser()->hasRole('carrier_admin') || \Drupal::currentUser()->hasRole('administrator')) {
      $group_type = 'partner';
      $group_storage = \Drupal::entityTypeManager()->getStorage('group');
      $query = $group_storage->getQuery()->condition('type', $group_type); 
      $group_ids = $query->accessCheck()->execute();
      $clients = $group_storage->loadMultiple($group_ids);
      $client_groups = [];
      foreach($clients as $group) {
        if (isset($group->get('field_consumer_id')->getValue()[0])) {
          $consumer_id = $group->get('field_consumer_id')->getValue()[0]['value']; 
          $client_groups[$consumer_id] = $group->get('label')->value;
        }
      } 
      // Show only for carrier admin
      $form['consumer_id'] = [
        '#type' => 'select',
        '#title' => $this->t('Select Client'),
        '#options' => $client_groups,
        '#required' => TRUE,
      ]; 
    }

    $ttl = [
      "7776000" => '90 Days',
      "15552000" => '180 Days',
      "23328000" => '270 Days',
      "31536000" => '365 Days',
      "never_expires" => 'Never Expires',
    ];

    $form['app_name'] = [ 
      '#type' => 'textfield',
      '#title' => $this->t('App Name'),
      '#required' => TRUE,
      '#description' => $this->t('Limit upto 15 characters.'),
      '#attributes' => [
        'maxlength' => 15,
      ],
    ];

    $form['redirect_uri'] = [ 
      '#type' => 'textfield',
      '#title' => $this->t('Redirect URIs'),
      '#description' => $this->t('Limit upto 15 characters.'),
      '#required' => TRUE,
    ];

    $form['kong_key_tags'] = [ 
      '#type' => 'textfield',
      '#title' => $this->t('Tags'),
      '#required' => TRUE,
      '#description' => $this->t('Limit upto 15 characters.'),
      '#attributes' => [
        'maxlength' => 15,
      ],
    ];
    
    $form['jwks'] = [
      '#type' => 'textfield',
      '#title' => Markup::create(
        $this->t('JWKS URL') .
        ' <span class="jwks-tooltip" tabindex="0"
        data-tooltip="' . htmlspecialchars($tooltip_text, ENT_QUOTES, 'UTF-8') . '">
          <i class="fa fa-info-circle" aria-hidden="true"></i>
        </span>'
      ),
      '#attributes' => [
        'autocomplete' => 'off',
        'id' => 'edit-jwks',
      ],
    ];
    $form['jwks_error'] = [
      '#type' => 'markup',
      '#markup' => '<div id="client_validation_message" class="zcs_validation_message"></div>',
    ];

    $form['kong_key_ttl'] = [
      '#type' => 'select',
      '#title' => $this->t('TTL'),
      '#options' => $ttl,
      '#required' => TRUE,
      '#default_value' => '7776000',
    ];
    $form['actions'] = [
      '#type' => 'actions',
      'submit' => [
        '#type' => 'submit',
        '#value' => $this->t('Create Client Credentials'),
      ],
    ];
    $form['#attached']['library'][] = 'zcs_kong/zcs_kong.client';
    return $form;
  }



    public function validateClientCredentialsajax(array &$form, FormStateInterface $form_state) {
      $response = new AjaxResponse();
      $values = $form_state->getValues();
      $jwks = $values['jwks'];
      $message = '';
      if (!empty($jwks)) {
        // Validate JWKS URL.
        $is_valid_url = filter_var($jwks, FILTER_VALIDATE_URL)  && in_array(parse_url($jwks, PHP_URL_SCHEME), ['http', 'https'], TRUE);

        if (!$is_valid_url) {

          $message = 'Please enter a valid JWKS URL.';
          // Disable submit button.
          $response->addCommand(new InvokeCommand(
            '[data-drupal-selector="edit-submit"]',
            'prop',
            ['disabled', true]
          ));

          $response->addCommand(new InvokeCommand(
            '[data-drupal-selector="edit-submit"]',
            'addClass',
            ['is-disabled']
          ));

          $response->addCommand(new InvokeCommand(
            '#client_validation_message',
            'addClass',
            ['message']
          ));
        }
        else {
          // Enable submit button.
          $response->addCommand(new InvokeCommand(
            '[data-drupal-selector="edit-submit"]',
            'prop',
            ['disabled', false]
          ));

          $response->addCommand(new InvokeCommand(
            '[data-drupal-selector="edit-submit"]',
            'removeClass',
            ['is-disabled']
          ));
          $response->addCommand(new InvokeCommand(
            '#client_validation_message',
            'removeClass',
            ['message']
          ));
        }
      }
      // Update the message container dynamically
      $response->addCommand(new HtmlCommand('#client_validation_message', $message));
      return $response;
    }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    // $tags = $form_state->getValue('kong_key_tags'); 
    // //$ttl = $form_state->getValue('kong_key_ttl'); 
    // if (!preg_match('/^[a-zA-Z0-9\-]{1,15}$/', trim($tags))) {
    //   // Set an error on the form if validation fails.
    //   $form_state->setErrorByName('kong_key_tags', $this->t('The Tags field can contain numbers, hypens and alphabets upto 15 characters.'));
    // }
    // // Check if the value is a numeric string and an integer between 0 and 100,000,000.
    // if (!is_numeric($ttl) || intval($ttl) != $ttl || $ttl < 0 || $ttl > 100000000) {
    //   // Set an error on the form if validation fails.
    //   $form_state->setErrorByName('kong_key_ttl', $this->t('The TTL field must be an integer between 0 and 100,000,000.'));
    // }
      $jwks = trim($form_state->getValue('jwks') ?? '');

      if (!empty($jwks)) {
        $is_valid_url = filter_var($jwks, FILTER_VALIDATE_URL)
          && in_array(parse_url($jwks, PHP_URL_SCHEME), ['http', 'https'], TRUE);

        if (!$is_valid_url) {
          $form_state->setErrorByName(
            'jwks',
            $this->t('Please enter a valid JWKS URL.')
          );
        }
      }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $tags = trim($form_state->getValue('kong_key_tags')); 
    $ttl = $form_state->getValue('kong_key_ttl'); 
    $app_name = $form_state->getValue('app_name'); 

    $jwks_value = trim($form_state->getValue('jwks') ?? '');
    $jwks = $this->formatJwksValue($tags, $jwks_value);

    $redirect_uris = $form_state->getValue('redirect_uri'); 
    if (\Drupal::currentUser()->hasRole('carrier_admin') || \Drupal::currentUser()->hasRole('administrator')) {
      $client_id = $form_state->getValue('consumer_id'); 
      $user_name = \Drupal::service('zcs_kong.kong_gateway')->getClientNameUsingConsumerId($client_id);

     // $response_key_details = \Drupal::service('zcs_kong.kong_gateway')->generateKeyv($client_id, $tags, $ttl);
     $response_key_details = \Drupal::service('zcs_kong.kong_gateway')->generateKeyV1($user_name, $jwks, $app_name, $redirect_uris);
      if (!empty($response_key_details)) {
        if ($response_key_details == 'error') {
          \Drupal::messenger()->addError('Gateway connection failure to create App.Please contact the administrator for further assistance.');  
          $form_state->setRedirectUrl(Url::fromRoute('zcs_kong.app_list'));  
        }
        else {
          $status_code = $response_key_details->getStatusCode();
          if ($status_code == '201') {
            $response_body  = (string) $response_key_details->getBody();
            $create_jwt_token_response = \Drupal::service('zcs_kong.kong_gateway')->createJwtToken($user_name, $response_body, $tags);
            if(!empty($create_jwt_token_response)) {
              $jwt_status_code = $create_jwt_token_response->getStatusCode();
              if($jwt_status_code == '201') {
                $jwt_response_body  = (string) $create_jwt_token_response->getBody();
                $client_id = $form_state->getValue('consumer_id'); 
                $response_key_details = \Drupal::service('zcs_kong.kong_gateway')->saveApp($client_id, $response_body, $jwt_response_body, $ttl);
                $this->messenger()->addMessage('App created Successfully');  
              } else {
                $this->messenger()->addMessage('JWT creation failed and please create new app');  
              }
            }
            $this->messenger()->addMessage('App created Successfully');  
            $form_state->setRedirectUrl(Url::fromRoute('zcs_kong.app_list'));   
          }
        }  
      }
      else {
        \Drupal::messenger()->addError('Gateway connection failure to create App.Please contact the administrator for further assistance.');  
        $form_state->setRedirectUrl(Url::fromRoute('zcs_kong.app_list'));  
      } 
    }
    else {
      $consumer_id =  \Drupal::service('zcs_kong.kong_gateway')->getConnsumerId(); 
      if ($consumer_id == 'error'){
        \Drupal::messenger()->addError('Sorry! You dont have access to create App.');  
      } 
      else {
        $user_name=  \Drupal::service('zcs_kong.kong_gateway')->getClientName();
        $jwks = $this->formatJwksValue($app_name, $form_state->getValue('jwks'));
        $response_key_details = \Drupal::service('zcs_kong.kong_gateway')->generateKeyV1($user_name, $jwks, $app_name, $redirect_uris);
        if(!empty($response_key_details)) {
          $status_code = $response_key_details->getStatusCode();
          if ($status_code == '201') {
            $response_body  = (string) $response_key_details->getBody(); 
            $create_jwt_token_response = \Drupal::service('zcs_kong.kong_gateway')->createJwtToken($user_name, $response_body, $tags);
            if(!empty($create_jwt_token_response)) {
              $jwt_status_code = $create_jwt_token_response->getStatusCode();
              if($jwt_status_code == '201') {
                $jwt_response_body  = (string) $create_jwt_token_response->getBody();
                $response_key_details = \Drupal::service('zcs_kong.kong_gateway')->saveApp($consumer_id, $response_body, $jwt_response_body, $ttl);
                $this->messenger()->addMessage('App created Successfully');  
              } else {
                $this->messenger()->addMessage('JWT creation failed and please create new app');  
              }
            }          
            $form_state->setRedirectUrl(Url::fromRoute('zcs_kong.app_list'));   
          }
        }
        else {
          \Drupal::messenger()->addError('Gateway connection failure to create App.Please contact the administrator for further assistance');  
          $form_state->setRedirectUrl(Url::fromRoute('zcs_kong.app_list'));
        }    
      }
    }
  }

 /**
    * 
    */
    public function formatJwksValue($tags, $jwks) {
      $formatted_jwks = [$tags];
      if (!empty($jwks)) {
        $formatted_jwks[] = 'client-jwks-uri:' . rawurlencode($jwks);
      }
      return $formatted_jwks;
    }



   /**
   *
   */
  public function access(AccountInterface $account) {

    if ($account->hasRole('carrier_admin') || $account->hasRole('administrator')) {
      return AccessResult::allowed();
    }

    $memberships = \Drupal::service('group.membership_loader')->loadByUser($account);

    if (!empty($memberships)) {
      $membership = reset($memberships);
      $roles = $membership->getRoles();
      $group_roles = [];

      foreach ($roles as $role) {
        $group_roles[] = $role->id();
      }

      if (in_array('partner-admin', $group_roles)) {
        return AccessResult::allowed();
      }
    }

    return AccessResult::forbidden();
  }
}