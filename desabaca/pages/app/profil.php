<?php
declare(strict_types=1);

/**
 * Profil pengguna (semua role login): dua pill (Data Diri / Ubah Password)
 * yang mengganti panel lewat JS DOM. Di panel Data Diri, pratinjau + input
 * foto profil berada di bawah judul dan di atas input nama; password di
 * form terpisah.
 * Semua aksi POST/PRG + CSRF.
 */

require_once __DIR__ . '/../../hooks/auth.php';
require_once __DIR__ . '/../../hooks/profil.php';

// Guard sebelum output apa pun: semua role login boleh, tamu ke login.
$akun    = require_role();
$user_id = (int) $akun['id'];

// 1. Aksi POST (PRG) sebelum HTML.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!auth_verify_csrf(isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null)) {
        $_SESSION['flash_profil'] = ['ok' => false, 'message' => 'Sesi formulir tidak valid. Silakan muat ulang halaman.'];
        header('Location: profil.php');
        exit;
    }

    $aksi   = (string) ($_POST['aksi'] ?? '');
    $hasil  = ['ok' => false, 'message' => 'Aksi tidak dikenali.'];
    $sinkron = false;

    if ($aksi === 'profil') {
        // Satu form data diri + foto: foto hanya diproses bila user memilih file.
        $hasil   = profil_update($pdo, $user_id, $_POST);
        $sinkron = !empty($hasil['ok']);

        $file = $_FILES['foto'] ?? [];
        if ($sinkron && is_array($file) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $foto_hasil = profil_ganti_foto($pdo, $user_id, $file);
            $hasil = $foto_hasil['ok']
                ? ['ok' => true, 'message' => 'Data diri dan foto profil berhasil diperbarui.']
                : ['ok' => false, 'message' => 'Data diri berhasil diperbarui, tetapi foto profil gagal: ' . $foto_hasil['message']];
        }
    } elseif ($aksi === 'password') {
        $hasil = profil_ganti_password(
            $pdo,
            $user_id,
            (string) ($_POST['password_lama'] ?? ''),
            (string) ($_POST['password_baru'] ?? ''),
            (string) ($_POST['password_baru_konfirmasi'] ?? '')
        );
        $sinkron = !empty($hasil['ok']);
    }

    if ($sinkron) {
        if ($aksi === 'password') {
            session_regenerate_id(true);
        }

        // Sinkronkan identitas & foto di session agar navbar langsung mutakhir.
        $segar = profil_ambil($pdo, $user_id);
        if ($segar !== null) {
            $_SESSION['user']['nama_lengkap'] = $segar['nama_lengkap'];
            $_SESSION['user']['email']        = $segar['email'];
            $_SESSION['user']['foto_profil']  = $segar['foto_profil'];
        }
    }

    // Ingat tab asal agar panel yang aktif kembali terbuka sesudah redirect PRG.
    $_SESSION['flash_profil'] = $hasil + ['tab' => $aksi === 'password' ? 'password' : 'data'];
    header('Location: profil.php');
    exit;
}

$flash = $_SESSION['flash_profil'] ?? null;
unset($_SESSION['flash_profil']);
$flash = is_array($flash) ? $flash : null;

$profil = profil_ambil($pdo, $user_id) ?? [
    'nama_lengkap' => (string) ($akun['nama_lengkap'] ?? ''),
    'email'        => (string) ($akun['email'] ?? ''),
    'no_telepon'   => '',
    'alamat'       => '',
    'foto_profil'  => $akun['foto_profil'] ?? null,
    'role'         => (string) ($akun['role'] ?? ''),
];

$csrf       = auth_csrf_token();
$label_role = ['warga' => 'Warga', 'pengelola' => 'Pengelola', 'admin' => 'Admin'][$profil['role']] ?? $profil['role'];
$punya_foto = is_string($profil['foto_profil'] ?? null) && trim((string) $profil['foto_profil']) !== '';

// Tab awal: ?tab= menang, lalu tab flash PRG, selain itu Data Diri.
$tab_awal = (string) (($_GET['tab'] ?? '') ?: ($flash['tab'] ?? 'data'));
if (!in_array($tab_awal, ['data', 'password'], true)) {
    $tab_awal = 'data';
}

// Kelas input teks termasuk textarea (textarea belum digaya global.css).
$kelas_input = 'w-full rounded-[var(--radius)] border border-[var(--input)] bg-[var(--card)] px-3 py-2 text-sm text-[var(--card-foreground)] outline-none focus:border-[var(--ring)] focus:ring-2 focus:ring-[var(--ring)]';
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>DesaBaca - Profil Saya</title>
    <link rel="icon" type="image/png" href="../../assets/logo.png" />

    <!-- Tailwind CSS v4 browser CDN -->
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
      href="https://fonts.googleapis.com/css2?family=Geist:wght@100..900&family=JetBrains+Mono:ital,wght@0,100..800;1,100..800&family=Lora:ital,wght@0,400..700;1,400..700&display=swap"
      rel="stylesheet"
    />

    <!-- Project styles -->
    <link rel="stylesheet" href="../../styles/global.css" />
    <link rel="stylesheet" href="../../styles/layouts.css" />
    <style>
      .profil-tab[aria-selected="true"] {
        background: var(--primary);
        color: var(--primary-foreground);
      }
    </style>
  </head>
  <body class="min-h-screen flex flex-col bg-[var(--background)] text-[var(--foreground)]">
    <?php $nav_active = 'profil'; include __DIR__ . '/../../partials/navbar.php'; ?>

    <main class="mx-auto w-full max-w-4xl flex-1 px-4 py-10 sm:px-6 sm:py-14">
      <div class="max-w-2xl">
        <h1 class="text-3xl font-normal font-serif tracking-tight sm:text-4xl">Profil Saya</h1>
        <p class="mt-3 leading-relaxed text-[var(--muted-foreground)]">
          Ubah data diri, kata sandi, dan foto profil akunmu.
          Kamu masuk sebagai <?= e($label_role) ?>.
        </p>
      </div>

      <?php if ($flash !== null): ?>
        <div
          role="<?= !empty($flash['ok']) ? 'status' : 'alert' ?>"
          class="mt-6 rounded-xl border px-4 py-3 text-sm <?= !empty($flash['ok']) ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-[var(--destructive)]/30 bg-[var(--destructive)]/8 text-[var(--destructive)]' ?>"
        >
          <?= e((string) ($flash['message'] ?? '')) ?>
        </div>
      <?php endif; ?>

      <!-- Pilihan bagian profil: klik pill mengganti panel lewat JS DOM -->
      <div class="mt-6 inline-flex items-center gap-1 rounded-full border border-border bg-[var(--muted)] p-1" role="tablist" aria-label="Bagian profil">
        <button
          type="button"
          role="tab"
          id="tab-data"
          data-profil-tab="data"
          aria-controls="panel-data"
          aria-selected="<?= $tab_awal === 'data' ? 'true' : 'false' ?>"
          class="profil-tab rounded-full px-4 py-1.5 text-sm font-medium text-[var(--muted-foreground)] transition-colors hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--ring)]"
        >Data Diri</button>
        <button
          type="button"
          role="tab"
          id="tab-password"
          data-profil-tab="password"
          aria-controls="panel-password"
          aria-selected="<?= $tab_awal === 'password' ? 'true' : 'false' ?>"
          class="profil-tab rounded-full px-4 py-1.5 text-sm font-medium text-[var(--muted-foreground)] transition-colors hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--ring)]"
        >Ubah Password</button>
      </div>

      <!-- Data diri -->
      <section id="panel-data" role="tabpanel" aria-labelledby="tab-data" class="mt-6 rounded-2xl border border-border bg-[var(--card)] p-5 sm:p-6" <?= $tab_awal === 'data' ? '' : 'hidden' ?>>
        <h2 id="profil-data-title" class="text-lg font-medium">Data Diri</h2>
        <form method="post" action="profil.php" enctype="multipart/form-data" class="mt-4 space-y-4">
          <input type="hidden" name="aksi" value="profil" />
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />

          <!-- Foto profil: pratinjau + input, di atas input nama -->
          <div class="flex flex-wrap items-center gap-4">
            <img
              id="profil-foto-img"
              alt="Foto profil <?= e((string) $profil['nama_lengkap']) ?>"
              class="size-20 shrink-0 rounded-full border border-border object-cover"
              <?= $punya_foto ? 'src="foto-profil.php"' : 'style="display:none"' ?>
            />
            <span
              id="profil-foto-placeholder"
              class="grid size-20 shrink-0 place-items-center rounded-full bg-[var(--secondary)] text-lg font-semibold text-[var(--secondary-foreground)]"
              aria-hidden="true"
              <?= $punya_foto ? 'style="display:none"' : '' ?>
            >Profil</span>
            <div class="min-w-40 flex-1 space-y-2">
              <label for="foto" class="text-sm font-medium">Foto profil <span class="font-normal text-[var(--muted-foreground)]">(opsional, JPEG/PNG/WebP, maks 2 MB)</span></label>
              <input id="foto" name="foto" type="file" accept="image/jpeg,image/png,image/webp" class="h-auto py-2" aria-describedby="bantuan-foto" />
              <p id="bantuan-foto" class="text-xs text-[var(--muted-foreground)]">Kosongkan bila tidak ingin mengganti foto.</p>
            </div>
          </div>

          <div class="space-y-2">
            <label for="nama_lengkap" class="text-sm font-medium">Nama lengkap</label>
            <input id="nama_lengkap" name="nama_lengkap" type="text" autocomplete="name" required maxlength="150" value="<?= e((string) $profil['nama_lengkap']) ?>" />
          </div>

          <div class="space-y-2">
            <label for="email" class="text-sm font-medium">Alamat email</label>
            <input id="email" name="email" type="email" autocomplete="email" required maxlength="150" value="<?= e((string) $profil['email']) ?>" />
          </div>

          <div class="space-y-2">
            <label for="no_telepon" class="text-sm font-medium">Nomor telepon <span class="font-normal text-[var(--muted-foreground)]">(opsional, maksimal 20 karakter)</span></label>
            <input id="no_telepon" name="no_telepon" type="tel" autocomplete="tel" maxlength="20" value="<?= e((string) ($profil['no_telepon'] ?? '')) ?>" />
          </div>

          <div class="space-y-2">
            <label for="alamat" class="text-sm font-medium">Alamat <span class="font-normal text-[var(--muted-foreground)]">(opsional)</span></label>
            <textarea id="alamat" name="alamat" rows="3" class="<?= $kelas_input ?>"><?= e((string) ($profil['alamat'] ?? '')) ?></textarea>
          </div>

          <button type="submit" class="btn btn-primary">Simpan Data Diri</button>
        </form>
      </section>

      <!-- Ubah password -->
      <section id="panel-password" role="tabpanel" aria-labelledby="tab-password" class="mt-6 rounded-2xl border border-border bg-[var(--card)] p-5 sm:p-6" <?= $tab_awal === 'password' ? '' : 'hidden' ?>>
        <h2 id="profil-password-title" class="text-lg font-medium">Ubah Password</h2>
        <p class="mt-1 text-sm text-[var(--muted-foreground)]">Kata sandi baru minimal 8 karakter dan tidak boleh sama dengan kata sandi saat ini.</p>
        <form method="post" action="profil.php" class="mt-4 space-y-4">
          <input type="hidden" name="aksi" value="password" />
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />

          <div class="space-y-2">
            <label for="password_lama" class="text-sm font-medium">Kata sandi saat ini</label>
            <div class="relative">
              <input id="password_lama" name="password_lama" type="password" autocomplete="current-password" required class="pr-11" />
              <button
                type="button"
                data-toggle-password="password_lama"
                aria-label="Tampilkan kata sandi"
                aria-pressed="false"
                class="absolute top-1/2 right-1 flex size-9 -translate-y-1/2 items-center justify-center rounded-full text-[var(--muted-foreground)] transition-colors hover:text-[var(--foreground)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--ring)]"
              >
                <re-icon icon="eye" class="size-5 stroke-2" data-icon-show></re-icon>
                <re-icon icon="eye-off" class="hidden size-5 stroke-2" data-icon-hide></re-icon>
              </button>
            </div>
          </div>

          <div class="space-y-2">
            <label for="password_baru" class="text-sm font-medium">Kata sandi baru</label>
            <div class="relative">
              <input id="password_baru" name="password_baru" type="password" autocomplete="new-password" required minlength="8" class="pr-11" />
              <button
                type="button"
                data-toggle-password="password_baru"
                aria-label="Tampilkan kata sandi"
                aria-pressed="false"
                class="absolute top-1/2 right-1 flex size-9 -translate-y-1/2 items-center justify-center rounded-full text-[var(--muted-foreground)] transition-colors hover:text-[var(--foreground)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--ring)]"
              >
                <re-icon icon="eye" class="size-5 stroke-2" data-icon-show></re-icon>
                <re-icon icon="eye-off" class="hidden size-5 stroke-2" data-icon-hide></re-icon>
              </button>
            </div>
          </div>

          <div class="space-y-2">
            <label for="password_baru_konfirmasi" class="text-sm font-medium">Konfirmasi kata sandi baru</label>
            <div class="relative">
              <input id="password_baru_konfirmasi" name="password_baru_konfirmasi" type="password" autocomplete="new-password" required minlength="8" class="pr-11" />
              <button
                type="button"
                data-toggle-password="password_baru_konfirmasi"
                aria-label="Tampilkan kata sandi"
                aria-pressed="false"
                class="absolute top-1/2 right-1 flex size-9 -translate-y-1/2 items-center justify-center rounded-full text-[var(--muted-foreground)] transition-colors hover:text-[var(--foreground)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--ring)]"
              >
                <re-icon icon="eye" class="size-5 stroke-2" data-icon-show></re-icon>
                <re-icon icon="eye-off" class="hidden size-5 stroke-2" data-icon-hide></re-icon>
              </button>
            </div>
          </div>

          <button type="submit" class="btn btn-primary">Ubah Password</button>
        </form>
      </section>

    </main>

    <?php include __DIR__ . '/../../partials/footer.php'; ?>

    <script src="https://unpkg.com/reicon/cdn/reicon.js"></script>
    <script>
      (() => {
        // Pill Data Diri / Ubah Password: klik mengganti panel yang tampil.
        const panels = {
          data: document.getElementById("panel-data"),
          password: document.getElementById("panel-password"),
        };
        const tabs = [...document.querySelectorAll("[data-profil-tab]")];

        const aktifkan = (nama) => {
          tabs.forEach((tab) => {
            tab.setAttribute("aria-selected", String(tab.dataset.profilTab === nama));
          });
          Object.entries(panels).forEach(([kunci, panel]) => {
            if (panel) panel.hidden = kunci !== nama;
          });
        };

        tabs.forEach((tab) => {
          tab.addEventListener("click", () => aktifkan(tab.dataset.profilTab));
        });

        // Ikon mata: tampilkan/sembunyikan isi tiap input kata sandi.
        document.querySelectorAll("[data-toggle-password]").forEach((tombol) => {
          tombol.addEventListener("click", () => {
            const input = document.getElementById(tombol.dataset.togglePassword);
            if (!input) return;

            const tampil = input.type === "password";
            input.type = tampil ? "text" : "password";
            tombol.setAttribute("aria-pressed", String(tampil));
            tombol.setAttribute("aria-label", tampil ? "Sembunyikan kata sandi" : "Tampilkan kata sandi");
            tombol.querySelector("[data-icon-show]")?.classList.toggle("hidden", tampil);
            tombol.querySelector("[data-icon-hide]")?.classList.toggle("hidden", !tampil);
          });
        });

        // Pratinjau file terpilih langsung ke foto di atas input nama.
        const inputFoto = document.getElementById("foto");
        const imgFoto = document.getElementById("profil-foto-img");
        const placeholderFoto = document.getElementById("profil-foto-placeholder");
        inputFoto?.addEventListener("change", () => {
          const file = inputFoto.files?.[0];
          if (!file || !imgFoto) return;
          imgFoto.src = URL.createObjectURL(file);
          imgFoto.style.display = "";
          if (placeholderFoto) placeholderFoto.style.display = "none";
        });
      })();
    </script>
  </body>
</html>
