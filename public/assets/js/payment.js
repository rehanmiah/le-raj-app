'use strict';
const checkoutRoot = document.querySelector('#card-checkout');
if (checkoutRoot) {
  const loadButton = document.querySelector('#load-payment');
  const payButton = document.querySelector('#pay-button');
  const errorBox = document.querySelector('#payment-error');
  let stripe, elements;
  loadButton.addEventListener('click', async () => {
    loadButton.disabled = true;
    errorBox.textContent = '';
    try {
      if (typeof Stripe !== 'function') throw new Error('Stripe could not load. Check your connection and reload this page.');
      const response = await fetch('/api/payment.php', {
        method: 'POST', credentials: 'same-origin',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({id: checkoutRoot.dataset.id, csrf: checkoutRoot.dataset.csrf})
      });
      const data = await response.json();
      if (!response.ok) throw new Error(data.error || 'Payment setup failed.');
      const publishableKey = data.publishableKey || '';
      if (!/^pk_(test|live)_[A-Za-z0-9]+$/.test(publishableKey)) {
        throw new Error('Card payments are temporarily unavailable. Please choose cash or try again later.');
      }
      stripe = Stripe(publishableKey);
      elements = stripe.elements({clientSecret: data.clientSecret, appearance: {theme: 'stripe'}});
      elements.create('payment', {wallets: {link: 'never'}}).mount('#payment-element');
      loadButton.hidden = true;
      payButton.hidden = false;
    } catch (error) { errorBox.textContent = error.message; loadButton.disabled = false; }
  });
  payButton.addEventListener('click', async () => {
    payButton.disabled = true;
    errorBox.textContent = '';
    try {
      const returnUrl = new URL('/', window.location.origin);
      returnUrl.searchParams.set('page', 'payment');
      returnUrl.searchParams.set('id', checkoutRoot.dataset.id);
      const result = await stripe.confirmPayment({elements, confirmParams: {return_url: returnUrl.href}, redirect: 'if_required'});
      if (result.error) throw new Error(result.error.message);
      // PHP independently verifies the stored intent; no browser payment status is trusted.
      document.querySelector('#finish-payment').form.requestSubmit();
    } catch (error) { errorBox.textContent = error.message; payButton.disabled = false; }
  });
  if (new URLSearchParams(window.location.search).has('payment_intent')) {
    // Strip Stripe's return query (including client secret) from browser history.
    const clean = new URL('/', window.location.origin);
    clean.searchParams.set('page', 'payment'); clean.searchParams.set('id', checkoutRoot.dataset.id);
    window.history.replaceState(null, '', clean.href);
    document.querySelector('#finish-payment').form.requestSubmit();
  }
}

function mountInlineCheckout() {
  const root = document.querySelector('#inline-checkout');
  if (!root || root.dataset.mounted) return;
  root.dataset.mounted = 'true';
  const form = root.querySelector('form');
  const fields = root.querySelector('#inline-card-fields');
  const errorBox = root.querySelector('#inline-payment-error');
  const button = form.querySelector('button');
  let stripe, elements, busy = false, initializationError = '';
  function showMethod() {
    const card = form.querySelector('[name="payment"]:checked').value === 'card';
    fields.hidden = !card;
    errorBox.textContent = '';
    initializationError = '';
    if (elements) elements.update({amount:Number(root.dataset.amount)});
    if (card && !elements) {
      try {
        if (typeof Stripe !== 'function') throw new Error('Card fields could not load. Please reload or choose cash.');
        const publishableKey = root.dataset.key || '';
        if (!/^pk_(test|live)_[A-Za-z0-9]+$/.test(publishableKey)) {
          throw new Error('Card payments are temporarily unavailable. Please choose cash or try again later.');
        }
        stripe = Stripe(publishableKey);
        elements = stripe.elements({mode:'payment', amount:Number(root.dataset.amount), currency:'gbp', captureMethod:'manual', paymentMethodTypes:['card']});
        elements.create('payment', {wallets: {link: 'never'}}).mount('#inline-payment-element');
      } catch(error) {
        initializationError = error.message;
        errorBox.textContent = initializationError;
      }
    }
  }
  form.addEventListener('change', event => { if(event.target.name === 'payment' || event.target.name === 'mode') showMethod(); });
  form.addEventListener('submit', async event => {
    if (busy) { event.preventDefault(); return; }
    if (form.querySelector('[name="payment"]:checked').value === 'cash') {
      busy = true; button.disabled = true; return;
    }
    event.preventDefault();
    if (!elements) {
      errorBox.textContent = initializationError || 'Card payment fields could not be initialized. Please reload or choose cash.';
      return;
    }
    busy = true; button.disabled = true; errorBox.textContent = '';
    // Freeze item controls while the server snapshots and submits this order.
    document.querySelectorAll('.item-controls button').forEach(el => el.disabled = true);
    try {
      const validation = await elements.submit();
      if (validation.error) throw new Error(validation.error.message);
      const body = new URLSearchParams(new FormData(form));
      body.set('operation', 'prepare');
      const response = await fetch('/api/payment.php', {method:'POST', credentials:'same-origin', body});
      const data = await response.json();
      if (!response.ok) throw new Error(data.error || 'Unable to prepare payment.');
      if (data.publishableKey !== root.dataset.key) throw new Error('Card payment configuration has changed. Please contact the restaurant.');
      const returnUrl = new URL('/', location.origin);
      returnUrl.searchParams.set('page','payment'); returnUrl.searchParams.set('id',data.id);
      const result = await stripe.confirmPayment({elements, clientSecret:data.clientSecret, confirmParams:{return_url:returnUrl.href}, redirect:'if_required'});
      if (result.error) throw new Error(result.error.message);
      const finish = document.createElement('form');
      finish.method = 'POST'; finish.action = '/?page=checkout';
      for (const [name,value] of Object.entries({action:'place-order',id:data.id,csrf:body.get('csrf')})) {
        const input = document.createElement('input'); input.type='hidden'; input.name=name; input.value=value; finish.append(input);
      }
      document.body.append(finish); finish.requestSubmit();
    } catch(error) {
      errorBox.textContent = error.message;
      busy = false; button.disabled = false;
      document.querySelectorAll('.item-controls button').forEach(el => el.disabled = false);
    }
  });
  showMethod();
}
mountInlineCheckout();
document.addEventListener('checkout:updated', mountInlineCheckout);
