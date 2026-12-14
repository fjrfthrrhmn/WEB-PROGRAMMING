/* Perilaku navbar publik DesaBaca (partials/navbar.php). */
(() => {
  const toggle = document.getElementById('nav-toggle');
  const panel = document.getElementById('nav-mobile');

  if (toggle && panel) {
    const burger = toggle.querySelector('.nav-burger');

    const setOpen = (open) => {
      toggle.setAttribute('aria-expanded', String(open));
      toggle.setAttribute(
        'aria-label',
        open ? 'Tutup menu navigasi' : 'Buka menu navigasi',
      );
      panel.dataset.open = String(open);
      if (burger) burger.dataset.open = String(open);
    };

    const isOpen = () => toggle.getAttribute('aria-expanded') === 'true';

    toggle.addEventListener('click', () => setOpen(!isOpen()));

    panel.querySelectorAll('a').forEach((link) => {
      link.addEventListener('click', () => setOpen(false));
    });

    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && isOpen()) {
        setOpen(false);
        toggle.focus();
      }
    });

    document.addEventListener('click', (event) => {
      if (!isOpen()) return;
      if (toggle.contains(event.target) || panel.contains(event.target)) return;
      setOpen(false);
    });

    addEventListener('resize', () => {
      if (innerWidth >= 768) setOpen(false);
    });
  }

  const menu = document.getElementById('nav-menu');
  if (!menu) return;

  const pill = menu.querySelector('.nav-pill');
  const items = [...menu.querySelectorAll('[data-nav-item]')];
  if (!pill || !items.length) return;

  const active = menu.querySelector('[data-nav-active]') || items[0];

  const itemVisible = (item) => item.offsetParent !== null;

  /** Geser pill ke item; `instant` untuk penempatan awal. */
  const moveTo = (item, instant = false) => {
    if (!item || !itemVisible(item)) return;

    if (instant) pill.classList.remove('is-ready');

    pill.style.width = `${item.offsetWidth}px`;
    pill.style.transform = `translateX(${item.offsetLeft}px)`;
    pill.style.opacity = '1';

    if (instant) {
      void pill.offsetWidth; // paksa reflow sebelum transisi diaktifkan
      pill.classList.add('is-ready');
    }
  };

  moveTo(active, true);

  items.forEach((item) => {
    item.addEventListener('mouseenter', () => moveTo(item));
    item.addEventListener('focus', () => moveTo(item));
  });

  // Kembali ke menu aktif saat kursor/fokus keluar dari grup menu.
  menu.addEventListener('mouseleave', () => moveTo(active));
  menu.addEventListener('focusout', (event) => {
    if (!menu.contains(event.relatedTarget)) moveTo(active);
  });

  // Ukuran menu berganti saat viewport berubah (item tersembunyi di mobile).
  addEventListener('resize', () => moveTo(active, true));
  addEventListener('load', () => moveTo(active, true));
})();
