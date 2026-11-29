(() => {
  'use strict';
  const select = document.querySelector('[data-week-select]');
  if (!select) return;
  select.addEventListener('change', () => {
    const target = new URL('weekly-goals.php', window.location.href);
    target.searchParams.set('week', select.value);
    target.hash = 'weekly-goal-settings';
    window.location.assign(target.href);
  });
})();
