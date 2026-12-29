/**
 * YemekKart - Ortak Arayüz Etkileşimleri
 */

(function () {
  const sidebar = document.getElementById('sidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  const menuToggle = document.getElementById('menuToggle');
  const sidebarClose = document.getElementById('sidebarClose');

  function openSidebar() {
    if (!sidebar) return;
    sidebar.classList.add('open');
    if (backdrop) backdrop.classList.add('open');
    document.body.style.overflow = 'hidden';
  }

  function closeSidebar() {
    if (!sidebar) return;
    sidebar.classList.remove('open');
    if (backdrop) backdrop.classList.remove('open');
    document.body.style.overflow = '';
  }

  if (menuToggle) menuToggle.addEventListener('click', openSidebar);
  if (sidebarClose) sidebarClose.addEventListener('click', closeSidebar);
  if (backdrop) backdrop.addEventListener('click', closeSidebar);

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      closeSidebar();
      document.querySelectorAll('.modal-overlay.open').forEach(function (m) {
        m.classList.remove('open');
      });
    }
  });

  // Web Audio API ile sesli geri bildirim (internetsiz çalışır)
  window.YemekAudio = {
    ctx: null,
    getCtx: function () {
      if (!this.ctx) {
        const AC = window.AudioContext || window.webkitAudioContext;
        if (AC) this.ctx = new AC();
      }
      if (this.ctx && this.ctx.state === 'suspended') {
        this.ctx.resume().catch(function () {});
      }
      return this.ctx;
    },
    tone: function (freq, duration, type, startOffset) {
      const ctx = this.getCtx();
      if (!ctx) return;
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.type = type || 'sine';
      osc.frequency.value = freq;
      gain.gain.setValueAtTime(0.0001, ctx.currentTime + (startOffset || 0));
      gain.gain.exponentialRampToValueAtTime(0.18, ctx.currentTime + (startOffset || 0) + 0.015);
      gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + (startOffset || 0) + duration);
      osc.connect(gain);
      gain.connect(ctx.destination);
      osc.start(ctx.currentTime + (startOffset || 0));
      osc.stop(ctx.currentTime + (startOffset || 0) + duration + 0.02);
    },
    success: function () {
      this.tone(880, 0.11, 'sine', 0);
      this.tone(1174.66, 0.16, 'sine', 0.09);
    },
    warning: function () {
      this.tone(520, 0.14, 'triangle', 0);
      this.tone(420, 0.18, 'triangle', 0.16);
    },
    error: function () {
      this.tone(260, 0.18, 'sawtooth', 0);
      this.tone(190, 0.28, 'sawtooth', 0.18);
    }
  };

  // Toast bildirim
  window.showToast = function (msg, type) {
    let wrap = document.querySelector('.toast-container');
    if (!wrap) {
      wrap = document.createElement('div');
      wrap.className = 'toast-container';
      document.body.appendChild(wrap);
    }
    const el = document.createElement('div');
    el.className = 'toast ' + (type || '');
    el.textContent = msg;
    wrap.appendChild(el);
    setTimeout(function () {
      el.style.opacity = '0';
      el.style.transition = 'opacity 0.25s ease';
      setTimeout(function () { el.remove(); }, 280);
    }, 3200);
  };

  // Modal yardımcıları
  window.openModal = function (id) {
    const el = document.getElementById(id);
    if (el) el.classList.add('open');
  };
  window.closeModal = function (id) {
    const el = document.getElementById(id);
    if (el) el.classList.remove('open');
  };
  document.querySelectorAll('.modal-overlay').forEach(function (overlay) {
    overlay.addEventListener('click', function (e) {
      if (e.target === overlay) overlay.classList.remove('open');
    });
  });
})();
