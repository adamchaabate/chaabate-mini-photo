/**
 * script.js — Logique de la page client (vanilla JS, aucune librairie).
 * - Liste des photos (sans aperçu) avec suppression
 * - Panier en direct (X × 2 DH)
 * - Validation nom / téléphone marocain
 * - Compression Canvas (1200px max, JPEG 0.8) puis envoi photo par photo
 */
(function () {
  'use strict';

  // Règles (doivent correspondre à config.php)
  const PRICE = 2;
  const MIN_PHOTOS = 5;
  const MAX_PHOTOS = 40;
  const MAX_SIZE = 10 * 1024 * 1024; // 10 Mo
  const MAX_DIMENSION = 1200;
  const JPEG_QUALITY = 0.8;
  const UPLOAD_URL = 'upload.php';

  // Éléments du DOM
  const form = document.getElementById('order-form');
  const nameInput = document.getElementById('name');
  const phoneInput = document.getElementById('phone');
  const fileInput = document.getElementById('photos');
  const selection = document.getElementById('selection');
  const fileList = document.getElementById('file-list');
  const clearAllBtn = document.getElementById('clear-all');
  const cartCount = document.getElementById('cart-count');
  const cartTotal = document.getElementById('cart-total');
  const cartHint = document.getElementById('cart-hint');
  const submitBtn = document.getElementById('submit-btn');
  const nameError = document.getElementById('name-error');
  const phoneError = document.getElementById('phone-error');
  const photosError = document.getElementById('photos-error');
  const formError = document.getElementById('form-error');
  const progress = document.getElementById('progress');
  const progressLabel = document.getElementById('progress-label');
  const progressTrack = document.getElementById('progress-track');
  const progressBar = document.getElementById('progress-bar');

  /** @type {{id:number, file:File}[]} */
  let selected = [];
  let nextId = 1;
  let isSending = false;

  /* ---------------- Utilitaires ---------------- */

  function formatSize(bytes) {
    if (bytes < 1024) return bytes + ' o';
    if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(0) + ' Ko';
    return (bytes / (1024 * 1024)).toFixed(1) + ' Mo';
  }

  /** Normalise +2126…, 002126…, 2126…, 06… → 06XXXXXXXX. Retourne null si invalide. */
  function normalizePhone(raw) {
    let p = String(raw).replace(/[\s.\-()]/g, '');
    if (p.startsWith('+212')) p = '0' + p.slice(4);
    else if (p.startsWith('00212')) p = '0' + p.slice(5);
    else if (p.startsWith('212') && p.length === 12) p = '0' + p.slice(3);
    return /^(06|07)[0-9]{8}$/.test(p) ? p : null;
  }

  function cleanName(raw) {
    return String(raw).replace(/\s+/g, ' ').trim();
  }

  function isImageFile(file) {
    return (file.type && file.type.startsWith('image/')) || /\.(jpe?g|png|webp|heic|heif|gif|bmp)$/i.test(file.name);
  }

  function setError(el, msg) {
    el.textContent = msg || '';
  }

  function showFormError(msg) {
    formError.textContent = msg;
    formError.hidden = !msg;
  }

  /* ---------------- Sélection des photos ---------------- */

  fileInput.addEventListener('change', function () {
    const files = Array.from(fileInput.files || []);
    const errors = [];
    let tooMany = 0;

    files.forEach(function (file) {
      if (!isImageFile(file)) {
        errors.push('« ' + file.name + ' » n\'est pas une image.');
        return;
      }
      if (file.size > MAX_SIZE) {
        errors.push('« ' + file.name + ' » dépasse 10 Mo (' + formatSize(file.size) + ').');
        return;
      }
      const duplicate = selected.some(function (s) {
        return s.file.name === file.name && s.file.size === file.size && s.file.lastModified === file.lastModified;
      });
      if (duplicate) return;
      if (selected.length >= MAX_PHOTOS) {
        tooMany++;
        return;
      }
      selected.push({ id: nextId++, file: file, previewUrl: URL.createObjectURL(file) });
    });

    if (tooMany > 0) {
      errors.push('Maximum ' + MAX_PHOTOS + ' photos par commande : ' + tooMany + ' photo(s) non ajoutée(s).');
    }

    setError(photosError, errors.join(' '));
    fileInput.value = ''; // permet de re-sélectionner les mêmes fichiers
    render();
  });

  fileList.addEventListener('click', function (e) {
    const btn = e.target.closest('[data-remove]');
    if (!btn || isSending) return;
    const id = Number(btn.getAttribute('data-remove'));
    const item = selected.find(function (s) { return s.id === id; });
    if (item && item.previewUrl) {
      URL.revokeObjectURL(item.previewUrl);
    }
    selected = selected.filter(function (s) { return s.id !== id; });
    setError(photosError, '');
    render();
  });

  clearAllBtn.addEventListener('click', function () {
    if (isSending) return;
    selected.forEach(function (s) {
      if (s.previewUrl) URL.revokeObjectURL(s.previewUrl);
    });
    selected = [];
    setError(photosError, '');
    render();
  });

  /** Met à jour la liste + le panier + l'état du bouton. */
  function render() {
    fileList.innerHTML = '';
    selected.forEach(function (s, i) {
      const li = document.createElement('li');
      li.className = 'file-item';

      const num = document.createElement('span');
      num.className = 'file-num';
      num.textContent = String(i + 1);

      const thumb = document.createElement('img');
      thumb.className = 'file-thumb';
      thumb.src = s.previewUrl;
      thumb.alt = s.file.name;
      thumb.loading = 'lazy';

      const info = document.createElement('div');
      info.className = 'file-info';

      const name = document.createElement('span');
      name.className = 'file-name';
      name.textContent = s.file.name;

      const size = document.createElement('span');
      size.className = 'file-size';
      size.textContent = formatSize(s.file.size);

      info.append(name, size);

      const remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'file-remove';
      remove.setAttribute('data-remove', String(s.id));
      remove.setAttribute('aria-label', 'Retirer ' + s.file.name);
      remove.textContent = '×';
      remove.disabled = isSending;

      li.append(num, thumb, info, remove);
      fileList.appendChild(li);
    });

    selection.hidden = selected.length === 0;

    const n = selected.length;
    cartCount.textContent = String(n);
    cartTotal.textContent = String(n * PRICE);

    let hint = '';
    if (n < MIN_PHOTOS) hint = 'Ajoutez au moins ' + MIN_PHOTOS + ' photos (encore ' + (MIN_PHOTOS - n) + ').';
    else if (n > MAX_PHOTOS) hint = 'Maximum ' + MAX_PHOTOS + ' photos. Retirez-en ' + (n - MAX_PHOTOS) + '.';
    else hint = 'Prêt à envoyer. Paiement à la livraison.';
    cartHint.textContent = hint;
    cartHint.classList.toggle('is-ok', n >= MIN_PHOTOS && n <= MAX_PHOTOS);

    submitBtn.disabled = isSending || n < MIN_PHOTOS || n > MAX_PHOTOS;
  }

  /* ---------------- Validation en direct ---------------- */

  nameInput.addEventListener('blur', function () {
    const len = cleanName(nameInput.value).length;
    setError(nameError, len && (len < 2 || len > 60) ? 'Le nom doit contenir entre 2 et 60 caractères.' : '');
  });

  phoneInput.addEventListener('blur', function () {
    const v = phoneInput.value.trim();
    if (!v) return setError(phoneError, '');
    const p = normalizePhone(v);
    if (p) {
      phoneInput.value = p;
      setError(phoneError, '');
    } else {
      setError(phoneError, 'Numéro invalide. Exemple : 0612345678 ou +212612345678.');
    }
  });

  /* ---------------- Compression Canvas ---------------- */

  function loadImage(file) {
    return new Promise(function (resolve, reject) {
      const url = URL.createObjectURL(file);
      const img = new Image();
      img.onload = function () { URL.revokeObjectURL(url); resolve(img); };
      img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('Impossible de lire « ' + file.name + ' ».')); };
      img.src = url;
    });
  }

  /** Redimensionne (1200px max) et convertit en JPEG 0.8. */
  async function compressImage(file) {
    const img = await loadImage(file);
    let w = img.naturalWidth;
    let h = img.naturalHeight;
    const scale = Math.min(1, MAX_DIMENSION / Math.max(w, h));
    w = Math.round(w * scale);
    h = Math.round(h * scale);

    const canvas = document.createElement('canvas');
    canvas.width = w;
    canvas.height = h;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#ffffff'; // fond blanc pour les PNG transparents
    ctx.fillRect(0, 0, w, h);
    ctx.drawImage(img, 0, 0, w, h);

    const blob = await new Promise(function (resolve) {
      canvas.toBlob(resolve, 'image/jpeg', JPEG_QUALITY);
    });
    canvas.width = canvas.height = 0; // libère la mémoire (mobiles)
    if (!blob) throw new Error('Compression impossible pour « ' + file.name + ' ».');
    return blob;
  }

  /* ---------------- Envoi ---------------- */

  async function post(fields, retries) {
    const fd = new FormData();
    Object.keys(fields).forEach(function (k) {
      const v = fields[k];
      if (Array.isArray(v)) fd.append(k, v[0], v[1]);
      else fd.append(k, v);
    });

    let lastErr;
    for (let attempt = 0; attempt <= (retries || 0); attempt++) {
      try {
        const res = await fetch(UPLOAD_URL, { method: 'POST', body: fd, credentials: 'same-origin' });
        let data;
        try { data = await res.json(); } catch (_) { throw new Error('Réponse invalide du serveur (code ' + res.status + ').'); }
        if (!data.ok) {
          const err = new Error(data.error || 'Erreur inconnue.');
          err.fatal = true; // erreur de validation : inutile de réessayer
          throw err;
        }
        return data;
      } catch (err) {
        lastErr = err;
        if (err.fatal) break;
        await new Promise(function (r) { setTimeout(r, 1000 * (attempt + 1)); });
      }
    }
    if (lastErr && !lastErr.fatal && lastErr.name === 'TypeError') {
      throw new Error("Échec de l'envoi. Vérifiez votre connexion internet et réessayez.");
    }
    throw lastErr;
  }

  function setProgress(label, ratio) {
    progressLabel.textContent = label;
    const pct = Math.round(ratio * 100);
    progressBar.style.width = pct + '%';
    progressTrack.setAttribute('aria-valuenow', String(pct));
  }

  function setSending(state) {
    isSending = state;
    nameInput.disabled = state;
    phoneInput.disabled = state;
    fileInput.disabled = state;
    clearAllBtn.disabled = state;
    progress.hidden = !state;
    submitBtn.classList.toggle('is-loading', state);
    submitBtn.textContent = state ? 'Envoi en cours…' : 'Envoyer la commande';
    render();
  }

  form.addEventListener('submit', async function (e) {
    e.preventDefault();
    if (isSending) return;
    showFormError('');

    // Validation finale côté client
    const name = cleanName(nameInput.value);
    const phone = normalizePhone(phoneInput.value);
    let valid = true;

    if (name.length < 2 || name.length > 60) {
      setError(nameError, 'Le nom doit contenir entre 2 et 60 caractères.');
      valid = false;
    } else setError(nameError, '');

    if (!phone) {
      setError(phoneError, 'Numéro invalide. Il doit commencer par 06 ou 07 (10 chiffres).');
      valid = false;
    } else {
      phoneInput.value = phone;
      setError(phoneError, '');
    }

    const n = selected.length;
    if (n < MIN_PHOTOS) { setError(photosError, 'Minimum ' + MIN_PHOTOS + ' photos par commande.'); valid = false; }
    if (n > MAX_PHOTOS) { setError(photosError, 'Maximum ' + MAX_PHOTOS + ' photos par commande.'); valid = false; }
    if (selected.some(function (s) { return s.file.size > MAX_SIZE; })) {
      setError(photosError, 'Une photo dépasse 10 Mo.'); valid = false;
    }

    if (!valid) {
      const firstErr = form.querySelector('.field-error:not(:empty)');
      if (firstErr) firstErr.scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }

    setSending(true);
    const files = selected.map(function (s) { return s.file; });
    const total = files.length;

    try {
      setProgress('Préparation de la commande…', 0);
      const start = await post({ action: 'start', name: name, phone: phone, count: String(total) }, 1);
      const token = start.token;

      for (let i = 0; i < total; i++) {
        setProgress('Compression ' + (i + 1) + '/' + total + '…', (i * 2) / (total * 2));
        const blob = await compressImage(files[i]);

        setProgress('Envoi ' + (i + 1) + '/' + total + '…', (i * 2 + 1) / (total * 2));
        await post({ action: 'photo', token: token, index: String(i + 1), photo: [blob, 'photo_' + (i + 1) + '.jpg'] }, 2);
      }

      setProgress('Finalisation…', 1);
      const done = await post({ action: 'finish', token: token }, 1);
      window.location.href = done.redirect || 'success.php';
    } catch (err) {
      setSending(false);
      showFormError(err && err.message ? err.message : "Échec de l'envoi. Réessayez.");
      formError.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
  });

  // Avertit si l'utilisateur quitte pendant l'envoi
  window.addEventListener('beforeunload', function (e) {
    if (isSending) { e.preventDefault(); e.returnValue = ''; }
  });

  render();
})();
