(() => {
  const menu = document.querySelector('.qc-menu');
  const toggle = document.querySelector('.qc-menu-toggle');
  if (!menu || !toggle) return;
  function expand(open) {
    toggle.setAttribute('aria-expanded', String(open));
    menu.classList.toggle('is-open', open);
  }
  toggle.addEventListener('click', () => expand(toggle.getAttribute('aria-expanded') !== 'true'));
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
      expand(false);
      toggle.focus();
    }
  });
  document.addEventListener('click', event => {
    if (!menu.contains(event.target) && !toggle.contains(event.target)) expand(false);
  });
  menu.addEventListener('focusout', event => {
    if (event.relatedTarget && !menu.contains(event.relatedTarget) && !toggle.contains(event.relatedTarget)) expand(false);
  });
  matchMedia('(min-width: 61rem)').addEventListener('change', () => expand(false));

  // Preserve useful bookmarks from the previous hash router.
  if (location.pathname === '/') {
    const targets = {home:'/', landing:'/', simulators:'/lab', lab:'/lab', library:'/library',
      education:'/education', curriculum:'/education', login:'/account/login', register:'/account/register',
      profile:'/account', account:'/account', billing:'/account/billing', admin:'/admin',
      competitions:'/events', events:'/events', paradox:'/paradox'};
    const dest = targets[location.hash.slice(1)];
    if (typeof dest === 'string' && dest !== '/') location.replace(dest);
  }
})();
