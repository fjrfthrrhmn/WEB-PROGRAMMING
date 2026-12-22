/* DesaBaca — Interaksi UI Dashboard Pengelola (modal CRUD buku + upload cover/ebook, peminjaman & pengembalian). */
(() => {
  const modalBuku = document.getElementById("modal-buku");
  const formBuku = document.getElementById("form-buku");
  const modalHapus = document.getElementById("modal-hapus");
  const modalTolak = document.getElementById("modal-tolak");
  const modalKembali = document.getElementById("modal-kembali");

  const tipeAksesSelect = document.getElementById("buku-tipe-akses");
  const sectionFisik = document.getElementById("section-fisik");
  const sectionDigital = document.getElementById("section-digital");
  const inputFilePath = document.getElementById("buku-file-path");
  const inputDigitalFile = document.getElementById("buku-digital-file");
  const digitalFileInfo = document.getElementById("digital-file-info");
  const inputFormatFile = document.getElementById("buku-format-file");
  const inputUkuranFile = document.getElementById("buku-ukuran-file");
  const inputTotal = document.getElementById("buku-jumlah-total");
  const inputTersedia = document.getElementById("buku-jumlah-tersedia");

  const inputCoverFile = document.getElementById("buku-cover-file");
  const inputCoverPath = document.getElementById("buku-cover");
  const coverPreviewWrap = document.getElementById("cover-preview-wrap");
  const coverPreviewImg = document.getElementById("cover-preview-img");
  const coverCurrentInfo = document.getElementById("cover-current-info");
  const coverHapusWrap = document.getElementById("cover-hapus-wrap");
  const coverHapusCheck = document.getElementById("buku-hapus-cover");

  let coverObjectUrl = null;

  function revokeCoverPreview() {
    if (coverObjectUrl) {
      URL.revokeObjectURL(coverObjectUrl);
      coverObjectUrl = null;
    }
  }

  function showCoverPreview(src, label, showDeleteOption) {
    if (!coverPreviewWrap || !coverPreviewImg || !coverCurrentInfo) return;
    if (src) {
      coverPreviewImg.src = src;
      coverPreviewWrap.classList.remove("hidden");
    } else {
      coverPreviewImg.removeAttribute("src");
      coverPreviewWrap.classList.add("hidden");
    }
    coverCurrentInfo.textContent = label || "Belum ada cover dipilih (opsional).";
    if (coverHapusWrap && coverHapusCheck) {
      coverHapusCheck.checked = false;
      coverHapusWrap.classList.toggle("hidden", !showDeleteOption);
    }
  }

  /** Tampilkan / sembunyikan input stok fisik & file digital sesuai tipe_akses. */
  function syncTipeAkses() {
    if (!tipeAksesSelect || !sectionFisik || !sectionDigital) return;
    const tipe = tipeAksesSelect.value;
    const perluFisik = tipe === "fisik" || tipe === "keduanya";
    const perluDigital = tipe === "digital" || tipe === "keduanya";

    sectionFisik.classList.toggle("hidden", !perluFisik);
    sectionDigital.classList.toggle("hidden", !perluDigital);

    if (inputTotal) {
      inputTotal.required = perluFisik;
    }
    // File digital wajib salah satu: upload file baru ATAU path file yang sudah ada.
    const hasUploadedDigital = Boolean(inputDigitalFile && inputDigitalFile.files && inputDigitalFile.files.length > 0);
    if (inputFilePath) {
      inputFilePath.required = perluDigital && !hasUploadedDigital;
    }
  }

  if (tipeAksesSelect) {
    tipeAksesSelect.addEventListener("change", syncTipeAkses);
  }

  // Preview cover lokal saat user memilih file gambar.
  if (inputCoverFile) {
    inputCoverFile.addEventListener("change", () => {
      revokeCoverPreview();
      const file = inputCoverFile.files && inputCoverFile.files[0];
      if (file) {
        coverObjectUrl = URL.createObjectURL(file);
        const kb = Math.max(1, Math.ceil(file.size / 1024));
        showCoverPreview(coverObjectUrl, `File baru: ${file.name} (${kb.toLocaleString("id-ID")} KB)`, false);
      } else if (inputCoverPath && inputCoverPath.value) {
        showCoverPreview(`../../${inputCoverPath.value.replace(/^\/+/, "")}`, `Cover saat ini: ${inputCoverPath.value}`, true);
      } else {
        showCoverPreview("", "Belum ada cover dipilih (opsional).", false);
      }
    });
  }

  // Auto-isi format & ukuran saat file ebook dipilih.
  if (inputDigitalFile) {
    inputDigitalFile.addEventListener("change", () => {
      const file = inputDigitalFile.files && inputDigitalFile.files[0];
      if (file) {
        const ext = (file.name.split(".").pop() || "").toLowerCase();
        if (inputFormatFile && ["pdf", "epub", "mobi"].includes(ext)) {
          inputFormatFile.value = ext;
        }
        const kb = Math.max(1, Math.ceil(file.size / 1024));
        if (inputUkuranFile) {
          inputUkuranFile.value = String(kb);
        }
        if (digitalFileInfo) {
          digitalFileInfo.textContent = `File siap diunggah: ${file.name} (${kb.toLocaleString("id-ID")} KB)`;
        }
      } else if (digitalFileInfo) {
        digitalFileInfo.textContent =
          inputFilePath && inputFilePath.value
            ? `File saat ini: ${inputFilePath.value}`
            : "Upload file langsung, atau isi path file yang sudah ada di bawah.";
      }
      syncTipeAkses();
    });
  }

  // Jaga agar default jumlah_tersedia mengikuti jumlah_total saat tambah buku.
  if (inputTotal && inputTersedia) {
    inputTotal.addEventListener("input", () => {
      if (formBuku && formBuku.dataset.mode === "create") {
        inputTersedia.value = inputTotal.value;
      }
      inputTersedia.max = inputTotal.value || "";
    });
  }

  /** Tutup dialog saat klik tombol [data-close] atau klik backdrop. */
  document.querySelectorAll("dialog").forEach((dialog) => {
    dialog.querySelectorAll("[data-close]").forEach((btn) => {
      btn.addEventListener("click", () => dialog.close());
    });
    dialog.addEventListener("click", (event) => {
      if (event.target === dialog) {
        dialog.close();
      }
    });
  });

  /** Buka modal Tambah Buku (FR-13). */
  const btnTambahBuku = document.getElementById("btn-tambah-buku");
  if (btnTambahBuku && modalBuku && formBuku) {
    btnTambahBuku.addEventListener("click", () => {
      revokeCoverPreview();
      formBuku.reset();
      formBuku.dataset.mode = "create";
      document.getElementById("modal-buku-title").textContent = "Tambah Buku Baru";
      document.getElementById("modal-buku-submit").textContent = "Simpan Buku";
      document.getElementById("buku-action").value = "create_book";
      document.getElementById("buku-id").value = "";
      if (inputCoverPath) inputCoverPath.value = "";
      document.getElementById("buku-bahasa").value = "Indonesia";
      document.getElementById("buku-tipe-akses").value = "fisik";
      document.getElementById("buku-jumlah-total").value = "1";
      document.getElementById("buku-jumlah-tersedia").value = "1";
      document.getElementById("buku-kondisi").value = "baik";
      document.getElementById("buku-format-file").value = "pdf";
      document.getElementById("buku-status-digital").value = "tersedia";
      showCoverPreview("", "Belum ada cover dipilih (opsional).", false);
      if (digitalFileInfo) {
        digitalFileInfo.textContent = "Upload file langsung, atau isi path file yang sudah ada di bawah.";
      }
      syncTipeAkses();
      modalBuku.showModal();
    });
  }

  /** Buka modal Ubah Buku (FR-14). */
  document.querySelectorAll("[data-edit-book]").forEach((btn) => {
    btn.addEventListener("click", () => {
      if (!modalBuku || !formBuku) return;
      let book;
      try {
        book = JSON.parse(btn.dataset.editBook || "{}");
      } catch {
        return;
      }

      revokeCoverPreview();
      formBuku.reset();
      formBuku.dataset.mode = "edit";
      document.getElementById("modal-buku-title").textContent = "Ubah Data Buku";
      document.getElementById("modal-buku-submit").textContent = "Simpan Perubahan";
      document.getElementById("buku-action").value = "update_book";
      document.getElementById("buku-id").value = String(book.id || "");
      document.getElementById("buku-judul").value = book.judul || "";
      document.getElementById("buku-penulis").value = book.penulis || "";
      document.getElementById("buku-kategori").value = String(book.kategori_id || "");
      document.getElementById("buku-penerbit").value = book.penerbit || "";
      document.getElementById("buku-tahun").value = book.tahun_terbit || "";
      document.getElementById("buku-isbn").value = book.isbn || "";
      document.getElementById("buku-bahasa").value = book.bahasa || "Indonesia";
      document.getElementById("buku-halaman").value = book.jumlah_halaman || "";
      if (inputCoverPath) inputCoverPath.value = book.cover || "";
      document.getElementById("buku-deskripsi").value = book.deskripsi || "";
      document.getElementById("buku-tipe-akses").value = book.tipe_akses || "fisik";
      document.getElementById("buku-jumlah-total").value = String(book.jumlah_total ?? 0);
      document.getElementById("buku-jumlah-tersedia").value = String(book.jumlah_tersedia ?? 0);
      document.getElementById("buku-lokasi-rak").value = book.lokasi_rak || "";
      document.getElementById("buku-kondisi").value = book.kondisi || "baik";
      document.getElementById("buku-file-path").value = book.file_path || "";
      document.getElementById("buku-format-file").value = book.format_file || "pdf";
      document.getElementById("buku-ukuran-file").value = book.ukuran_file || "";
      document.getElementById("buku-status-digital").value = book.status_digital || "tersedia";

      if (book.cover) {
        showCoverPreview(`../../${String(book.cover).replace(/^\/+/, "")}`, `Cover saat ini: ${book.cover}`, true);
      } else {
        showCoverPreview("", "Belum ada cover. Pilih gambar untuk mengunggah.", false);
      }

      if (digitalFileInfo) {
        digitalFileInfo.textContent = book.file_path
          ? `File saat ini: ${book.file_path} (pilih file baru jika ingin mengganti)`
          : "Upload file langsung, atau isi path file yang sudah ada di bawah.";
      }

      syncTipeAkses();
      modalBuku.showModal();
    });
  });

  /** Buka modal Hapus Buku (FR-15). */
  document.querySelectorAll("[data-delete-book]").forEach((btn) => {
    btn.addEventListener("click", () => {
      if (!modalHapus) return;
      document.getElementById("hapus-buku-id").value = btn.dataset.deleteBook || "";
      document.getElementById("hapus-buku-judul").textContent = btn.dataset.bookTitle || "buku ini";
      modalHapus.showModal();
    });
  });

  /** Buka modal Tolak Pengajuan Peminjaman (FR-17). */
  document.querySelectorAll("[data-reject-loan]").forEach((btn) => {
    btn.addEventListener("click", () => {
      if (!modalTolak) return;
      document.getElementById("tolak-loan-id").value = btn.dataset.rejectLoan || "";
      document.getElementById("tolak-loan-info").textContent =
        `${btn.dataset.loanCode || ""} — ${btn.dataset.loanUser || ""}`;
      const textarea = document.getElementById("tolak-alasan");
      if (textarea) textarea.value = "";
      modalTolak.showModal();
    });
  });

  /** Buka modal Konfirmasi Pengembalian + hitung estimasi denda (FR-18). */
  const inputTglKembali = document.getElementById("kembali-tanggal");
  const dendaBox = document.getElementById("kembali-denda-box");
  const dendaText = document.getElementById("kembali-denda-text");
  const wrapStatusDenda = document.getElementById("wrap-status-denda");
  const dendaPerHari = Number(document.body.dataset.dendaPerHari || 500);
  let activeDueDate = "";

  function updateEstimasiDenda() {
    if (!inputTglKembali || !dendaBox || !dendaText || !wrapStatusDenda) return;
    if (!activeDueDate || !inputTglKembali.value) {
      dendaBox.classList.add("hidden");
      wrapStatusDenda.classList.add("hidden");
      return;
    }

    const due = new Date(`${activeDueDate}T00:00:00`);
    const ret = new Date(`${inputTglKembali.value}T00:00:00`);
    const diffDays = Math.max(0, Math.floor((ret - due) / 86400000));
    const totalDenda = diffDays * dendaPerHari;

    if (diffDays > 0 && totalDenda > 0) {
      dendaBox.classList.remove("hidden");
      wrapStatusDenda.classList.remove("hidden");
      dendaText.textContent = `Terlambat ${diffDays} hari · Estimasi denda: Rp ${totalDenda.toLocaleString("id-ID")}`;
    } else {
      dendaBox.classList.add("hidden");
      wrapStatusDenda.classList.add("hidden");
    }
  }

  if (inputTglKembali) {
    inputTglKembali.addEventListener("change", updateEstimasiDenda);
  }

  document.querySelectorAll("[data-return-loan]").forEach((btn) => {
    btn.addEventListener("click", () => {
      if (!modalKembali) return;
      document.getElementById("kembali-loan-id").value = btn.dataset.returnLoan || "";
      document.getElementById("kembali-loan-info").textContent =
        `${btn.dataset.loanCode || ""} — ${btn.dataset.loanUser || ""}`;
      document.getElementById("kembali-loan-books").textContent = btn.dataset.loanBooks || "";
      activeDueDate = btn.dataset.dueDate || "";
      document.getElementById("kembali-due-label").textContent =
        btn.dataset.dueLabel || "—";
      if (inputTglKembali) {
        inputTglKembali.value = new Date().toISOString().slice(0, 10);
      }
      document.getElementById("kembali-kondisi").value = "baik";
      document.getElementById("kembali-status-denda").value = "lunas";
      document.getElementById("kembali-catatan").value = "";
      updateEstimasiDenda();
      modalKembali.showModal();
    });
  });

  syncTipeAkses();
})();
