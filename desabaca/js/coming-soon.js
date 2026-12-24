/* DesaBaca — feedback toast untuk tautan/kontrol yang belum tersedia. */
(() => {
  let toast = null;
  let timer = null;

  function show(message) {
    if (!toast) {
      toast = document.createElement('div');
      toast.id = 'coming-soon-toast';
      toast.setAttribute('role', 'status');
      toast.setAttribute('aria-live', 'polite');
      Object.assign(toast.style, {
        position: 'fixed',
        right: '1rem',
        bottom: '1rem',
        zIndex: '9999',
        maxWidth: '20rem',
        padding: '.75rem 1rem',
        borderRadius: '.75rem',
        background: '#1f2937',
        color: '#fff',
        fontSize: '.875rem',
        boxShadow: '0 10px 25px rgba(0,0,0,.2)',
      });
      document.body.appendChild(toast);
    }
    toast.textContent = message;
    toast.hidden = false;
    clearTimeout(timer);
    timer = setTimeout(() => { toast.hidden = true; }, 3000);
  }

  const target = (el) => el && el.closest('[data-coming-soon]');

  document.addEventListener('click', (e) => {
    const el = target(e.target);
    if (!el || el.tagName === 'SELECT') return;
    if (el.tagName === 'FORM' && !e.target.closest('button, [type="submit"]')) return;
    e.preventDefault();
    show(el.dataset.comingSoon || 'Belum Tersedia');
  });

  document.addEventListener('submit', (e) => {
    const el = target(e.target);
    if (!el || e.defaultPrevented) return;
    e.preventDefault();
    show(el.dataset.comingSoon || 'Belum Tersedia');
  });

  document.addEventListener('change', (e) => {
    const el = target(e.target);
    if (!el) return;
    show(el.dataset.comingSoon || 'Belum Tersedia');
  });
})();
