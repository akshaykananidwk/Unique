/* Krishna Print — public site JS: live price, proof approve/change, voice input */
(function () {
  'use strict';

  // Public site is order-only — no prices are shown to customers.

  // Scroll-reveal for premium sections (with a safety fallback so nothing stays hidden)
  var reveals = document.querySelectorAll('.reveal');
  if (reveals.length && 'IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); } });
    }, { threshold: 0.05, rootMargin: '0px 0px -40px 0px' });
    reveals.forEach(function (el) { io.observe(el); });
    // Fallback: reveal everything after 1.5s regardless (covers no-scroll / slow devices)
    setTimeout(function () { reveals.forEach(function (el) { el.classList.add('in'); }); }, 1500);
  } else {
    reveals.forEach(function (el) { el.classList.add('in'); });
  }

  // ---------------------------------------------------------------- OTP box autofocus
  const otp = document.getElementById('otpInput');
  if (otp) otp.focus();

  // ---------------------------------------------------------------- proof page
  const changeBtn = document.getElementById('btnRequestChange');
  const changeForm = document.getElementById('changeForm');
  if (changeBtn && changeForm) {
    changeBtn.addEventListener('click', () => {
      changeForm.classList.toggle('d-none');
      if (!changeForm.classList.contains('d-none')) {
        changeForm.querySelector('textarea').focus();
        changeForm.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    });
  }

  // Fullscreen image zoom
  document.querySelectorAll('.proof-image-wrap img').forEach(img => {
    img.addEventListener('click', () => {
      if (img.requestFullscreen) img.requestFullscreen();
      else if (img.webkitRequestFullscreen) img.webkitRequestFullscreen();
    });
  });

  // ---------------------------------------------------------------- voice input
  const micBtn = document.getElementById('micBtn');
  if (micBtn) {
    const textarea = document.getElementById('feedbackText');
    const langSelect = document.getElementById('speechLang');
    const voiceStatus = document.getElementById('voiceStatus');
    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;

    if (SpeechRecognition) {
      // Live transcription path
      let recognition = null;
      let listening = false;
      micBtn.addEventListener('click', () => {
        if (listening) { recognition && recognition.stop(); return; }
        recognition = new SpeechRecognition();
        recognition.lang = langSelect.value || 'gu-IN';
        recognition.continuous = true;
        recognition.interimResults = true;
        let finalSoFar = textarea.value ? textarea.value + ' ' : '';
        recognition.onresult = e => {
          let interim = '';
          for (let i = e.resultIndex; i < e.results.length; i++) {
            if (e.results[i].isFinal) finalSoFar += e.results[i][0].transcript + ' ';
            else interim += e.results[i][0].transcript;
          }
          textarea.value = (finalSoFar + interim).trim();
        };
        recognition.onstart = () => { listening = true; micBtn.classList.add('recording'); voiceStatus.textContent = 'Listening… tap again to stop'; };
        recognition.onend = () => { listening = false; micBtn.classList.remove('recording'); voiceStatus.textContent = ''; };
        recognition.onerror = ev => {
          listening = false; micBtn.classList.remove('recording');
          voiceStatus.textContent = ev.error === 'not-allowed' ? 'Microphone permission denied' : 'Speech error — you can type instead';
        };
        recognition.start();
      });
    } else if (navigator.mediaDevices && window.MediaRecorder) {
      // Fallback: record an audio note (iPhone Safari path)
      let recorder = null;
      let chunks = [];
      voiceStatus.textContent = 'Voice typing not supported — tap the mic to record a voice note instead.';
      micBtn.addEventListener('click', async () => {
        if (recorder && recorder.state === 'recording') { recorder.stop(); return; }
        try {
          const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
          const mime = MediaRecorder.isTypeSupported('audio/webm') ? 'audio/webm'
            : (MediaRecorder.isTypeSupported('audio/mp4') ? 'audio/mp4' : '');
          recorder = new MediaRecorder(stream, mime ? { mimeType: mime } : undefined);
          chunks = [];
          recorder.ondataavailable = e => chunks.push(e.data);
          recorder.onstop = () => {
            stream.getTracks().forEach(t => t.stop());
            const blob = new Blob(chunks, { type: recorder.mimeType || 'audio/webm' });
            const ext = (recorder.mimeType || '').includes('mp4') ? 'm4a' : 'webm';
            const file = new File([blob], 'voice-note.' + ext, { type: blob.type });
            const dt = new DataTransfer();
            dt.items.add(file);
            document.getElementById('voiceFile').files = dt.files;
            micBtn.classList.remove('recording');
            voiceStatus.innerHTML = '✅ Voice note recorded (' + Math.round(blob.size / 1024) + ' KB). ' +
              '<audio controls src="' + URL.createObjectURL(blob) + '" style="height:30px;vertical-align:middle"></audio>';
          };
          recorder.start();
          micBtn.classList.add('recording');
          voiceStatus.textContent = 'Recording… tap again to stop';
        } catch (err) {
          voiceStatus.textContent = 'Microphone not available — please type your changes.';
        }
      });
    } else {
      micBtn.style.display = 'none';
      voiceStatus.textContent = 'Voice input not supported on this browser — please type your changes.';
    }
  }
})();

/* ------------------------------------------------------------------ cookie consent
   The choice is saved on the server so the analytics tag can be left off the page
   entirely for someone who declined — hiding a tag that has already loaded would be
   no consent at all. */
(function () {
  var bar = document.getElementById('kpConsent');
  if (!bar) return;
  bar.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-consent]');
    if (!btn) return;
    var choice = btn.getAttribute('data-consent');
    bar.remove();
    fetch((window.KP && window.KP.base ? window.KP.base : '') + '/consent', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'choice=' + encodeURIComponent(choice) +
            '&_csrf=' + encodeURIComponent((window.KP && window.KP.csrf) || '')
    }).then(function () {
      // Accepting has to load the tag, which only a fresh page can do.
      if (choice === 'accepted') location.reload();
    });
  });
})();

/* ------------------------------------------------------------------ form validation
   The server is the gate — nothing here can be trusted, and every one of these rules is
   enforced again in PHP. This exists so somebody who mistypes a mobile number finds out
   while they are still looking at the field, instead of after a page reload that has
   thrown away what they typed.

   The phone rule mirrors local_phone() in app/helpers.php exactly. If that changes, this
   changes with it: two rules that disagree is worse than one rule on the server alone,
   because the browser would reject a number the shop can actually use. */
(function () {
  var CC = (window.KP && window.KP.countryCode) || '91';

  /** The same normalisation local_phone() does. Returns 10 digits, or null. */
  function localPhone(raw) {
    var digits = String(raw || '').replace(/[^0-9]/g, '');
    if (!digits) return null;
    digits = digits.replace(/^0+/, '');
    if (digits.indexOf(CC) === 0 && digits.length === CC.length + 10) {
      digits = digits.slice(CC.length);
    }
    return digits.length === 10 ? digits : null;
  }

  function setError(field, message) {
    field.classList.toggle('is-invalid', !!message);
    var box = field.parentNode.querySelector('.invalid-feedback');
    if (!box) {
      box = document.createElement('div');
      box.className = 'invalid-feedback';
      field.parentNode.appendChild(box);
    }
    box.textContent = message || '';
  }

  function checkField(field) {
    var label = (field.getAttribute('data-label') || field.getAttribute('placeholder') || 'This').trim();
    var value = (field.value || '').trim();

    if (field.hasAttribute('required') && value === '') {
      setError(field, 'Please fill in ' + label.toLowerCase().replace(/\s*\*$/, '') + '.');
      return false;
    }
    if (value !== '' && field.type === 'tel') {
      if (!localPhone(value)) {
        setError(field, 'That does not look like a 10-digit mobile number.');
        return false;
      }
    }
    if (value !== '' && field.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(value)) {
      setError(field, 'That email address is not complete.');
      return false;
    }
    if (value !== '' && field.type === 'number') {
      var n = parseFloat(value);
      var min = field.getAttribute('min'), max = field.getAttribute('max');
      if (isNaN(n)) { setError(field, 'Please enter a number.'); return false; }
      if (min !== null && n < parseFloat(min)) { setError(field, 'The smallest we can do is ' + min + '.'); return false; }
      if (max !== null && n > parseFloat(max)) { setError(field, 'The most we can take here is ' + max + '.'); return false; }
    }
    setError(field, '');
    return true;
  }

  document.querySelectorAll('form').forEach(function (form) {
    if (form.hasAttribute('data-no-validate')) return;
    var fields = form.querySelectorAll('input:not([type=hidden]):not([type=file]), textarea, select');
    if (!fields.length) return;

    // Our messages, not the browser's — so they are in the same words as the rest of
    // the page, and so every field that is wrong is marked at once rather than one by one.
    form.setAttribute('novalidate', 'novalidate');

    fields.forEach(function (f) {
      // Re-check as they correct it, but never scold them mid-word on a first attempt.
      f.addEventListener('blur', function () { if (f.value.trim() !== '') checkField(f); });
      f.addEventListener('input', function () { if (f.classList.contains('is-invalid')) checkField(f); });
    });

    form.addEventListener('submit', function (e) {
      var bad = null;
      fields.forEach(function (f) {
        if (f.closest('.kp-hp')) return;            // the honeypot is never validated
        if (f.disabled || f.offsetParent === null) return;  // hidden by a tab or a toggle
        if (!checkField(f) && !bad) bad = f;
      });
      if (bad) {
        e.preventDefault();
        bad.focus();
        bad.scrollIntoView({ block: 'center', behavior: 'smooth' });
      }
    });
  });
})();
