/*
 * Newsletter subscription module: sends the form in the background and shows
 * the outcome inside the pop-up, so the page does not reload and no Joomla
 * system message appears above the page. Without this script (or without
 * fetch) the form is sent as usual and the server shows the same outcome
 * after the reload.
 */
(function () {
  'use strict';

  if (!window.fetch || !window.FormData) {
    return;
  }

  function show(form, result) {
    // UIkit moves its modals to the end of <body>, so look next to the form, not for the module's wrapper.
    var region = form.parentNode && form.parentNode.querySelector(':scope > .nl-status');

    if (!region) {
      return;
    }

    var type = result && ['success', 'info', 'error'].indexOf(result.type) !== -1 ? result.type : 'info';
    var box = document.createElement('div');
    var text = document.createElement(region.getAttribute('data-class-' + type).indexOf('uk-') === 0 ? 'p' : 'span');

    box.className = region.getAttribute('data-class-' + type);
    text.textContent = result && result.text ? result.text : '';
    box.appendChild(text);

    // Replace the content of the live region, so a screen reader announces the new text.
    region.textContent = '';
    region.appendChild(box);
  }

  function plainSubmit(form, button) {
    // Fallback: a normal submit, with the pressed button's name carried along.
    if (button && button.name) {
      var hidden = document.createElement('input');
      hidden.type = 'hidden';
      hidden.name = button.name;
      hidden.value = button.value || '1';
      form.appendChild(hidden);
    }

    form.submit();
  }

  var lastButton = null;

  document.addEventListener('click', function (event) {
    var button = event.target.closest ? event.target.closest('form[data-nl-ajax] button[type="submit"]') : null;

    if (button) {
      lastButton = button;
    }
  });

  document.addEventListener('submit', function (event) {
    var form = event.target;

    if (!form.matches || !form.matches('form[data-nl-ajax]')) {
      return;
    }

    var button = event.submitter || lastButton;

    event.preventDefault();

    var data = new FormData(form);

    if (button && button.name) {
      data.set(button.name, button.value || '1');
    }

    var buttons = form.querySelectorAll('button[type="submit"]');

    form.setAttribute('aria-busy', 'true');
    buttons.forEach(function (b) { b.disabled = true; });

    fetch(form.getAttribute('action') || window.location.href, {
      method: 'POST',
      body: data,
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    })
      .then(function (response) {
        var type = response.headers.get('Content-Type') || '';

        if (!response.ok || type.indexOf('application/json') === -1) {
          throw new Error('unexpected response');
        }

        return response.json();
      })
      .then(function (result) {
        show(form, result);

        if (result.type === 'success' && button && button.name === 'subscribe') {
          form.reset();
        }
      })
      .catch(function () {
        form.removeAttribute('aria-busy');
        buttons.forEach(function (b) { b.disabled = false; });
        plainSubmit(form, button);
      })
      .then(function () {
        form.removeAttribute('aria-busy');
        buttons.forEach(function (b) { b.disabled = false; });
      });
  });

  // After a reload without JavaScript the outcome is already in the page: open the UIkit pop-up that holds it.
  function openPending() {
    document.querySelectorAll('[data-nl-open]').forEach(function (el) {
      if (window.UIkit && window.UIkit.modal) {
        window.UIkit.modal(el).show();
      }
    });
  }

  if (document.readyState === 'complete') {
    openPending();
  } else {
    window.addEventListener('load', openPending);
  }
})();
