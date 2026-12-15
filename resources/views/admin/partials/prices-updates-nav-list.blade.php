{{-- Prices Updates → Supplier prices: this row's sidebar registration, one per file so
     AdminSidebarIsCompleteAtBuildTest can read it. AdminNav already draws the
     row server-side, so this call is a no-op that returns it; the screen itself
     is drawn by prices-updates-screen. --}}
<script>
(function () {
  if (typeof window.kbbAddNavEntry === 'function') window.kbbAddNavEntry({ screen: 'prices-list', label: 'Supplier prices', icon: '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/>', group: 'Prices Updates', after: ['prices-overview'] });
})();
</script>
