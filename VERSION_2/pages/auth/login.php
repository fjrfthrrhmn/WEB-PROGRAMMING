<?php
declare(strict_types=1);

require_once __DIR__ . '/../../hooks/auth.php';

// Halaman login hanya untuk tamu; jika sudah login langsung ke dashboard.
require_guest();

$error = null;

// Proses form: cukup panggil login(), lalu redirect bila berhasil.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $error = login(
        $pdo,
        (string) ($_POST['email'] ?? ''),
        (string) ($_POST['password'] ?? '')
    );

    if ($error === null) {
        header('Location: ' . dashboard_for(current_user()['role']));
        exit;
    }
}
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>DesaBaca - Login</title>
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
    <link rel="stylesheet" href="../../styles/categories.css" />

    <style>
      @keyframes modal-in {
        from {
          opacity: 0;
          transform: translateY(8px) scale(0.98);
        }
        to {
          opacity: 1;
          transform: none;
        }
      }
    </style>
  </head>

  <body class="min-h-screen bg-[var(--background)] text-[var(--foreground)]">
    <main>
      <section
        class="mx-auto flex min-h-screen max-w-6xl items-center justify-center px-6 py-12 md:py-16 lg:py-20"
        aria-labelledby="login-title"
      >
        <form
          id="login-form"
          action=""
          method="post"
          class="flex w-full max-w-md flex-col"
        >
          <!-- Brand -->
          <a
            href="../public/beranda.php"
            class="mb-8 inline-flex w-fit items-center"
            aria-label="DesaBaca - Kembali ke Beranda"
          >
            <img
              src="../../assets/logo.png"
              alt="Logo DesaBaca"
              class="h-16 w-auto object-contain md:h-20"
            />
          </a>

          <!-- Heading -->
          <div class="mb-8">
            <h1
              id="login-title"
              class="text-3xl font-normal tracking-tight text-[var(--foreground)] md:text-4xl"
            >
              Masuk ke <span class="font-semibold">DesaBaca.</span>
            </h1>

            <p
              class="mt-3 text-sm leading-6 text-[var(--muted-foreground)] md:text-base"
            >
              Masuk untuk mengakses layanan perpustakaan desa, menjelajahi
              koleksi buku, dan mengelola peminjamanmu.
            </p>
          </div>

          <!-- Email -->
          <div class="space-y-2">
            <label
              for="email"
              class="text-sm font-medium text-[var(--foreground)]"
            >
              Alamat email
            </label>

            <input
              id="email"
              name="email"
              type="email"
              placeholder="nama@email.com"
              autocomplete="email"
              value="<?= e($_POST['email'] ?? '') ?>"
              required
            />
          </div>

          <!-- Password -->
          <div class="mt-4 space-y-2">
            <label
              for="password"
              class="text-sm font-medium text-[var(--foreground)]"
            >
              Kata sandi
            </label>

            <div class="relative">
              <input
                id="password"
                name="password"
                type="password"
                placeholder="Masukkan kata sandi"
                autocomplete="current-password"
                class="pr-11"
                required
              />

              <button
                type="button"
                id="toggle-password"
                aria-label="Tampilkan kata sandi"
                aria-pressed="false"
                class="absolute top-1/2 right-1 flex size-9 -translate-y-1/2 items-center justify-center rounded-full text-[var(--muted-foreground)] transition-colors hover:text-[var(--foreground)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--ring)]"
              >
                <re-icon
                  icon="eye"
                  class="size-5 stroke-2"
                  data-icon-show
                ></re-icon>
                <re-icon
                  icon="eye-off"
                  class="hidden size-5 stroke-2"
                  data-icon-hide
                ></re-icon>
              </button>
            </div>
          </div>

          <!-- Submit -->
          <div class="flex flex-col gap-2 mt-6">
            <button type="submit" class="btn btn-primary">Masuk</button>
            <a href="../public/beranda.php" class="w-full">
              <button type="button" class="btn btn-outline w-full">
                <re-icon icon="chevron-left" class="stroke-2 size-4"></re-icon>
                Kembali ke Beranda
              </button>
            </a>
          </div>

          <div
            class="mt-6 rounded-xl border border-[var(--border)] bg-[var(--muted)] p-4"
          >
            <p
              class="text-start text-sm leading-6 text-[var(--muted-foreground)]"
            >
              <span class="font-semibold text-[var(--foreground)]">
                Butuh akses ke DesaBaca?
              </span>
              <br />
              Silakan hubungi petugas atau pengelola perpustakaan desa untuk
              mendapatkan bantuan akses akun.
            </p>
          </div>
        </form>
      </section>
    </main>

    <!-- Modal: kredensial salah -->
    <dialog
      id="modal-error"
      class="m-auto w-[calc(100%-2rem)] max-w-sm border-0 bg-transparent p-0 text-[var(--foreground)] backdrop:bg-[var(--foreground)]/45 backdrop:backdrop-blur-sm motion-safe:animate-[modal-in_200ms_ease-out]"
      aria-labelledby="modal-error-title"
      aria-describedby="modal-error-text"
    >
      <div
        class="flex flex-col items-center gap-3 rounded-[calc(var(--radius)+4px)] border border-[var(--border)] bg-[var(--card)] p-6 text-center shadow-lg"
      >
        <span
          class="mb-1 grid size-14 place-items-center rounded-full bg-[var(--destructive)]/12 text-[var(--destructive)]"
          aria-hidden="true"
        >
          <re-icon icon="alert-circle" class="size-7 stroke-2"></re-icon>
        </span>

        <h2 id="modal-error-title" class="text-lg font-semibold tracking-tight">
          Tidak dapat masuk.
        </h2>

        <p id="modal-error-text" class="text-sm leading-6 text-[var(--muted-foreground)]">
          <?= e($error ?? 'Periksa kembali alamat email dan kata sandi kamu, lalu coba lagi.') ?>
        </p>

        <button type="button" class="btn btn-primary mt-2 w-full" data-close>
          Coba lagi
        </button>
      </div>
    </dialog>

    <script src="https://unpkg.com/reicon/cdn/reicon.js"></script>
    <script>
      (() => {
        const form = document.getElementById("login-form");
        const emailInput = document.getElementById("email");
        const passwordInput = document.getElementById("password");
        const togglePassword = document.getElementById("toggle-password");
        const errorModal = document.getElementById("modal-error");
        const iconShow = togglePassword.querySelector("[data-icon-show]");
        const iconHide = togglePassword.querySelector("[data-icon-hide]");

        togglePassword.addEventListener("click", () => {
          const reveal = passwordInput.type === "password";
          passwordInput.type = reveal ? "text" : "password";
          togglePassword.setAttribute("aria-pressed", String(reveal));
          togglePassword.setAttribute(
            "aria-label",
            reveal ? "Sembunyikan kata sandi" : "Tampilkan kata sandi",
          );
          iconShow.classList.toggle("hidden", reveal);
          iconHide.classList.toggle("hidden", !reveal);
          passwordInput.focus({ preventScroll: true });
        });

        errorModal.querySelector("[data-close]").addEventListener("click", () => {
          errorModal.close();
          emailInput.focus({ preventScroll: true });
        });

        <?php if ($error !== null): ?>
        errorModal.showModal();
        <?php endif; ?>

        form.addEventListener("submit", () => {
          form.querySelectorAll("button[type=submit]").forEach((el) => {
            el.disabled = true;
          });
        });
      })();
    </script>
  </body>
</html>
