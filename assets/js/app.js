/* Krishna Print — admin panel JS */
(function () {
  'use strict';

  // ---------------------------------------------------------------- theme
  const themeBtn = document.getElementById('themeToggle');
  const applyTheme = t => {
    document.documentElement.setAttribute('data-bs-theme', t);
    if (themeBtn) themeBtn.innerHTML = t === 'dark' ? '<i class="bi bi-sun"></i>' : '<i class="bi bi-moon"></i>';
  };
  applyTheme(localStorage.getItem('kp-theme') || 'light');
  themeBtn && themeBtn.addEventListener('click', () => {
    const next = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
    localStorage.setItem('kp-theme', next);
    applyTheme(next);
  });

  // ---------------------------------------------------------------- helpers
  window.kpToast = function (type, message) {
    const div = document.createElement('div');
    div.className = 'alert alert-' + type + ' position-fixed top-0 start-50 translate-middle-x mt-3 shadow';
    div.style.zIndex = 2000;
    div.textContent = message;
    document.body.appendChild(div);
    setTimeout(() => div.remove(), 4000);
  };

  window.kpFetch = async function (url, options = {}) {
    options.headers = Object.assign({
      'X-CSRF-Token': window.KP.csrf,
      'X-Requested-With': 'XMLHttpRequest'
    }, options.headers || {});
    const res = await fetch(url, options);
    return res.json();
  };

  document.addEventListener('submit', e => {
    const form = e.target;
    if (form.matches('[data-confirm]') && !confirm(form.getAttribute('data-confirm'))) {
      e.preventDefault();
    }
  });

  // "Add row" on the category component editor — clone the last row, blanked.
  document.addEventListener('click', e => {
    const btn = e.target.closest('.kp-comp-add');
    if (!btn) return;
    const wrap = btn.closest('form').querySelector('.kp-comp-rows');
    const last = wrap.querySelector('.kp-comp-row:last-child');
    const row = last.cloneNode(true);
    row.querySelectorAll('input').forEach(i => { i.value = ''; });
    wrap.appendChild(row);
    row.querySelector('input').focus();
  });

  // Selects that save the moment you pick (e.g. the status column on the orders list).
  // requestSubmit keeps any data-confirm on the form working; plain .submit() would skip it.
  document.addEventListener('change', e => {
    const el = e.target;
    if (!el.matches || !el.matches('[data-auto-submit]') || !el.form) return;
    if (el.dataset.submitting) return;          // guard a double fire; never disable the
    el.dataset.submitting = '1';                // control itself or its value is not posted
    if (el.form.requestSubmit) el.form.requestSubmit();
    else el.form.submit();
  });

  // ---------------------------------------------------------- linking a WhatsApp number
  // The page asks our own server for the QR; the server holds the master key. Polling
  // stops the moment the phone has scanned, so this is not left running on the screen.
  const waConnect = document.getElementById('waConnectBtn');
  if (waConnect) {
    const stateEl = document.getElementById('waLinkState');
    const noteEl = document.getElementById('waLinkNote');
    const msgEl = document.getElementById('waConnectMsg');
    const wrap = document.getElementById('waQrWrap');
    const img = document.getElementById('waQrImg');
    let polling = false;

    const say = (t, cls) => { msgEl.textContent = t; msgEl.className = 'small mt-2 ' + (cls || 'text-muted'); };
    // A session that has timed out answers with a login page, not JSON. Catch that here
    // rather than let the poll die without a word on screen.
    const ask = async (path, options) => {
      try { return await kpFetch(window.KP.adminUrl + path, options); }
      catch (err) { return { ok: false, message: 'Lost the connection to this site — reload the page.' }; }
    };
    const linked = (number) => {
      wrap.hidden = true;
      polling = false;
      stateEl.textContent = number ? 'Linked · +' + number : 'Linked';
      stateEl.className = 'fs-5 fw-semibold text-success';
      noteEl.textContent = 'This number sends every message from the shop.';
      say('Connected. Replies will come to WhatsApp → Inbound.', 'text-success');
    };

    const poll = async () => {
      if (!polling) return;
      const r = await ask('/whatsapp/device/qr');
      if (!r || r.ok === false) {
        polling = false;
        wrap.hidden = true;
        return say((r && r.message) || 'Could not reach the WhatsApp server.', 'text-danger');
      }
      if (r.state === 'connected') return linked(r.number);
      if (r.qr) {
        img.src = r.qr;
        wrap.hidden = false;
        stateEl.textContent = 'Waiting for the scan';
        stateEl.className = 'fs-5 fw-semibold';
        say('Open WhatsApp → Linked devices → Link a device, then scan.');
      } else {
        say('Starting the number up…');
      }
      setTimeout(poll, 3000);
    };

    waConnect.addEventListener('click', async () => {
      waConnect.disabled = true;
      say('Starting…');
      // A device already set up just shows its QR again; only a new shop creates one.
      const status = await ask('/whatsapp/device/status');
      if (status && status.ok && status.state === 'none') {
        const made = await ask('/whatsapp/device/create', { method: 'POST' });
        if (!made || made.ok === false) {
          waConnect.disabled = false;
          return say((made && made.message) || 'Could not create the device.', 'text-danger');
        }
      }
      waConnect.disabled = false;
      polling = true;
      poll();
    });

    // Say where things stand without being asked, so the page is never a mystery.
    (async () => {
      // Nothing here works until v1 is the chosen API and a key is saved. Saying so is
      // far more use than letting the API answer "no device with this session_id".
      const card = document.getElementById('waConnectCard');
      if (card.dataset.provider !== 'v1' || card.dataset.haskey !== '1') {
        stateEl.textContent = 'Not switched on';
        stateEl.className = 'fs-5 fw-semibold text-muted';
        noteEl.textContent = card.dataset.haskey === '1'
          ? 'Set "Which API" to Developer API v1 below and press Save Settings.'
          : 'Paste the mk_… master key below, set "Which API" to Developer API v1, and save.';
        waConnect.disabled = true;
        return say('');
      }
      const r = await ask('/whatsapp/device/status');
      if (!r || r.ok === false) {
        stateEl.textContent = 'Not set up';
        stateEl.className = 'fs-5 fw-semibold text-muted';
        return say((r && r.message) || '', 'text-danger');
      }
      if (r.state === 'connected') return linked(r.number);
      stateEl.textContent = r.state === 'none' ? 'No number linked' : 'Not connected';
      stateEl.className = 'fs-5 fw-semibold text-warning-emphasis';
      say(r.state === 'none'
        ? 'Press Connect and scan the QR with the shop phone.'
        : 'The number is not connected — press Connect to scan again.');
    })();
  }

  // ---------------------------------------------------------------- global search
  const search = document.getElementById('globalSearch');
  const results = document.getElementById('globalSearchResults');
  let searchTimer;
  if (search) {
    search.addEventListener('input', () => {
      clearTimeout(searchTimer);
      const q = search.value.trim();
      if (q.length < 2) { results.classList.remove('show'); return; }
      searchTimer = setTimeout(async () => {
        const data = await kpFetch(window.KP.adminUrl + '/api/search?q=' + encodeURIComponent(q));
        results.innerHTML = '';
        (data.results || []).forEach(r => {
          const a = document.createElement('a');
          a.className = 'dropdown-item';
          a.href = r.url;
          a.textContent = r.label + ' [' + r.status + ']';
          results.appendChild(a);
        });
        if (!data.results || !data.results.length) {
          results.innerHTML = '<span class="dropdown-item text-muted">No matches</span>';
        }
        results.classList.add('show');
      }, 250);
    });
    document.addEventListener('click', e => {
      if (!search.contains(e.target)) results.classList.remove('show');
    });
  }

  // ---------------------------------------------------------------- job number, typed in place
  // The field auto-submits when you tab away having changed it, so Escape has to be a real
  // way out: it puts the number back and lets go, without saving anything.
  document.addEventListener('keydown', e => {
    const field = e.target.closest ? e.target.closest('.kp-jobno') : null;
    if (!field || e.key !== 'Escape') return;
    field.value = field.defaultValue;
    field.blur();
  });

  // ------------------------------------------------------------- picking rows in a list
  // One piece of code for every list that lets you tick rows: Orders and Customers today.
  // The markup says which ids belong where; nothing here knows what a row is.
  //
  //   <table id="…" data-print-url data-excel-url>  the list, links to fill (both optional)
  //   .kp-row-pick                                  a checkbox per row, value = the id
  //   #…SelectBar #…SelectCount                     the bar and its running count
  //   #…SelectAll #…SelectAllBtn #…Clear            tick-all in the heading, in the toolbar, clear
  //   #…DeleteIds                                   hidden field on the delete form
  function wireRowPicking(cfg) {
    const table = document.getElementById(cfg.table);
    if (!table) return;
    const bar = document.getElementById(cfg.bar);
    const countEl = document.getElementById(cfg.count);
    if (!bar || !countEl) return;
    const headBox = document.getElementById(cfg.head);
    const allBtn = document.getElementById(cfg.allBtn);
    const clearBtn = document.getElementById(cfg.clear);
    const printLink = cfg.print ? document.getElementById(cfg.print) : null;
    const excelLink = cfg.excel ? document.getElementById(cfg.excel) : null;
    const delIds = cfg.deleteIds ? document.getElementById(cfg.deleteIds) : null;
    const boxes = () => Array.from(table.querySelectorAll('.kp-row-pick'));

    const paint = () => {
      const all = boxes();
      const ids = all.filter(b => b.checked).map(b => b.value);
      countEl.textContent = String(ids.length);
      bar.classList.toggle('d-none', ids.length === 0);
      if (headBox) {
        headBox.checked = ids.length > 0 && ids.length === all.length;
        headBox.indeterminate = ids.length > 0 && ids.length < all.length;
      }
      if (allBtn) {
        allBtn.innerHTML = ids.length === all.length && all.length
          ? '<i class="bi bi-square"></i> Select none'
          : '<i class="bi bi-check2-square"></i> Select all';
      }
      const qs = '?ids=' + ids.join(',');
      if (printLink) printLink.href = table.dataset.printUrl + qs;
      if (excelLink) excelLink.href = table.dataset.excelUrl + qs;
      // The delete form carries the same ids, and says how many before it asks.
      if (delIds) {
        delIds.value = ids.join(',');
        delIds.form.setAttribute('data-confirm',
          'Delete ' + ids.length + ' selected ' + (ids.length === 1 ? cfg.noun : cfg.nounPlural) +
          '? ' + cfg.warning);
      }
      all.forEach(b => b.closest('tr').classList.toggle('table-active', b.checked));
    };

    const setAll = on => { boxes().forEach(b => { b.checked = on; }); paint(); };
    if (headBox) headBox.addEventListener('change', () => setAll(headBox.checked));
    if (allBtn) allBtn.addEventListener('click', () => setAll(boxes().some(b => !b.checked)));
    if (clearBtn) clearBtn.addEventListener('click', () => setAll(false));

    // Shift-click ticks a whole run of rows, the way a spreadsheet does.
    let lastIndex = null;
    table.addEventListener('click', e => {
      const box = e.target.closest('.kp-row-pick');
      if (!box) return;
      const list = boxes();
      const i = list.indexOf(box);
      if (e.shiftKey && lastIndex !== null) {
        const from = Math.min(lastIndex, i), to = Math.max(lastIndex, i);
        for (let n = from; n <= to; n++) list[n].checked = box.checked;
      }
      lastIndex = i;
      paint();
    });
    paint();
  }

  wireRowPicking({
    table: 'ordersTable', bar: 'orderSelectBar', count: 'orderSelectCount',
    head: 'orderSelectAll', allBtn: 'orderSelectAllBtn', clear: 'clearSelected',
    print: 'printSelected', excel: 'excelSelected', deleteIds: 'deleteSelectedIds',
    noun: 'order', nounPlural: 'orders', warning: 'They will be removed from every list.'
  });

  wireRowPicking({
    table: 'customersTable', bar: 'custSelectBar', count: 'custSelectCount',
    head: 'custSelectAll', allBtn: 'custSelectAllBtn', clear: 'custClearSelected',
    deleteIds: 'custDeleteIds',
    noun: 'customer', nounPlural: 'customers',
    warning: 'Anyone with an order still running will be left alone.'
  });

  // ---------------------------------------------------------------- order create / edit page
  const orderForm = document.getElementById('orderCreateForm') || document.getElementById('orderEditForm');
  if (!orderForm) return;
  const isEdit = orderForm.id === 'orderEditForm';

  const state = { items: [], customerId: null };
  const money = n => '₹' + (Math.round(n * 100) / 100).toLocaleString('en-IN', { minimumFractionDigits: 2 });
  const esc = s => String(s == null ? '' : s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const setText = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };

  // On the edit page, seed the basket with the order's current lines (each carries its DB id).
  if (isEdit && Array.isArray(window.KP_EDIT_ITEMS)) {
    state.items = window.KP_EDIT_ITEMS.map(l => Object.assign({}, l));
  }
  // A save that came back with an error puts the lines back exactly as they were typed —
  // an order takes minutes to write up and must never be lost to a missing field. This
  // wins over the seed above, because it is the newer of the two.
  if (Array.isArray(window.KP_OLD_ITEMS) && window.KP_OLD_ITEMS.length) {
    state.items = window.KP_OLD_ITEMS.map(l => Object.assign({}, l));
  }

  // Strip formatting (+91, leading 0, spaces, dashes) down to the 10-digit local number.
  const localPhone = raw => {
    let d = String(raw || '').replace(/\D/g, '').replace(/^0+/, ''); // drop leading zeros first
    if (d.length === 12 && d.startsWith('91')) d = d.slice(2);       // +91XXXXXXXXXX
    return d.length === 10 ? d : null;
  };

  // Customer lookup once we have a clean 10-digit number (create page only).
  // A number belongs to a person, and a person belongs to a company — so a known number
  // fills in both, and an unknown one offers to attach itself to a company we already have.
  const phoneInput = document.getElementById('customer_phone');
  const newCustomerFields = document.getElementById('newCustomerFields');
  const customerBadge = document.getElementById('customerBadge');
  const setVal = (id, v) => { const el = document.getElementById(id); if (el) el.value = v; };

  const clearChosenCompany = () => {
    setVal('customer_id', '');
    const chosen = document.getElementById('companyChosen');
    if (chosen) chosen.innerHTML = '';
  };

  /** Fill the form in from one firm's match. */
  const applyMatch = m => {
    state.customerId = m.customer.id;
    setVal('customer_id', m.customer.id);
    setVal('customer_name', m.customer.name);
    setVal('customer_address', m.customer.address || '');
    setVal('customer_gstin', m.customer.gstin || '');
    if (m.contact && m.contact.name) setVal('contact_name', m.contact.name);
    // Show the number the way it is actually stored. Somebody who typed "0 96242 99090"
    // should see "9624299090" once it is recognised, not wonder which one was saved.
    if (m.contact && m.contact.phone) setVal('customer_phone', m.contact.phone);
    const person = m.contact ? esc(m.contact.name) : '';
    customerBadge.innerHTML = m.customer.is_blocked == 1
      ? '<span class="badge bg-danger">BLOCKED customer</span>'
      : '<span class="badge bg-primary">' + esc(m.customer.name) + '</span> ' +
        (person ? '<span class="badge bg-secondary">' + person + '</span> ' : '') +
        (m.contact_count > 1 ? '<span class="badge bg-light text-dark">' + m.contact_count + ' contacts</span> ' : '') +
        '<span class="badge bg-success">' + m.order_count + ' past orders</span> ' +
        (m.outstanding > 0 ? '<span class="badge bg-warning text-dark">Outstanding ' + money(m.outstanding) + '</span>' : '') +
        ' <button type="button" class="btn btn-sm btn-link p-0 align-baseline" id="firmChange">change firm</button>' +
        ' <button type="button" class="btn btn-sm btn-link p-0 align-baseline" id="anotherFirm">+ another firm</button>';
    newCustomerFields.classList.add('d-none');
    const box = document.getElementById('firmPicker');
    if (box) box.innerHTML = '';
  };

  /** Ask which firm the bill is for. Nothing is assumed until he picks. */
  const pickFirm = matches => {
    lastMatches = matches;
    state.customerId = null;
    setVal('customer_id', '');
    customerBadge.innerHTML = '<span class="badge bg-warning text-dark">'
      + matches.length + ' firms use this number — pick one</span>';
    const box = document.getElementById('firmPicker');
    if (!box) { return; }
    box.innerHTML = '<div class="alert alert-warning py-2 mt-2 mb-0">'
      + '<div class="small mb-1"><strong>Which firm is this bill for?</strong></div>'
      + '<div class="d-flex flex-wrap gap-2">'
      + matches.map(function (m, i) {
          return '<button type="button" class="btn btn-sm btn-outline-primary kp-firm" data-i="' + i + '">'
            + esc(m.customer.name)
            + (m.contact && m.contact.name ? ' <span class="text-muted">· ' + esc(m.contact.name) + '</span>' : '')
            + (m.outstanding > 0 ? ' <span class="badge bg-warning text-dark">due ' + money(m.outstanding) + '</span>' : '')
            + '</button>';
        }).join('')
      + '<button type="button" class="btn btn-sm btn-outline-secondary" id="anotherFirm">'
      + '+ Another firm on this number</button>'
      + '</div></div>';
  };

  let lastMatches = [];
  document.addEventListener('click', e => {
    const btn = e.target.closest('.kp-firm');
    if (btn) { applyMatch(lastMatches[parseInt(btn.dataset.i, 10)]); return; }
    if (e.target.id === 'firmChange' && lastMatches.length > 1) { pickFirm(lastMatches); return; }
    if (e.target.id === 'anotherFirm') {
      // Open the new-customer block with the flag already ticked, so the server knows this
      // is deliberate and not a mistyped name.
      const flag = document.getElementById('newFirm');
      if (flag) flag.checked = true;
      const hint = document.getElementById('newCustomerHint');
      if (hint) hint.textContent = 'A second firm for the same person. Fill in the new firm below.';
      newCustomerFields.classList.remove('d-none');
      setVal('customer_id', '');
      setVal('customer_name', '');
      const box = document.getElementById('firmPicker');
      if (box) box.innerHTML = '';
      const nameEl = document.getElementById('customer_name');
      if (nameEl) nameEl.focus();
    }
  });

  /* ---------------------------------------------- one search box for the customer book
     Both the Contact Person box and the Mobile Number box search the same thing: a firm,
     a person, or any part of a number. At the counter nobody knows in advance which of
     the three they have — somebody says "Jignesh from Uma Palace" or reads out a missed
     call — and making them pick a field first is making them answer a question about our
     database instead of about their customer.

     Picking a suggestion fills in the firm, the person, the number, the address and the
     GSTIN together, because those are one fact, not five.

     Typing a full number still does exactly what it always did (see below), including
     asking which firm when one mobile runs two of them. This only adds a way in. */
  const fillFromRow = row => {
    state.customerId = Number(row.customer_id);
    setVal('customer_id', row.customer_id);
    setVal('customer_name', row.customer_name);
    setVal('customer_address', row.address || '');
    setVal('customer_gstin', row.gstin || '');
    setVal('contact_name', row.contact_name || '');
    setVal('customer_phone', row.contact_phone || '');
    if (newCustomerFields) newCustomerFields.classList.add('d-none');
    const picker = document.getElementById('firmPicker');
    if (picker) picker.innerHTML = '';
    if (customerBadge) {
      customerBadge.innerHTML = Number(row.is_blocked) === 1
        ? '<span class="badge bg-danger">BLOCKED customer</span>'
        : '<span class="badge bg-primary">' + esc(row.customer_name) + '</span> ' +
          (row.contact_name ? '<span class="badge bg-secondary">' + esc(row.contact_name) + '</span> ' : '') +
          (Number(row.contact_count) > 1 ? '<span class="badge bg-light text-dark">' + row.contact_count + ' contacts</span> ' : '') +
          '<span class="badge bg-success">' + row.order_count + ' past orders</span> ' +
          (Number(row.outstanding) > 0 ? '<span class="badge bg-warning text-dark">Outstanding ' + money(row.outstanding) + '</span>' : '');
    }
  };

  document.querySelectorAll('.kp-find input[data-find]').forEach(box => {
    const list = box.parentNode.querySelector('.kp-find-results');
    if (!list) return;
    let timer, rows = [], active = -1;

    const close = () => { list.classList.add('d-none'); active = -1; };
    const draw = () => {
      if (!rows.length) {
        list.innerHTML = '<div class="list-group-item small text-muted">'
          + 'No match — fill in the new customer below.</div>';
      } else {
        list.innerHTML = rows.map((r, i) => {
          // Lead with whichever of the three actually matched, so the reason a row is
          // being offered is the first thing read.
          const head = Number(r.hit_person) && r.contact_name ? esc(r.contact_name) : esc(r.customer_name);
          const tail = Number(r.hit_person) && r.contact_name ? esc(r.customer_name) : esc(r.contact_name || '');
          return '<button type="button" class="list-group-item list-group-item-action kp-find-row'
            + (i === active ? ' active' : '') + '" data-i="' + i + '">'
            + '<span class="kp-find-line">'
            +   '<span class="kp-find-who fw-semibold">' + head + '</span>'
            +   '<span class="kp-find-num small text-muted">' + esc(r.contact_phone || '') + '</span>'
            + '</span>'
            + '<span class="kp-find-meta small text-muted">'
            + (tail && tail !== head ? esc(tail) + ' · ' : '')
            + (r.city ? esc(r.city) + ' · ' : '')
            + r.order_count + ' order' + (Number(r.order_count) === 1 ? '' : 's')
            + (Number(r.outstanding) > 0 ? ' · due ' + money(r.outstanding) : '')
            + (Number(r.is_blocked) === 1 ? ' · <span class="text-danger">BLOCKED</span>' : '')
            + '</span></button>';
        }).join('');
      }
      list.classList.remove('d-none');
    };

    box.addEventListener('input', () => {
      clearTimeout(timer);
      const q = box.value.trim();
      if (q.length < 2) { close(); return; }
      // A complete number is handled by the lookup below, which fills the form on its own
      // and raises the firm picker when one mobile runs two firms. Showing a dropdown as
      // well would be two ways to do the same thing, one of them redundant. The dropdown
      // is for a partial number, or for a name.
      if (box.dataset.find === 'phone' && localPhone(q)) { close(); return; }
      timer = setTimeout(async () => {
        const data = await kpFetch(window.KP.adminUrl + '/api/customer-find?q=' + encodeURIComponent(q));
        rows = (data && data.results) || [];
        active = -1;
        draw();
      }, 220);
    });

    // Arrow keys and Enter, so a whole order can be taken without touching the mouse.
    box.addEventListener('keydown', e => {
      if (list.classList.contains('d-none') || !rows.length) return;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        active = e.key === 'ArrowDown'
          ? Math.min(active + 1, rows.length - 1)
          : Math.max(active - 1, 0);
        draw();
        const el = list.querySelector('.kp-find-row.active');
        if (el) el.scrollIntoView({ block: 'nearest' });
      } else if (e.key === 'Enter' && active >= 0) {
        e.preventDefault();
        fillFromRow(rows[active]);
        close();
      } else if (e.key === 'Escape') {
        close();
      }
    });

    list.addEventListener('click', e => {
      const btn = e.target.closest('.kp-find-row');
      if (!btn) return;
      fillFromRow(rows[parseInt(btn.dataset.i, 10)]);
      close();
    });

    document.addEventListener('click', e => {
      if (!box.contains(e.target) && !list.contains(e.target)) close();
    });
  });

  if (phoneInput) phoneInput.addEventListener('input', async () => {
    const digits = localPhone(phoneInput.value);
    if (!digits) return;
    const data = await kpFetch(window.KP.adminUrl + '/api/customer-lookup?phone=' + digits);
    if (data.found) {
      const matches = data.matches && data.matches.length ? data.matches : [data];
      // One man can run two firms from one mobile. When the number is under more than one,
      // he has to say which firm this bill is for before anything is filled in.
      if (matches.length > 1) {
        pickFirm(matches);
        return;
      }
      applyMatch(matches[0]);
    } else {
      state.customerId = null;
      clearChosenCompany();
      customerBadge.innerHTML = '<span class="badge bg-info">New number</span>';
      newCustomerFields.classList.remove('d-none');
    }
  });

  // Attach a new number to a company that already exists — the Tata case, where one account
  // has many people. Picking one means we do NOT create a second account for the same firm.
  const companySearch = document.getElementById('companySearch');
  const companyResults = document.getElementById('companyResults');
  if (companySearch) {
    let companyTimer;
    const hideResults = () => companyResults.classList.add('d-none');
    companySearch.addEventListener('input', () => {
      clearTimeout(companyTimer);
      const q = companySearch.value.trim();
      if (q.length < 2) { hideResults(); return; }
      companyTimer = setTimeout(async () => {
        const data = await kpFetch(window.KP.adminUrl + '/api/customer-search?q=' + encodeURIComponent(q));
        const rows = (data && data.results) || [];
        if (!rows.length) {
          companyResults.innerHTML = '<div class="list-group-item small text-muted">No match — fill in the new customer below.</div>';
        } else {
          companyResults.innerHTML = rows.map(r =>
            '<button type="button" class="list-group-item list-group-item-action kp-company" ' +
            'data-id="' + r.id + '" data-name="' + esc(r.name) + '">' + esc(r.name) +
            ' <span class="text-muted small">· ' + r.contact_count + ' contact(s)</span></button>'
          ).join('');
        }
        companyResults.classList.remove('d-none');
      }, 250);
    });
    companyResults.addEventListener('click', e => {
      const btn = e.target.closest('.kp-company');
      if (!btn) return;
      setVal('customer_id', btn.dataset.id);
      setVal('customer_name', btn.dataset.name);
      document.getElementById('companyChosen').innerHTML =
        '<span class="badge bg-primary">' + esc(btn.dataset.name) + '</span> ' +
        '<button type="button" class="btn btn-sm btn-link p-0 align-baseline" id="companyClear">change</button>';
      companySearch.value = '';
      hideResults();
    });
    document.addEventListener('click', e => {
      if (e.target.id === 'companyClear') { clearChosenCompany(); return; }
      if (!companySearch.contains(e.target) && !companyResults.contains(e.target)) hideResults();
    });
  }

  // ================================================================ order lines
  // Mirrors App\Models\OrderCalc exactly. The server recalculates on save, so this is
  // only the live preview — but the formulas are kept identical on purpose.
  const round2 = n => Math.round((Number(n) || 0) * 100) / 100;
  // 'sqft' and 'inch' are the same sum — only the unit the size is typed in differs, and
  // inches are turned into feet first. Billing is per square foot either way.
  const isSized = m => m === 'sqft' || m === 'inch';
  const sizeUnit = m => (m === 'inch' ? 'in' : 'ft');
  const calcLine = l => {
    const mode = isSized(l.calc_mode) ? l.calc_mode : 'simple';
    const qty = Math.max(0, round2(l.qty));
    const rate = Math.max(0, round2(l.rate));
    let w = Math.max(0, round2(l.width_ft));
    let h = Math.max(0, round2(l.height_ft));
    if (mode === 'inch') { w = w / 12; h = h / 12; }
    const sqft = isSized(mode) ? round2(qty * w * h) : null;
    const billed = isSized(mode) ? sqft : qty;
    const amount = round2(billed * rate);
    const taxPercent = Math.max(0, Number(l.tax_percent) || 0);
    return { sqft, amount, tax: round2(amount * taxPercent / 100) };
  };

  function recalcTotals() {
    let subtotal = 0, tax = 0;
    state.items.forEach(l => { const c = calcLine(l); l.total_sqft = c.sqft; l.amount = c.amount; l.tax_amount = c.tax; subtotal += c.amount; tax += c.tax; });
    subtotal = round2(subtotal); tax = round2(tax);
    const dc = document.getElementById('delivery_charge');
    const delivery = dc ? Math.max(0, round2(dc.value)) : 0;
    const total = Math.round(subtotal + tax + delivery);
    setText('sumSubtotal', money(subtotal));
    setText('sumTax', money(tax));
    setText('sumDelivery', money(delivery));
    setText('sumTotal', money(total));
    const adv = document.getElementById('advance_amount');
    if (adv) setText('sumBalance', money(total - (round2(adv.value) || 0)));
    const paid = Number(window.KP_ALREADY_PAID || 0);
    setText('sumDue', money(total - paid));
  }

  function renderItems() {
    const tbody = document.getElementById('itemsBody');
    if (!tbody) return;
    tbody.innerHTML = '';
    if (!state.items.length) {
      tbody.innerHTML = '<tr><td colspan="9" class="text-muted small text-center py-3">No items yet — tap “Add Item”.</td></tr>';
      recalcTotals();
      return;
    }
    state.items.forEach((line, i) => {
      const sq = isSized(line.calc_mode);
      const u = sizeUnit(line.calc_mode);
      const num = (cls, val, ph) =>
        '<input type="number" step="any" min="0" class="form-control form-control-sm ' + cls + '" data-i="' + i + '" value="' + (val == null ? '' : val) + '"' + (ph ? ' placeholder="' + ph + '"' : '') + '>';
      const tr = document.createElement('tr');
      tr.innerHTML =
        // The name is the way back into the item — tapping it reopens the box it was
        // written in, with the category answers and everything else still filled in.
        '<td data-label="Item"><button type="button" class="btn btn-link p-0 fw-bold text-start align-baseline text-decoration-none" ' +
          'data-ed="' + i + '" title="Change this item">' + esc(line.item_name) + '</button>' +
          (line.requires_design == 1 ? ' <span class="badge bg-info badge-status">Design</span>' : '') +
          '<div class="small text-muted">' + esc(line.category_name || '') +
          (line.spec_text ? ' · ' + esc(line.spec_text) : '') + '</div></td>' +
        '<td data-label="Qty">' + num('kp-qty', line.qty) +
          (line.unit ? '<div class="small text-muted text-center">' + esc(line.unit) + '</div>' : '') + '</td>' +
        '<td data-label="Width">' + (sq ? num('kp-w', line.width_ft) +
          '<div class="small text-muted text-center">' + u + '</div>' : '<span class="text-muted">—</span>') + '</td>' +
        '<td data-label="Height">' + (sq ? num('kp-h', line.height_ft) +
          '<div class="small text-muted text-center">' + u + '</div>' : '<span class="text-muted">—</span>') + '</td>' +
        '<td data-label="Sq. Ft." class="kp-sqft fw-semibold">' + (sq ? (line.total_sqft ?? 0) : '—') + '</td>' +
        '<td data-label="Rate ₹">' + num('kp-rate', line.rate) + '</td>' +
        '<td data-label="GST %">' + num('kp-gst', line.tax_percent) + '</td>' +
        '<td data-label="Amount" class="kp-amt fw-semibold text-end">' + money(line.amount || 0) +
          '<div class="small text-muted kp-gstamt">' + (line.tax_amount ? '+ ' + money(line.tax_amount) + ' GST' : '') + '</div></td>' +
        '<td data-label=""><div class="btn-group btn-group-sm">' +
          '<button type="button" class="btn btn-outline-secondary" data-ed="' + i + '" title="Change this item"><i class="bi bi-pencil"></i></button>' +
          '<button type="button" class="btn btn-outline-danger" data-rm="' + i + '" title="Remove this item"><i class="bi bi-trash"></i></button>' +
        '</div></td>';
      tbody.appendChild(tr);
    });
    recalcTotals();
    // Items are added and edited through the modal, which never touches the form, so the
    // draft-keeper would not otherwise know a line had changed.
    document.dispatchEvent(new CustomEvent('kp:items-changed'));
  }

  // Inline editing of every number on a line — recalculates that row and the totals at once.
  const itemsBody = document.getElementById('itemsBody');
  if (itemsBody) {
    itemsBody.addEventListener('input', e => {
      const field = e.target.closest('.kp-qty, .kp-w, .kp-h, .kp-rate, .kp-gst');
      if (!field) return;
      const i = parseInt(field.dataset.i, 10);
      const line = state.items[i];
      if (!line) return;
      const val = cls => { const el = itemsBody.querySelector('.' + cls + '[data-i="' + i + '"]'); return el ? el.value : 0; };
      line.qty = val('kp-qty');
      line.rate = val('kp-rate');
      line.tax_percent = parseFloat(val('kp-gst')) || 0;
      if (isSized(line.calc_mode)) { line.width_ft = val('kp-w'); line.height_ft = val('kp-h'); }
      const c = calcLine(line);
      line.total_sqft = c.sqft; line.amount = c.amount; line.tax_amount = c.tax;
      const tr = field.closest('tr');
      const sqCell = tr.querySelector('.kp-sqft');
      if (sqCell && isSized(line.calc_mode)) sqCell.textContent = c.sqft;
      const amtCell = tr.querySelector('.kp-amt');
      if (amtCell) amtCell.childNodes[0].nodeValue = money(c.amount);
      const gstCell = tr.querySelector('.kp-gstamt');
      if (gstCell) gstCell.textContent = c.tax ? '+ ' + money(c.tax) + ' GST' : '';
      recalcTotals();
    });
    itemsBody.addEventListener('click', e => {
      const edit = e.target.closest('[data-ed]');
      if (edit) { openLineEditor(parseInt(edit.dataset.ed, 10)); return; }
      const btn = e.target.closest('[data-rm]');
      if (!btn) return;
      state.items.splice(parseInt(btn.dataset.rm, 10), 1);
      renderItems();
    });
  }

  ['delivery_charge', 'advance_amount'].forEach(id => {
    const el = document.getElementById(id);
    if (!el) return;
    el.addEventListener('input', recalcTotals);
    el.addEventListener('change', recalcTotals);
  });

  // ================================================================ Add Item modal
  const itemModalEl = document.getElementById('itemModal');
  const itemModal = itemModalEl ? new bootstrap.Modal(itemModalEl) : null;
  const categorySelect = document.getElementById('modalCategory');
  const nameInput = document.getElementById('modalItemName');
  const optionsBox = document.getElementById('modalOptions');
  const el = id => document.getElementById(id);
  let currentCategory = null;

  (window.KP_NAME_SUGGESTIONS || []).forEach(n => {
    const list = document.getElementById('itemNameSuggest');
    if (!list) return;
    const o = document.createElement('option'); o.value = n; list.appendChild(o);
  });

  const showSqftFields = show => document.querySelectorAll('.kp-sqft-only')
    .forEach(n => { n.style.display = show ? '' : 'none'; });

  // The mode in play right now: the chosen component's, else the category's.
  // 'mixed' categories have no mode of their own — each component decides.
  const componentSelect = document.getElementById('modalComponent');
  const unitInput = document.getElementById('modalUnit');
  let currentComponent = null;
  // A line being re-opened remembers how it was worked out, even when its category has
  // since been changed or the component it was typed against is gone.
  let modeOverride = null;

  /** What the category or component says this line is: simple, ft x ft, or inch x inch. */
  const baseMode = () => {
    if (currentComponent) return currentComponent.calc_mode;
    if (modeOverride) return modeOverride;
    if (!currentCategory) return 'simple';
    return isSized(currentCategory.calc_mode) ? currentCategory.calc_mode : 'simple';
  };

  // The ft / inch switch. The category decides which one starts ticked; the counter can
  // flip it for this one line, because the same customer gives feet one day and inches
  // the next. A line with no size at all ignores it.
  let sizeUnitPicked = null;
  const sizeUnitRadios = () => Array.from(document.querySelectorAll('input[name="modalSizeUnit"]'));

  const activeMode = () => {
    const base = baseMode();
    return isSized(base) && sizeUnitPicked ? sizeUnitPicked : base;
  };

  /** Show the size boxes when the line has a size, labelled in the unit that is ticked. */
  function syncSizeUnit() {
    const mode = activeMode();
    showSqftFields(isSized(mode));
    sizeUnitRadios().forEach(r => { r.checked = r.value === mode; });
    document.querySelectorAll('.kp-size-unit').forEach(n => { n.textContent = sizeUnit(mode); });
  }

  sizeUnitRadios().forEach(radio => radio.addEventListener('change', () => {
    if (!radio.checked) return;
    sizeUnitPicked = radio.value;
    syncSizeUnit();
    modalCalc();
  }));

  function paintComponents(components) {
    if (!componentSelect) return;
    componentSelect.innerHTML = '<option value="">— Custom (type the name) —</option>';
    (components || []).forEach((c, i) => {
      const o = document.createElement('option');
      o.value = String(i);
      o.textContent = c.name + (isSized(c.calc_mode)
        ? (c.calc_mode === 'inch' ? '  (in × in)' : '  (ft × ft)')
        : '  (' + c.unit + ')');
      componentSelect.appendChild(o);
    });
    componentSelect.closest('.kp-component-wrap').style.display = (components && components.length) ? '' : 'none';
  }

  if (componentSelect) componentSelect.addEventListener('change', () => {
    const list = (currentCategory && currentCategory._components) || [];
    modeOverride = null;     // he picked one himself — that decides now
    sizeUnitPicked = null;   // and it brings its own unit with it
    currentComponent = componentSelect.value === '' ? null : list[parseInt(componentSelect.value, 10)];
    if (currentComponent) {
      nameInput.value = currentComponent.name;
      if (unitInput) unitInput.value = currentComponent.unit;
    } else if (unitInput) {
      unitInput.value = '';
    }
    syncSizeUnit();
    modalCalc();
  });

  function modalCalc() {
    if (!currentCategory) return;
    const line = {
      calc_mode: activeMode(),
      qty: el('modalQty').value, rate: el('modalRate').value,
      width_ft: el('modalWidth').value, height_ft: el('modalHeight').value,
      tax_percent: el('modalGst') ? el('modalGst').value : currentCategory.tax_percent
    };
    const c = calcLine(line);
    if (el('modalSqft')) el('modalSqft').value = c.sqft == null ? '0' : c.sqft;
    setText('modalAmount', money(c.amount));
  }

  /**
   * Load one category's question set into the modal.
   * Used both when the category is picked by hand and when a line is re-opened for editing.
   * @returns {Promise<boolean>} true when the category is loaded and ready
   */
  async function loadCategory(catId, prefillGst) {
    modeOverride = null;
    sizeUnitPicked = null;
    if (!catId) { optionsBox.innerHTML = ''; currentCategory = null; currentComponent = null; showSqftFields(false); return false; }
    optionsBox.innerHTML = '<div class="text-center py-2"><div class="spinner-border spinner-border-sm"></div></div>';
    const data = await kpFetch(window.KP.adminUrl + '/api/category-options/' + catId);
    if (!data.ok) { optionsBox.innerHTML = '<div class="alert alert-danger">Could not load this category.</div>'; return false; }
    currentCategory = data.category;
    currentCategory._components = data.components || [];
    currentComponent = null;
    optionsBox.innerHTML = data.html;
    paintComponents(currentCategory._components);
    // Prefill GST from the category (which already falls back to the shop default) — but not
    // when re-opening a line, whose own GST is put back afterwards.
    if (prefillGst !== false && el('modalGst')) el('modalGst').value = currentCategory.tax_percent || 0;
    syncSizeUnit();
    const dw = el('modalDesignerWrap');
    if (dw) dw.style.display = currentCategory.requires_design == 1 ? '' : 'none';
    modalCalc();
    return true;
  }

  if (categorySelect) categorySelect.addEventListener('change', () => loadCategory(categorySelect.value, true));

  ['modalQty', 'modalWidth', 'modalHeight', 'modalRate'].forEach(id => {
    const node = el(id);
    if (node) node.addEventListener('input', modalCalc);
  });

  function collectSpec() {
    const spec = {};
    optionsBox.querySelectorAll('[data-spec-key]').forEach(node => {
      const key = node.getAttribute('data-spec-key');
      if (node.type === 'radio') { if (node.checked) spec[key] = node.value; }
      else if (node.type === 'checkbox') { if (node.checked) (spec[key] = spec[key] || []).push(node.value); }
      else if (node.value !== '') spec[key] = node.value;
    });
    return spec;
  }

  function specSummary(spec) {
    return Object.keys(spec).map(k => {
      const node = optionsBox.querySelector('[data-spec-key="' + k + '"]');
      const label = node ? (node.closest('.mb-1') || node.closest('div')).querySelector('label') : null;
      const name = label ? label.textContent.replace(/\s*\*$/, '').trim() : k;
      return name + ': ' + (Array.isArray(spec[k]) ? spec[k].join(', ') : spec[k]);
    }).join(' | ');
  }

  const addBtn = document.getElementById('modalAdd');
  if (addBtn) addBtn.addEventListener('click', () => {
    if (!currentCategory) { kpToast('danger', 'Pick a category first.'); return; }
    const name = (nameInput.value || '').trim();
    if (!name) { kpToast('danger', 'Type the item name.'); return; }
    let missing = null;
    const spec = collectSpec();
    optionsBox.querySelectorAll('[data-required="1"]').forEach(node => {
      const key = node.getAttribute('data-spec-key');
      if (!(key in spec)) {
        const lab = (node.closest('.mb-1') || node.closest('div')).querySelector('label');
        missing = lab ? lab.textContent.replace(/\s*\*$/, '').trim() : key;
      }
    });
    if (missing) { kpToast('danger', 'Please fill: ' + missing); return; }

    const mode = activeMode();
    const line = {
      category_id: currentCategory.id,
      category_name: currentCategory.name,
      calc_mode: mode,
      unit: unitInput ? (unitInput.value || '').trim() : '',
      item_name: name,
      qty: round2(el('modalQty').value) || 0,
      width_ft: isSized(mode) ? round2(el('modalWidth').value) : null,
      height_ft: isSized(mode) ? round2(el('modalHeight').value) : null,
      rate: round2(el('modalRate').value) || 0,
      tax_percent: el('modalGst') ? (parseFloat(el('modalGst').value) || 0) : (currentCategory.tax_percent || 0),
      spec: spec,
      spec_text: specSummary(spec),
      due_date: el('modalDue').value,
      designer_id: el('modalDesigner') ? (el('modalDesigner').value || null) : null,
      special_instructions: el('modalInstructions').value,
      requires_design: currentCategory.requires_design
    };
    const c = calcLine(line);
    line.total_sqft = c.sqft; line.amount = c.amount; line.tax_amount = c.tax;
    if (editIndex !== null && state.items[editIndex]) {
      const was = state.items[editIndex];
      // A line already saved keeps its id, so the server updates it where it stands and it
      // holds on to its status, its designer and any proofs instead of starting over.
      if (was.id) { line.id = was.id; line.requires_design = was.requires_design; }
      state.items[editIndex] = line;
    } else {
      state.items.push(line);
    }
    renderItems();
    itemModal.hide();
  });

  // ---------------------------------------------------------------- editing a line
  // The same box that wrote the line opens it again, so anything typed the first time —
  // the category answers, the size, the rate — can be typed differently.
  let editIndex = null;
  const modalTitle = itemModalEl ? itemModalEl.querySelector('.modal-title') : null;

  function setModalMode(editing) {
    if (modalTitle) modalTitle.textContent = editing ? 'Edit Item' : 'Add Item';
    if (addBtn) {
      addBtn.innerHTML = editing
        ? '<i class="bi bi-check-lg"></i> Update Item'
        : '<i class="bi bi-plus-lg"></i> Add to Order';
    }
  }

  /** Put a line's saved answers back into the freshly-rendered question set. */
  function applySpec(spec) {
    if (!optionsBox) return;
    const answers = spec || {};
    optionsBox.querySelectorAll('[data-spec-key]').forEach(node => {
      const val = answers[node.getAttribute('data-spec-key')];
      if (node.type === 'radio') {
        node.checked = val != null && String(val) === node.value;
      } else if (node.type === 'checkbox') {
        node.checked = Array.isArray(val)
          ? val.map(String).indexOf(node.value) !== -1
          : (val != null && String(val) === node.value);
      } else {
        node.value = val == null ? '' : (Array.isArray(val) ? val.join(', ') : val);
      }
    });
  }

  async function openLineEditor(i) {
    const line = state.items[i];
    if (!line || !itemModal) return;
    editIndex = i;
    setModalMode(true);
    itemModal.show();

    if (categorySelect) {
      categorySelect.value = line.category_id ? String(line.category_id) : '';
      await loadCategory(categorySelect.value, false);
    }
    // The component it was typed against, when it still exists — otherwise it is a
    // custom name and the unit stands on its own.
    if (componentSelect) {
      const list = (currentCategory && currentCategory._components) || [];
      let found = -1;
      list.forEach((c, n) => { if (found < 0 && c.name === line.item_name) found = n; });
      componentSelect.value = found >= 0 ? String(found) : '';
      currentComponent = found >= 0 ? list[found] : null;
    }
    if (unitInput) unitInput.value = line.unit || '';
    if (nameInput) nameInput.value = line.item_name || '';
    applySpec(line.spec);
    const put = (id, v) => { if (el(id)) el(id).value = v; };
    put('modalQty', line.qty == null ? 1 : line.qty);
    put('modalWidth', line.width_ft == null ? 0 : line.width_ft);
    put('modalHeight', line.height_ft == null ? 0 : line.height_ft);
    put('modalRate', line.rate == null ? 0 : line.rate);
    put('modalGst', line.tax_percent == null ? 0 : line.tax_percent);
    put('modalDue', line.due_date || '');
    put('modalDesigner', line.designer_id ? String(line.designer_id) : '');
    put('modalInstructions', line.special_instructions || '');
    modeOverride = line.calc_mode || null;
    sizeUnitPicked = isSized(line.calc_mode) ? line.calc_mode : null;
    syncSizeUnit();
    modalCalc();
  }

  if (itemModalEl) itemModalEl.addEventListener('hidden.bs.modal', () => {
    editIndex = null;
    modeOverride = null;
    sizeUnitPicked = null;
    syncSizeUnit();   // put the ft/inch switch back before the box is opened again
    setModalMode(false);
    if (nameInput) nameInput.value = '';
    ['modalQty'].forEach(id => { if (el(id)) el(id).value = 1; });
    ['modalWidth', 'modalHeight', 'modalRate'].forEach(id => { if (el(id)) el(id).value = 0; });
    ['modalInstructions', 'modalDue'].forEach(id => { if (el(id)) el(id).value = ''; });
    // The designer goes back to whoever is logged in rather than to blank — clearing it
    // would undo the default on the second item of an order, which is the one time it
    // would be noticed least and matter most.
    const designer = el('modalDesigner');
    if (designer) designer.value = designer.dataset.default || '';
    if (optionsBox) optionsBox.innerHTML = '';
    if (categorySelect) categorySelect.value = '';
    if (componentSelect) { componentSelect.innerHTML = ''; componentSelect.closest('.kp-component-wrap').style.display = 'none'; }
    if (unitInput) unitInput.value = '';
    currentCategory = null;
    currentComponent = null;
    showSqftFields(false);
    setText('modalAmount', money(0));
  });

  // Show how many reference files were picked
  const fileInput = document.getElementById('referenceFiles');
  if (fileInput) fileInput.addEventListener('change', () => {
    const names = Array.from(fileInput.files).map(f => f.name);
    document.getElementById('fileList').innerHTML = names.length
      ? '<i class="bi bi-paperclip"></i> ' + names.length + ' file(s): ' + names.map(esc).join(', ')
      : '';
  });

  // Removing an existing reference file only stages it — nothing is deleted until the
  // order is saved, so a mis-click is undone by leaving the page.
  const removeBox = document.getElementById('removeFilesBox');
  if (removeBox) document.addEventListener('click', e => {
    const btn = e.target.closest('.kp-file-remove');
    if (!btn) return;
    const id = btn.dataset.id;
    const card = btn.closest('.col-6, .col-md-3, .col-lg-2') || btn.parentElement;
    const staged = removeBox.querySelector('input[value="' + id + '"]');
    if (staged) {                                   // clicked again — put it back
      staged.remove();
      card.classList.remove('opacity-50');
      btn.className = 'btn btn-sm btn-outline-danger mt-auto kp-file-remove';
      btn.innerHTML = '<i class="bi bi-trash"></i> Remove';
      return;
    }
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = 'remove_attachments[]';
    input.value = id;
    removeBox.appendChild(input);
    card.classList.add('opacity-50');
    btn.className = 'btn btn-sm btn-outline-secondary mt-auto kp-file-remove';
    btn.innerHTML = '<i class="bi bi-arrow-counterclockwise"></i> Undo';
  });

  // ================================================================ submit
  const waModalEl = document.getElementById('waConfirmModal');
  const waModal = waModalEl ? new bootstrap.Modal(waModalEl) : null;
  let waConfirmed = false;

  const fillAndGo = notify => {
    if (document.getElementById('notify_customer')) document.getElementById('notify_customer').value = notify ? '1' : '0';
    document.getElementById('items_json').value = JSON.stringify(state.items);
    const btn = orderForm.querySelector('button[type=submit]');
    if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Saving…'; }
  };

  /**
   * Everything that must be filled in before the order can be saved.
   * Returns a list of problems; empty means good to go.
   */
  const problems = () => {
    const out = [];
    const bad = (id, msg) => {
      const el = document.getElementById(id);
      if (el) el.classList.add('is-invalid');
      out.push({ id: id, msg: msg });
    };
    orderForm.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));

    if (!isEdit) {
      const phone = document.getElementById('customer_phone');
      const digits = localPhone(phone ? phone.value : '');
      if (!digits) {
        bad('customer_phone', 'Mobile number is missing.');
      } else if (digits.length !== 10) {
        bad('customer_phone', 'Mobile number must be 10 digits — “' + phone.value.trim() + '” is not.');
      }
      // A number nobody recognises means a new customer, and a new customer needs a name.
      const idField = document.getElementById('customer_id');
      const nameField = document.getElementById('customer_name');
      if (idField && !idField.value && nameField && !nameField.value.trim()) {
        const box = document.getElementById('newCustomerFields');
        if (box) box.classList.remove('d-none');
        bad('customer_name', 'This is a new customer — enter their name.');
      }
    }
    if (!state.items.length) {
      out.push({ id: null, msg: 'Add at least one item.' });
    }
    state.items.forEach((l, i) => {
      // item_name is the key the whole app uses — the table, the payload and the server.
      const label = String(l.item_name || '').trim();
      if (!label) out.push({ id: null, msg: 'Item ' + (i + 1) + ' has no name.' });
      if (!(Number(l.qty) > 0)) {
        out.push({ id: null, msg: (label || 'Item ' + (i + 1)) + ' needs a quantity.' });
      }
    });
    return out;
  };

  /** Put the problems at the top of the page, and take the user to the first one. */
  const showProblems = list => {
    const box = document.getElementById('formErrors');
    if (box) {
      box.innerHTML = '<strong>Please fix ' + (list.length === 1 ? 'this' : 'these ' + list.length) + ' before saving:</strong>'
        + '<ul class="mb-0 mt-1">' + list.map(p => '<li>' + esc(p.msg) + '</li>').join('') + '</ul>';
      box.classList.remove('d-none');
      box.scrollIntoView({ behavior: 'smooth', block: 'center' });
    } else {
      kpToast('danger', list[0].msg);
    }
    const first = list.find(p => p.id);
    if (first) {
      const el = document.getElementById(first.id);
      if (el) setTimeout(() => el.focus(), 400);
    }
  };

  /** One gate for every route into saving — the button and both modal answers. */
  const guard = () => {
    const list = problems();
    if (list.length) { showProblems(list); return false; }
    const box = document.getElementById('formErrors');
    if (box) box.classList.add('d-none');
    return true;
  };

  orderForm.addEventListener('submit', e => {
    if (!guard()) { e.preventDefault(); return; }
    if (isEdit || waConfirmed || !waModal) { fillAndGo(true); return; }
    e.preventDefault();
    waModal.show();
  });

  if (waModal) {
    // .submit() skips the form's own submit handler, so the gate is checked here too.
    const answer = notify => {
      waModal.hide();
      if (!guard()) return;
      waConfirmed = true;
      fillAndGo(notify);
      orderForm.submit();
    };
    document.getElementById('waYes').addEventListener('click', () => answer(true));
    document.getElementById('waNo').addEventListener('click', () => answer(false));
  }

  // Clear the red outline as soon as the field is being corrected.
  orderForm.addEventListener('input', e => {
    if (e.target.classList && e.target.classList.contains('is-invalid')) {
      e.target.classList.remove('is-invalid');
    }
  });

  /* --------------------------------------------------------------- keep the draft
     Writing up a big order takes twenty minutes. If anything interrupts that — the login
     expiring, the browser closing, a tab shut by mistake, a power cut — every one of
     those minutes is gone, and the customer is standing at the counter.

     So the order is written to this browser as it is typed, and offered back when the
     page is opened again. It never leaves the machine and it is dropped the moment the
     order saves, so there is nothing to clean up and nothing to leak.

     Deliberately not on the edit form: an order already in the system is the record, and
     a half-finished draft of one is more dangerous than useful. */
  if (!isEdit) {
    const DRAFT = 'kp_order_draft';
    const DRAFT_FIELDS = ['customer_phone', 'contact_name', 'customer_name', 'customer_address',
      'customer_gstin', 'customer_whatsapp', 'job_no', 'notes', 'delivery_address'];

    const readDraft = () => {
      try { return JSON.parse(localStorage.getItem(DRAFT) || 'null'); } catch { return null; }
    };
    const dropDraft = () => { try { localStorage.removeItem(DRAFT); } catch {} };

    const saveDraft = () => {
      const fields = {};
      DRAFT_FIELDS.forEach(n => {
        const el = orderForm.querySelector('[name="' + n + '"]');
        if (el && el.value) fields[n] = el.value;
      });
      // Nothing typed and nothing added is not a draft worth keeping.
      if (!state.items.length && !Object.keys(fields).length) { dropDraft(); return; }
      try {
        localStorage.setItem(DRAFT, JSON.stringify({
          at: Date.now(),
          customerId: state.customerId || '',
          fields: fields,
          items: state.items,
        }));
      } catch {
        // A full or blocked store is not a reason to stop taking the order.
      }
    };

    let draftTimer;
    const queueSave = () => { clearTimeout(draftTimer); draftTimer = setTimeout(saveDraft, 700); };
    orderForm.addEventListener('input', queueSave);
    orderForm.addEventListener('change', queueSave);
    // Adding or editing a line happens through the modal, which does not fire on the form.
    document.addEventListener('kp:items-changed', queueSave);
    window.addEventListener('beforeunload', saveDraft);
    // Only throw the draft away once the page has actually left. A submit that the
    // validator cancels still fires this event, and deleting the draft there would lose
    // the order at the exact moment a mistake has just been pointed out — the worst
    // possible time. If we are still on this page a moment later, nothing was submitted.
    orderForm.addEventListener('submit', () => {
      dropDraft();
      setTimeout(() => { if (document.body) saveDraft(); }, 1500);
    });

    // Offer it back, rather than filling it in silently — somebody opening a new order
    // means to start a new one, and last Tuesday's abandoned draft appearing by itself
    // is how a wrong order gets taken.
    const draft = readDraft();
    const hasOld = (window.KP_OLD_ITEMS && window.KP_OLD_ITEMS.length)
      || DRAFT_FIELDS.some(n => {
           const el = orderForm.querySelector('[name="' + n + '"]');
           return el && el.value;
         });
    if (draft && !hasOld && (draft.items || []).length + Object.keys(draft.fields || {}).length > 0) {
      const mins = Math.max(1, Math.round((Date.now() - (draft.at || 0)) / 60000));
      const when = mins < 60 ? mins + ' minute' + (mins === 1 ? '' : 's') + ' ago'
                             : Math.round(mins / 60) + ' hour' + (mins < 120 ? '' : 's') + ' ago';
      const bar = document.createElement('div');
      bar.className = 'alert alert-warning d-flex flex-wrap align-items-center gap-2';
      bar.innerHTML =
        '<div class="flex-grow-1"><strong>An unfinished order is saved on this computer</strong>'
        + ' <span class="small">— ' + esc(draft.fields.contact_name || draft.fields.customer_name || draft.fields.customer_phone || 'no name yet')
        + ', ' + (draft.items || []).length + ' item(s), left ' + when + '.</span></div>'
        + '<button type="button" class="btn btn-sm btn-warning" id="kpDraftRestore">Put it back</button>'
        + '<button type="button" class="btn btn-sm btn-outline-secondary" id="kpDraftDrop">Start fresh</button>';
      orderForm.parentNode.insertBefore(bar, orderForm);

      bar.querySelector('#kpDraftRestore').addEventListener('click', () => {
        Object.keys(draft.fields || {}).forEach(n => {
          const el = orderForm.querySelector('[name="' + n + '"]');
          if (el) el.value = draft.fields[n];
        });
        if (draft.customerId) {
          state.customerId = draft.customerId;
          const idEl = document.getElementById('customer_id');
          if (idEl) idEl.value = draft.customerId;
        }
        state.items = (draft.items || []).map(l => Object.assign({}, l));
        renderItems();
        bar.remove();
        kpToast('success', 'Put back what you had typed. Check it before saving.');
      });
      bar.querySelector('#kpDraftDrop').addEventListener('click', () => { dropDraft(); bar.remove(); });
    }
  }

  renderItems();
})();

/* ------------------------------------------------------------------ order hover card
   Point at a customer's name in the Orders list and that whole order appears beside it:
   what is in it, where each job has reached, who is holding it, what is paid, and — first —
   what somebody has to do about it.

   The name, not the row. A row is wide and is full of things being read and changed — a
   due date, a job number being corrected, a status being set — and a card that jumped out
   whenever the pointer crossed any of that would be in the way rather than useful. On the
   name it is unambiguous: that is the party you mean.

   The list only carries a URL per name; the card itself is fetched the moment one is
   pointed at and then kept, so a second look costs nothing. Fetching 25 full cards with
   the page would make the list slow for the sake of the one anybody actually looks at.

   Rules it follows:
     - a short delay before opening, so sliding the mouse down the list opens nothing
     - the card is part of the hover area, so you can move onto it and click its buttons
     - Escape closes it; so does moving away
     - it never opens on a touch screen, where there is no hovering and a tap should
       simply open the order
*/
(function () {
  const table = document.getElementById('ordersTable');
  if (!table) return;
  // A finger has no hover. On a tablet this would pop open on every tap and swallow it.
  if (!window.matchMedia || !window.matchMedia('(hover: hover) and (pointer: fine)').matches) return;

  const OPEN_DELAY = 320;    // long enough that passing over a row does not open it
  const CLOSE_DELAY = 180;   // long enough to move the mouse from row to card
  const cache = new Map();

  let card = null, openFor = null, openTimer = null, closeTimer = null, seq = 0;

  function build() {
    if (card) return card;
    card = document.createElement('div');
    card.className = 'kp-peek';
    card.setAttribute('role', 'dialog');
    card.setAttribute('aria-label', 'Order details');
    card.hidden = true;
    card.addEventListener('mouseenter', () => clearTimeout(closeTimer));
    card.addEventListener('mouseleave', scheduleClose);
    document.body.appendChild(card);
    return card;
  }

  /* Beside the name where there is room, otherwise on its other side; never off the top
     or bottom of the window. Measured after the content is in, because the height
     depends on how many jobs the order has. */
  function place(anchor) {
    const r = anchor.getBoundingClientRect();
    const c = card.getBoundingClientRect();
    const margin = 12;
    let left = r.right + margin;
    if (left + c.width > window.innerWidth - margin) {
      left = r.left - c.width - margin;              // flip to the left
    }
    if (left < margin) {
      left = Math.max(margin, window.innerWidth - c.width - margin);
    }
    let top = r.top + window.scrollY - 8;
    const lowest = window.scrollY + window.innerHeight - c.height - margin;
    if (top > lowest) top = lowest;
    if (top < window.scrollY + margin) top = window.scrollY + margin;
    card.style.left = Math.round(left) + 'px';
    card.style.top = Math.round(top) + 'px';
  }

  async function show(anchor) {
    const url = anchor.getAttribute('data-peek');
    if (!url) return;
    const mine = ++seq;
    build();

    let html = cache.get(url);
    if (html === undefined) {
      card.innerHTML = '<div class="kp-peek-loading">Loading…</div>';
      card.hidden = false;
      card.classList.remove('is-ready');
      place(anchor);
      try {
        const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        html = await res.text();
        cache.set(url, html);
      } catch (err) {
        // Say so plainly rather than leaving "Loading…" sitting there for ever.
        html = '<div class="kp-peek-loading">Could not load this order’s details.</div>';
      }
      if (mine !== seq) return;      // the pointer has moved on since this was asked for
    }
    card.innerHTML = html;
    // Anything in the card that posts should come back to the page it was opened from,
    // not to the card's own address, which is a fragment with no layout.
    card.querySelectorAll('input[data-back-here]').forEach(i => {
      i.value = location.pathname + location.search;
    });
    card.hidden = false;
    card.classList.add('is-ready');
    place(anchor);
    openFor = anchor;
  }

  function hide() {
    if (!card) return;
    card.hidden = true;
    card.classList.remove('is-ready');
    openFor = null;
    seq++;                            // abandon any fetch still in flight
  }

  function scheduleClose() {
    clearTimeout(openTimer);
    clearTimeout(closeTimer);
    closeTimer = setTimeout(hide, CLOSE_DELAY);
  }

  table.addEventListener('mouseover', e => {
    const link = e.target.closest('[data-peek]');
    if (!link) return;
    if (link === openFor) { clearTimeout(closeTimer); return; }
    clearTimeout(closeTimer);
    clearTimeout(openTimer);
    openTimer = setTimeout(() => show(link), OPEN_DELAY);
  });

  table.addEventListener('mouseleave', scheduleClose);
  table.addEventListener('mouseout', e => {
    const link = e.target.closest('[data-peek]');
    if (!link) return;
    const to = e.relatedTarget;
    if (to && (link.contains(to) || (card && card.contains(to)))) return;
    scheduleClose();
  });

  // The name is a link, so it already takes keyboard focus — show the card there too.
  table.addEventListener('focusin', e => {
    const link = e.target.closest('[data-peek]');
    if (!link) return;
    clearTimeout(closeTimer);
    clearTimeout(openTimer);
    openTimer = setTimeout(() => show(link), 60);
  });

  document.addEventListener('keydown', e => { if (e.key === 'Escape') hide(); });
  window.addEventListener('scroll', () => { if (openFor) place(openFor); }, { passive: true });
  window.addEventListener('resize', hide);
})();

/* --------------------------------------------------------------- searchable dropdowns
   A plain <select> only jumps to options whose text STARTS with what you type, and only
   while you keep typing fast enough — so on a list of twenty categories, typing "led" to
   reach "LED Boards" works by luck and typing "board" to reach it does not work at all.
   With the list sorted partly in capitals and partly not, the eye cannot help either.

   So: any <select data-searchable> gets a box you can type in, matching anywhere in the
   name, case and spacing ignored.

   The real <select> is kept and stays the only source of truth — its value is what the
   form posts and what the rest of this file reads, and every pick dispatches a real
   `change` event, so nothing else has to know this exists. */
(function () {
  const norm = s => String(s || '').toLowerCase().replace(/\s+/g, ' ').trim();
  // Its own copy: the esc() further up this file lives inside another closure, and a
  // category called "Boards & Signage" would otherwise be built straight into innerHTML.
  const esc = s => String(s == null ? '' : s)
    .replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

  function enhance(select) {
    if (select.dataset.searchReady) return;
    select.dataset.searchReady = '1';

    const options = [...select.options].map((o, i) => ({
      i, value: o.value, label: o.text.trim(), placeholder: o.value === '',
    }));

    const wrap = document.createElement('div');
    wrap.className = 'kp-select position-relative';
    select.parentNode.insertBefore(wrap, select);
    wrap.appendChild(select);
    select.classList.add('kp-select-native');

    const box = document.createElement('input');
    box.type = 'text';
    box.className = select.className.replace('kp-select-native', '').trim() || 'form-control';
    box.classList.remove('form-select');
    box.classList.add('form-control', 'kp-select-box');
    box.autocomplete = 'off';
    box.placeholder = select.dataset.searchable || 'Type to search…';
    if (select.id) box.setAttribute('aria-controls', select.id + '_list');
    box.setAttribute('role', 'combobox');
    box.setAttribute('aria-expanded', 'false');
    wrap.appendChild(box);

    const list = document.createElement('div');
    list.className = 'list-group kp-select-list d-none';
    if (select.id) list.id = select.id + '_list';
    wrap.appendChild(list);

    let shown = [], active = -1;

    const labelFor = v => (options.find(o => o.value === v) || {}).label || '';
    const sync = () => {
      const l = labelFor(select.value);
      box.value = select.value === '' ? '' : l;
      box.classList.toggle('kp-select-empty', select.value === '');
    };

    const close = () => {
      list.classList.add('d-none');
      box.setAttribute('aria-expanded', 'false');
      active = -1;
      sync();                      // undo any half-typed text
    };

    const draw = () => {
      list.innerHTML = shown.length
        ? shown.map((o, n) =>
            '<button type="button" class="list-group-item list-group-item-action kp-select-opt'
            + (n === active ? ' active' : '')
            + (o.value === select.value ? ' fw-semibold' : '')
            + '" data-value="' + esc(o.value) + '">' + esc(o.label) + '</button>').join('')
        : '<div class="list-group-item small text-muted">Nothing matches that.</div>';
      list.classList.remove('d-none');
      box.setAttribute('aria-expanded', 'true');
    };

    const filter = term => {
      const q = norm(term);
      // Everything when the box is empty or still shows the current choice, so clicking
      // the box opens the whole list rather than one row.
      shown = (q === '' || q === norm(labelFor(select.value)))
        ? options.filter(o => !o.placeholder)
        : options.filter(o => !o.placeholder && norm(o.label).includes(q));
      active = shown.length ? 0 : -1;
      draw();
    };

    const pick = value => {
      select.value = value;
      select.dispatchEvent(new Event('change', { bubbles: true }));
      close();
    };

    box.addEventListener('focus', () => filter(box.value));
    box.addEventListener('input', () => filter(box.value));
    box.addEventListener('keydown', e => {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        if (list.classList.contains('d-none')) { filter(box.value); return; }
        active = e.key === 'ArrowDown'
          ? Math.min(active + 1, shown.length - 1)
          : Math.max(active - 1, 0);
        draw();
        const on = list.querySelector('.kp-select-opt.active');
        if (on) on.scrollIntoView({ block: 'nearest' });
      } else if (e.key === 'Enter') {
        if (!list.classList.contains('d-none') && active >= 0) {
          e.preventDefault();
          pick(shown[active].value);
        }
      } else if (e.key === 'Escape') {
        if (!list.classList.contains('d-none')) { e.stopPropagation(); close(); }
      }
    });
    list.addEventListener('mousedown', e => {
      // mousedown, not click: blur would close the list before a click could land.
      const btn = e.target.closest('.kp-select-opt');
      if (!btn) return;
      e.preventDefault();
      pick(btn.dataset.value);
    });
    box.addEventListener('blur', () => setTimeout(close, 120));

    // Something else may set the value — reopening a line for editing, or a reset.
    select.addEventListener('change', sync);
    sync();
  }

  const scan = root => (root || document).querySelectorAll('select[data-searchable]').forEach(enhance);
  scan();
  // Modals build their contents before they are shown; catch anything added later.
  document.addEventListener('shown.bs.modal', e => scan(e.target));
})();
