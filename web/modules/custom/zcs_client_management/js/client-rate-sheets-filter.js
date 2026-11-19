/**
 * @file
 * Client-side name filtering for Invite Client and Edit Client rate sheets.
 */
(function (Drupal, once) {
  'use strict';

  Drupal.behaviors.clientRateSheetsFilter = {
    attach(context) {
      once('client-rate-sheets-filter', '.client-rate-sheets-fieldset', context).forEach((fieldset) => {
        const input = fieldset.querySelector('.client-rate-sheets-filter');
        const list = fieldset.querySelector('.client-rate-sheets-list');
        if (!input || !list) {
          return;
        }

        // Drupal themes may render checkbox wrappers with different classes.
        const items = Array.from(list.querySelectorAll('input[type="checkbox"]'))
          .map((checkbox) => checkbox.closest('.form-item, .js-form-item, .form-type-checkbox, .form-item--type-checkbox') || checkbox.parentElement)
          .filter(Boolean);
        if (!items.length) {
          return;
        }

        const noMatches = document.createElement('p');
        noMatches.className = 'client-rate-sheets-no-matches';
        noMatches.textContent = Drupal.t('No rate sheets match your search.');
        noMatches.hidden = true;
        list.after(noMatches);

        const update = () => {
          const query = input.value.trim().toLocaleLowerCase();
          let matches = 0;

          items.forEach((item) => {
            const label = item.querySelector('label');
            const name = (label ? label.textContent : item.textContent).toLocaleLowerCase();
            const visible = name.includes(query);
            item.hidden = !visible;
            item.style.display = visible ? '' : 'none';
            if (visible) {
              matches++;
            }
          });

          noMatches.hidden = matches > 0;
        };

        input.addEventListener('input', update);
        update();
      });
    },
  };
})(Drupal, once);