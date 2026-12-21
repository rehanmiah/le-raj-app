'use strict';
const drawer = document.querySelector('.drawer');
const closedOrderDialog = document.querySelector('#closed-order-dialog');
if (closedOrderDialog?.showModal) {
  let alreadyShown = false;
  try { alreadyShown = sessionStorage.getItem('palace-closed-dialog-shown') === '1'; } catch (_) {}
  if (!alreadyShown) {
    closedOrderDialog.showModal();
    try { sessionStorage.setItem('palace-closed-dialog-shown', '1'); } catch (_) {}
  }
  closedOrderDialog.addEventListener('click', event => {
    if (event.target === closedOrderDialog || event.target.closest('.dialog-close')) closedOrderDialog.close();
  });
}
document.addEventListener('click', event => { if (drawer && !drawer.contains(event.target)) drawer.open = false; });
document.addEventListener('keydown', event => { if (event.key === 'Escape' && drawer?.open) { drawer.open = false; drawer.querySelector('summary').focus(); } });
document.addEventListener('change', event => {
  if (event.target.matches('#saved-address') && event.target.value) document.querySelector('[name="deliveryAddress"]').value = event.target.value;
  if (event.target.matches('#inline-checkout [name="mode"], #inline-checkout [name="payment"]')) updateCheckoutPricing();
});
function updateCheckoutPricing() {
  const root = document.querySelector('#inline-checkout');
  const form = root?.querySelector('form');
  if (!root || !form) return;
  const subtotal = Number(root.dataset.subtotal || 0);
  const mode = form.querySelector('[name="mode"]:checked')?.value || 'collection';
  const payment = form.querySelector('[name="payment"]:checked')?.value || 'card';
  const delivery = mode === 'delivery';
  const deliveryFee = delivery && subtotal < 1500 ? Math.min(595, 1500 - subtotal) : 0;
  const discount = !delivery && payment === 'cash' && subtotal > 2000 ? Math.round(subtotal * 0.10) : 0;
  const total = subtotal + deliveryFee - discount;
  const formatMoney = value => new Intl.NumberFormat('en-GB', {style:'currency', currency:'GBP'}).format(value / 100);
  const addressFields = document.querySelector('#delivery-address-fields');
  const addressInput = document.querySelector('#delivery-address');
  if (addressFields) addressFields.hidden = !delivery;
  if (addressInput) addressInput.required = delivery;
  const feeRow = document.querySelector('#delivery-fee-row');
  if (feeRow) feeRow.hidden = !delivery;
  const feeValue = document.querySelector('#delivery-fee-value');
  if (feeValue) feeValue.textContent = deliveryFee ? formatMoney(deliveryFee) : 'Free';
  const discountRow = document.querySelector('#cash-discount-row');
  if (discountRow) discountRow.hidden = discount === 0;
  const discountValue = document.querySelector('#cash-discount-value');
  if (discountValue) discountValue.textContent = '−' + formatMoney(discount);
  const note = document.querySelector('#cash-discount-note');
  if (note) note.hidden = discount === 0;
  const totalValue = document.querySelector('#checkout-total');
  if (totalValue) totalValue.textContent = formatMoney(total);
  root.dataset.amount = String(total);
  const submit = form.querySelector('#checkout-submit');
  if (submit) submit.textContent = (payment === 'cash' ? 'Place cash order' : 'Review and pay') + ' · ' + formatMoney(total);
}
updateCheckoutPricing();
document.addEventListener('checkout:updated', updateCheckoutPricing);

// Progressive enhancement: PHP still owns all quantities, spice choices and HTML.
// These forms also work as regular POST/redirect requests without JavaScript.
let itemUpdateBusy = false;
let optionTrigger = null;
const optionDialog = document.createElement('dialog');
optionDialog.className = 'option-dialog';
optionDialog.setAttribute('aria-label', 'Choose dish options');
optionDialog.innerHTML = '<button type="button" class="dialog-close" aria-label="Close dish options">×</button><div class="dialog-content"></div>';
document.body.append(optionDialog);
const itemStatus = document.createElement('p');
itemStatus.className = 'sr-only';
itemStatus.setAttribute('role', 'status');
itemStatus.setAttribute('aria-live', 'polite');
document.body.append(itemStatus);
function serverDocument(html) { return new DOMParser().parseFromString(html, 'text/html'); }
function updateBag(doc) {
  const bag = doc.querySelector('.basket-link');
  if (bag) document.querySelector('.basket-link').replaceWith(document.importNode(bag, true));
}
function replaceMain(main) {
  const scroll = {x:window.scrollX, y:window.scrollY};
  const details=[...document.querySelectorAll('[name="deliveryAddress"], [name="collectionName"], [name="payment"], #saved-address')].map(el=>({name:el.name,id:el.id,value:el.value,checked:el.checked,type:el.type}));
  const strips = ['.categories'].map(selector => ({selector, left:document.querySelector(selector)?.scrollLeft || 0}));
  document.querySelector('#main').replaceWith(document.importNode(main, true));
  for(const field of details) {
    const candidates=[...document.querySelectorAll('[name="deliveryAddress"], [name="collectionName"], [name="payment"], #saved-address')];
    const element=candidates.find(el=>el.name===field.name && el.id===field.id && (field.type!=='radio'||el.value===field.value));
    if(element) { if(field.type==='radio') element.checked=field.checked; else element.value=field.value; }
  }
  for (const strip of strips) { const element=document.querySelector(strip.selector); if(element) element.scrollLeft=strip.left; }
  window.scrollTo(scroll.x, scroll.y);
  document.dispatchEvent(new Event('checkout:updated'));
}
async function refreshMenu() {
  const response = await fetch(window.location.href, {credentials: 'same-origin'});
  if (!response.ok) throw new Error('Unable to refresh your basket. Please reload the page.');
  const doc = serverDocument(await response.text());
  const main = doc.querySelector('#main');
  if (!main) throw new Error('Unable to refresh this screen.');
  replaceMain(main);
  updateBag(doc);
}
function showControlError(message) {
  const host = optionDialog.open ? optionDialog.querySelector('.dialog-content') : document.querySelector('#main');
  let notice = host.querySelector('.control-error');
  if (!notice) { notice = document.createElement('p'); notice.className = 'notice error control-error'; notice.setAttribute('role', 'alert'); host.prepend(notice); }
  notice.textContent = message;
}
document.addEventListener('submit', async event => {
  const form = event.target.closest('form[data-inline]');
  if (!form) return;
  event.preventDefault();
  if (itemUpdateBusy) return;
  itemUpdateBusy = true;
  const insideDialog = optionDialog.contains(form);
  const controlId = form.dataset.controlId;
  const operation = event.submitter?.value || 'increase';
  const data = new FormData(form);
  data.set('operation', operation);
  document.querySelectorAll('.item-controls button').forEach(button => { button.disabled = true; });
  try {
    const response = await fetch(form.getAttribute('action'), {method: 'POST', body: data, credentials: 'same-origin'});
    const doc = serverDocument(await response.text());
    const error = doc.querySelector('.notice.error, .empty [role="alert"]');
    if (!response.ok || error) throw new Error(error?.textContent || 'Unable to update this item. Reload before trying again.');
    if (insideDialog) {
      const product = doc.querySelector('.product');
      if (!product) throw new Error('Unable to update dish options. Please reload.');
      optionDialog.querySelector('.dialog-content').replaceChildren(document.importNode(product, true));
    } else {
      const main = doc.querySelector('#main');
      if (!main) throw new Error('Unable to refresh your basket.');
      const currentForm=document.querySelector('[data-control-id="' + controlId + '"]');
      const newForm=doc.querySelector('[data-control-id="' + controlId + '"]');
      const card=currentForm?.closest('.dish');
      if(card && newForm?.closest('.dish')) card.replaceWith(document.importNode(newForm.closest('.dish'),true));
      else replaceMain(main);
    }
    updateBag(doc);
    itemStatus.textContent = operation === 'spice' ? 'Spice level updated.' : 'Basket updated.';
    const scope = insideDialog ? optionDialog : document;
    const replacement = scope.querySelector('[data-control-id="' + controlId + '"]');
    (replacement?.querySelector('button[value="' + operation + '"]') || replacement?.querySelector('button[value="increase"], a[data-options]'))?.focus({preventScroll:true});
  } catch (error) { showControlError(error.message); }
  finally {
    itemUpdateBusy = false;
    document.querySelectorAll('.item-controls button').forEach(button => { button.disabled = false; });
  }
});
document.addEventListener('click', async event => {
  const link = event.target.closest('a[data-options]');
  if (!link || !optionDialog.showModal || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
  event.preventDefault();
  if (itemUpdateBusy) return;
  optionTrigger = link.getAttribute('aria-label');
  itemUpdateBusy = true;
  try {
    const response = await fetch(link.href, {credentials:'same-origin'});
    const doc = serverDocument(await response.text());
    const product = doc.querySelector('.product');
    if (!response.ok || !product) throw new Error(doc.querySelector('[role="alert"]')?.textContent || 'Unable to load options.');
    optionDialog.querySelector('.dialog-content').replaceChildren(document.importNode(product, true));
    optionDialog.showModal();
  } catch(error) { showControlError(error.message); }
  finally { itemUpdateBusy = false; }
});
optionDialog.addEventListener('click', event => {
  if (event.target.closest('[data-done], .dialog-close') || event.target === optionDialog) {
    event.preventDefault();
    if (!itemUpdateBusy) optionDialog.close();
  }
});
optionDialog.addEventListener('cancel', event => { if (itemUpdateBusy) event.preventDefault(); });
optionDialog.addEventListener('close', async () => {
  try {
    await refreshMenu();
    const trigger = [...document.querySelectorAll('a[data-options]')].find(link => link.getAttribute('aria-label') === optionTrigger);
    trigger?.focus({preventScroll:true});
  } catch(error) { showControlError(error.message); }
});
