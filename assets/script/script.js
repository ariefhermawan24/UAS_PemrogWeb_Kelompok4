document.addEventListener('DOMContentLoaded', () => {
  const sidebar = document.getElementById('sidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  const toggleBtn = document.getElementById('menuToggle');
  const profileBtn = document.getElementById('profileTrigger');
  const dropdown = document.getElementById('accountDropdown');
  const themeToggle = document.getElementById('themeToggle');
  const themeIcon = document.getElementById('themeIcon');
  const htmlEl = document.documentElement;

  // --- 1. PENGATURAN TEMA (DARK / LIGHT) ---
  const applyTheme = (theme) => {
    if (theme === 'light') {
      htmlEl.setAttribute('data-theme', 'light');
      if (themeIcon) themeIcon.className = 'fa-solid fa-moon';
    } else {
      htmlEl.removeAttribute('data-theme');
      if (themeIcon) themeIcon.className = 'fa-solid fa-sun';
    }
    localStorage.setItem('app-theme', theme);
  };

  // Sinkronkan ikon saat halaman selesai dimuat
  const savedTheme = localStorage.getItem('app-theme') || 'dark';
  applyTheme(savedTheme);

  if (themeToggle) {
    themeToggle.addEventListener('click', () => {
      const currentTheme = htmlEl.getAttribute('data-theme');
      applyTheme(currentTheme === 'light' ? 'dark' : 'light');
    });
  }

  // --- 2. SIDEBAR ---
  if (sidebar && backdrop && toggleBtn) {
    const setSidebarState = (isOpen) => {
      sidebar.classList.toggle('open', isOpen);
      backdrop.classList.toggle('show', isOpen);
    };

    toggleBtn.addEventListener('click', () => {
      setSidebarState(!sidebar.classList.contains('open'));
    });

    backdrop.addEventListener('click', () => {
      setSidebarState(false);
    });

    window.addEventListener('resize', () => {
      if (window.innerWidth >= 992) {
        setSidebarState(false);
      }
    });
  }

  // --- 3. ACCOUNT DROPDOWN ---
  if (profileBtn && dropdown) {
    profileBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      dropdown.classList.toggle('open');
    });

    document.addEventListener('click', (e) => {
      if (!dropdown.contains(e.target) && !profileBtn.contains(e.target)) {
        dropdown.classList.remove('open');
      }
    });
  }
});