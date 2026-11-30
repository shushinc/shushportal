(function ($, Drupal, once) {
  'use strict';

  const active = new WeakMap();
  const requests = new WeakMap();

  function unlock(dialog) {
    const state = active.get(dialog);
    if (!state || --state.count > 0) return;
    state.overlay.remove();
    state.parts.forEach((part) => { part.element.inert = part.inert; });
    if (state.busy === null) dialog.removeAttribute('aria-busy');
    else dialog.setAttribute('aria-busy', state.busy);
    dialog.classList.remove('cm-drawer-loading');
    $(dialog).off('dialogbeforeclose.cmLoading', state.guard);
    active.delete(dialog);
  }

  Drupal.behaviors.customerDrawerLoading = {
    attach() {
      once('cm-drawer-loading', 'html').forEach(() => {
        $(document).on('ajaxSend.cmLoading', (event, xhr, settings) => {
          const instance = Drupal.ajax.instances.find((item) =>
            item && item.options && item.options === settings);
          // jQuery copies settings, so match the Drupal AJAX element via
          // the request context when available, otherwise the active instance.
          const ajax = instance || Drupal.ajax.instances.find((item) =>
            item && item.ajaxing && item.element &&
            item.options.url === settings.url &&
            item.element.closest('.cm-create-drawer'));
          const element = ajax && ajax.element;
          const dialog = element && element.closest('.cm-create-drawer');
          if (!dialog) return;
          const content = dialog.querySelector('.ui-dialog-content');
          if (!content) return;
          const label = (element.value || element.textContent || '').toLowerCase();
          const message = /rotate|reset/.test(label) ? Drupal.t('Rotating secret key...') :
            /email|resend/.test(label) ? Drupal.t('Sending credentials...') :
            /save/.test(label) ? Drupal.t('Saving changes...') :
            /create/.test(label) ? Drupal.t('Creating customer...') :
            Drupal.t('Processing request...');
          requests.set(xhr, dialog);
          if (active.has(dialog)) {
            active.get(dialog).count++;
            return;
          }
          const overlay = document.createElement('div');
          overlay.className = 'cm-loading-overlay';
          overlay.setAttribute('role', 'status');
          const spinner = document.createElement('span');
          spinner.className = 'cm-loading-spinner';
          spinner.setAttribute('aria-hidden', 'true');
          const title = document.createElement('strong');
          title.textContent = message;
          const detail = document.createElement('span');
          detail.textContent = Drupal.t('Please wait while we process your request.');
          overlay.append(spinner, title, detail);
          const parts = Array.from(dialog.children).map((element) => ({element, inert: element.inert}));
          const guard = (e) => {
            // Allow server-driven CloseDialogCommand; block user interaction.
            if (e.originalEvent) e.preventDefault();
          };
          active.set(dialog, {count: 1, overlay, parts, busy: dialog.getAttribute('aria-busy'), guard});
          parts.forEach((part) => { part.element.inert = true; });
          dialog.setAttribute('aria-busy', 'true');
          dialog.classList.add('cm-drawer-loading');
          $(dialog).on('dialogbeforeclose.cmLoading', guard);
          dialog.append(overlay);
        });
        $(document).on('ajaxComplete.cmLoading', (event, xhr) => {
          const dialog = requests.get(xhr);
          if (dialog) {
            requests.delete(xhr);
            unlock(dialog);
          }
        });
      });
    }
  };
})(jQuery, Drupal, once);