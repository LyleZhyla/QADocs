(() => {
  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];

  $$('[data-sidebar-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
      $('#sidebar')?.classList.toggle('open');
      $('.sidebar-backdrop')?.classList.toggle('open');
    });
  });

  $$('[data-dismissible] button').forEach((button) => {
    button.addEventListener('click', () => button.parentElement.remove());
  });

  $$('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
  });

  $$('[data-toggle-password]').forEach((button) => {
    button.addEventListener('click', () => {
      const input = document.getElementById(button.dataset.togglePassword);
      if (!input) return;
      const showing = input.type === 'text';
      input.type = showing ? 'password' : 'text';
      button.textContent = showing ? 'Show' : 'Hide';
    });
  });

  const loginForm = $('[data-login-form]');
  window.localStorage?.removeItem('qadocs_remembered_email');
  const rememberedEmail = window.localStorage?.getItem('qadocs_account_email');
  if (loginForm && rememberedEmail) {
    const emailInput = $('input[name="email"]', loginForm);
    const rememberInput = $('[data-remember-email]', loginForm);
    if (emailInput && !emailInput.value) emailInput.value = rememberedEmail;
    if (rememberInput) rememberInput.checked = true;
  }
  loginForm?.addEventListener('submit', () => {
    const emailInput = $('input[name="email"]', loginForm);
    const rememberInput = $('[data-remember-email]', loginForm);
    if (rememberInput?.checked && emailInput?.value) {
      window.localStorage?.setItem('qadocs_account_email', emailInput.value.trim());
    } else {
      window.localStorage?.removeItem('qadocs_account_email');
    }
  });

  $$('[data-modal-open]').forEach((button) => {
    button.addEventListener('click', () => {
      const modal = document.getElementById(button.dataset.modalOpen);
      if (!modal) return;
      modal.hidden = false;
      document.body.style.overflow = 'hidden';
      $('input, select, textarea', modal)?.focus();
    });
  });

  $$('[data-modal-close]').forEach((button) => {
    button.addEventListener('click', () => {
      const modal = button.closest('.modal');
      if (modal) modal.hidden = true;
      document.body.style.overflow = '';
    });
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      $$('.modal:not([hidden])').forEach((modal) => (modal.hidden = true));
      const palette = $('#command-palette');
      if (palette) palette.hidden = true;
      document.body.style.overflow = '';
    }
    if (event.key === '/' && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName)) {
      event.preventDefault();
      openCommandPalette();
    }
  });

  $$('[data-tab]').forEach((tab) => {
    tab.addEventListener('click', () => {
      const name = tab.dataset.tab;
      $$('[data-tab]').forEach((item) => item.classList.toggle('active', item === tab));
      $$('[data-tab-panel]').forEach((panel) => panel.classList.toggle('active', panel.dataset.tabPanel === name));
    });
  });

  $$('[data-request-process]').forEach((button) => {
    button.addEventListener('click', () => {
      const request = JSON.parse(button.dataset.requestProcess);
      const modal = $('#process-request');
      if (!modal) return;
      $('[data-request-id]', modal).value = request.id;
      $('[data-request-number]', modal).textContent = request.number;
      $('[data-request-purpose]', modal).textContent = request.purpose;
      modal.hidden = false;
      document.body.style.overflow = 'hidden';
    });
  });

  $$('[data-user-edit]').forEach((button) => {
    button.addEventListener('click', () => {
      const account = JSON.parse(button.dataset.userEdit);
      const modal = $('#edit-user');
      if (!modal) return;
      $('[data-edit-user-id]', modal).value = account.id;
      $('[data-edit-user-name]', modal).value = account.name;
      $('[data-edit-user-email]', modal).value = account.email;
      $('[data-edit-user-office]', modal).value = account.office;
      $('[data-edit-user-role]', modal).value = account.role;
      $('[data-edit-user-active]', modal).value = String(account.active);
      modal.hidden = false;
      document.body.style.overflow = 'hidden';
    });
  });

  $$('[data-calendar-event]').forEach((button) => {
    button.addEventListener('click', () => {
      const event = JSON.parse(button.dataset.calendarEvent);
      const modal = $('#event-details');
      if (!modal) return;
      $('[data-event-title]', modal).textContent = event.title;
      $('[data-event-type]', modal).textContent = event.type;
      $('[data-event-schedule]', modal).textContent = `${event.date} · ${event.time}`;
      $('[data-event-location]', modal).textContent = event.location;
      $('[data-event-description]', modal).textContent = event.description;
      $('[data-event-creator]', modal).textContent = event.creator;
      const deleteId = $('[data-event-delete-id]', modal);
      if (deleteId) deleteId.value = event.id;
      const editButton = $('[data-event-edit]', modal);
      if (editButton) {
        editButton.onclick = () => {
          const editModal = $('#edit-event');
          if (!editModal) return;
          $('[data-edit-event-id]', editModal).value = event.id;
          $('[data-edit-event-title]', editModal).value = event.title;
          $('[data-edit-event-type]', editModal).value = event.typeKey;
          $('[data-edit-event-start]', editModal).value = event.startValue;
          $('[data-edit-event-end]', editModal).value = event.endValue;
          $('[data-edit-event-location]', editModal).value = event.locationValue;
          $('[data-edit-event-description]', editModal).value = event.descriptionValue;
          modal.hidden = true;
          editModal.hidden = false;
          $('[data-edit-event-title]', editModal).focus();
        };
      }
      const dot = $('[data-event-dot]', modal);
      dot.className = `event-dot ${event.typeKey}`;
      modal.hidden = false;
      document.body.style.overflow = 'hidden';
    });
  });

  $$('input[type="file"]').forEach((input) => {
    input.addEventListener('change', () => {
      const zone = input.closest('.upload-zone');
      const title = $('strong', zone);
      if (title && input.files[0]) title.textContent = input.files[0].name;
    });
  });

  const globalSearch = $('#global-search');
  globalSearch?.addEventListener('focus', openCommandPalette);

  function openCommandPalette() {
    const palette = $('#command-palette');
    if (!palette) return;
    palette.hidden = false;
    const input = $('input', palette);
    input.value = globalSearch?.value || '';
    setTimeout(() => input.focus(), 0);
  }

  $('[data-close-command]')?.addEventListener('click', () => {
    $('#command-palette').hidden = true;
  });

  const commandInput = $('#command-palette input');
  commandInput?.addEventListener('input', () => {
    const results = $('.command-results');
    const query = commandInput.value.trim();
    results.innerHTML = query
      ? `<p>Press <strong>Enter</strong> to search the repository for “${escapeHtml(query)}”.</p>`
      : '<p>Start typing to search the controlled repository.</p>';
  });
  commandInput?.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' && commandInput.value.trim()) {
      const target = `${window.QADOCS.baseUrl}/index.php?page=documents&q=${encodeURIComponent(commandInput.value.trim())}`;
      window.location.href = target;
    }
  });

  function escapeHtml(value) {
    const div = document.createElement('div');
    div.textContent = value;
    return div.innerHTML;
  }
})();

