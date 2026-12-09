/* Camera QR scanner for the gate desk (uses jsQR). Falls back to manual entry. */
(function () {
  'use strict';
  var btn = document.getElementById('scan-btn');
  if (!btn) { return; }
  var wrap = document.getElementById('scanner-wrap'), video = document.getElementById('scan-video'),
      status = document.getElementById('scan-status'), stopBtn = document.getElementById('scan-stop'),
      canvas = document.createElement('canvas'), ctx = canvas.getContext('2d', { willReadFrequently: true }), stream = null, raf = 0;

  function stop() {
    if (raf) { cancelAnimationFrame(raf); raf = 0; }
    if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
    wrap.hidden = true;
  }
  function found(text) {
    stop();
    WP.toast('QR code read', 'success');
    document.getElementById('q').value = text;
    document.getElementById('lookup-form').submit();
  }
  function scan() {
    if (video.readyState === video.HAVE_ENOUGH_DATA) {
      canvas.width = video.videoWidth; canvas.height = video.videoHeight;
      ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
      var img = ctx.getImageData(0, 0, canvas.width, canvas.height);
      var code = window.jsQR ? jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' }) : null;
      if (code && code.data) { found(code.data); return; }
    }
    raf = requestAnimationFrame(scan);
  }
  btn.addEventListener('click', function () {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      WP.toast('Camera needs HTTPS or localhost. Type the Booking ID instead.', 'error'); return;
    }
    wrap.hidden = false; status.textContent = 'Starting camera…';
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false }).then(function (s) {
      stream = s; video.srcObject = s; video.play();
      status.textContent = 'Point the camera at the customer\'s QR code';
      raf = requestAnimationFrame(scan);
    }).catch(function () {
      wrap.hidden = true;
      WP.toast('Camera not available or permission denied. Type the Booking ID instead.', 'error');
    });
  });
  stopBtn.addEventListener('click', stop);
})();
