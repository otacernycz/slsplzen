// Odběr pozvánek na akce – odeslání formuláře #odber-form na odber.php.
(function () {
  'use strict';

  var form = document.getElementById('odber-form');
  if (!form) return;
  var errorBox = document.getElementById('odber-error');
  var submit = document.getElementById('odber-submit');
  var done = document.getElementById('odber-done');
  var label = submit.textContent;

  function fail(msg, field) {
    errorBox.textContent = msg;
    if (field) { field.classList.add('invalid'); field.focus(); }
  }

  form.addEventListener('input', function (e) {
    if (e.target.classList) e.target.classList.remove('invalid');
  });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    errorBox.textContent = '';

    var nameEl = document.getElementById('o-name');
    var emailEl = document.getElementById('o-email');
    var phoneEl = document.getElementById('o-phone');
    var name = nameEl.value.trim();
    var email = emailEl.value.trim();
    var phone = phoneEl.value.replace(/[^0-9+]/g, '');

    if (!name) return fail('Vyplňte prosím své jméno.', nameEl);
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) return fail('Zadejte prosím platnou e-mailovou adresu.', emailEl);
    if (phone && phone.replace(/\D/g, '').length < 9) return fail('Telefon vypadá neúplně. Opravte ho, nebo pole nechte prázdné.', phoneEl);
    if (!document.getElementById('o-consent').checked) return fail('Pro zasílání pozvánek potřebujeme váš souhlas se zpracováním údajů.');

    var zajmy = Array.prototype.map.call(form.querySelectorAll('input[name="zajmy"]:checked'), function (c) { return c.value; });
    var params = new URLSearchParams(window.location.search);
    var body = new URLSearchParams();
    body.append('name', name);
    body.append('email', email);
    body.append('phone', phone);
    body.append('zajmy', zajmy.join('; '));
    body.append('web', document.getElementById('o-web').value);
    body.append('zdroj', params.get('utm_source') || '');
    body.append('kampan', params.get('utm_campaign') || '');

    submit.disabled = true;
    submit.textContent = 'Odesíláme…';

    fetch(form.action, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    })
      .then(function (res) { return res.json().catch(function () { return { success: false }; }); })
      .then(function (data) {
        if (data && data.success) {
          if (window.dataLayer) window.dataLayer.push({ event: 'eventy_odber', zajmy: zajmy.join('; ') });
          form.hidden = true;
          done.hidden = false;
          done.focus();
        } else {
          submit.disabled = false;
          submit.textContent = label;
          fail((data && data.message) || 'Odeslání se nepovedlo. Zkuste to prosím znovu.');
        }
      })
      .catch(function () {
        submit.disabled = false;
        submit.textContent = label;
        fail('Nepodařilo se spojit se serverem. Zkontrolujte připojení a zkuste to znovu.');
      });
  });
})();
