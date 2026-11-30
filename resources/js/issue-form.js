/*
 * Form Terbitkan (Design System 8.4).
 * Kontrak API dari IssueController (branch Bima):
 *   GET /api/nomor?event_id&seri&tanggal_terbit&urut
 *   -> { bernomor, urut_saran, urut_aktif, nomor_lengkap, kode, penerbit, seri, tahun, is_available }
 * Bila endpoint belum tersedia, nomor dihitung lokal hanya untuk pratinjau.
 * Server tetap memvalidasi ulang semuanya.
 */
import { confirmDialog, setLoading, toast } from './app';

const ROMAN =['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
const pad3 = (n) => String(n).padStart(3, '0');

export function initIssueForm() {
    const form = document.getElementById('issue-form');
    if (!form) return;

    const events = JSON.parse(document.getElementById('events-data').textContent);
    const $ = (sel) => form.querySelector(sel);
    const f = {
        eventId: $('[name=event_id]'),
        search: $('#event-search'),
        list: $('#event-list'),
        judul: $('[name=judul_cetak]'),
        nama: $('[name=nama_peserta]'),
        seri: $('[name=seri]'),
        urut: $('[name=urut]'),
        terbit: $('[name=tanggal_terbit]'),
        program: $('[name=program]'),
        perusahaan: $('[name=perusahaan]'),
        mulai: $('[name=tanggal_mulai]'),
        selesai: $('[name=tanggal_selesai]'),
    };
    const ui = {
        seg: form.querySelector('.segmented'),
        counter: $('#nama-count'),
        useSuggest: $('#use-suggest'),
        restoreJudul: $('#restore-judul'),
        submit: $('#btn-submit'),
        reason: $('#submit-reason'),
        number: document.getElementById('sum-number'),
        noNumber: document.getElementById('sum-no-number'),
        file: document.getElementById('sum-file'),
        title: document.getElementById('sum-title'),
        warnings: document.getElementById('sum-warnings'),
        source: document.getElementById('sum-source'),
        dateErr: $('#selesai-error'),
        dateNote: $('#tanggal-note'),
    };

    let jenis = form.querySelector('[name=jenis]:checked').value;
    let event = events.find((e) => String(e.id) === f.eventId.value) ?? null;
    let suggestion = null;
    let urutTouched = Boolean(f.urut.value);
    let activeIndex = -1;
    let sameName = []; // FM-11: sertifikat terbit dengan nama yang sama pada kegiatan ini
    let overflow = null; // PD-05/06: field yang tidak muat di sertifikat menurut renderer
    const FIELD_LABEL = { nama_peserta: 'Nama peserta', judul_cetak: 'Judul pada sertifikat', program: 'Program' };
    // Baris judul seminar hasil pengepasan server; hanya dipakai selama judulnya masih sama.
    let fitted = null;

    /* ---------- Jenis ---------- */
    function applyJenis() {
        const idx = jenis === 'seminar' ? 0 : 1;
        ui.seg.style.setProperty('--index', idx);
        form.querySelectorAll('[data-for]').forEach((group) => {
            const show = group.dataset.for === jenis;
            group.hidden = !show;
            // Field tersembunyi dinonaktifkan agar tidak ikut terkirim.
            group.querySelectorAll('input, select, textarea').forEach((el) => (el.disabled = !show));
        });
        $('#event-label').textContent = jenis === 'seminar' ? 'Kegiatan' : 'Bootcamp';
        f.search.placeholder = jenis === 'seminar' ? 'Cari kode atau judul seminar' : 'Cari bootcamp';
        if (event && event.jenis !== jenis) selectEvent(null);
    }

    form.querySelectorAll('[name=jenis]').forEach((r) =>
        r.addEventListener('change', () => { jenis = r.value; applyJenis(); render(); }),
    );

    /* ---------- Dropdown kegiatan dengan pencarian ---------- */
    function options() {
        const q = f.search.value.trim().toLowerCase();
        const pickedLabel = event ? label(event).toLowerCase() : null;
        return events.filter((e) => e.jenis === jenis && e.aktif
            && (!q || q === pickedLabel || `${e.kode} ${e.judul}`.toLowerCase().includes(q)));
    }
    const label = (e) => `${e.kode} - ${e.judul}`;

    function openList() {
        const opts = options();
        f.list.replaceChildren(...(opts.length ? opts.map((e, i) => {
            const li = document.createElement('li');
            li.className = 'combo-option' + (event?.id === e.id ? ' is-active' : '');
            li.id = `ev-${e.id}`;
            li.setAttribute('role', 'option');
            li.setAttribute('aria-selected', String(i === activeIndex));
            li.innerHTML = '<span class="num text-sm font-semibold text-brand w-10 flex-none"></span><span class="text-sm text-fg"></span>';
            li.children[0].textContent = e.kode;
            li.children[1].textContent = e.judul;
            li.addEventListener('mousedown', (ev) => { ev.preventDefault(); selectEvent(e); closeList(); });
            return li;
        }) : [Object.assign(document.createElement('li'), {
            className: 'px-3 py-4 text-sm text-muted',
            textContent: 'Tidak ada kegiatan aktif yang cocok. Admin dapat menambahkannya di halaman Kegiatan.',
        })]));
        f.list.hidden = false;
        f.search.setAttribute('aria-expanded', 'true');
    }
    function closeList() {
        f.list.hidden = true;
        activeIndex = -1;
        f.search.setAttribute('aria-expanded', 'false');
        if (event) f.search.value = label(event);
    }

    f.search.addEventListener('focus', () => { f.search.select(); openList(); });
    f.search.addEventListener('input', () => { activeIndex = 0; openList(); });
    f.search.addEventListener('blur', closeList);
    f.search.addEventListener('keydown', (e) => {
        const opts = options();
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            activeIndex = (activeIndex + (e.key === 'ArrowDown' ? 1 : -1) + opts.length) % opts.length;
            openList();
            f.list.children[activeIndex]?.scrollIntoView({ block: 'nearest' });
            f.search.setAttribute('aria-activedescendant', `ev-${opts[activeIndex]?.id}`);
        } else if (e.key === 'Enter') {
            if (!f.list.hidden && opts[Math.max(activeIndex, 0)]) {
                e.preventDefault();
                selectEvent(opts[Math.max(activeIndex, 0)]);
                closeList();
            }
        } else if (e.key === 'Escape') {
            closeList();
        }
    });

    function selectEvent(e) {
        event = e;
        f.eventId.value = e ? e.id : '';
        f.search.value = e ? label(e) : '';
        if (e) {
            if (jenis === 'seminar') f.judul.value = e.judul;
            else if (!f.program.value || f.program.dataset.auto) { f.program.value = e.program_default ?? ''; f.program.dataset.auto = '1'; }
        }
        urutTouched = false;
        suggestion = null;
        render();
        requestSuggestion();
    }

    /* ---------- Saran nomor ---------- */
    let timer;
    let reqId = 0;
    function requestSuggestion() {
        clearTimeout(timer);
        if (!event) return;
        timer = setTimeout(async () => {
            const id = ++reqId;
            const params = { event_id: event.id, seri: f.seri.value || 1, tanggal_terbit: f.terbit.value };
            if (urutTouched && f.urut.value) params.urut = f.urut.value;
            let data;
            try {
                data = (await window.axios.get('/api/nomor', { params })).data;
                data.source = 'server';
            } catch {
                data = localSuggestion();
            }
            if (id !== reqId) return; // jawaban usang
            suggestion = data;
            if (!urutTouched && data.urut_saran) f.urut.value = data.urut_saran;
            render();
        }, 220);
    }

    /* ---------- Pemeriksaan di latar: nama ganda (FM-11) dan teks muat (PD-05/06) ---------- */
    let sameTimer, sameKey = '';
    function checkSameName() {
        const nama = f.nama.value.trim();
        const key = `${event?.id}|${nama.toLowerCase()}`;
        if (key === sameKey) return;
        sameKey = key;
        clearTimeout(sameTimer);
        sameName = [];
        if (!event || nama.length < 2) return;
        sameTimer = setTimeout(async () => {
            try {
                const { data } = await window.axios.get('/api/nama-sama', { params: { event_id: event.id, nama } });
                if (key !== sameKey) return;
                sameName = data;
                renderWarnings(...state());
            } catch { /* peringatan saja; abaikan bila gagal */ }
        }, 400);
    }

    let fitTimer, fitKey = '';
    function checkFit(complete) {
        const key = complete ? [jenis, event?.id, f.nama.value, f.judul.value, f.program.value, f.perusahaan.value].join('|') : '';
        if (key === fitKey) return;
        fitKey = key;
        clearTimeout(fitTimer);
        overflow = null;
        if (!complete) return;
        fitTimer = setTimeout(async () => {
            try {
                const { data } = await window.axios.post('/api/cek-teks', new FormData(form), { headers: { Accept: 'application/json' } });
                if (key !== fitKey) return;
                overflow = data.muat === false ? data.field : null;
                if (data.judul) fitted = { judul: f.judul.value, baris: data.judul };
                renderTitle();
                renderWarnings(...state());
                renderSubmit(...state());
            } catch { /* validasi belum lengkap; server tetap memeriksa saat terbit */ }
        }, 700);
    }

    function localSuggestion() {
        const d = new Date(f.terbit.value || Date.now());
        const urut = Number(urutTouched && f.urut.value ? f.urut.value : 1);
        return {
            bernomor: event.bernomor, urut_saran: event.bernomor ? 1 : null, urut_aktif: urut,
            kode: event.kode, penerbit: event.penerbit, seri: Number(f.seri.value || 1), tahun: d.getFullYear(),
            nomor_lengkap: null, is_available: true, source: 'local',
        };
    }

    f.seri.addEventListener('input', requestSuggestion);
    f.terbit.addEventListener('change', () => { requestSuggestion(); render(); });
    f.urut.addEventListener('input', () => { urutTouched = true; requestSuggestion(); render(); });
    ui.useSuggest.addEventListener('click', () => {
        urutTouched = false;
        f.urut.value = suggestion?.urut_saran ?? '';
        requestSuggestion();
        render();
    });

    /* ---------- Bantuan isian ---------- */
    $('#tidy-name').addEventListener('click', () => {
        f.nama.value = f.nama.value.trim().replace(/\s+/g, ' ').toLowerCase()
            .replace(/(^|[\s-])(\p{L})/gu, (m, sep, ch) => sep + ch.toUpperCase());
        render();
    });
    ui.restoreJudul.addEventListener('click', () => { f.judul.value = event?.judul ?? ''; render(); });
    f.program.addEventListener('input', () => delete f.program.dataset.auto);

    $('#btn-reset').addEventListener('click', async () => {
        const fields = [f.nama, f.judul, f.urut, f.program, f.perusahaan, f.mulai, f.selesai];
        if (fields.some((el) => el.value) && !(await confirmDialog({
            title: 'Kosongkan form?',
            message: 'Semua isian dihapus. Jenis dan kegiatan tetap terpilih.',
            confirm: 'Kosongkan',
            icon: 'ph-eraser',
        }))) return;
        fields.forEach((el) => (el.value = ''));
        if (event && jenis === 'seminar') f.judul.value = event.judul;
        if (event && jenis === 'bootcamp') f.program.value = event.program_default ?? '';
        urutTouched = false;
        requestSuggestion();
        render();
        f.nama.focus();
    });

    form.addEventListener('input', render);

    /* ---------- Panel ringkasan ---------- */
    function currentSegments() {
        const d = f.terbit.value ? new Date(f.terbit.value) : new Date();
        const s = suggestion;
        return {
            kode: event?.kode ?? '-',
            seri: pad3(s?.seri ?? (f.seri.value || 1)),
            urut: f.urut.value ? pad3(f.urut.value) : '-',
            penerbit: event?.penerbit ?? '-',
            bulan: ROMAN[d.getMonth()],
            tahun: String(d.getFullYear()),
        };
    }

    function setSeg(key, value) {
        const el = ui.number.querySelector(`[data-seg=${key}]`);
        if (el.textContent === value) return;
        el.textContent = value;
        el.classList.remove('flash');
        void el.offsetWidth; // ulang animasi
        el.classList.add('flash');
    }

    function state() {
        const bernomor = jenis === 'seminar' ? (event?.bernomor ?? true) : Boolean(event?.bernomor);
        const badDates = Boolean(f.mulai.value && f.selesai.value && f.selesai.value < f.mulai.value);
        return [bernomor, badDates];
    }

    // Judul kegiatan boleh lebih panjang daripada batas judul tercetak, jadi periksa di sini.
    const judulKepanjangan = () => jenis === 'seminar' && f.judul.value.length > 200;

    function render() {
        const [bernomor] = state();
        ui.number.hidden = !bernomor;
        ui.noNumber.hidden = bernomor;
        form.querySelectorAll('[data-numbered]').forEach((el) => {
            el.hidden = !bernomor;
            el.querySelectorAll('input').forEach((i) => (i.disabled = !bernomor));
        });
        const segs = currentSegments();
        Object.entries(segs).forEach(([k, v]) => setSeg(k, v));
        const copyBtn = document.getElementById('copy-number');
        copyBtn.hidden = !(bernomor && event && f.urut.value);
        copyBtn.dataset.copy = Object.values(segs).join('/');

        ui.source.hidden = !(suggestion?.source === 'local');

        // Nama berkas: Sertifikat_Seminar_Muammal_Hamidy.pdf
        const slug = f.nama.value.trim().replace(/[^\p{L}\s-]/gu, '').replace(/\s+/g, '_');
        ui.file.textContent = `Sertifikat_${jenis === 'seminar' ? 'Seminar' : 'Bootcamp'}_${slug || 'Nama_Peserta'}.pdf`;

        renderTitle();
        ui.dateNote.hidden = !(jenis === 'bootcamp' && event && !event.bernomor);

        ui.counter.textContent = `${f.nama.value.length}/100`;
        ui.restoreJudul.hidden = !(event && jenis === 'seminar' && f.judul.value !== event.judul);
        ui.useSuggest.hidden = !(bernomor && suggestion?.urut_saran && urutTouched && Number(f.urut.value) !== suggestion.urut_saran);

        const [, badDates] = state();
        ui.dateErr.hidden = !badDates;
        f.selesai.setAttribute('aria-invalid', String(badDates));

        // Pemeriksaan latar dijadwalkan dulu agar hasil lama dibuang sebelum peringatan digambar.
        checkSameName();
        checkFit(renderSubmit(bernomor, badDates));
        renderWarnings(bernomor, badDates);
        renderSubmit(bernomor, badDates);
    }

    /* Judul tercetak, satu baris per baris sertifikat (Design System 8.3). */
    function renderTitle() {
        const lines = jenis === 'seminar'
            ? (fitted?.judul === f.judul.value ? fitted.baris : [f.judul.value])
            : event ? [event.bernomor ? ui.title.dataset.bernomor : ui.title.dataset.tanpaNomor, event.judul, f.program.value] : [];
        const title = lines.filter(Boolean).join('\n');
        ui.title.textContent = title || 'Pilih kegiatan untuk melihat judul.';
        ui.title.classList.toggle('text-muted', !title);
    }

    function renderWarnings(bernomor, badDates) {
        const w = [];
        if (suggestion && bernomor && suggestion.is_available === false) w.push(['danger', `Nomor ${suggestion.nomor_lengkap} sudah dipakai${suggestion.dipakai_oleh ? ` oleh ${suggestion.dipakai_oleh}` : ''}. Gunakan nomor urut ${suggestion.urut_saran}.`]);
        if (f.terbit.value && Math.abs(new Date(f.terbit.value) - Date.now()) > 365 * 864e5) w.push(['warning', 'Tanggal terbit lebih dari satu tahun dari hari ini.']);
        if (judulKepanjangan()) w.push(['danger', `Judul ${f.judul.value.length} karakter, batasnya 200. Persingkat pada kolom Judul pada sertifikat.`]);
        if (overflow === 'judul_cetak') w.push(['danger', jenis === 'seminar'
            ? 'Judul terlalu panjang untuk muat di sertifikat. Persingkat pada kolom Judul pada sertifikat.'
            : 'Judul bootcamp terlalu panjang untuk muat di sertifikat. Admin perlu mempersingkatnya di halaman Kegiatan.']);
        else if (overflow) w.push(['danger', `${FIELD_LABEL[overflow] ?? 'Teks'} tidak muat di sertifikat walau huruf sudah diperkecil. Persingkat dulu sebelum menerbitkan.`]);
        else if (f.nama.value.length > 50) w.push(['warning', 'Nama sangat panjang, ukuran huruf di sertifikat akan mengecil.']);
        if (sameName.length) {
            const nomor = sameName.map((c) => c.nomor ? `nomor ${c.nomor}` : `tanggal ${c.tanggal}`).join(', ');
            w.push(['warning', `${f.nama.value.trim()} sudah punya sertifikat pada kegiatan ini dengan ${nomor}. Lanjutkan hanya bila ini orang yang berbeda atau memang perlu diterbitkan ulang.`]);
        }
        if (badDates) w.push(['danger', 'Tanggal selesai tidak boleh sebelum tanggal mulai.']);
        if (f.nama.value && !/^[\p{L}\s.,'\-]+$/u.test(f.nama.value)) w.push(['danger', 'Nama hanya boleh berisi huruf, spasi, titik, koma, apostrof, dan tanda hubung.']);

        ui.warnings.replaceChildren(...w.map(([variant, text]) => {
            const li = document.createElement('li');
            li.className = `alert alert-${variant} !py-2.5`;
            li.innerHTML = `<i class="ph-fill ${variant === 'danger' ? 'ph-warning-octagon' : 'ph-warning'}"></i><span></span>`;
            li.querySelector('span').textContent = text;
            return li;
        }));
        ui.warnings.closest('[data-warnings]').hidden = w.length === 0;
    }

    function renderSubmit(bernomor, badDates) {
        const missing = [];
        if (!event) missing.push(jenis === 'seminar' ? 'kegiatan' : 'bootcamp');
        if (f.nama.value.trim().length < 2) missing.push('nama peserta');
        if (!f.terbit.value) missing.push('tanggal terbit');
        if (jenis === 'seminar' && bernomor && !f.urut.value) missing.push('nomor urut');
        if (jenis === 'bootcamp') {
            if (!f.program.value.trim()) missing.push('program');
            if (!f.mulai.value) missing.push('tanggal mulai');
            if (!f.selesai.value) missing.push('tanggal selesai');
        }
        const complete = missing.length === 0 && !badDates && !judulKepanjangan();
        ui.submit.disabled = !complete || Boolean(overflow);
        ui.reason.textContent = missing.length ? `Lengkapi ${missing.join(', ')}.`
            : badDates ? 'Perbaiki tanggal selesai.'
            : judulKepanjangan() ? 'Persingkat judul pada sertifikat menjadi paling banyak 200 karakter.'
            : overflow ? `Persingkat ${(FIELD_LABEL[overflow] ?? 'teks').toLowerCase()} agar muat di sertifikat.` : '';
        return complete;
    }

    /* ---------- Kirim: Terbitkan & Unduh / Pratinjau ---------- */
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = e.submitter;
        const isPreview = btn?.formAction?.endsWith('/pratinjau');
        // Jendela dibuka sinkron agar tidak diblokir popup blocker, lalu diisi PDF.
        const win = isPreview ? window.open('', '_blank') : null;
        clearErrors();
        setLoading(btn, true);
        try {
            const res = await window.axios.post(isPreview ? btn.formAction : form.action, new FormData(form), {
                responseType: 'blob',
                headers: { Accept: 'application/json' },
            });
            const url = URL.createObjectURL(res.data);
            if (isPreview) {
                win.location = url;
            } else {
                const a = Object.assign(document.createElement('a'), { href: url, download: filenameFrom(res) });
                a.click();
                const nomor = res.headers['x-certificate-number'];
                toast(`Sertifikat atas nama ${f.nama.value.trim()} diterbitkan${nomor ? ` dengan nomor ${nomor}` : ''}. Unduhan dimulai.`, 'success');
                // Siap untuk peserta berikutnya: kegiatan, seri, tanggal tetap.
                f.nama.value = '';
                urutTouched = false;
                requestSuggestion();
                render();
                f.nama.focus();
            }
            setTimeout(() => URL.revokeObjectURL(url), 60_000);
        } catch (ex) {
            win?.close();
            await showError(ex);
        } finally {
            setLoading(btn, false);
            render();
        }
    });

    function filenameFrom(res) {
        const m = /filename="?([^"]+)"?/.exec(res.headers['content-disposition'] ?? '');
        return m ? m[1] : ui.file.textContent;
    }

    async function showError(ex) {
        let body = {};
        try { body = JSON.parse(await ex.response?.data?.text()); } catch { /* bukan JSON */ }
        if (ex.response?.status === 422 && body.errors) {
            Object.entries(body.errors).forEach(([name, msgs]) => {
                const input = form.querySelector(`[name="${name}"]`);
                const fieldEl = input?.closest('.field') ?? (name === 'event_id' ? f.search.closest('.field') : null);
                if (!fieldEl) return;
                (input?.type === 'hidden' ? f.search : input)?.setAttribute('aria-invalid', 'true');
                const p = document.createElement('p');
                p.className = 'error';
                p.dataset.clientError = '';
                p.innerHTML = '<i class="ph-fill ph-warning-circle"></i><span></span>';
                p.querySelector('span').textContent = msgs[0];
                fieldEl.append(p);
            });
            showSummary(Object.entries(body.errors).map(([name, msgs]) => [name, msgs[0]]));
            toast('Periksa kembali isian yang ditandai.', 'warning');
        } else if (ex.response?.status === 419) {
            toast('Sesi form berakhir. Muat ulang halaman lalu coba lagi.', 'danger');
        } else if (ex.response?.status === 401) {
            toast('Sesi Anda berakhir. Silakan masuk lagi.', 'danger');
            setTimeout(() => location.assign('/masuk'), 2500);
        } else if (ex.response?.status === 429) {
            toast(`Terlalu banyak permintaan. Coba lagi dalam ${ex.response.headers['retry-after'] ?? 60} detik.`, 'warning');
        } else {
            toast(body.message && ex.response?.status < 500
                ? body.message
                : `Sertifikat belum bisa dibuat dan nomor tidak terpakai. Coba lagi. Bila berulang, hubungi admin${body.ref ? ` dengan kode ${body.ref}` : ''}.`, 'danger');
            requestSuggestion();
        }
    }

    /* Lihat Layout Contoh: PDF contoh jenis yang sedang dipilih, dimuat saat dialog dibuka. */
    const layoutModal = document.getElementById('layout-modal');
    layoutModal?.addEventListener('modal:open', () => {
        let url = layoutModal.dataset.url.replace('__jenis__', jenis);
        if (jenis === 'bootcamp') url += `?bernomor=${event && !event.bernomor ? 0 : 1}`;
        layoutModal.querySelector('iframe').src = `${url}#view=Fit&toolbar=0&navpanes=0`;
        layoutModal.querySelector('a').href = url;
        layoutModal.querySelector('[data-layout-jenis]').textContent = jenis === 'seminar' ? 'Seminar/Webinar' : 'Bootcamp/Magang';
    });

    /* FM-10: ringkasan kesalahan di atas form, tiap butir membawa ke field-nya. */
    function showSummary(items) {
        const box = document.getElementById('error-summary');
        const list = box.querySelector('ul');
        list.replaceChildren(...items.map(([name, msg]) => {
            const li = document.createElement('li');
            const a = Object.assign(document.createElement('a'), { href: '#', textContent: msg, className: 'underline underline-offset-2' });
            a.addEventListener('click', (e) => {
                e.preventDefault();
                const input = form.querySelector(`[name="${name}"]`);
                (input?.type === 'hidden' ? f.search : input)?.focus();
            });
            li.append(a);
            return li;
        }));
        box.hidden = false;
        box.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        box.focus({ preventScroll: true });
    }

    function clearErrors() {
        const box = document.getElementById('error-summary');
        if (box) box.hidden = true;
        form.querySelectorAll('[data-client-error]').forEach((el) => el.remove());
        form.querySelectorAll('[aria-invalid="true"]').forEach((el) => el.removeAttribute('aria-invalid'));
    }

    applyJenis();
    render();
    if (event) requestSuggestion();
}
