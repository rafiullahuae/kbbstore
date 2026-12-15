{{-- Prices Updates → Email reports: this row's sidebar registration, one per file so
     AdminSidebarIsCompleteAtBuildTest can read it. AdminNav already draws the
     row server-side, so this call is a no-op that returns it; the screen itself
     is drawn by prices-updates-screen. --}}
<script>
(function () {
  if (typeof window.kbbAddNavEntry === 'function') window.kbbAddNavEntry({ screen: 'prices-email', label: 'Email reports', icon: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>', group: 'Prices Updates', after: ['prices-list'] });
})();
</script>
