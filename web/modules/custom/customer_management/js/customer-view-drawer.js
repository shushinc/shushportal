(function (Drupal, once) {
  'use strict';

  Drupal.behaviors.customerViewDrawer = {
    attach(context) {
      const panels = context.matches?.('.cm-view-customer')
        ? [context] : context.querySelectorAll('.cm-view-customer');

      once('cm-view-customer', panels).forEach((panel) => {
        const dialog = panel.closest('.ui-dialog-content');
        // Resolve the dialog at click time, after Drupal has opened it.
        panel.querySelector('.cm-view-close')?.addEventListener('click', (event) => {
          const dialog = event.currentTarget.closest('.ui-dialog-content');
          if (dialog) {
            event.stopPropagation();
            Drupal.dialog(dialog).close();
          }
        });
      });
    }
  };
})(Drupal, once);