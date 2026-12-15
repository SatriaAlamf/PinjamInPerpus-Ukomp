<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Verifikasi Keamanan</title>
  <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit" async defer></script>
  <style>
    :root { color-scheme: light dark; }
    html, body {
      margin: 0;
      min-height: 100%;
      background: transparent;
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
    }
    body {
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 8px;
      box-sizing: border-box;
    }
    #widget { display: flex; justify-content: center; }
    #fallback { display: none; text-align: center; max-width: 320px; }
    #fallback p { margin: 0 0 12px; font-size: 14px; line-height: 1.5; }
    button {
      font: inherit;
      padding: 10px 18px;
      border-radius: 8px;
      border: 1px solid #d1d5db;
      background: #fff;
      color: #111827;
      cursor: pointer;
    }
    button:active { transform: scale(0.98); }
  </style>
</head>
<body>
  <div id="widget"></div>
  <div id="fallback">
    <p id="fallback-text">Verifikasi keamanan tidak dapat dimuat.</p>
    <button type="button" onclick="retry()">Coba lagi</button>
  </div>

  <script>
    /*
     * Halaman host untuk WebView Android.
     *
     * Halaman ini SENGAJA tidak memuat data pengguna apa pun: tidak ada email,
     * nama, NIK, maupun token sesi. Yang ada hanya sitekey dan nama aksi.
     *
     * Komunikasi ke Kotlin dibatasi pada dua method jembatan:
     *   window.TurnstileAndroid.onSuccess(token)
     *   window.TurnstileAndroid.onError(code)
     */
    var SITEKEY  = @json(config('services.turnstile.sitekey'));
    var ACTION   = @json($action ?? 'register');
    var widgetId = null;
    var attempts = 0;

    function bridge() {
      var b = window.TurnstileAndroid;
      if (!b) return null;
      if (typeof b.onSuccess !== 'function') return null;
      return b;
    }

    function notifyError(code) {
      var b = bridge();
      if (b && typeof b.onError === 'function') {
        b.onError(String(code));
      }
    }

    function showFallback(message) {
      var w = document.getElementById('widget');
      var f = document.getElementById('fallback');
      if (w) w.style.display = 'none';
      if (f) f.style.display = 'block';
      var t = document.getElementById('fallback-text');
      if (t) t.textContent = message;
    }

    function render() {
      if (typeof turnstile === 'undefined') {
        attempts++;
        if (attempts > 20) {
          showFallback('Koneksi lambat. Periksa internet Anda lalu coba lagi.');
          notifyError('network_error');
          return;
        }
        setTimeout(render, 300);
        return;
      }

      if (!SITEKEY) {
        showFallback('Verifikasi keamanan belum dikonfigurasi.');
        notifyError('missing_sitekey');
        return;
      }

      try {
        widgetId = turnstile.render('#widget', {
          sitekey: SITEKEY,
          action: ACTION,
          theme: 'auto',
          language: 'id',
          callback: function (token) {
            var b = bridge();
            if (b) b.onSuccess(token);
          },
          'error-callback': function (code) {
            notifyError(code || 'widget_error');
          },
          'expired-callback': function () {
            notifyError('expired');
          },
          'timeout-callback': function () {
            notifyError('timeout');
          }
        });
      } catch (e) {
        showFallback('Verifikasi keamanan gagal dimuat.');
        notifyError('render_failed');
      }
    }

    function retry() {
      var w = document.getElementById('widget');
      var f = document.getElementById('fallback');
      if (f) f.style.display = 'none';
      if (w) w.style.display = 'flex';

      if (widgetId !== null && typeof turnstile !== 'undefined') {
        try { turnstile.reset(widgetId); return; } catch (e) { /* render ulang */ }
      }
      attempts = 0;
      render();
    }

    window.addEventListener('load', render);
  </script>
</body>
</html>
