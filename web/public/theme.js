/* Apply dark mode before first paint (no flash). A file, not an inline script, so the content security policy can forbid inline scripts (SEC-3). */
try {
  var m = localStorage.getItem('sw-theme');
  if (m === 'dark' || (!m && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark');
} catch (e) {}
