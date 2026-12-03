/* assets/js/app.js
 * Wspólny JS: token CSRF do AJAX + drobne helpery.
 * Moduły (toggle checklisty, upload zdjęć) dojdą w kolejnych etapach.
 */
'use strict';

/** Token CSRF z <meta> — dołączany do każdego żądania AJAX. */
const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.content || '';

/** Ikona „zamknij/usuń" — ta sama ścieżka co icon('x') w PHP. */
const ICON_X = '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>';

/** Wrapper na fetch POST z tokenem CSRF i obsługą JSON. */
async function apiPost(url, body) {
  const opts = {
    method: 'POST',
    headers: { 'X-CSRF-Token': CSRF_TOKEN },
    body: body,
  };
  // Jeśli body to zwykły obiekt (nie FormData) — wyślij jako form-urlencoded.
  if (body && !(body instanceof FormData)) {
    opts.headers['Content-Type'] = 'application/x-www-form-urlencoded';
    opts.body = new URLSearchParams(body).toString();
  }
  const res = await fetch(url, opts);
  let data = {};
  try { data = await res.json(); } catch (_) { /* brak JSON */ }
  return { ok: res.ok && data.ok !== false, status: res.status, data };
}

/* ------------------------------------------------------------------ */
/*  Checklista pomysłów — odznaczanie przez AJAX                      */
/* ------------------------------------------------------------------ */
document.addEventListener('change', async (ev) => {
  const cb = ev.target.closest?.('.js-toggle-idea');
  if (!cb) return;

  const id = cb.dataset.id;
  const item = cb.closest('.idea-item');
  cb.disabled = true;

  const { ok, data } = await apiPost('api/toggle_idea.php', { id });

  if (ok) {
    const done = data.is_done === 1;
    cb.checked = done;
    item?.classList.toggle('is-done', done);
    // Delikatny efekt „przesunięcia" — po zmianie warto odświeżyć podział list.
    // Dla prostoty przeładowujemy dopiero gdy pozycja zmienia sekcję.
    setTimeout(() => window.location.reload(), 250);
  } else {
    cb.checked = !cb.checked; // cofnij optymistyczną zmianę
    alert('Nie udało się zapisać zmiany. Spróbuj ponownie.');
  }
  cb.disabled = false;
});

/* Menu konta (<details>) zamyka się po stuknięciu poza nim. */
document.addEventListener('click', (ev) => {
  const menu = document.querySelector('.usermenu[open]');
  if (menu && !menu.contains(ev.target)) menu.open = false;
});

/* ------------------------------------------------------------------ */
/*  Potwierdzenie przed wysłaniem formularza (np. usuwanie)           */
/* ------------------------------------------------------------------ */
document.addEventListener('submit', (ev) => {
  const form = ev.target.closest?.('.js-confirm');
  if (!form) return;
  const msg = form.dataset.confirm || 'Na pewno?';
  if (!window.confirm(msg)) {
    ev.preventDefault();
  }
});

/* ------------------------------------------------------------------ */
/*  Upload zdjęć (AJAX) na date_detail.php                            */
/* ------------------------------------------------------------------ */
(function initUploader() {
  const form = document.getElementById('uploadForm');
  if (!form) return;

  const input   = document.getElementById('photoInput');
  const drop    = document.getElementById('uploadDrop');
  const status  = document.getElementById('uploadStatus');
  const gallery = document.getElementById('gallery');
  const empty   = document.getElementById('galleryEmpty');
  const counter = document.getElementById('photoCount');
  const dateId  = form.dataset.dateId;

  const showStatus = (msg, type = '') => {
    status.textContent = msg;
    status.className = 'uploader__status' + (type ? ' is-' + type : '');
    status.hidden = false;
  };

  input.addEventListener('change', () => uploadFiles(input.files));

  // Przeciąganie plików na obszar.
  ['dragover', 'dragenter'].forEach(ev =>
    drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('is-over'); }));
  ['dragleave', 'drop'].forEach(ev =>
    drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('is-over'); }));
  drop.addEventListener('drop', e => {
    if (e.dataTransfer?.files?.length) uploadFiles(e.dataTransfer.files);
  });

  async function uploadFiles(fileList) {
    if (!fileList || fileList.length === 0) return;

    drop.classList.add('is-loading');
    showStatus(`Wysyłam ${fileList.length} zdjęć…`);

    const fd = new FormData();
    fd.append('date_id', dateId);
    for (const f of fileList) fd.append('photos[]', await shrinkImage(f));

    const { ok, data } = await apiPost('api/upload_photo.php', fd);
    drop.classList.remove('is-loading');

    if (ok && data.uploaded?.length) {
      data.uploaded.forEach(addPhotoToGallery);
      empty.hidden = true;
      counter.textContent = gallery.querySelectorAll('.gallery__item').length;
      const extra = data.errors?.length ? ` (${data.errors.length} pominięto)` : '';
      showStatus(`Dodano ${data.uploaded.length} zdjęć.${extra}`, 'ok');
    } else {
      showStatus(data.error || 'Nie udało się dodać zdjęć.', 'error');
    }
    input.value = ''; // reset, by ten sam plik dało się dodać ponownie
  }

  function addPhotoToGallery({ id, filepath }) {
    const isFirst = gallery.querySelectorAll('.gallery__item').length === 0;
    const div = document.createElement('div');
    div.className = 'gallery__item' + (isFirst ? ' is-main' : '');
    div.dataset.photoId = id;

    const mainCtrl = isFirst
      ? `<span class="gallery__main-badge">Główne</span>`
      : `<form method="post" class="gallery__setmain">` +
        `<input type="hidden" name="csrf_token" value="${CSRF_TOKEN}">` +
        `<input type="hidden" name="action" value="set_main">` +
        `<input type="hidden" name="photo_id" value="${id}">` +
        `<button type="submit" class="gallery__setmain-btn">Ustaw jako główne</button></form>`;

    div.innerHTML =
      `<a class="js-lightbox" href="${filepath}">` +
      `<img src="${filepath}" alt="Zdjęcie z randki" loading="lazy"></a>` +
      mainCtrl +
      `<form method="post" class="gallery__del js-confirm" data-confirm="Usunąć to zdjęcie?">` +
      `<input type="hidden" name="csrf_token" value="${CSRF_TOKEN}">` +
      `<input type="hidden" name="action" value="delete_photo">` +
      `<input type="hidden" name="photo_id" value="${id}">` +
      `<button type="submit" class="gallery__del-btn" aria-label="Usuń zdjęcie">${ICON_X}</button></form>`;
    gallery.appendChild(div);
  }
})();

/* ------------------------------------------------------------------ */
/*  Kalendarz randek — klik w dzień pokazuje listę randek             */
/* ------------------------------------------------------------------ */
(function initCalendar() {
  const grid = document.querySelector('.cal__grid');
  if (!grid) return;

  const dataEl   = document.getElementById('calData');
  const panel    = document.getElementById('dayPanel');
  const titleEl  = document.getElementById('dayPanelTitle');
  const listEl   = document.getElementById('dayPanelList');
  const addBtn   = document.getElementById('dayPanelAdd');
  const heartTpl = document.getElementById('heartIconTpl');
  const chevTpl  = document.getElementById('chevIconTpl');

  let byDay = {};
  try { byDay = JSON.parse(dataEl.textContent || '{}'); } catch (_) {}

  const MONTHS = ['stycznia','lutego','marca','kwietnia','maja','czerwca',
    'lipca','sierpnia','września','października','listopada','grudnia'];

  const DAYS = ['Niedziela','Poniedziałek','Wtorek','Środa','Czwartek','Piątek','Sobota'];

  const fmtDayTitle = (iso) => {
    const [y, m, d] = iso.split('-').map(Number);
    const wd = DAYS[new Date(y, m - 1, d).getDay()];
    return `${wd}, ${d} ${MONTHS[m - 1]}` + (y !== new Date().getFullYear() ? ` ${y}` : '');
  };

  const heartMarkup = heartTpl ? heartTpl.innerHTML : '';
  const chevMarkup  = chevTpl ? chevTpl.innerHTML : '';

  grid.addEventListener('click', (ev) => {
    const cell = ev.target.closest('.cal__day');
    if (!cell || cell.classList.contains('is-out')) return;

    grid.querySelectorAll('.cal__day.is-selected')
        .forEach(c => c.classList.remove('is-selected'));
    cell.classList.add('is-selected');

    const iso = cell.dataset.date;
    const items = byDay[iso] || [];

    titleEl.textContent = fmtDayTitle(iso);
    addBtn.href = 'date_add.php?date=' + encodeURIComponent(iso);
    listEl.innerHTML = '';

    if (items.length === 0) {
      listEl.innerHTML = '<p class="muted">Brak randek tego dnia.</p>';
    } else {
      items.forEach((it) => {
        const a = document.createElement('a');
        a.className = 'date-row';
        a.href = 'date_detail.php?id=' + it.id;

        const icon = it.photo
          ? `<span class="date-icon"><img src="${it.photo}" alt=""></span>`
          : `<span class="date-icon date-icon--heart">${heartMarkup}</span>`;

        a.innerHTML =
          icon +
          `<span class="date-row__body">` +
          `<span class="date-row__title">${escapeHtml(it.title)}</span>` +
          `<span class="date-row__time">${escapeHtml(it.time)}${it.place ? ' · ' + escapeHtml(it.place) : ''}</span></span>` +
          `<span class="date-row__chev">${chevMarkup}</span>`;
        listEl.appendChild(a);
      });
    }

    panel.hidden = false;
    panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  });

  // Auto-otwórz dzisiejszy dzień, jeśli ma randki.
  const todayCell = grid.querySelector('.cal__day.is-today.has-date');
  if (todayCell) todayCell.click();

  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, c =>
      ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }
})();

/* ------------------------------------------------------------------ */
/*  Licznik zdjęć wybranych w kreatorze randki                        */
/* ------------------------------------------------------------------ */
(function initAddPhotosCounter() {
  const input = document.getElementById('addPhotos');
  const text  = document.getElementById('addPhotosText');
  if (!input || !text) return;
  const base = text.textContent;
  input.addEventListener('change', async () => {
    const files = [...(input.files || [])];
    if (files.length === 0) { text.textContent = base; return; }
    text.textContent = 'Przygotowuję zdjęcia…';
    try {
      const dt = new DataTransfer();
      for (const f of files) dt.items.add(await shrinkImage(f));
      input.files = dt.files; // formularz wyśle już zmniejszone pliki
    } catch (_) { /* starsza przeglądarka — wyślemy oryginały */ }
    text.textContent = `Wybrano zdjęć: ${files.length}`;
  });
})();

/**
 * Zmniejsza zdjęcie przed wysyłką (dłuższy bok max 2048 px, JPEG): szybszy upload
 * z telefonu, mieści się w limicie 5 MB i usuwa metadane EXIF (m.in. lokalizację GPS).
 * <img> uwzględnia obrót z EXIF, więc zdjęcia pionowe zostają pionowe.
 */
async function shrinkImage(file, max = 2048) {
  if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return file; // resztę oceni serwer
  const url = URL.createObjectURL(file);
  try {
    const img = new Image();
    img.src = url;
    await img.decode();
    const scale = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(img.naturalWidth * scale);
    canvas.height = Math.round(img.naturalHeight * scale);
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff'; // przezroczyste PNG → białe tło zamiast czarnego
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.85));
    return blob ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file;
  } catch (_) {
    return file; // np. za duże do zdekodowania — wyślij oryginał
  } finally {
    URL.revokeObjectURL(url);
  }
}

/* ------------------------------------------------------------------ */
/*  Lightbox — podgląd zdjęć jako nakładka na bieżącą stronę          */
/* ------------------------------------------------------------------ */
(function initLightbox() {
  const box = document.createElement('div');
  box.className = 'lightbox';
  box.hidden = true;
  box.innerHTML =
    `<button class="lightbox__close" type="button" aria-label="Zamknij">${ICON_X}</button>` +
    '<img class="lightbox__img" alt="Podgląd zdjęcia">';
  document.body.appendChild(box);
  const img = box.querySelector('.lightbox__img');

  const open = (src) => {
    img.src = src;
    box.hidden = false;
    document.body.classList.add('has-lightbox');
  };
  const close = () => {
    box.hidden = true;
    img.src = '';
    document.body.classList.remove('has-lightbox');
  };

  document.addEventListener('click', (e) => {
    const trigger = e.target.closest('.js-lightbox');
    if (trigger) {
      const src = trigger.getAttribute('href') || trigger.dataset.full
                || trigger.querySelector('img')?.src;
      if (src) { e.preventDefault(); open(src); }
      return;
    }
    // Klik w tło lub w przycisk zamknięcia → zamknij.
    if (!box.hidden && (e.target === box || e.target.closest('.lightbox__close'))) {
      close();
    }
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && !box.hidden) close();
  });
})();
