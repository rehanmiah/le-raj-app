</main>
<footer class="site-footer">LE RAJ · 133 Milne Park East, New Addington, Croydon CR0 0BF<br><a href="tel:01689847744">01689 847744</a><p>Collection or Delivery · Free delivery at £15 or more; delivery fee up to £5.95, capped so the order total stays at £15<br>Collection approx. 20–30 mins · Delivery approx. 45 mins–1 hour · Open 5pm–10pm</p><p>Food allergies? Please speak to us before ordering.</p></footer>
<nav class="bottom-nav" aria-label="Main navigation">
<?php foreach(['home'=>'Home','menu'=>'Menu','profile'=>'Profile'] as $key=>$label): ?>
<a href="<?= e(url($key)) ?>" <?= $page===$key?'aria-current="page"':'' ?>>
<svg class="nav-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
<?php if($key==='home'): ?>
<path d="m3 10 9-7 9 7M5 9v11h5v-7h4v7h5V9"/>
<?php elseif($key==='menu'): ?>
<path d="M4 3v5a3 3 0 0 0 6 0V3M7 3v18M19 3c-3 2-4 5-4 9h4M19 3v18"/>
<?php else: ?>
<circle cx="12" cy="7" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>
<?php endif ?>
</svg>
<?= e($label) ?>
</a>
<?php endforeach ?>
</nav></body></html>
