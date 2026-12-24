
<?php
$totalHalaman = 0;
$waktuTersedia = 0;
$menitMembaca = 0;
$kecepatanMembaca = 1;
$hasil = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $totalHalaman = (int) $_POST['total_halaman'];
    $waktuTersedia = (int) $_POST['waktu_tersedia'];
    $menitMembaca = (int) $_POST['menit_membaca'];
    $kecepatanMembaca = (float) $_POST['kecepatan_membaca'];

    if ($totalHalaman <= 0 || $waktuTersedia <= 0 || $menitMembaca <= 0 || $kecepatanMembaca <= 0) {
        $error = 'Semua nilai harus lebih dari 0.';
    } else {
        $targetHarian = ceil($totalHalaman / $waktuTersedia);
        $estimasiWaktu = ceil($targetHarian / $kecepatanMembaca);
        $totalMenit = ceil($totalHalaman / $kecepatanMembaca);
        $hasil = true;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DesaBaca - Kalkulator Target Membaca</title>
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    <link rel="stylesheet" href="../../styles/global.css">
    <link rel="stylesheet" href="../../styles/layouts.css">
</head>
<body class="bg-[var(--background)] min-h-screen">

    <nav class="flex items-center justify-between px-6 py-4 border-b border-border max-w-6xl mx-auto">
        <a href="beranda.html" class="flex items-center gap-2">
            <img src="../../assets/logo.png" alt="Logo DesaBaca" class="h-12">
            <h1 class="text-xl font-semibold">DesaBaca.</h1>
        </a>

        <a href="katalog.php" class="text-sm font-medium hover:opacity-70">
            Kembali ke Katalog
        </a>
    </nav>

    <main class="max-w-6xl mx-auto px-6 py-16">

        <div class="max-w-2xl mx-auto text-center mb-10">
            <span class="text-sm font-medium text-[var(--primary)]">Reading Calculator</span>
            <h2 class="text-3xl md:text-4xl font-serif mt-3">
                Hitung Target Membacamu
            </h2>
            <p class="mt-4 text-[var(--muted-foreground)] leading-relaxed">
                Atur target membaca berdasarkan jumlah halaman buku dan waktu yang kamu miliki.
                Mulai kebiasaan membaca dengan lebih terencana.
            </p>
        </div>

        <div class="grid md:grid-cols-2 gap-8 items-start">

            <div class="bg-[var(--card)] border border-border rounded-2xl p-6 md:p-8">

                <h3 class="text-xl font-semibold mb-6">Data Membaca</h3>

                <form method="POST" action="" class="space-y-5">

                    <div>
                        <label for="total_halaman" class="block text-sm font-medium mb-2">
                            Total Halaman Buku
                        </label>
                        <input
                            type="number"
                            name="total_halaman"
                            id="total_halaman"
                            min="1"
                            required
                            value="<?= htmlspecialchars((string) $totalHalaman) ?>"
                            placeholder="Contoh: 300"
                            class="w-full border border-border rounded-xl px-4 py-3 bg-[var(--background)] outline-none focus:ring-2 focus:ring-[var(--primary)]"
                        >
                    </div>

                    <div>
                        <label for="waktu_tersedia" class="block text-sm font-medium mb-2">
                            Waktu Menyelesaikan Buku (Hari)
                        </label>
                        <input
                            type="number"
                            name="waktu_tersedia"
                            id="waktu_tersedia"
                            min="1"
                            required
                            value="<?= htmlspecialchars((string) $waktuTersedia) ?>"
                            placeholder="Contoh: 15"
                            class="w-full border border-border rounded-xl px-4 py-3 bg-[var(--background)] outline-none focus:ring-2 focus:ring-[var(--primary)]"
                        >
                    </div>

                    <div>
                        <label for="menit_membaca" class="block text-sm font-medium mb-2">
                            Waktu Membaca Per Hari (Menit)
                        </label>
                        <input
                            type="number"
                            name="menit_membaca"
                            id="menit_membaca"
                            min="1"
                            required
                            value="<?= htmlspecialchars((string) $menitMembaca) ?>"
                            placeholder="Contoh: 30"
                            class="w-full border border-border rounded-xl px-4 py-3 bg-[var(--background)] outline-none focus:ring-2 focus:ring-[var(--primary)]"
                        >
                    </div>

                    <div>
                        <label for="kecepatan_membaca" class="block text-sm font-medium mb-2">
                            Kecepatan Membaca (Halaman/Menit)
                        </label>
                        <input
                            type="number"
                            name="kecepatan_membaca"
                            id="kecepatan_membaca"
                            min="0.1"
                            step="0.1"
                            required
                            value="<?= htmlspecialchars((string) $kecepatanMembaca) ?>"
                            placeholder="Contoh: 2"
                            class="w-full border border-border rounded-xl px-4 py-3 bg-[var(--background)] outline-none focus:ring-2 focus:ring-[var(--primary)]"
                        >
                    </div>

                    <button
                        type="submit"
                        class="w-full bg-[var(--primary)] text-[var(--primary-foreground)] rounded-xl py-3 font-medium hover:opacity-90 transition"
                    >
                        Hitung Target Membaca
                    </button>

                </form>

                <?php if ($error !== ''): ?>
                    <p class="mt-4 text-red-500 text-sm">
                        <?= htmlspecialchars($error) ?>
                    </p>
                <?php endif; ?>

            </div>

            <div class="bg-[var(--card)] border border-border rounded-2xl p-6 md:p-8">

                <h3 class="text-xl font-semibold mb-6">Hasil Perhitungan</h3>

                <?php if ($hasil): ?>

                    <div class="bg-[var(--muted)] rounded-xl p-5 mb-5">
                        <p class="text-sm text-[var(--muted-foreground)]">
                            Target Halaman Per Hari
                        </p>
                        <h4 class="text-4xl font-semibold mt-2">
                            <?= $targetHarian ?>
                            <span class="text-base font-normal">halaman</span>
                        </h4>
                    </div>

                    <div class="space-y-4">

                        <div class="flex justify-between gap-4 border-b border-border pb-3">
                            <span class="text-sm text-[var(--muted-foreground)]">
                                Total halaman
                            </span>
                            <strong><?= $totalHalaman ?> halaman</strong>
                        </div>

                        <div class="flex justify-between gap-4 border-b border-border pb-3">
                            <span class="text-sm text-[var(--muted-foreground)]">
                                Waktu tersedia
                            </span>
                            <strong><?= $waktuTersedia ?> hari</strong>
                        </div>

                        <div class="flex justify-between gap-4 border-b border-border pb-3">
                            <span class="text-sm text-[var(--muted-foreground)]">
                                Durasi membaca harian
                            </span>
                            <strong><?= $menitMembaca ?> menit</strong>
                        </div>

                        <div class="flex justify-between gap-4 border-b border-border pb-3">
                            <span class="text-sm text-[var(--muted-foreground)]">
                                Estimasi waktu harian
                            </span>
                            <strong><?= $estimasiWaktu ?> menit</strong>
                        </div>

                        <div class="flex justify-between gap-4 border-b border-border pb-3">
                            <span class="text-sm text-[var(--muted-foreground)]">
                                Total estimasi membaca
                            </span>
                            <strong><?= $totalMenit ?> menit</strong>
                        </div>

                    </div>

                    <?php if ($estimasiWaktu <= $menitMembaca): ?>
                        <div class="mt-6 p-4 rounded-xl bg-green-100 text-green-800">
                            <p class="font-semibold">Target dapat dicapai!</p>
                            <p class="text-sm mt-1">
                                Kamu memiliki waktu yang cukup untuk menyelesaikan buku sesuai target.
                            </p>
                        </div>
                    <?php else: ?>
                        <div class="mt-6 p-4 rounded-xl bg-red-100 text-red-800">
                            <p class="font-semibold">Waktu membaca belum mencukupi.</p>
                            <p class="text-sm mt-1">
                                Tambahkan waktu membaca harian atau perpanjang target penyelesaian buku.
                            </p>
                        </div>
                    <?php endif; ?>

                <?php else: ?>

                    <div class="text-center py-16">
                        <div class="text-5xl mb-4">📚</div>
                        <h4 class="font-semibold text-lg">Belum Ada Hasil</h4>
                        <p class="text-sm text-[var(--muted-foreground)] mt-2">
                            Masukkan data buku dan waktu membaca untuk melihat target harianmu.
                        </p>
                    </div>

                <?php endif; ?>

            </div>

        </div>

    </main>

</body>
</html>
