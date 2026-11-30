(() => {
    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
    const rupiah = (value) => 'Rp' + Number(value).toLocaleString('id-ID');
    const digits = (value) => value.replace(/\D/g, '');
    const dateTime = (value) => new Date(value).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' });

    let token = sessionStorage.getItem('dompetku_token');
    let me = null;
    let reset = null;
    let toastTimer;

    class ApiError extends Error {
        constructor(message, status) {
            super(message);
            this.status = status;
        }
    }

    // Pesan validasi bawaan Laravel berbahasa Inggris, pesan buatan DompetKu sudah berbahasa Indonesia.
    function translate(body, status) {
        const [field, messages] = Object.entries(body.errors ?? {})[0] ?? [];
        const text = messages?.[0] ?? '';
        const english = /^The /.test(text);

        if (field && !english) return text;
        if (field === 'email' && text.includes('taken')) return 'Email sudah terdaftar.';
        if (field === 'email') return 'Format email belum benar.';
        if (field === 'password' && text.includes('confirmation')) return 'Ulangi password baru belum sama.';
        if (field === 'password') return 'Password harus 8 sampai 72 karakter.';
        if (field === 'pin' && text.includes('confirmation')) return 'Ulangi PIN belum sama.';
        if (field === 'pin') return 'PIN harus 6 angka.';
        if (field === 'current_password') return 'Isi password saat ini.';
        if (field === 'name') return 'Isi nama kamu.';
        if (field === 'to_wallet_id') return 'Dompet tujuan tidak ditemukan.';
        if (field === 'amount') return text.includes('at least') ? 'Nominal minimal Rp1.000.' : 'Nominal tidak valid.';
        if (status === 429) return 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.';
        if (status >= 500) return 'Server sedang bermasalah. Coba lagi.';

        return body.message || 'Permintaan gagal. Coba lagi.';
    }

    async function api(path, { method = 'GET', body, headers = {} } = {}) {
        const usedToken = token;
        let response;

        try {
            response = await fetch('/api' + path, {
                method,
                headers: {
                    Accept: 'application/json',
                    ...(body && { 'Content-Type': 'application/json' }),
                    ...(usedToken && { Authorization: 'Bearer ' + usedToken }),
                    ...headers,
                },
                body: body && JSON.stringify(body),
            });
        } catch {
            throw new ApiError('Tidak dapat terhubung ke server. Coba lagi.', 0);
        }

        const data = await response.json().catch(() => ({}));

        if (response.status === 401 && usedToken && usedToken === token) {
            showAuth('Sesi berakhir. Silakan masuk lagi.');
        }
        if (!response.ok) {
            throw new ApiError(translate(data, response.status), response.status);
        }

        return data;
    }

    function toast(text) {
        const element = $('#toast');
        element.textContent = text;
        element.classList.add('show');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => element.classList.remove('show'), 3500);
    }

    function setToken(value) {
        token = value;
        value ? sessionStorage.setItem('dompetku_token', value) : sessionStorage.removeItem('dompetku_token');
    }

    function say(form, text, ok = false) {
        const message = $('.message', form);
        message.textContent = text;
        message.classList.toggle('ok', ok);
    }

    function clearForms() {
        $$('form').forEach((form) => {
            form.reset();
            if ($('.message', form)) say(form, '');
        });
    }

    function node(tag, className, text) {
        const element = document.createElement(tag);
        if (className) element.className = className;
        if (text !== undefined) element.textContent = text;
        return element;
    }

    // ---------- Masuk, daftar, lupa password ----------

    function showAuth(text = '') {
        setToken(null);
        me = null;
        clearForms();
        $('#history').replaceChildren();
        $('#detail').open && $('#detail').close();
        $('#app').hidden = true;
        $('#auth').hidden = false;
        showForm('login');
        say($('#login-form'), text);
    }

    function showForm(name) {
        ['login', 'register', 'forgot', 'reset'].forEach((form) => {
            $(`#${form}-form`).hidden = form !== name;
        });
        $(`#${name}-form input`)?.focus({ preventScroll: true });
    }

    function onSubmit(selector, action) {
        const form = $(selector);

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const button = $('[type=submit]', form);
            if (button.disabled) return;

            button.disabled = true;
            say(form, '');

            try {
                await action(form, Object.fromEntries(new FormData(form)));
            } catch (error) {
                if (!$('.message', form).textContent) say(form, error.message);
            } finally {
                button.disabled = false;
            }
        });
    }

    function requireFilled(values, ...names) {
        if ((names.length ? names : Object.keys(values)).some((name) => !String(values[name] ?? '').trim())) {
            throw new Error('Semua kolom wajib diisi.');
        }
    }

    function checkNewPassword(values) {
        if (values.password.length < 8) throw new Error('Password baru minimal 8 karakter.');
        if (values.password !== values.password_confirmation) throw new Error('Ulangi password baru belum sama.');
    }

    onSubmit('#login-form', async (form, values) => {
        requireFilled(values);
        const { data } = await api('/login', { method: 'POST', body: values });
        setToken(data.token);
        await openApp();
        form.reset();
    });

    onSubmit('#register-form', async (form, values) => {
        requireFilled(values);
        if (values.password.length < 8) throw new Error('Password minimal 8 karakter.');
        const { data } = await api('/register', { method: 'POST', body: values });
        setToken(data.token);
        await openApp();
        form.reset();
    });

    onSubmit('#forgot-form', async (form, values) => {
        requireFilled(values);
        const { message } = await api('/forgot-password', { method: 'POST', body: values });
        form.reset();
        say(form, message, true);
    });

    onSubmit('#reset-form', async (form, values) => {
        requireFilled(values);
        checkNewPassword(values);
        const { message } = await api('/reset-password', { method: 'POST', body: { ...values, ...reset } });
        const email = reset.email;
        reset = null;
        form.reset();
        showForm('login');
        $('#login-form [name=email]').value = email;
        say($('#login-form'), message, true);
    });

    // ---------- Dompet ----------

    function fillUser() {
        $$('.user-name').forEach((element) => { element.textContent = me.name; });
        $$('.user-email').forEach((element) => { element.textContent = me.email; });
        $$('.wallet-id').forEach((element) => { element.textContent = me.wallet?.id ?? '-'; });
        $('#pin-missing').hidden = me.has_pin;
        $('#pin-field').hidden = !me.has_pin;
        $('#pin-status').textContent = me.has_pin
            ? 'PIN sudah aktif. Isi form di bawah untuk menggantinya.'
            : 'Kamu belum punya PIN. Buat PIN agar bisa transfer.';
        $('#pin-status').classList.toggle('ready', me.has_pin);
    }

    function historyRow(item) {
        const incoming = item.direction === 'in';
        const topup = item.type === 'topup';
        const row = node('li');
        const button = node('button', 'tx');
        button.type = 'button';
        button.dataset.id = item.id;

        const mark = node('span', incoming ? 'mark in' : 'mark');
        mark.innerHTML = `<svg aria-hidden="true"><use href="#${topup ? 'plus' : incoming ? 'in' : 'out'}"/></svg>`;

        const entry = node('span', 'entry');
        entry.append(
            node('strong', '', topup ? 'Top-up' : incoming ? 'Transfer masuk' : 'Transfer keluar'),
            node('small', '', dateTime(item.created_at)),
        );

        const chevron = node('span', 'chevron');
        chevron.innerHTML = '<svg aria-hidden="true"><use href="#chevron"/></svg>';

        button.append(
            mark,
            entry,
            node('span', incoming ? 'amount in' : 'amount', (incoming ? '+' : '−') + rupiah(item.amount)),
            chevron,
            node('span', 'flow', `Saldo ${rupiah(item.balance_before)} menjadi ${rupiah(item.balance_after)}`),
        );
        row.append(button);

        return row;
    }

    async function refresh() {
        // Endpoint ini mengembalikan dompet yang sudah ada, atau membuatnya jika belum.
        const { data: wallet } = await api('/wallets/register', { method: 'POST' });
        const [{ data: current }, { data: items }] = await Promise.all([
            api('/wallets/' + wallet.id),
            api('/transactions'),
        ]);

        me.wallet = wallet;
        fillUser();
        $('#balance').textContent = rupiah(current.balance);
        $('#frozen-note').hidden = !current.is_frozen;
        $('#history').replaceChildren(...items.map(historyRow));
        $('#history-empty').hidden = items.length > 0;
    }

    async function openApp() {
        ({ data: me } = await api('/profile'));
        await refresh();
        fillProfileForm();
        showView('wallet');
        $('#auth').hidden = true;
        $('#app').hidden = false;
    }

    // Key yang sama dipakai lagi hanya bila hasil percobaan sebelumnya tidak diketahui
    // (koneksi putus atau error server), supaya saldo tidak diproses dua kali.
    function newKey() {
        const bytes = crypto.getRandomValues(new Uint8Array(16));
        return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
    }

    function moneyForm(selector, path, buildBody, successText) {
        let pending = null;

        onSubmit(selector, async (form, values) => {
            const body = buildBody(values);
            if (body.amount < 1000) throw new Error('Nominal minimal Rp1.000.');

            // PIN tidak ikut dibandingkan: PIN salah selalu ditolak (4xx), jadi key baru dibuat.
            const { pin, ...compared } = body;
            const signature = token + JSON.stringify(compared);
            if (pending?.signature !== signature) pending = { signature, key: newKey() };

            try {
                await api(path, { method: 'POST', body, headers: { 'Idempotency-Key': pending.key } });
            } catch (error) {
                if (error.status >= 400 && error.status < 500) pending = null;
                if ($('[name=pin]', form)) $('[name=pin]', form).value = '';
                throw error;
            }

            pending = null;
            form.reset();
            toast(successText(body));

            try {
                await refresh();
            } catch {
                toast('Transaksi berhasil, tetapi saldo belum termuat. Muat ulang halaman.');
            }
        });
    }

    moneyForm(
        '#topup-form',
        '/wallets/topup',
        (values) => ({ amount: Number(digits(values.amount)) }),
        (body) => `Top-up ${rupiah(body.amount)} berhasil`,
    );

    moneyForm(
        '#transfer-form',
        '/wallets/transfer',
        (values) => {
            if (!me.has_pin) throw new Error('Buat PIN transaksi dulu di halaman Profil.');
            const to = Number(digits(values.to_wallet_id));
            if (!to) throw new Error('Isi nomor dompet tujuan.');
            if (!/^\d{6}$/.test(values.pin)) throw new Error('PIN harus 6 angka.');
            return { to_wallet_id: to, amount: Number(digits(values.amount)), pin: values.pin };
        },
        (body) => `Transfer ${rupiah(body.amount)} berhasil`,
    );

    // ---------- Detail transaksi ----------

    async function openDetail(id) {
        const dialog = $('#detail');
        const list = $('#detail-list');
        list.replaceChildren();
        $('#detail-mark').replaceChildren();
        $('#detail-amount').textContent = '';
        $('#detail-title').textContent = 'Memuat…';
        say(dialog, '');
        dialog.showModal();

        try {
            const { data } = await api('/transactions/' + id);
            const incoming = data.direction === 'in';
            const topup = data.type === 'topup';
            const title = topup ? 'Top-up' : incoming ? 'Transfer masuk' : 'Transfer keluar';

            $('#detail-title').textContent = title;
            $('#detail-mark').className = incoming ? 'mark in' : 'mark';
            $('#detail-mark').innerHTML = `<svg aria-hidden="true"><use href="#${topup ? 'plus' : incoming ? 'in' : 'out'}"/></svg>`;
            $('#detail-amount').className = incoming ? 'detail-amount in' : 'detail-amount';
            $('#detail-amount').textContent = (incoming ? '+' : '−') + rupiah(data.amount);

            const rows = [
                ['No. transaksi', '#' + data.id],
                ['Waktu', dateTime(data.created_at)],
                ...(data.counterparty ? [[incoming ? 'Dari' : 'Ke', `${data.counterparty.name} · Dompet ${data.counterparty.wallet_id}`]] : []),
                ['Saldo sebelum', rupiah(data.balance_before)],
                ['Saldo sesudah', rupiah(data.balance_after)],
                ['Keterangan', data.description || '-'],
            ];

            list.replaceChildren(...rows.flatMap(([term, value]) => [node('dt', '', term), node('dd', '', value)]));
        } catch (error) {
            $('#detail-title').textContent = 'Detail transaksi';
            if (token) say(dialog, error.message);
        }
    }

    $('#history').addEventListener('click', (event) => {
        const button = event.target.closest('.tx');
        if (button) openDetail(button.dataset.id);
    });

    // ---------- Profil ----------

    function showView(name) {
        $('#wallet-view').hidden = name !== 'wallet';
        $('#profile-view').hidden = name !== 'profile';
        $('#nav-wallet').hidden = name === 'wallet';
        $('#nav-profile').hidden = name === 'profile';
        scrollTo({ top: 0 });
    }

    function fillProfileForm() {
        const form = $('#profile-form');
        $('[name=name]', form).value = me.name;
        $('[name=email]', form).value = me.email;
        $('[name=current_password]', form).value = '';
        $('#email-password').hidden = true;
    }

    $('#profile-form [name=email]').addEventListener('input', (event) => {
        $('#email-password').hidden = event.target.value.trim().toLowerCase() === me.email.toLowerCase();
    });

    onSubmit('#profile-form', async (form, values) => {
        requireFilled(values, 'name', 'email');
        const emailChanged = values.email.trim().toLowerCase() !== me.email.toLowerCase();
        if (emailChanged && !values.current_password) throw new Error('Isi password saat ini untuk mengganti email.');

        const { data, message } = await api('/profile', {
            method: 'PUT',
            body: emailChanged ? values : { name: values.name, email: values.email },
        });

        me = { ...me, ...data };
        fillUser();
        fillProfileForm();
        say(form, message, true);
    });

    onSubmit('#password-form', async (form, values) => {
        requireFilled(values);
        checkNewPassword(values);
        const { message } = await api('/profile/password', { method: 'PUT', body: values });
        form.reset();
        say(form, message, true);
    });

    onSubmit('#pin-form', async (form, values) => {
        requireFilled(values);
        if (!/^\d{6}$/.test(values.pin)) throw new Error('PIN harus 6 angka.');
        if (values.pin !== values.pin_confirmation) throw new Error('Ulangi PIN belum sama.');

        const { message } = await api('/profile/pin', { method: 'PUT', body: values });
        form.reset();
        me.has_pin = true;
        fillUser();
        say(form, message, true);
    });

    $('#nav-profile').addEventListener('click', () => {
        fillProfileForm();
        showView('profile');
    });
    $('#nav-wallet').addEventListener('click', () => showView('wallet'));
    $('[data-open-pin]').addEventListener('click', () => {
        showView('profile');
        $('#pin-form [name=pin]').focus();
    });

    // ---------- Input dan navigasi ----------

    $$('[name=amount]').forEach((input) => {
        input.addEventListener('input', () => {
            const value = digits(input.value).slice(0, 15);
            input.value = value && Number(value).toLocaleString('id-ID');
        });
    });

    $$('input.pin').forEach((input) => {
        input.addEventListener('input', () => { input.value = digits(input.value).slice(0, 6); });
    });

    $$('[data-show]').forEach((button) => {
        button.addEventListener('click', () => {
            $$('#auth form').forEach((form) => say(form, ''));
            showForm(button.dataset.show);
        });
    });

    const tabs = $$('[role=tab]');

    function selectTab(selected) {
        tabs.forEach((tab) => {
            const active = tab === selected;
            tab.setAttribute('aria-selected', active);
            tab.tabIndex = active ? 0 : -1;
            $('#' + tab.getAttribute('aria-controls')).hidden = !active;
        });
    }

    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => selectTab(tab));
        tab.addEventListener('keydown', (event) => {
            if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
            const next = tabs[(index + 1) % tabs.length];
            selectTab(next);
            next.focus();
        });
    });

    $('#logout').addEventListener('click', async () => {
        try {
            await api('/logout', { method: 'POST' });
            showAuth();
        } catch (error) {
            if (token) toast(error.message);
        }
    });

    // ---------- Mulai ----------

    // Link dari email reset: ?reset_token=...&email=... (dihapus dari alamat agar tidak tersimpan di riwayat browser).
    const params = new URLSearchParams(location.search);
    if (params.get('reset_token') && params.get('email')) {
        reset = { token: params.get('reset_token'), email: params.get('email') };
        history.replaceState(null, '', location.pathname);
    }

    if (reset) {
        showAuth();
        $('#reset-email').textContent = reset.email;
        showForm('reset');
    } else if (token) {
        openApp().catch((error) => {
            if (token) {
                $('#auth').hidden = false;
                say($('#login-form'), error.message);
            }
        });
    } else {
        showAuth();
    }
})();
