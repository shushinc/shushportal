(function (Drupal, once) {
  'use strict';

  Drupal.behaviors.customerViewDrawer = {
    attach(context) {
      const panels = context.matches?.('.cm-view-customer')
        ? [context] : context.querySelectorAll('.cm-view-customer');

      once('cm-view-customer', panels).forEach((panel) => {
        const dialog = panel.closest('.ui-dialog-content');
        panel.querySelector('.cm-view-close')?.addEventListener('click', () => {
          if (dialog) {
            Drupal.dialog(dialog).close();
          }
        });
      });
    }
  };
})(Drupal, once);