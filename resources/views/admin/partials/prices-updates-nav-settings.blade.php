{{-- Prices Updates → Settings: this row's sidebar registration, one per file so
     AdminSidebarIsCompleteAtBuildTest can read it. AdminNav already draws the
     row server-side, so this call is a no-op that returns it; the screen itself
     is drawn by prices-updates-screen. --}}
<script>
(function () {
  if (typeof window.kbbAddNavEntry === 'function') window.kbbAddNavEntry({ screen: 'prices-settings', label: 'Settings', icon: '<circle cx="12" cy="12" r="3"/>', group: 'Prices Updates', after: ['prices-email'] });
})();
</script>
