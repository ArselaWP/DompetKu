<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#ffb52e">
    <title>DompetKu</title>
    <link rel="icon" type="image/png" href="/images/icon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600..800&family=Figtree:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="/css/dompetku.css?v=4">
    <script src="/js/dompetku.js?v=4" defer></script>
</head>
<body>
    <svg width="0" height="0" aria-hidden="true" class="sprite">
        <symbol id="in" viewBox="0 0 24 24"><path d="M12 5v14m-6-6 6 6 6-6"/></symbol>
        <symbol id="out" viewBox="0 0 24 24"><path d="M12 19V5m-6 6 6-6 6 6"/></symbol>
        <symbol id="plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></symbol>
        <symbol id="chevron" viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></symbol>
    </svg>

    <noscript><p class="noscript">Aktifkan JavaScript untuk memakai DompetKu.</p></noscript>

    <main id="auth" class="auth" hidden>
        <section class="auth-cover">
            <div class="brand"><img src="/images/logo.png" alt="DompetKu" width="1458" height="384"></div>
            <div class="cover-card">
                <h1>Makan siang, tinggal transfer.</h1>
                <p>Dompet digital untuk kantin kampus.</p>
            </div>
        </section>

        <section class="auth-panel">
            <form id="login-form" novalidate>
                <h2>Masuk ke dompetmu</h2>
                <label>Email
                    <input name="email" type="email" autocomplete="email" required>
                </label>
                <label>Password
                    <input name="password" type="password" autocomplete="current-password" required>
                </label>
                <button class="link-button forgot" type="button" data-show="forgot">Lupa password?</button>
                <p class="message" role="alert"></p>
                <button class="button" type="submit">Masuk</button>
                <p class="switch">Belum punya akun? <button type="button" data-show="register">Daftar</button></p>
            </form>

            <form id="register-form" novalidate hidden>
                <h2>Buat akun DompetKu</h2>
                <label>Nama
                    <input name="name" autocomplete="name" maxlength="255" required>
                </label>
                <label>Email
                    <input name="email" type="email" autocomplete="email" maxlength="255" required>
                </label>
                <label>Password
                    <input name="password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required aria-describedby="password-hint">
                    <small id="password-hint">Minimal 8 karakter</small>
                </label>
                <p class="message" role="alert"></p>
                <button class="button" type="submit">Daftar</button>
                <p class="switch">Sudah punya akun? <button type="button" data-show="login">Masuk</button></p>
            </form>

            <form id="forgot-form" novalidate hidden>
                <h2>Lupa password</h2>
                <p class="lead">Masukkan email akunmu. Kami kirim link untuk membuat password baru.</p>
                <label>Email
                    <input name="email" type="email" autocomplete="email" required>
                </label>
                <p class="message" role="alert"></p>
                <button class="button" type="submit">Kirim link</button>
                <p class="switch">Ingat password? <button type="button" data-show="login">Masuk</button></p>
            </form>

            <form id="reset-form" novalidate hidden>
                <h2>Buat password baru</h2>
                <p class="lead">Untuk akun <strong id="reset-email"></strong></p>
                <label>Password baru
                    <input name="password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required>
                    <small>Minimal 8 karakter</small>
                </label>
                <label>Ulangi password baru
                    <input name="password_confirmation" type="password" autocomplete="new-password" required>
                </label>
                <p class="message" role="alert"></p>
                <button class="button" type="submit">Simpan password</button>
                <p class="switch"><button type="button" data-show="login">Kembali ke halaman masuk</button></p>
            </form>
        </section>
    </main>

    <div id="app" hidden>
        <header class="hero">
            <div class="bar">
                <div class="brand"><img src="/images/logo.png" alt="DompetKu" width="1458" height="384"></div>
                <nav class="bar-actions" aria-label="Menu">
                    <button id="nav-wallet" class="button-quiet" type="button" hidden>Dompet</button>
                    <button id="nav-profile" class="button-quiet" type="button">Profil</button>
                    <button id="logout" class="button-quiet" type="button">Keluar</button>
                </nav>
            </div>
        </header>

        <main id="wallet-view" class="dashboard">
            <section class="ticket" aria-label="Saldo">
                <div class="ticket-main">
                    <p>Halo, <strong class="user-name"></strong></p>
                    <h1 id="balance">Rp0</h1>
                    <p class="muted">Saldo kamu saat ini</p>
                    <p id="frozen-note" class="frozen" hidden>Wallet sedang dibekukan admin</p>
                </div>
                <div class="ticket-stub">
                    <p>No. dompet</p>
                    <strong class="wallet-id"></strong>
                </div>
            </section>

            <div class="columns">
                <section class="panel actions">
                    <div class="tabs" role="tablist" aria-label="Transaksi">
                        <button role="tab" id="tab-topup" aria-controls="topup-form" aria-selected="true" type="button">Top-up</button>
                        <button role="tab" id="tab-transfer" aria-controls="transfer-form" aria-selected="false" tabindex="-1" type="button">Transfer</button>
                    </div>

                    <form id="topup-form" role="tabpanel" aria-labelledby="tab-topup" novalidate>
                        <label>Nominal
                            <span class="money"><span>Rp</span><input name="amount" inputmode="numeric" autocomplete="off" placeholder="0" required></span>
                            <small>Minimal Rp1.000</small>
                        </label>
                        <p class="message" role="alert"></p>
                        <button class="button" type="submit">Top-up saldo</button>
                    </form>

                    <form id="transfer-form" role="tabpanel" aria-labelledby="tab-transfer" novalidate hidden>
                        <label>No. dompet tujuan
                            <input name="to_wallet_id" inputmode="numeric" autocomplete="off" required>
                        </label>
                        <label>Nominal
                            <span class="money"><span>Rp</span><input name="amount" inputmode="numeric" autocomplete="off" placeholder="0" required></span>
                            <small>Minimal Rp1.000, maksimal Rp2.000.000 per hari</small>
                        </label>
                        <div id="pin-missing" class="notice" hidden>
                            <p>Transfer butuh PIN transaksi, dan kamu belum membuatnya.</p>
                            <button class="link-button" type="button" data-open-pin>Buat PIN sekarang</button>
                        </div>
                        <label id="pin-field">PIN transaksi
                            <input name="pin" class="pin" type="password" inputmode="numeric" autocomplete="off" maxlength="6" placeholder="••••••">
                        </label>
                        <p class="message" role="alert"></p>
                        <button class="button" type="submit">Transfer</button>
                    </form>
                </section>

                <section class="panel history">
                    <h2>Riwayat transaksi</h2>
                    <p id="history-empty" class="empty" hidden>Belum ada transaksi. Mulai dengan top-up pertamamu.</p>
                    <ul id="history"></ul>
                </section>
            </div>
        </main>

        <main id="profile-view" class="dashboard" hidden>
            <section class="profile-head">
                <div class="profile-who">
                    <p class="muted">Profil saya</p>
                    <h1 class="user-name"></h1>
                    <p class="user-email"></p>
                </div>
                <div class="profile-wallet">
                    <p class="muted">No. dompet</p>
                    <strong class="wallet-id"></strong>
                </div>
            </section>

            <div class="profile-grid">
                <form id="profile-form" class="panel" novalidate>
                    <h2>Data diri</h2>
                    <label>Nama
                        <input name="name" autocomplete="name" maxlength="255" required>
                    </label>
                    <label>Email
                        <input name="email" type="email" autocomplete="email" maxlength="255" required>
                    </label>
                    <label id="email-password" hidden>Password saat ini
                        <input name="current_password" type="password" autocomplete="current-password">
                        <small>Wajib diisi untuk mengganti email</small>
                    </label>
                    <p class="message" role="alert"></p>
                    <button class="button" type="submit">Simpan profil</button>
                </form>

                <form id="password-form" class="panel" novalidate>
                    <h2>Ganti password</h2>
                    <label>Password saat ini
                        <input name="current_password" type="password" autocomplete="current-password" required>
                    </label>
                    <label>Password baru
                        <input name="password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required>
                        <small>Minimal 8 karakter. Perangkat lain akan otomatis keluar.</small>
                    </label>
                    <label>Ulangi password baru
                        <input name="password_confirmation" type="password" autocomplete="new-password" required>
                    </label>
                    <p class="message" role="alert"></p>
                    <button class="button" type="submit">Ganti password</button>
                </form>

                <form id="pin-form" class="panel" novalidate>
                    <h2>PIN transaksi</h2>
                    <p id="pin-status" class="pin-status"></p>
                    <label>PIN baru (6 angka)
                        <input name="pin" class="pin" type="password" inputmode="numeric" autocomplete="off" maxlength="6" placeholder="••••••" required>
                    </label>
                    <label>Ulangi PIN baru
                        <input name="pin_confirmation" class="pin" type="password" inputmode="numeric" autocomplete="off" maxlength="6" placeholder="••••••" required>
                    </label>
                    <label>Password akun
                        <input name="current_password" type="password" autocomplete="current-password" required>
                        <small>Lupa PIN? Buat PIN baru di sini dengan password akunmu.</small>
                    </label>
                    <p class="message" role="alert"></p>
                    <button class="button" type="submit">Simpan PIN</button>
                </form>
            </div>
        </main>
    </div>

    <dialog id="detail" aria-labelledby="detail-title">
        <div class="detail-head">
            <span id="detail-mark" class="mark"></span>
            <div>
                <h2 id="detail-title">Detail transaksi</h2>
                <p id="detail-amount" class="detail-amount"></p>
            </div>
        </div>
        <p id="detail-message" class="message" role="alert"></p>
        <dl id="detail-list"></dl>
        <form method="dialog">
            <button class="button" type="submit">Tutup</button>
        </form>
    </dialog>

    <div id="toast" role="status" aria-live="polite"></div>
</body>
</html>
