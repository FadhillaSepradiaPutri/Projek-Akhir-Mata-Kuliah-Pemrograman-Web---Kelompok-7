document.addEventListener('DOMContentLoaded', function () {
  const layout = document.querySelector('.app-layout');
  const toggleBtn = document.getElementById('sidebarToggle');

  if (!layout || !toggleBtn) return;

  const STORAGE_KEY = 'cleanpick_sidebar_collapsed';

  function applyState(collapsed) {
    if (collapsed) {
      layout.classList.add('sidebar-collapsed');
      toggleBtn.setAttribute('title', 'Buka menu');
      toggleBtn.setAttribute('aria-label', 'Buka menu');
      toggleBtn.innerHTML = '&raquo;';
    } else {
      layout.classList.remove('sidebar-collapsed');
      toggleBtn.setAttribute('title', 'Tutup menu');
      toggleBtn.setAttribute('aria-label', 'Tutup menu');
      toggleBtn.innerHTML = '&laquo;';
    }
  }

  // Ambil status tersimpan dari localStorage
  const savedCollapsed = localStorage.getItem(STORAGE_KEY) === '1';
  applyState(savedCollapsed);

  // Toggle buka/tutup saat tombol diklik
  toggleBtn.addEventListener('click', function () {
    const isCollapsed = layout.classList.contains('sidebar-collapsed');
    const nextState = !isCollapsed;
    localStorage.setItem(STORAGE_KEY, nextState ? '1' : '0');
    applyState(nextState);
  });
});