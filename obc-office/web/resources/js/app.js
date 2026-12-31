import qrcode from 'qrcode-generator';

// Dependent district dropdowns: <select data-state-select="#district"> + <select id="district" data-districts='{"stateId":[[id,name],...]}'>
function bindStateDistrict(stateSel) {
    const target = document.querySelector(stateSel.dataset.stateSelect);
    if (!target) return;
    const map = JSON.parse(target.dataset.districts || '{}');
    const placeholder = target.dataset.placeholder || '— District —';
    const refill = () => {
        const current = target.dataset.value || target.value;
        target.innerHTML = '';
        target.append(new Option(placeholder, ''));
        (map[stateSel.value] || []).forEach(([id, name]) => {
            const o = new Option(name, id);
            if (String(id) === String(current)) o.selected = true;
            target.append(o);
        });
        target.dataset.value = '';
    };
    stateSel.addEventListener('change', () => { refill(); target.dispatchEvent(new Event('change')); });
    refill();
}

// Dependent block dropdown: <select data-block-select="#district" data-url=".../districts/__ID__/blocks" data-value="">
const blockCache = {};
function bindDistrictBlock(blockSel) {
    const district = document.querySelector(blockSel.dataset.blockSelect);
    if (!district) return;
    const placeholder = blockSel.dataset.placeholder || '— Block —';
    const refill = async () => {
        const current = blockSel.dataset.value || blockSel.value;
        blockSel.innerHTML = '';
        blockSel.append(new Option(placeholder, ''));
        const id = district.value;
        if (!id) { blockSel.disabled = true; return; }
        blockSel.disabled = false;
        try {
            blockCache[id] ??= fetch(blockSel.dataset.url.replace('__ID__', id), { headers: { Accept: 'application/json' } }).then((r) => r.json());
            (await blockCache[id]).forEach(([bid, name]) => {
                const o = new Option(name, bid);
                if (String(bid) === String(current)) o.selected = true;
                blockSel.append(o);
            });
        } catch { /* offline: leave empty */ }
        blockSel.dataset.value = '';
    };
    district.addEventListener('change', refill);
    refill();
}

document.addEventListener('DOMContentLoaded', () => {
    // QR codes: <div data-qr="https://…"></div>
    document.querySelectorAll('[data-qr]').forEach((el) => {
        const qr = qrcode(0, 'M');
        qr.addData(el.dataset.qr);
        qr.make();
        el.innerHTML = qr.createSvgTag({ cellSize: 6, margin: 2, scalable: true });
        el.querySelector('svg')?.setAttribute('role', 'img');
    });

    document.querySelectorAll('[data-state-select]').forEach(bindStateDistrict);
    document.querySelectorAll('[data-block-select]').forEach(bindDistrictBlock);

    // Confirm destructive actions
    document.querySelectorAll('form[data-confirm]').forEach((f) =>
        f.addEventListener('submit', (e) => { if (!confirm(f.dataset.confirm)) e.preventDefault(); }));

    // ---- Voice to text (browser speech recognition; Chrome/Edge, Android Chrome) ----------------
    // <button data-voice="#field" [data-voice-submit]>  ·  <span data-voice-lang> language toggle
    const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    const langKey = 'obc.voiceLang';
    const getLang = () => { try { return localStorage.getItem(langKey) || document.body.dataset.voiceLang || 'hi-IN'; } catch (e) { return document.body.dataset.voiceLang || 'hi-IN'; } };
    const setLang = (l) => { try { localStorage.setItem(langKey, l); } catch (e) {} paintLang(); };
    const paintLang = () => document.querySelectorAll('[data-voice-lang] button').forEach((b) => b.classList.toggle('active', b.dataset.lang === getLang()));
    document.querySelectorAll('[data-voice-lang]').forEach((el) => {
        if (!SR) { el.hidden = true; return; }
        el.hidden = false;
        el.querySelectorAll('button').forEach((b) => b.addEventListener('click', () => setLang(b.dataset.lang)));
    });
    paintLang();
    document.querySelectorAll('[data-voice]').forEach((btn) => {
        if (!SR) { btn.hidden = true; return; }
        btn.hidden = false;
        btn.addEventListener('click', () => {
            if (btn._rec) { btn._rec.stop(); return; }
            const target = document.querySelector(btn.dataset.voice);
            if (!target) return;
            const rec = new SR();
            rec.lang = getLang();
            rec.interimResults = true;
            rec.continuous = target.tagName === 'TEXTAREA';
            const base = target.value ? target.value.replace(/\s*$/, target.tagName === 'TEXTAREA' ? ' ' : '') : '';
            let finalText = '';
            rec.onresult = (e) => {
                let interim = '';
                for (let i = e.resultIndex; i < e.results.length; i++) {
                    const t = e.results[i][0].transcript;
                    if (e.results[i].isFinal) finalText += t + ' '; else interim += t;
                }
                target.value = target.tagName === 'TEXTAREA' ? base + finalText + interim : (finalText + interim).trim();
                target.dispatchEvent(new Event('input', { bubbles: true }));
            };
            rec.onerror = (e) => {
                if (e.error === 'not-allowed' || e.error === 'service-not-allowed') alert('Please allow microphone access for this site to use voice input.');
            };
            rec.onend = () => {
                btn._rec = null;
                btn.classList.remove('listening');
                btn.setAttribute('aria-pressed', 'false');
                if (btn.hasAttribute('data-voice-submit') && finalText.trim() && target.form) target.form.submit();
            };
            btn._rec = rec;
            btn.classList.add('listening');
            btn.setAttribute('aria-pressed', 'true');
            target.focus();
            rec.start();
        });
    });

    // Dropdown menus (<details data-menu>): close on outside click or Escape
    const menus = document.querySelectorAll('details[data-menu]');
    document.addEventListener('click', (e) => menus.forEach((m) => { if (m.open && !m.contains(e.target)) m.open = false; }));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') menus.forEach((m) => (m.open = false)); });

    // Mobile sidebar
    const toggle = document.getElementById('nav-toggle');
    const side = document.getElementById('sidebar');
    toggle?.addEventListener('click', () => side.classList.toggle('-translate-x-full'));

    // Photo preview
    document.querySelectorAll('input[type=file][data-preview]').forEach((inp) =>
        inp.addEventListener('change', () => {
            const img = document.querySelector(inp.dataset.preview);
            if (img && inp.files[0]) { img.src = URL.createObjectURL(inp.files[0]); img.classList.remove('hidden'); }
        }));

    // Auto-submit filter selects
    document.querySelectorAll('[data-autosubmit]').forEach((el) => el.addEventListener('change', () => el.form.submit()));

    // Copy-to-clipboard buttons
    document.querySelectorAll('[data-copy]').forEach((b) => b.addEventListener('click', async () => {
        await navigator.clipboard.writeText(document.querySelector(b.dataset.copy).value);
        const t = b.textContent; b.textContent = 'Copied ✓'; setTimeout(() => (b.textContent = t), 1500);
    }));
});
