(function () {
  // Fallback guard: if parent theme reintroduces the button, remove it from
  // keyboard flow and DOM so it is never tabbable here.
  document.querySelectorAll('.gl-a11y-toggle [data-pref="reduce-transparency"]').forEach((button) => {
    button.setAttribute('tabindex', '-1');
    button.setAttribute('aria-hidden', 'true');
    button.setAttribute('aria-disabled', 'true');
    if ('disabled' in button) {
      button.disabled = true;
    }
    button.remove();
  });

  const toggle = document.querySelector('.gg-menu-toggle');
  const nav = document.querySelector('.gg-primary-nav');

  if (!toggle || !nav) {
    return;
  }

  toggle.addEventListener('click', () => {
    const open = nav.getAttribute('data-open') === 'true';
    nav.setAttribute('data-open', String(!open));
    toggle.setAttribute('aria-expanded', String(!open));
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      nav.setAttribute('data-open', 'false');
      toggle.setAttribute('aria-expanded', 'false');
      toggle.focus();
    }
  });
})();
