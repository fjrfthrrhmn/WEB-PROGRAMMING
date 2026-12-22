/* DesaBaca - Data statis Dashboard Super Admin (taruh di scripts/dashboard-data.js)
   Hanya contoh untuk kebutuhan UI. Muat SEBELUM dashboard.js. */
window.DASHBOARD_DATA = {
  admin: { name: "Super Admin", email: "superadmin@desabaca.id" },

  nav: [
    {
      id: "ringkasan",
      label: "Ringkasan",
      href: "dashboard.php",
    },
    {
      id: "pengguna",
      label: "Pengguna",
      href: "dashboard.php?tab=pengguna",
    },
    {
      id: "buku",
      label: "Buku",
      href: "dashboard.php?tab=buku",
    },
    {
      id: "peminjaman",
      label: "Peminjaman",
      href: "dashboard.php?tab=peminjaman",
    },
    {
      id: "pengaturan",
      label: "Pengaturan",
      href: "dashboard.php?tab=pengaturan",
    },
  ],

  page: {
    title: "Ringkasan Sistem",
    subtitle:
      "Kelola data pengguna, koleksi buku, dan pantau aktivitas peminjaman DesaBaca.",
  },

  // tone: neutral | good | bad (arah panah dihitung dari value vs previous)
  kpis: [
    {
      label: "Total Pengguna",
      value: 342,
      previous: 316,
      icon: "users",
      tone: "neutral",
    },
    {
      label: "Total Buku",
      value: 1248,
      previous: 1208,
      icon: "book",
      tone: "neutral",
    },
    {
      label: "Pengajuan Menunggu",
      value: 18,
      previous: 12,
      icon: "document",
      tone: "neutral",
    },
    {
      label: "Sedang Dipinjam",
      value: 74,
      previous: 70,
      icon: "clock-square",
      tone: "neutral",
    },
  ],

  chart: {
    title: "Aktivitas Perpustakaan",
    periodLabel: "8 Bulan Terakhir",
    year: 2026,
    labels: ["Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des"],
    // Series pertama menentukan tinggi batang; semua series tampil di tooltip
    series: [
      {
        name: "Peminjaman Fisik",
        values: [98, 76, 84, 121, 92, 110, 134, 142],
      },
      {
        name: "Akses Digital",
        values: [210, 185, 198, 260, 231, 254, 298, 312],
      },
      { name: "Pengguna Baru", values: [12, 9, 14, 18, 21, 16, 24, 29] },
    ],
    y: { max: 160, step: 40 },
    activeIndex: 7,
  },

  gauge: {
    title: "Ketersediaan Buku Fisik",
    percent: 82.3,
    label: "Tersedia",
    stats: [
      { label: "Fisik Tersedia", value: "499", tag: "dari 606", dark: false },
      { label: "Judul Digital", value: "642", tag: "baca/unduh", dark: true },
    ],
  },

  statusLabel: {
    aktif: "Aktif",
    nonaktif: "Nonaktif",
    tersedia: "Tersedia",
    terbatas: "Stok Menipis",
    habis: "Habis",
    digital: "Digital",
    menunggu: "Menunggu",
    disetujui: "Disetujui",
    dipinjam: "Dipinjam",
    terlambat: "Terlambat",
    dikembalikan: "Dikembalikan",
    ditolak: "Ditolak",
  },

  // Baris: name/sub = kolom pertama, cells = 4 kolom tengah, lalu status & aksi
  tables: [
    {
      id: "pengguna",
      title: "Data Pengguna",
      subtitle: "Pengguna terbaru yang terdaftar di sistem.",
      pageSize: 30,
      searchPlaceholder: "Cari pengguna...",
      add: { label: "Tambah Pengguna", icon: "user-add", action: "tambah_pengguna" },
      viewAll: { label: "Lihat Semua", href: "pengguna.html" },
      columns: [
        "Pengguna",
        "ID Pengguna",
        "Bergabung",
        "Peran",
        "Login Terakhir", 
        "Status",
        "Aksi",
      ],
      actions: {
        aktif: [
          { label: "Ubah", icon: "pen", action: "ubah_pengguna" },
          { label: "Nonaktifkan", icon: "user-minus", tone: "no", action: "nonaktifkan_pengguna", confirm: "Nonaktifkan pengguna ini? Pengguna tidak akan bisa login." },
        ],
        nonaktif: [
          { label: "Ubah", icon: "pen", action: "ubah_pengguna" },
          { label: "Aktifkan", icon: "check", tone: "ok", action: "aktifkan_pengguna", confirm: "Aktifkan kembali akun pengguna ini?" },
        ],
      },
      rows: [
        {
          name: "Budi Santoso",
          sub: "budi@mail.id",
          cells: ["USR-0342", "08 Des 2026", "Warga", "Hari ini"],
          status: "aktif",
        },
        {
          name: "Siti Aminah",
          sub: "siti.a@mail.id",
          cells: ["USR-0341", "06 Des 2026", "Warga", "07 Des 2026"],
          status: "aktif",
        },
        {
          name: "Rahmat Hidayat",
          sub: "rahmat@mail.id",
          cells: ["USR-0330", "21 Nov 2026", "Warga", "02 Des 2026"],
          status: "aktif",
        },
        {
          name: "Dewi Lestari",
          sub: "dewi@desabaca.id",
          cells: ["USR-0318", "10 Nov 2026", "Pengelola", "Hari ini"],
          status: "aktif",
        },
        {
          name: "Agus Wijaya",
          sub: "agus@mail.id",
          cells: ["USR-0301", "28 Okt 2026", "Warga", "15 Nov 2026"],
          status: "nonaktif",
        },
      ],
    },
    {
      id: "buku",
      title: "Data Buku",
      subtitle: "Koleksi fisik dan digital yang terdaftar di DesaBaca.",
      pageSize: 10,
      searchPlaceholder: "Cari buku...",
      add: null,
      columns: [
        "Info Buku",
        "Kode",
        "Kategori",
        "Format",
        "Stok",
        "Status",
        "Aksi",
      ],
      actions: {
        default: [
          { label: "Detail", icon: "eye", action: "detail_buku" },
          { label: "Hapus", icon: "trash", tone: "no", action: "hapus_buku", confirm: "Hapus buku ini dari sistem?" },
        ],
      },
      rows: [
        {
          name: "Laskar Pelangi",
          sub: "Andrea Hirata",
          cells: ["BK-0101", "Fiksi", "Fisik & Digital", "4 / 6"],
          status: "tersedia",
        },
        {
          name: "Bumi Manusia",
          sub: "Pramoedya A. Toer",
          cells: ["BK-0102", "Sastra", "Fisik", "1 / 5"],
          status: "terbatas",
        },
        {
          name: "Atomic Habits",
          sub: "James Clear",
          cells: ["BK-0103", "Pengembangan Diri", "Fisik", "0 / 3"],
          status: "habis",
        },
        {
          name: "Panduan Bertani Organik",
          sub: "Tim Penyuluh Tani",
          cells: ["BK-0104", "Pertanian", "Digital", "â€”"],
          status: "digital",
        },
        {
          name: "Sejarah Nusantara",
          sub: "M. C. Ricklefs",
          cells: ["BK-0105", "Sejarah", "Fisik & Digital", "7 / 8"],
          status: "tersedia",
        },
      ],
    },
    {
      id: "peminjaman",
      title: "Pengajuan Peminjaman Terbaru",
      subtitle: "Pantau pengajuan dan peminjaman buku fisik.",
      pageSize: 30,
      searchPlaceholder: "Cari pengajuan...",
      add: null,
      viewAll: { label: "Lihat Semua", href: "peminjaman.html" },
      columns: [
        "Info Buku",
        "ID Pengajuan",
        "Tanggal",
        "Pemohon",
        "Diproses Oleh",
        "Status",
        "Aksi",
      ],
      actions: { default: [{ label: "Detail", icon: "eye", action: "detail_peminjaman" }] },
      rows: [
        {
          name: "Laskar Pelangi",
          sub: "Andrea Hirata",
          cells: ["PJM-0241", "08 Des 2026", "Budi Santoso", "â€”"],
          status: "menunggu",
        },
        {
          name: "Bumi Manusia",
          sub: "Pramoedya A. Toer",
          cells: ["PJM-0240", "08 Des 2026", "Siti Aminah", "â€”"],
          status: "menunggu",
        },
        {
          name: "Atomic Habits",
          sub: "James Clear",
          cells: ["PJM-0239", "07 Des 2026", "Agus Wijaya", "Dewi Lestari"],
          status: "disetujui",
        },
        {
          name: "Ensiklopedia Sains Anak",
          sub: "Tim Redaksi",
          cells: ["PJM-0236", "04 Des 2026", "Nur Halimah", "Dewi Lestari"],
          status: "dipinjam",
        },
        {
          name: "Sejarah Nusantara",
          sub: "M. C. Ricklefs",
          cells: ["PJM-0237", "05 Des 2026", "Rahmat Hidayat", "Dewi Lestari"],
          status: "terlambat",
        },
      ],
    },
  ],
};

