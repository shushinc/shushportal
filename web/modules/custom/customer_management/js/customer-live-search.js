(function (Drupal, once) {
  'use strict';

  const cleanups = new WeakMap();

  Drupal.behaviors.customerLiveSearch = {
    attach(context) {
      const forms = context.matches?.('.cm-search[data-search-url]')
        ? [context] : context.querySelectorAll('.cm-search[data-search-url]');
      once('cm-live-search', forms).forEach((form) => {
        const grid = form.closest('#customer-management-grid');
        const input = form.querySelector('[name="q"]');
        const reset = form.querySelector('.cm-search-reset');
        const status = grid.querySelector('.cm-search-status');
        let timer, controller, generation = 0;
        const busy = (value) => {
          grid.classList.toggle('cm-search-loading', value);
          grid.querySelector('.cm-search-results').setAttribute('aria-busy', String(value));
        };
        const invalidate = () => {
          clearTimeout(timer);
          controller?.abort();
          generation++;
          busy(false);
        };
        const search = async (url) => {
          invalidate();
          const current = generation;
          controller = new AbortController();
          const endpoint = new URL(form.dataset.searchUrl, location.href);
          endpoint.search = url.search;
          busy(true);
          status.textContent = Drupal.t('Searching customers...');
          try {
            const response = await fetch(endpoint, {
              signal: controller.signal,
              credentials: 'same-origin',
              headers: {'Accept': 'application/json'},
            });
            if (!response.ok) throw new Error('Search failed');
            const data = await response.json();
            if (current !== generation || !grid.isConnected) return;
            const doc = new DOMParser().parseFromString(data.html, 'text/html');
            for (const selector of ['.cm-header', '.cm-search-results']) {
              const old = grid.querySelector(selector);
              const next = doc.querySelector(selector);
              if (!old || !next) throw new Error('Invalid search response');
              Drupal.detachBehaviors(old, drupalSettings, 'unload');
              old.replaceWith(next);
              Drupal.attachBehaviors(next, drupalSettings);
            }
            history.replaceState(history.state, '', url);
            status.textContent = grid.querySelector('.cm-header p').textContent;
          }
          catch (error) {
            if (error.name !== 'AbortError' && current === generation) {
              status.textContent = Drupal.t('Unable to search customers. Please try again.');
              status.classList.remove('visually-hidden');
            }
          }
          finally {
            if (current === generation) busy(false);
          }
        };
        const searchUrl = () => {
          const url = new URL(form.action, location.href);
          const value = input.value.trim();
          if (value) url.searchParams.set('q', value);
          return url;
        };
        const schedule = () => {
          invalidate();
          status.classList.add('visually-hidden');
          timer = setTimeout(() => search(searchUrl()), 400);
        };
        input.addEventListener('input', schedule);
        form.addEventListener('submit', (event) => {
          event.preventDefault();
          search(searchUrl());
        });
        reset.addEventListener('click', (event) => {
          event.preventDefault();
          input.value = '';
          input.focus();
          search(searchUrl());
        });
        const paginate = (event) => {
          const link = event.target.closest('.cm-search-results .pager a');
          if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
          event.preventDefault();
          search(new URL(link.href, location.href));
        };
        grid.addEventListener('click', paginate);
        cleanups.set(form, () => {
          invalidate();
          grid.removeEventListener('click', paginate);
        });
      });
    },
    detach(context, settings, trigger) {
      if (trigger !== 'unload') return;
      const forms = context.matches?.('.cm-search[data-search-url]')
        ? [context] : context.querySelectorAll('.cm-search[data-search-url]');
      once.remove('cm-live-search', forms).forEach((form) => {
        cleanups.get(form)?.();
        cleanups.delete(form);
      });
    },
  };
})(Drupal, once);