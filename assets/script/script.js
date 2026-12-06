document.addEventListener('DOMContentLoaded', () => {
  const sidebar = document.getElementById('sidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  const toggleBtn = document.getElementById('menuToggle');
  const profileBtn = document.getElementById('profileTrigger');
  const dropdown = document.getElementById('accountDropdown');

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