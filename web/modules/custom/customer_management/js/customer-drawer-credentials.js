(function (Drupal, once) {
  'use strict';
  Drupal.behaviors.customerDrawerCredentials = {
    attach(context) {

      const panels = context.matches?.('.cm-credentials-step')
      ? [context]
      : context.querySelectorAll('.cm-credentials-step');

      once('cm-credentials', panels).forEach((panel) => {
        const client = panel.querySelector('#cm-client-id');
        const secret = panel.querySelector('#cm-secret-key');
        const done = panel.querySelector('[data-done]');
        const confirm = panel.querySelector('[data-confirm]');
        const status = panel.querySelector('[data-copy-status]');
        const dialog = panel.closest('.ui-dialog-content');
        if (dialog) {
          // Remove the old form's generated submit/cancel buttons.
          jQuery(dialog).dialog('option', 'buttons', []);
        }
        panel.querySelectorAll('[data-copy]').forEach((button) => {
          button.addEventListener('click', async () => {
            const value = button.dataset.copy === 'client' ? client.value :
              button.dataset.copy === 'secret' ? secret.value :
              'CLIENT_ID=' + client.value + '\nSECRET_KEY=' + secret.value;
            try {
              await navigator.clipboard.writeText(value);
              status.textContent = Drupal.t('Copied!');
            }
            catch (error) {
              status.textContent = Drupal.t('Unable to copy. Select and copy the value manually.');
            }
          });
        });
        panel.querySelector('[data-reveal]')?.addEventListener('click', (event) => {
          const visible = secret.type === 'password';
          secret.type = visible ? 'text' : 'password';
          event.currentTarget.textContent = visible ? Drupal.t('Hide') : Drupal.t('Show');
          event.currentTarget.setAttribute('aria-pressed', String(visible));
        });
        confirm?.addEventListener('change', () => { done.disabled = !confirm.checked; });
        done.addEventListener('click', () => {
          if (dialog) {
            Drupal.dialog(dialog).close();
          }
        });
      });
    }
  };
})(Drupal, once);