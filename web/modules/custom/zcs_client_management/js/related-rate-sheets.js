/**
 * @file
 * Related Rate Sheets: staged selection modal for Invite and Edit Client.
 *
 * Modal Save updates only the hidden field and the preview table. Drupal
 * persists the changes when the main client form is submitted.
 */
(function (Drupal, once, drupalSettings) {
  'use strict';

  const labels = (drupalSettings.zcsClientRelatedRateSheets || {}).labels || {};
  const translate = (key, fallback) => labels[key] || Drupal.t(fallback);

  Drupal.behaviors.clientRelatedRateSheets = {
    attach(context) {
      once('client-related-rate-sheets', '.client-related-rate-sheets', context).forEach((fieldset) => {
        const dataField = fieldset.querySelector('.client-related-rate-sheets-data');
        const valueField = fieldset.querySelector('.client-related-rate-sheets-value');
        const tableBody = fieldset.querySelector('.client-related-rate-sheets-table tbody');
        const openButton = fieldset.querySelector('.client-related-rate-sheets-open');
        if (!dataField || !valueField || !tableBody || !openButton) {
          return;
        }

        let available = [];
        let selected = [];
        try {
          available = JSON.parse(dataField.value) || [];
          selected = JSON.parse(valueField.value) || [];
        }
        catch (error) {
          return;
        }
        const asId = (id) => String(id);
        selected = selected.map(asId);
        const sheetById = new Map(available.map((sheet) => [asId(sheet.id), sheet]));
        const lockedIds = new Set(available.filter((sheet) => sheet.locked).map((sheet) => asId(sheet.id)));

        function displayStatus(sheet) {
          if (!sheet.active && !sheet.locked) {
            return translate('pending', 'Pending');
          }
          return sheet.status || translate('pending', 'Pending');
        }

        function createElement(tag, className, text) {
          const element = document.createElement(tag);
          if (className) {
            element.className = className;
          }
          if (text !== undefined) {
            element.textContent = text;
          }
          return element;
        }

        function syncTable() {
          valueField.value = JSON.stringify(selected.map(Number));
          tableBody.replaceChildren();
          const entries = selected.map((id) => sheetById.get(id)).filter(Boolean);
          if (!entries.length) {
            const row = createElement('tr');
            const cell = createElement('td', 'client-related-rate-sheets-empty', translate('none', 'No related rate sheets selected.'));
            cell.colSpan = 4;
            row.appendChild(cell);
            tableBody.appendChild(row);
            return;
          }

          entries.forEach((sheet) => {
            const id = asId(sheet.id);
            const row = createElement('tr');
            const nameCell = createElement('td');
            const nameLink = createElement('a', 'client-related-sheet-link', sheet.name);
            nameLink.href = sheet.url;
            nameLink.target = '_blank';
            nameLink.rel = 'noopener noreferrer';
            nameCell.appendChild(nameLink);
            const dateCell = createElement('td', '', sheet.effective_date || '—');
            const status = displayStatus(sheet);
            const statusCell = createElement('td');
            const statusTag = createElement('span', 'client-related-status client-related-status--' + status.toLowerCase().replace(/[^a-z0-9]/g, '-'), status);
            statusCell.appendChild(statusTag);
            const actionCell = createElement('td');
            if (lockedIds.has(id)) {
              actionCell.appendChild(createElement('span', 'client-related-locked', Drupal.t('Locked')));
            }
            else {
              const button = createElement('button', 'client-related-remove', translate('remove', 'Remove'));
              button.type = 'button';
              button.addEventListener('click', () => {
                selected = selected.filter((item) => item !== id);
                syncTable();
              });
              actionCell.appendChild(button);
            }
            row.append(nameCell, dateCell, statusCell, actionCell);
            tableBody.appendChild(row);
          });
        }

        function openModal() {
          const overlay = createElement('div', 'client-related-modal-overlay');
          overlay.setAttribute('role', 'presentation');
          const dialog = createElement('div', 'client-related-modal');
          dialog.setAttribute('role', 'dialog');
          dialog.setAttribute('aria-modal', 'true');
          const titleId = 'client-related-modal-title-' + Math.random().toString(36).slice(2);
          dialog.setAttribute('aria-labelledby', titleId);
          const header = createElement('div', 'client-related-modal-header');
          const title = createElement('h2', '', translate('select', 'Select Rate Sheets'));
          title.id = titleId;
          const closeButton = createElement('button', 'client-related-modal-close', '×');
          closeButton.type = 'button';
          closeButton.setAttribute('aria-label', Drupal.t('Close'));
          header.append(title, closeButton);
          const body = createElement('div', 'client-related-modal-body');
          const filterLabel = createElement('label', 'client-related-filter-label', translate('filter', 'Filter rate sheets'));
          const filter = createElement('input', 'client-related-modal-filter');
          filter.type = 'search';
          filter.placeholder = translate('placeholder', 'Type to filter rate sheets...');
          filter.id = titleId + '-filter';
          filterLabel.htmlFor = filter.id;
          const list = createElement('div', 'client-related-modal-list');
          body.append(filterLabel, filter, list);
          const footer = createElement('div', 'client-related-modal-footer');
          const cancelButton = createElement('button', 'client-related-modal-cancel', translate('cancel', 'Cancel'));
          cancelButton.type = 'button';
          const saveButton = createElement('button', 'client-related-modal-save', translate('save', 'Save'));
          saveButton.type = 'button';
          footer.append(cancelButton, saveButton);
          dialog.append(header, body, footer);
          overlay.appendChild(dialog);

          let draft = selected.slice();
            available.forEach((sheet) => {
            const id = asId(sheet.id);
            const row = createElement('label', 'client-related-modal-item');
            const checkbox = createElement('input');
            checkbox.type = 'checkbox';
            checkbox.checked = draft.includes(id);
            checkbox.disabled = lockedIds.has(id);
            checkbox.addEventListener('change', () => {
              draft = checkbox.checked ? [...new Set([...draft, id])] : draft.filter((item) => item !== id);
            });
            const name = createElement('span', '', sheet.name);
            row.append(checkbox, name);
            if (lockedIds.has(id)) {
              row.classList.add('client-related-modal-item--locked');
              row.appendChild(createElement('small', 'client-related-modal-status', sheet.status));
            }
            row.dataset.name = sheet.name.toLowerCase();
            list.appendChild(row);
          });

          filter.addEventListener('input', () => {
            const query = filter.value.trim().toLowerCase();
            list.querySelectorAll('.client-related-modal-item').forEach((item) => {
              item.hidden = !item.dataset.name.includes(query);
            });
          });

          const previousFocus = document.activeElement;
          function close() {
            document.removeEventListener('keydown', keydown);
            overlay.remove();
            previousFocus?.focus();
          }
          function keydown(event) {
            if (event.key === 'Escape') {
              close();
            }
            if (event.key === 'Tab') {
              const controls = [closeButton, filter, ...Array.from(list.querySelectorAll('input:not(:disabled)')).filter((input) => !input.closest('[hidden]')), cancelButton, saveButton];
              if (event.shiftKey && document.activeElement === controls[0]) {
                event.preventDefault();
                controls[controls.length - 1].focus();
              }
              else if (!event.shiftKey && document.activeElement === controls[controls.length - 1]) {
                event.preventDefault();
                controls[0].focus();
              }
            }
          }
          closeButton.addEventListener('click', close);
          cancelButton.addEventListener('click', close);
          overlay.addEventListener('click', (event) => {
            if (event.target === overlay) {
              close();
            }
          });
          saveButton.addEventListener('click', () => {
            selected = [...new Set([...draft, ...lockedIds])];
            syncTable();
            close();
          });
          document.addEventListener('keydown', keydown);
          document.body.appendChild(overlay);
          filter.focus();
        }

        openButton.addEventListener('click', openModal);
        syncTable();
      });
    },
  };
})(Drupal, once, drupalSettings);