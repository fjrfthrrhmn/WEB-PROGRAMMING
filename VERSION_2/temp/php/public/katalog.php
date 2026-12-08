<?php
$data = [
    [
        'id' => 1,
        'judul' => 'Lorem Ipsum Dolor Sit Amet',
        'kategori' => 'Fantasy',
        'rating' => 4.8,
        'deskripsi' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore.',
        'penulis' => 'Penulis',
        'sampul' => '../../assets/books/1-book-fantasy.jpg',
    ],
    [
        'id' => 2,
        'judul' => 'Consectetur Adipiscing Elit',
        'kategori' => 'Fantasy',
        'rating' => 4.6,
        'deskripsi' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore.',
        'penulis' => 'Penulis',
        'sampul' => '../../assets/books/2-book-fantasy.jpg',
    ],
    [
        'id' => 3,
        'judul' => 'Sed Do Eiusmod Tempor',
        'kategori' => 'Fantasy',
        'rating' => 4.9,
        'deskripsi' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore.',
        'penulis' => 'Penulis',
        'sampul' => '../../assets/books/3-book-fantasy.jpg',
    ],
    [
        'id' => 4,
        'judul' => 'Incididunt Ut Labore',
        'kategori' => 'Fantasy',
        'rating' => 4.7,
        'deskripsi' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore.',
        'penulis' => 'Penulis',
        'sampul' => '../../assets/books/4-book-fantasy.jpg',
    ],
    [
        'id' => 5,
        'judul' => 'Magna Aliqua Ut Enim',
        'kategori' => 'Fantasy',
        'rating' => 4.5,
        'deskripsi' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore.',
        'penulis' => 'Penulis',
        'sampul' => '../../assets/books/5-book-fantasy.jpg',
    ],
    [
        'id' => 6,
        'judul' => 'Duis Aute Irure Dolor',
        'kategori' => 'History',
        'rating' => 4.8,
        'deskripsi' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore.',
        'penulis' => 'Penulis',
        'sampul' => '../../assets/books/6-book-history.jpg',
    ],
    [
        'id' => 7,
        'judul' => 'Excepteur Sint Occaecat',
        'kategori' => 'History',
        'rating' => 4.6,
        'deskripsi' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore.',
        'penulis' => 'Penulis',
        'sampul' => '../../assets/books/7-book-history.jpg',
    ],
    [
        'id' => 8,
        'judul' => 'Cupidatat Non Proident',
        'kategori' => 'History',
        'rating' => 4.9,
        'deskripsi' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore.',
        'penulis' => 'Penulis',
        'sampul' => '../../assets/books/8-book-history.jpg',
    ],
    [
        'id' => 9,
        'judul' => 'Sunt In Culpa Qui',
        'kategori' => 'History',
        'rating' => 4.7,
        'deskripsi' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore.',
        'penulis' => 'Penulis',
        'sampul' => '../../assets/books/9-book-history.jpg',
    ],
    [
        'id' => 10,
        'judul' => 'Temporibus Autem Quibusdam',
        'kategori' => 'History',
        'rating' => 4.5,
        'deskripsi' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore.',
        'penulis' => 'Penulis',
        'sampul' => '../../assets/books/10-book-history.jpg',
    ],
    [
        'id' => 12,
        'judul' => 'Lorem Ipsum Consectetur',
        'kategori' => 'Knowledge',
        'rating' => 4.7,
        'deskripsi' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore.',
        'penulis' => 'Penulis',
        'sampul' => '../../assets/books/12-book-knowledge.jpg',
    ],
    [
        'id' => 13,
        'judul' => 'Dolor Sit Amet Adipiscing',
        'kategori' => 'Knowledge',
        'rating' => 4.9,
        'deskripsi' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore.',
        'penulis' => 'Penulis',
        'sampul' => '../../assets/books/13-book-knowledge.jpg',
    ],
    [
        'id' => 14,
        'judul' => 'Eiusmod Tempor Incididunt',
        'kategori' => 'Knowledge',
        'rating' => 4.6,
        'deskripsi' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore.',
        'penulis' => 'Penulis',
        'sampul' => '../../assets/books/14-book-knowledge.jpg',
    ],
    [
        'id' => 15,
        'judul' => 'Magna Aliqua Ut Enim Ad Minim',
        'kategori' => 'Knowledge',
        'rating' => 4.8,
        'deskripsi' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore.',
        'penulis' => 'Penulis',
        'sampul' => '../../assets/books/15-book-knowledge.jpg',
    ],
];

// Mencari buku berdasarkan judul, penulis, atau kategori.
function cariBuku($daftarBuku, $kataKunci = '')
{
    $hasil = [];
    $kataKunci = strtolower(trim($kataKunci));

    foreach ($daftarBuku as $buku) {
        $teksBuku = strtolower($buku['judul'] . ' ' . $buku['penulis'] . ' ' . $buku['kategori']);

        if ($kataKunci === '' || strpos($teksBuku, $kataKunci) !== false) {
            $hasil[] = $buku;
        }
    }

    return $hasil;
}

// Memanggil cariBuku(), menerapkan kategori, lalu mengurutkan hasil.
function filterBuku($daftarBuku, $kataKunci = '', $kategori = '', $urutan = 'default')
{
    $hasil = cariBuku($daftarBuku, $kataKunci);

    if ($kategori !== '') {
        $bukuTerfilter = [];
        foreach ($hasil as $buku) {
            if (strtolower($buku['kategori']) === strtolower($kategori)) {
                $bukuTerfilter[] = $buku;
            }
        }
        $hasil = $bukuTerfilter;
    }

    if ($urutan === 'title-asc') {
        usort($hasil, function ($a, $b) {
            return strcmp($a['judul'], $b['judul']);
        });
    } elseif ($urutan === 'title-desc') {
        usort($hasil, function ($a, $b) {
            return strcmp($b['judul'], $a['judul']);
        });
    } elseif ($urutan === 'rating-desc') {
        usort($hasil, function ($a, $b) {
            return $b['rating'] <=> $a['rating'];
        });
    }

    return $hasil;
}

$kataKunci = isset($_GET['cari']) && is_string($_GET['cari']) ? trim($_GET['cari']) : '';
$kategoriDipilih = isset($_GET['kategori']) && is_string($_GET['kategori']) ? $_GET['kategori'] : '';
$urutanDipilih = isset($_GET['urutan']) && is_string($_GET['urutan']) ? $_GET['urutan'] : 'default';
$dataDitampilkan = filterBuku($data, $kataKunci, $kategoriDipilih, $urutanDipilih);

?>

<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>DesaBaca - Katalog</title>
    <link rel="icon" type="image/png" href="../../assets/logo.png" />

    <!-- Tailwind CSS v4 browser CDN -->
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googlecari=incididunt&kategori=knowledge&urutan=title-ascapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
      href="https://fonts.googleapis.com/css2?family=Geist:wght@100..900&family=JetBrains+Mono:ital,wght@0,100..800;1,100..800&family=Lora:ital,wght@0,400..700;1,400..700&display=swap"
      rel="stylesheet"
    />

    <!-- Project styles -->
    <link rel="stylesheet" href="../../styles/global.css" />
    <link rel="stylesheet" href="../../styles/layouts.css" />
    <link rel="stylesheet" href="../../styles/catalog.css" />
  </head>
  <body>
    <nav class="bg-[var(--background)] px-6 py-4 flex items-center justify-between relative border-b border-border mx-auto w-6xl">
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
          class="hidden sm:block px-4 py-1.5 rounded-full text-sm transition-colors bg-[var(--card)] border border-border font-medium text-foreground hover:text-[var(--muted-foreground)]"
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
        href="../auth/login.html"
        class="hidden md:flex items-center gap-2.5 bg-[var(--primary)] text-[var(--primary-foreground)] hover:opacity-90 text-sm font-medium pl-5 pr-2 py-2 rounded-full cursor-pointer btn btn-primary"
      >
        Mulai Membaca
        <span
          class="w-7 h-7 rounded-full text-[var(--foreground)] bg-[var(--primary-foreground)] flex items-center justify-center"
        >
          <re-icon icon="angle-right" class="stroke-2 size-6"></re-icon>
        </span>
      </a>
    </nav>

    <!-- ... -->
    <section id="koleksi" class="mx-auto max-w-6xl px-6 mt-20 mb-30">
      <div class="mb-8 max-w-2xl">
        <h2
          class="text-3xl md:text-4xl font-normal font-serif tracking-tight text-[var(--foreground)]"
        >
          Daftar Buku
        </h2>
        <p class="mt-3 leading-relaxed text-[var(--muted-foreground)]">
          Lorem ipsum dolor sit amet, consectetur adipiscing elit. Temukan
          bacaan menarik untuk menemani waktu luangmu.
        </p>
      </div>
      <div class="mb-8">
        <div
          class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
          <form method="GET" action="" class="flex w-full flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="max-w-sm relative w-full sm:flex-1">
              <input
                type="search"
                name="cari"
                value="<?= $kataKunci ?>"
                placeholder="Cari buku berdasarkan judul, penulis atau kategori"
                aria-label="Cari buku"
                class="w-full rounded-xl border border-border bg-[var(--card)] py-2.5 pl-10 pr-4 text-sm text-foreground outline-none transition placeholder:text-muted-foreground focus:border-primary focus:ring-2 focus:ring-primary/20"
              />
            </div>

            <div class="flex w-full gap-2 sm:w-auto">
              <div class="relative min-w-0 flex-1 sm:flex-none">
                <select name="kategori" aria-label="Filter kategori buku" class="px-4">
                  <option value="" <?= $kategoriDipilih === '' ? 'selected' : '' ?>>Semua Kategori</option>
                  <option value="fantasy" <?= $kategoriDipilih === 'fantasy' ? 'selected' : '' ?>>Fantasy</option>
                  <option value="history" <?= $kategoriDipilih === 'history' ? 'selected' : '' ?>>History</option>
                  <option value="knowledge" <?= $kategoriDipilih === 'knowledge' ? 'selected' : '' ?>>Knowledge</option>
                </select>
              </div>

              <div class="relative min-w-0 flex-1 sm:flex-none">
                <select name="urutan" aria-label="Urutkan buku" class="px-4">
                  <option value="default" <?= $urutanDipilih === 'default' ? 'selected' : '' ?>>Urutan Default</option>
                  <option value="title-asc" <?= $urutanDipilih === 'title-asc' ? 'selected' : '' ?>>Judul A–Z</option>
                  <option value="title-desc" <?= $urutanDipilih === 'title-desc' ? 'selected' : '' ?>>Judul Z–A</option>
                  <option value="rating-desc" <?= $urutanDipilih === 'rating-desc' ? 'selected' : '' ?>>Rating Tertinggi</option>
                </select>
              </div>
              <button type="submit" class="btn btn-primary px-4">Cari</button>
            </div>
          </form>
        </div>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <?php if (count($dataDitampilkan) > 0): ?>
          <?php foreach ($dataDitampilkan as $book): ?>
          <?php
            $warnaKategori = match ($book['kategori']) {
                'Fantasy' => '#49316b',
                'History' => '#754837',
                'Knowledge' => '#326653',
                default => '#49316b',
            };
          ?>
          <article class="flex flex-col sm:flex-row items-stretch gap-4 rounded-2xl border border-border bg-[var(--card)] p-3 sm:p-4">
            <div class="w-full shrink-0 overflow-hidden rounded-xl bg-[var(--muted)] sm:w-36">
              <img
                src="<?= $book['sampul'] ?>"
                alt="Sampul buku <?= $book['judul'] ?>"
                loading="lazy"
                class="h-48 w-full object-cover sm:h-full sm:min-h-48"
              />
            </div>
            <div class="flex min-w-0 flex-1 flex-col">
              <div class="flex flex-wrap items-center gap-2">
                <span
                  class="rounded-full px-2.5 py-1 text-xs font-medium text-white"
                  style="background: <?= $warnaKategori ?>"
                ><?= $book['kategori'] ?></span>
                <span class="text-xs text-[var(--muted-foreground)]">
                  <span class="text-amber-500">★★★★★</span> <?= $book['rating'] ?>
                </span>
              </div>
              <h3 class="mt-3 text-base font-semibold tracking-tight text-[var(--foreground)] sm:text-lg">
                <?= $book['judul'] ?>
              </h3>
              <p class="mt-1 text-sm leading-relaxed text-[var(--muted-foreground)]">
                <?= $book['deskripsi'] ?>
              </p>
              <p class="mt-2 text-xs text-[var(--muted-foreground)]">— <?= $book['penulis'] ?></p>
              <div class="mt-auto flex items-center justify-between gap-2 pt-4">
                <a
                  href="#detail-buku-<?= $book['id'] ?>"
                  class="btn btn-primary inline-flex items-center gap-1.5 text-sm"
                >Lihat Sekarang
                  <re-icon icon="angle-right" class="size-5 stroke-2"></re-icon>
                </a>
                <button
                  type="button"
                  aria-label="Bagikan buku <?= $book['id'] ?>"
                  title="Bagikan buku"
                  class="flex size-9 shrink-0 items-center justify-center rounded-full border border-border bg-[var(--background)] text-[var(--foreground)] transition-colors hover:border-[var(--primary)] hover:text-[var(--primary)]"
                >
                  <re-icon icon="share" class="size-4 stroke-2"></re-icon>
                </button>
              </div>
            </div>
          </article>
          <?php endforeach; ?>
        <?php else: ?>
          <p class="col-span-full py-8 text-center text-[var(--muted-foreground)]">Buku Tidak Ditemukan</p>
        <?php endif; ?>
      </div>
    </section>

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
