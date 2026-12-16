// Kept tiny on purpose. Loaded from 'self' so it works with the strict CSP.

// Progress bars: width comes from data-pct (inline style attributes are blocked by CSP).
document.querySelectorAll('.bar[data-pct]').forEach((bar) => {
  const pct = Math.max(0, Math.min(100, parseFloat(bar.dataset.pct) || 0));
  const fill = bar.querySelector('span');
  if (fill) fill.style.width = pct + '%';
});

// Confirm dialogs for destructive actions: <form data-confirm="...">
// Shown with SweetAlert2 (vendor/sweetalert2.all.min.js). Falls back to window.confirm if it failed to load.
document.addEventListener('submit', (event) => {
  const form = event.target;
  const message = form.dataset.confirm;
  if (!message || form.dataset.confirmed === '1') return;
  event.preventDefault();
  if (!window.Swal) {
    if (window.confirm(message)) { form.dataset.confirmed = '1'; form.submit(); }
    return;
  }
  Swal.fire({
    title: 'Pastikan dahulu',
    text: message,
    icon: 'question',
    showCancelButton: true,
    confirmButtonText: 'Ya, teruskan',
    cancelButtonText: 'Batal',
    confirmButtonColor: '#2f5bea',
    cancelButtonColor: '#6b7385',
    reverseButtons: true,
    focusCancel: true,
  }).then((result) => {
    if (result.isConfirmed) {
      form.dataset.confirmed = '1';
      form.submit();
    }
  });
});

// Flash messages from the server (see views/layout.php) as SweetAlert popups.
(function showFlashes() {
  const holder = document.getElementById('flash-data');
  if (!holder || !window.Swal) return;
  let flashes = [];
  try { flashes = JSON.parse(holder.dataset.flashes || '[]'); } catch (_) { return; }

  const titles = { success: 'Berjaya', error: 'Ralat', warn: 'Amaran' };
  const icons = { success: 'success', error: 'error', warn: 'warning' };
  const buttonColor = '#2f5bea';

  // Password popup: shown once, with a copy button. Built with DOM nodes (no innerHTML).
  function secretNode(secret) {
    const wrap = document.createElement('div');
    wrap.className = 'swal-secret';
    const label = document.createElement('div');
    label.className = 'swal-secret-label';
    label.textContent = 'Kata laluan';
    const row = document.createElement('div');
    row.className = 'swal-secret-row';
    const code = document.createElement('code');
    code.textContent = secret;
    const copy = document.createElement('button');
    copy.type = 'button';
    copy.className = 'swal2-styled swal-copy';
    copy.textContent = 'Salin';
    copy.addEventListener('click', async () => {
      try {
        await navigator.clipboard.writeText(secret);
        copy.textContent = 'Disalin ✓';
      } catch (_) {
        // Clipboard blocked: select the text so the user can copy manually.
        const range = document.createRange();
        range.selectNodeContents(code);
        const sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(range);
        copy.textContent = 'Pilih & salin manual';
      }
    });
    const hint = document.createElement('small');
    hint.className = 'swal-secret-hint';
    hint.textContent = 'Salin sekarang — ia tidak akan dipaparkan lagi.';
    row.append(code, copy);
    wrap.append(label, row, hint);
    return wrap;
  }

  async function show(f) {
    if (f.secret) {
      const body = document.createElement('div');
      const msg = document.createElement('p');
      msg.textContent = f.message;
      body.append(msg, secretNode(f.secret));
      await Swal.fire({
        icon: 'success',
        title: titles.success,
        html: body,
        confirmButtonText: 'Saya sudah salin',
        confirmButtonColor: buttonColor,
        allowOutsideClick: false,
        allowEscapeKey: false,
      });
      return;
    }
    if (f.type === 'success') {
      // Non-blocking toast for routine success.
      Swal.fire({
        toast: true,
        position: 'top-end',
        icon: 'success',
        title: f.message,
        showConfirmButton: false,
        timer: 3800,
        timerProgressBar: true,
      });
      return;
    }
    await Swal.fire({
      icon: icons[f.type] || 'info',
      title: titles[f.type] || 'Makluman',
      text: f.message,
      confirmButtonText: 'OK',
      confirmButtonColor: buttonColor,
    });
  }

  // One popup after another, so a success and a warning never overlap.
  flashes.reduce((chain, f) => chain.then(() => show(f)), Promise.resolve());
})();

// Live filter for tables: <input data-filter="#table-id">
document.querySelectorAll('input[data-filter]').forEach((input) => {
  const table = document.querySelector(input.dataset.filter);
  if (!table) return;
  input.addEventListener('input', () => {
    const q = input.value.trim().toLowerCase();
    table.querySelectorAll('tbody tr').forEach((row) => {
      row.hidden = q !== '' && !row.cells[0].textContent.toLowerCase().includes(q);
    });
  });
});
