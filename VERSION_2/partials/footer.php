<?php
declare(strict_types=1);

/**
 * Partial footer DesaBaca.
 * Tautan halaman disesuaikan otomatis untuk pemanggil di pages/public/
 * maupun pages/app/ (keduanya dua level di bawah root VERSION_2).
 */

$footer_di_app = str_contains(str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME'] ?? ''), '/pages/app/');
$footer_dir    = $footer_di_app ? '../public/' : '';
?>
<footer
  class="px-6 mx-auto max-w-6xl pt-8 w-full border-t border-border bg-transparent text-[var(--muted-foreground)]"
>
  <div
    class="flex flex-col md:flex-row justify-between w-full gap-10 border-b border-border pb-6"
  >
    <div class="md:max-w-96">
      <img
        src="../../assets/logo.png"
        alt="Logo DesaBaca"
        class="h-12 w-auto"
      />
      <p class="mt-6 text-sm">
        DesaBaca adalah platform perpustakaan desa berbasis web yang membantu
        warga mengakses informasi koleksi, buku digital, serta mengajukan
        peminjaman buku fisik dengan pengelolaan yang lebih terpusat.
      </p>
    </div>

    <div
      class="flex-1 grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 items-start gap-x-8 gap-y-10 lg:gap-x-10"
    >
      <div class="min-w-0">
        <h2 class="font-semibold mb-5 text-[var(--foreground)]">Navigasi</h2>

        <ul class="text-sm space-y-3">
          <li>
            <a
              href="<?= $footer_dir ?>beranda.php"
              class="hover:text-[var(--foreground)] transition-colors"
            >
              Beranda
            </a>
          </li>
          <li>
            <a
              href="<?= $footer_dir ?>katalog.php"
              class="hover:text-[var(--foreground)] transition-colors"
            >
              Koleksi
            </a>
          </li>
          <li>
            <a
              href="#layanan"
              data-coming-soon="Akan datang"
              class="hover:text-[var(--foreground)] transition-colors"
            >
              Layanan
            </a>
          </li>
          <li>
            <a
              href="#tentang"
              data-coming-soon="Akan datang"
              class="hover:text-[var(--foreground)] transition-colors"
            >
              Tentang
            </a>
          </li>
        </ul>
      </div>

      <div class="min-w-0">
        <h2 class="font-semibold mb-5 text-[var(--foreground)]">Informasi</h2>

        <ul class="text-sm space-y-3">
          <li>
            <a
              href="privacy-policy.html"
              data-coming-soon="Akan datang"
              class="hover:text-[var(--foreground)] transition-colors"
            >
              Kebijakan Privasi
            </a>
          </li>
          <li>
            <a
              href="terms-of-service.html"
              data-coming-soon="Akan datang"
              class="hover:text-[var(--foreground)] transition-colors"
            >
              Syarat dan Ketentuan
            </a>
          </li>
          <li>
            <a
              href="help.html"
              data-coming-soon="Akan datang"
              class="hover:text-[var(--foreground)] transition-colors"
            >
              Bantuan
            </a>
          </li>
          <li>
            <a
              href="contact.html"
              data-coming-soon="Akan datang"
              class="hover:text-[var(--foreground)] transition-colors"
            >
              Hubungi Kami
            </a>
          </li>
        </ul>
      </div>

      <div class="min-w-0 col-span-2">
        <h2 class="font-semibold mb-5 text-[var(--foreground)]">
          Temukan Bacaan Baru
        </h2>

        <div class="text-sm space-y-2">
          <p>
            Jelajahi koleksi buku terbaru dan dapatkan informasi seputar
            layanan perpustakaan DesaBaca.
          </p>

          <form class="pt-4" action="#" method="get" data-coming-soon="Belum Tersedia">
            <label for="newsletter-email" class="sr-only">Alamat email</label>

            <div class="flex flex-col sm:flex-row xl:flex-col 2xl:flex-row gap-2">
              <input
                id="newsletter-email"
                name="email"
                type="email"
                placeholder="Masukkan email"
                autocomplete="email"
                class="min-w-0 w-full h-10 px-3 rounded-[var(--radius)] border border-[var(--input)] bg-[var(--card)] text-[var(--card-foreground)] placeholder:text-[var(--muted-foreground)] outline-none focus:ring-2 focus:ring-[var(--ring)] focus:border-[var(--ring)]"
              />

              <button type="submit" class="btn btn-primary">
                Daftar
                <re-icon icon="send2" class="size-4 stroke-2"></re-icon>
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>
  <p class="pt-4 text-start text-xs md:text-sm pb-5">
    &copy; DesaBaca. Semua hak dilindungi.
  </p>
</footer>
