(function (Drupal, once, drupalSettings) {
  'use strict';

  /**
   * Shows the new customer credentials modal.
   * @param {*} credentials 
   */
  function showNewCustomerCredentialsModal(credentials) {
    if (!credentials || !credentials.hashedKey) {
      return;
    }

    var overlay = document.createElement('div');
    overlay.className = 'customer-credentials-modal-overlay';

    var modal = document.createElement('div');
    modal.className = 'customer-credentials-modal';

    var header = document.createElement('div');
    header.className = 'customer-credentials-modal-header';

    var title = document.createElement('h2');
    title.textContent = Drupal.t('Customer credentials');

    header.appendChild(title);

    var body = document.createElement('div');
    body.className = 'customer-credentials-modal-body';

    var warning = document.createElement('div');
    warning.className = 'customer-credentials-warning';

    var warningTitle = document.createElement('strong');
    warningTitle.textContent = Drupal.t('Save this hashed key now');

    var warningText = document.createElement('p');
    warningText.textContent = Drupal.t(
      'This hashed key will only be shown once. Copy it and store it in a secure location before closing this window.'
    );

    warning.appendChild(warningTitle);
    warning.appendChild(warningText);

    body.appendChild(warning);

    if (credentials.clientId) {
      var clientIdGroup = document.createElement('div');
      clientIdGroup.className = 'customer-credentials-field';

      var clientIdLabel = document.createElement('label');
      clientIdLabel.textContent = Drupal.t('Client ID');

      var clientIdValue = document.createElement('div');
      clientIdValue.className = 'customer-credentials-value';
      clientIdValue.textContent = credentials.clientId;

      clientIdGroup.appendChild(clientIdLabel);
      clientIdGroup.appendChild(clientIdValue);

      body.appendChild(clientIdGroup);
    }

    var hashGroup = document.createElement('div');
    hashGroup.className = 'customer-credentials-field';

    var hashLabel = document.createElement('label');
    hashLabel.textContent = Drupal.t('Hashed Key');

    var hashWrapper = document.createElement('div');
    hashWrapper.className = 'customer-credentials-hash-wrapper';

    var hashValue = document.createElement('code');
    hashValue.className = 'customer-credentials-hash';
    hashValue.textContent = credentials.hashedKey;

    var copyButton = document.createElement('button');
    copyButton.type = 'button';
    copyButton.className = 'customer-credentials-copy';
    copyButton.setAttribute(
      'aria-label',
      Drupal.t('Copy hashed key')
    );
    copyButton.setAttribute(
      'title',
      Drupal.t('Copy hashed key')
    );

    // Simple copy icon.
    copyButton.innerHTML =
      '<span aria-hidden="true">⧉</span>';

    var copyStatusWrapper = document.createElement('div');
    copyStatusWrapper.className = 'customer-credentials-copy-status-wrapper';
    var copyStatus = document.createElement('span');
    copyStatus.className = 'customer-credentials-copy-status';
    copyStatus.setAttribute('aria-live', 'polite');
    copyStatusWrapper.appendChild(copyStatus);

    copyButton.addEventListener('click', function () {
      navigator.clipboard.writeText(credentials.hashedKey)
        .then(function () {
          copyStatus.textContent = Drupal.t('Copied!');
          copyStatusWrapper.style.display = 'block';
          setTimeout(function () {
            copyStatus.textContent = '';
            copyStatusWrapper.style.display = 'none';
          }, 2000);
        })
        .catch(function () {
          copyStatus.textContent = Drupal.t('Unable to copy.');
        });
    });

    hashWrapper.appendChild(hashValue);
    hashWrapper.appendChild(copyButton);

    hashGroup.appendChild(hashLabel);
    hashGroup.appendChild(hashWrapper);
    // hashGroup.appendChild(copyStatus);
    hashGroup.appendChild(copyStatusWrapper);

    body.appendChild(hashGroup);

    var footer = document.createElement('div');
    footer.className = 'customer-credentials-modal-footer';

    var closeButton = document.createElement('button');
    closeButton.type = 'button';
    closeButton.className = 'button btn-primary button--primary';
    closeButton.textContent = Drupal.t(
      'I have saved the hashed key'
    );

    footer.appendChild(closeButton);

    modal.appendChild(header);
    modal.appendChild(body);
    modal.appendChild(footer);

    overlay.appendChild(modal);
    document.body.appendChild(overlay);

    closeButton.addEventListener('click', function () {
      overlay.remove();
    });
  }


  Drupal.behaviors.customerManagementCredentials = {
    attach: function (context) {

      once('customer-management-new-credentials', 'body', context).forEach(function () {
        if (drupalSettings.customerManagement && drupalSettings.customerManagement.newCustomerCredentials) {
          showNewCustomerCredentialsModal(drupalSettings.customerManagement.newCustomerCredentials);
        }
      });
    }
  };

})(Drupal, once, drupalSettings);