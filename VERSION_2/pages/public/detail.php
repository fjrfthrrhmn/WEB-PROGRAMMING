<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>DesaBaca - Detail</title>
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
    <link rel="stylesheet" href="../../styles/layouts.css" />
    <link rel="stylesheet" href="../../styles/library.css" />
    <link rel="stylesheet" href="../../styles/detail.css" />
  </head>
  <body class="bg-background text-foreground">

    <nav
      class="bg-[var(--background)] px-6 py-4 flex items-center justify-between relative border-b border-border mx-auto w-6xl"
    >
      <a href="beranda.html" class="flex gap-2 items-center">
        <img
          src="../../assets/logo.png"
          alt="Logo DesaBaca"
          class="h-12 w-auto"
        />

        <h1 class="text-xl">DesaBaca.</h1>
      </a>

      <!-- Desktop Nav Items -->
      <div
        class="hidden md:flex items-center bg-[var(--muted)] border border-border rounded-full px-1 py-1 gap-2"
      >
      <a
          href="beranda.html"
          class="hidden sm:block px-4 py-1.5 rounded-full text-sm transition-colors text-[var(--muted-foreground)] hover:text-foreground"
          >Beranda</a
        >
        <a
          href="katalog.html"
          class="hidden sm:block px-4 py-1.5 rounded-full text-sm transition-colors text-[var(--muted-foreground)] hover:text-foreground"
          >Katalog</a
        >
        <a
          href="#layanan"
          class="hidden sm:block px-4 py-1.5 rounded-full text-sm transition-colors text-[var(--muted-foreground)] hover:text-foreground"
          >Layanan</a
        >
        <a
          href="#tentang"
          class="hidden sm:block px-4 py-1.5 rounded-full text-sm transition-colors text-[var(--muted-foreground)] hover:text-foreground"
          >Tentang</a
        >
      </div>

      <!-- Desktop CTA Button -->
      <a
        href="katalog.html"
        class="hidden md:flex items-center gap-2.5 bg-[var(--primary)] text-[var(--primary-foreground)] hover:opacity-90 text-sm font-medium pl-5 pr-2 py-2 rounded-full cursor-pointer btn btn-primary"
      >
        Jelajahi Koleksi
        <span
          class="w-7 h-7 rounded-full text-[var(--foreground)] bg-[var(--primary-foreground)] flex items-center justify-center"
        >
          <re-icon icon="angle-right" class="stroke-2 size-6"></re-icon>
        </span>
      </a>
    </nav>

    <!-- Navigation: Back to Catalog -->
    <nav class="detail-nav mx-auto max-w-6xl px-6 pt-6">
      <a
        href="katalog.html"
        class="btn btn-ghost"
      >
        <re-icon icon="angle-left" class="size-5 stroke-2"></re-icon>
        Kembali ke Katalog
      </a>
    </nav>

    <!-- Main Content -->
    <main class="mt-10 sm:mt-16">
      <!-- Book Detail -->
      <section class="mx-auto max-w-6xl px-6">
        <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)] items-start gap-8 md:gap-12 lg:gap-[clamp(2rem,5vw,5rem)]">
          <!-- Book Cover -->
          <div class="book-detail-cover">
            <img
              src="../../assets/books/1-book-fantasy.jpg"
              alt="Sampul buku Lorem Ipsum Dolor Sit Amet"
            />
          </div>

          <!-- Book Information -->
          <div class="book-detail-content">
            <div class="flex flex-wrap items-center gap-2">
              <span class="book-category book-category--fantasy">Fantasy</span>
              <span class="book-availability">
                <span class="book-availability-dot"></span>
                Tersedia
              </span>
            </div>

            <h1
              id="book-title"
              class="mt-5 text-3xl font-normal font-serif tracking-tight leading-tight sm:text-4xl lg:text-5xl"
            >
              Lorem Ipsum Dolor Sit Amet
            </h1>

            <p class="book-detail-author">Oleh <span>Penulis</span></p>

            <div class="book-detail-rating" aria-label="Rating 4,8 dari 5">
              <span class="book-stars" aria-hidden="true">★★★★★</span>
              <span>4.8</span>
              <span class="book-rating-count">(120 ulasan)</span>
            </div>

            <div class="book-detail-description">
              <h2>Deskripsi Buku</h2>
              <p>
                Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do
                eiusmod tempor incididunt ut labore et dolore magna aliqua. Buku
                ini mengajak pembaca menjelajahi dunia penuh imajinasi,
                menemukan pengalaman baru, dan menikmati kisah yang menarik dari
                awal hingga akhir.
              </p>
            </div>

            <!-- Book Metadata -->
            <div class="book-metadata">
              <div class="book-metadata-item">
                <span>Penulis</span>
                <strong>Nama Penulis</strong>
              </div>

              <div class="book-metadata-item">
                <span>Bahasa</span>
                <strong>Bahasa Indonesia</strong>
              </div>

              <div class="book-metadata-item">
                <span>Kategori</span>
                <strong>Fantasy</strong>
              </div>

              <div class="book-metadata-item">
                <span>Tanggal Terbit</span>
                <strong>12 Januari 2024</strong>
              </div>

              <div class="book-metadata-item">
                <span>Format Buku</span>
                <strong>Fisik</strong>
              </div>

              <div class="book-metadata-item">
                <span>ID Buku</span>
                <strong class="font-mono">DB-FAN-0001</strong>
              </div>
            </div>

            <!-- Actions -->
            <div class="book-detail-actions">
              <a href="../auth/login.php" class="btn btn-primary">
                <re-icon icon="book-open" class="size-5 stroke-2"></re-icon>
                Ajukan Peminjaman
                <re-icon icon="angle-right" class="size-5 stroke-2"></re-icon>
              </a>

              <button
                type="button"
                class="book-share-button"
                aria-label="Bagikan informasi buku"
                title="Bagikan buku"
              >
                <re-icon icon="share" class="size-5 stroke-2"></re-icon>
              </button>
            </div>

            <p class="book-detail-note">
              Peminjaman buku memerlukan akun anggota perpustakaan.
            </p>
          </div>
        </div>
      </section>

      <!-- Other Books -->
      <section
        id="buku-lainnya"
        class="mx-auto max-w-6xl my-20 px-6"
      >
        <div
          class="mb-8 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"
        >
          <div>
            <p class="mb-2 text-sm font-medium text-[var(--primary)]">
              Pilihan untukmu
            </p>
            <h2
              id="other-books-title"
              class="text-3xl font-normal font-serif tracking-tight sm:text-4xl"
            >
              Buku Lainnya
            </h2>
            <p
              class="mt-3 max-w-xl leading-relaxed text-[var(--muted-foreground)]"
            >
              Temukan bacaan lain yang mungkin menarik perhatianmu.
            </p>
          </div>

          <a
            href="katalog.html"
            class="inline-flex items-center gap-2 text-sm font-medium text-[var(--primary)] transition-opacity hover:opacity-75"
          >
            Lihat semua
            <re-icon icon="angle-right" class="size-5 stroke-2"></re-icon>
          </a>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
          <article
            class="flex flex-col sm:flex-row items-stretch gap-4 rounded-2xl border border-border bg-[var(--card)] p-3 sm:p-4"
          >
            <div
              class="w-full shrink-0 overflow-hidden rounded-xl bg-[var(--muted)] sm:w-36"
            >
              <img
                src="../../assets/books/2-book-fantasy.jpg"
                alt="Sampul buku fantasi 2"
                loading="lazy"
                class="h-48 w-full object-cover sm:h-full sm:min-h-48"
              />
            </div>
            <div class="flex min-w-0 flex-1 flex-col">
              <div class="flex flex-wrap items-center gap-2">
                <span
                  class="rounded-full px-2.5 py-1 text-xs font-medium text-white"
                  style="background: #49316b"
                  >Fantasy</span
                >
                <span class="text-xs text-[var(--muted-foreground)]"
                  ><span class="text-amber-500">★★★★★</span> 4.6</span
                >
              </div>
              <h3
                class="mt-3 text-base font-semibold tracking-tight text-[var(--foreground)] sm:text-lg"
              >
                Consectetur Adipiscing Elit
              </h3>
              <p
                class="mt-1 text-sm leading-relaxed text-[var(--muted-foreground)]"
              >
                Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do
                eiusmod tempor incididunt ut labore.
              </p>
              <p class="mt-2 text-xs text-[var(--muted-foreground)]">
                — Penulis
              </p>
              <div class="mt-auto flex items-center justify-between gap-2 pt-4">
                <a
                  href="#detail-buku-2"
                  class="btn btn-primary inline-flex items-center gap-1.5 text-sm"
                  >Lihat Sekarang
                  <re-icon icon="angle-right" class="size-5 stroke-2"></re-icon
                ></a>
                <button
                  type="button"
                  aria-label="Bagikan buku 2"
                  title="Bagikan buku"
                  class="flex size-9 shrink-0 items-center justify-center rounded-full border border-border bg-[var(--background)] text-[var(--foreground)] transition-colors hover:border-[var(--primary)] hover:text-[var(--primary)]"
                >
                  <re-icon icon="share" class="size-4 stroke-2"></re-icon>
                </button>
              </div>
            </div>
          </article>

          <article
            class="flex flex-col sm:flex-row items-stretch gap-4 rounded-2xl border border-border bg-[var(--card)] p-3 sm:p-4"
          >
            <div
              class="w-full shrink-0 overflow-hidden rounded-xl bg-[var(--muted)] sm:w-36"
            >
              <img
                src="../../assets/books/3-book-fantasy.jpg"
                alt="Sampul buku fantasi 3"
                loading="lazy"
                class="h-48 w-full object-cover sm:h-full sm:min-h-48"
              />
            </div>
            <div class="flex min-w-0 flex-1 flex-col">
              <div class="flex flex-wrap items-center gap-2">
                <span
                  class="rounded-full px-2.5 py-1 text-xs font-medium text-white"
                  style="background: #49316b"
                  >Fantasy</span
                >
                <span class="text-xs text-[var(--muted-foreground)]"
                  ><span class="text-amber-500">★★★★★</span> 4.9</span
                >
              </div>
              <h3
                class="mt-3 text-base font-semibold tracking-tight text-[var(--foreground)] sm:text-lg"
              >
                Sed Do Eiusmod Tempor
              </h3>
              <p
                class="mt-1 text-sm leading-relaxed text-[var(--muted-foreground)]"
              >
                Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do
                eiusmod tempor incididunt ut labore.
              </p>
              <p class="mt-2 text-xs text-[var(--muted-foreground)]">
                — Penulis
              </p>
              <div class="mt-auto flex items-center justify-between gap-2 pt-4">
                <a
                  href="#detail-buku-3"
                  class="btn btn-primary inline-flex items-center gap-1.5 text-sm"
                  >Lihat Sekarang
                  <re-icon icon="angle-right" class="size-5 stroke-2"></re-icon
                ></a>
                <button
                  type="button"
                  aria-label="Bagikan buku 3"
                  title="Bagikan buku"
                  class="flex size-9 shrink-0 items-center justify-center rounded-full border border-border bg-[var(--background)] text-[var(--foreground)] transition-colors hover:border-[var(--primary)] hover:text-[var(--primary)]"
                >
                  <re-icon icon="share" class="size-4 stroke-2"></re-icon>
                </button>
              </div>
            </div>
          </article>

          <article
            class="flex flex-col sm:flex-row items-stretch gap-4 rounded-2xl border border-border bg-[var(--card)] p-3 sm:p-4"
          >
            <div
              class="w-full shrink-0 overflow-hidden rounded-xl bg-[var(--muted)] sm:w-36"
            >
              <img
                src="../../assets/books/4-book-fantasy.jpg"
                alt="Sampul buku fantasi 4"
                loading="lazy"
                class="h-48 w-full object-cover sm:h-full sm:min-h-48"
              />
            </div>
            <div class="flex min-w-0 flex-1 flex-col">
              <div class="flex flex-wrap items-center gap-2">
                <span
                  class="rounded-full px-2.5 py-1 text-xs font-medium text-white"
                  style="background: #49316b"
                  >Fantasy</span
                >
                <span class="text-xs text-[var(--muted-foreground)]"
                  ><span class="text-amber-500">★★★★★</span> 4.7</span
                >
              </div>
              <h3
                class="mt-3 text-base font-semibold tracking-tight text-[var(--foreground)] sm:text-lg"
              >
                Incididunt Ut Labore
              </h3>
              <p
                class="mt-1 text-sm leading-relaxed text-[var(--muted-foreground)]"
              >
                Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do
                eiusmod tempor incididunt ut labore.
              </p>
              <p class="mt-2 text-xs text-[var(--muted-foreground)]">
                — Penulis
              </p>
              <div class="mt-auto flex items-center justify-between gap-2 pt-4">
                <a
                  href="#detail-buku-4"
                  class="btn btn-primary inline-flex items-center gap-1.5 text-sm"
                  >Lihat Sekarang
                  <re-icon icon="angle-right" class="size-5 stroke-2"></re-icon
                ></a>
                <button
                  type="button"
                  aria-label="Bagikan buku 4"
                  title="Bagikan buku"
                  class="flex size-9 shrink-0 items-center justify-center rounded-full border border-border bg-[var(--background)] text-[var(--foreground)] transition-colors hover:border-[var(--primary)] hover:text-[var(--primary)]"
                >
                  <re-icon icon="share" class="size-4 stroke-2"></re-icon>
                </button>
              </div>
            </div>
          </article>

          <article
            class="flex flex-col sm:flex-row items-stretch gap-4 rounded-2xl border border-border bg-[var(--card)] p-3 sm:p-4"
          >
            <div
              class="w-full shrink-0 overflow-hidden rounded-xl bg-[var(--muted)] sm:w-36"
            >
              <img
                src="../../assets/books/6-book-history.jpg"
                alt="Sampul buku sejarah 6"
                loading="lazy"
                class="h-48 w-full object-cover sm:h-full sm:min-h-48"
              />
            </div>
            <div class="flex min-w-0 flex-1 flex-col">
              <div class="flex flex-wrap items-center gap-2">
                <span
                  class="rounded-full px-2.5 py-1 text-xs font-medium text-white"
                  style="background: #754837"
                  >History</span
                >
                <span class="text-xs text-[var(--muted-foreground)]"
                  ><span class="text-amber-500">★★★★★</span> 4.8</span
                >
              </div>
              <h3
                class="mt-3 text-base font-semibold tracking-tight text-[var(--foreground)] sm:text-lg"
              >
                Duis Aute Irure Dolor
              </h3>
              <p
                class="mt-1 text-sm leading-relaxed text-[var(--muted-foreground)]"
              >
                Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do
                eiusmod tempor incididunt ut labore.
              </p>
              <p class="mt-2 text-xs text-[var(--muted-foreground)]">
                — Penulis
              </p>
              <div class="mt-auto flex items-center justify-between gap-2 pt-4">
                <a
                  href="#detail-buku-6"
                  class="btn btn-primary inline-flex items-center gap-1.5 text-sm"
                  >Lihat Sekarang
                  <re-icon icon="angle-right" class="size-5 stroke-2"></re-icon
                ></a>
                <button
                  type="button"
                  aria-label="Bagikan buku 6"
                  title="Bagikan buku"
                  class="flex size-9 shrink-0 items-center justify-center rounded-full border border-border bg-[var(--background)] text-[var(--foreground)] transition-colors hover:border-[var(--primary)] hover:text-[var(--primary)]"
                >
                  <re-icon icon="share" class="size-4 stroke-2"></re-icon>
                </button>
              </div>
            </div>
          </article>
        </div>
        </div>
      </section>
    </main>

    <!-- Footer -->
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
            DesaBaca adalah platform perpustakaan desa berbasis web yang
            membantu warga mengakses informasi koleksi, buku digital, serta
            mengajukan peminjaman buku fisik dengan pengelolaan yang lebih
            terpusat.
          </p>
        </div>

        <div
          class="flex-1 grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 items-start gap-x-8 gap-y-10 lg:gap-x-10"
        >
          <div class="min-w-0">
            <h2 class="font-semibold mb-5 text-[var(--foreground)]">
              Navigasi
            </h2>

            <ul class="text-sm space-y-3">
              <li>
                <a
                  href="beranda.html"
                  class="hover:text-[var(--foreground)] transition-colors"
                >
                  Beranda
                </a>
              </li>
              <li>
                <a
                  href="#koleksi"
                  class="hover:text-[var(--foreground)] transition-colors"
                >
                  Koleksi
                </a>
              </li>
              <li>
                <a
                  href="#layanan"
                  class="hover:text-[var(--foreground)] transition-colors"
                >
                  Layanan
                </a>
              </li>
              <li>
                <a
                  href="#tentang"
                  class="hover:text-[var(--foreground)] transition-colors"
                >
                  Tentang
                </a>
              </li>
            </ul>
          </div>

          <div class="min-w-0">
            <h2 class="font-semibold mb-5 text-[var(--foreground)]">
              Informasi
            </h2>

            <ul class="text-sm space-y-3">
              <li>
                <a
                  href="privacy-policy.html"
                  class="hover:text-[var(--foreground)] transition-colors"
                >
                  Kebijakan Privasi
                </a>
              </li>
              <li>
                <a
                  href="terms-of-service.html"
                  class="hover:text-[var(--foreground)] transition-colors"
                >
                  Syarat dan Ketentuan
                </a>
              </li>
              <li>
                <a
                  href="help.html"
                  class="hover:text-[var(--foreground)] transition-colors"
                >
                  Bantuan
                </a>
              </li>
              <li>
                <a
                  href="contact.html"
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

              <form class="pt-4" action="#" method="get">
                <label for="newsletter-email" class="sr-only">
                  Alamat email
                </label>

                <div
                  class="flex flex-col sm:flex-row xl:flex-col 2xl:flex-row gap-2"
                >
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

    <script src="https://unpkg.com/reicon/cdn/reicon.js"></script>
  </body>
</html>
