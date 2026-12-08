
(function ($, Drupal, once) {
  Drupal.behaviors.jwksValidation = {
    attach: function (context) {

      once('jwks-validation', '#edit-jwks', context).forEach(function (jwksField) {

        const submitButton = document.querySelector(
          '[data-drupal-selector="edit-submit"]'
        );

        const errorContainer = document.querySelector(
          '#client_validation_message'
        );

        if (!submitButton || !errorContainer) {
          return;
        }

        function validateJwks() {
          const value = jwksField.value.trim();

          // Empty JWKS is allowed.
          if (value === '') {
            errorContainer.textContent = '';
            submitButton.disabled = false;
            submitButton.classList.remove('is-disabled');
            return;
          }

          let isValid = false;

          try {
            const url = new URL(value);

            isValid =
              url.protocol === 'https:' &&
              url.hostname !== '';
          }
          catch (e) {
            isValid = false;
          }

          if (!isValid) {
            errorContainer.textContent =
              'Please enter a valid HTTPS JWKS URL.';

            errorContainer.classList.add('message');

            submitButton.disabled = true;
            submitButton.classList.add('is-disabled');
          }
          else {
            errorContainer.textContent = '';

            errorContainer.classList.remove('message');

            submitButton.disabled = false;
            submitButton.classList.remove('is-disabled');
          }
        }

        // Validate immediately while typing.
        jwksField.addEventListener('input', validateJwks);

        // Validate when the field loses focus.
        jwksField.addEventListener('blur', validateJwks);

        // Initial validation.
        validateJwks();

      });
    }
  };
})(jQuery, Drupal, once);
