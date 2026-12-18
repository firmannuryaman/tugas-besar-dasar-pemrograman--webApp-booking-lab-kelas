# Product Requirements Document (PRD)

## **ChronosAlloc — Sistem Penjadwalan & Alokasi Ruang/Lab Otomatis Berbasis Aturan Bentrok**

| Metadata | Detail |
| :--- | :--- |
| **Nama Produk** | ChronosAlloc (Smart Scheduling & Room Allocation System) |
| **Versi Dokumen** | 1.0 (Tugas Besar) |
| **Tech Stack Utama** | PHP Native (Laragon), MySQL, HTML5, CSS3 (Bento Grid Layout), Vanilla JavaScript |
| **Tema Desain UI** | **Bento Grid Dashboard** (Off-white hangat, *Sage Green*, *Coral*, *Navy*) |
| **Target Evaluasi** | Penilaian Kelompok & Individu (Logika *Constraint-Based*, Struktur Database, UI/UX) |

---

## 1. Latar Belakang & Tujuan Proyek

Proses penyusunan jadwal ruang kelas dan laboratorium sering kali memicu masalah klasik seperti **bentrok waktu (*time overlap*)**, **dosen mengajar di dua ruang berbeda (*double-booking*)**, hingga **kapasitas ruang tidak mencukupi jumlah mahasiswa**.
**ChronosAlloc** hadir sebagai aplikasi web berbasis PHP Native yang tidak hanya melakukan pencatatan (CRUD), melainkan memiliki **mesin validasi aturan (*Rule Engine*)** untuk mendeteksi bentrok secara *real-time* dan merekomendasikan slot ruang/waktu alternatif secara otomatis.

### Tujuan Utama

1. Meminimalkan hingga **0% jadwal bentrok** melalui validasi *constraint* otomatis.
2. Menyajikan seluruh informasi krusial (statistik, detektor bentrok, jadwal mingguan, okupansi, dan antrean alokasi) dalam **satu layar utama (Bento Grid Dashboard)**.
3. Menyediakan sistem yang mudah didemonstrasikan serta memiliki pembagian modul jelas untuk evaluasi per anggota tim.

---

## 2. Spesifikasi Desain UI/UX (Tema No. 4: Bento Grid Dashboard)

### 2.1 Palet Warna & Tipografi

* **Latar Belakang Utama:** Warm Off-White (`#F6F4EE` atau `#F4F1EA`)
* **Latar Kartu (Bento Card):** Putih Lembut / Ivory (`#FFFFFF` / `#FCFAF7`) dengan `border-radius: 16px` dan border tipis (`1px solid #E5E0D5`)
* **Warna Aksen Utama:**
  * **Navy (`#233447`):** Tombol aksi utama (`Auto-Allocate`), teks judul penting, dan kategori *Lecture Halls*.
  * **Sage Green (`#6E9281`):** Status aman (`Fully Optimized`, `Valid`, `0 Conflicts`), kategori *Computer Labs*.
  * **Coral / Terracotta (`#E07A5F`):** Peringatan okupansi tinggi, label prioritas `High`, dan kategori *Seminar Rooms*.
* **Tipografi:** Sans-serif modern dan bersih (`Inter` atau `Plus Jakarta Sans`).

### 2.2 Struktur Tata Letak Halaman Utama (*Single-Screen Bento Layout*)

#### A. Header / Top Navigation Bar

* **Kiri:** Logo & nama aplikasi (`ChronosAlloc` — *Smart Room & Lab Allocation*).
* **Tengah:**
  * *Search Bar* global (`Search rooms, courses, lecturers...`).
  * *Segmented View Tabs*: `Weekly` | `Room View` | `Conflict Log`.
* **Kanan:**
  * Indikator *System Status Badge* (`Fully Optimized` berwarna hijau *sage* jika 0 bentrok, atau `X Conflicts` berwarna *coral*).
  * Pemilih rentang tanggal/minggu (`Dec 17 - Dec 23, 2026`).
  * Tombol utama **`Auto-Allocate`** (Navy) dan ikon profil pengguna.

#### B. Kolom Kiri (Panel Ringkasan & Kapasitas)

1. **Kartu `System Overview`** (4 sub-kartu mini):
   * `Total Rooms` (contoh: 28 ruang/lab)
   * `Allocated Hours` (contoh: 164h)
   * `Avg. Utilization` (contoh: 78.2% + grafik garis mini/sparkline)
   * `Active Conflicts` (contoh: 0 dengan ikon centang hijau)
2. **Kartu `Room & Lab Capacity Status`**:
   * Daftar ruang dengan nama, jumlah kursi, indikator bar bertingkat, dan label status okupansi:
     * *Contoh:* `Lab 302 (CS)` — 45 Seats — `92% Occ.` (tinggi)
     * *Contoh:* `Lecture Hall A` — 120 Seats — `78% Occ.` (sedang)
     * *Contoh:* `Meeting Room 3` — 15 Seats — `Available` (tersedia)

#### C. Kolom Tengah (Area Inti Penjadwalan)

1. **Kartu `Live Conflict Detector`**:
   * Status ringkas: `0 Conflicts Found • Constraints Satisfied`
   * 3 daftar periksa aturan *constraint* aktif:
     * `Time Overlaps`: None / Terdeteksi $N$ bentrok
     * `Room Capacity Fit`: Valid / Over-capacity
     * `Lecturer Double-Booking`: 0 Clashes / Terdeteksi $N$ bentrok
   * Tombol aksi: **`Run Rule Engine`** (untuk menjalankan ulang pengecekan aturan secara manual).
2. **Kartu `Master Weekly Allocation`**:
   * Grid jadwal mingguan (`Mon` – `Fri`) dengan sumbu waktu vertikal (`08:00` – `17:00`).
   * Blok jadwal berwarna sesuai kategori ruang/matkul (Sage Green, Navy, Coral) menampilkan kode mata kuliah & ruang (misal: `CS-201 • Lab 302`).
   * Interaksi klik pada blok jadwal untuk melihat detail atau memindahkan slot.
3. **Kartu `Allocation Queue & Requests`**:
   * Daftar permintaan kelas/praktikum yang belum terjual atau menunggu penjadwalan.
   * Menampilkan: Nama Mata Kuliah, Jumlah Mahasiswa, *Priority Badge* (`High` / `Normal`), dan 3 tombol aksi cepat (`Setujui/Alokasikan`, `Tukar/Cari Alternatif`, `Detail`).

#### D. Kolom Kanan (Analitik & Kontrol Aturan)

1. **Kartu `Room Utilization & Demand`**:
   * *Donut Chart* interaktif menampilkan persentase okupansi total (`78.2% Occupancy`).
   * Legenda per kategori:
     * Computer Labs (`Navy`)
     * Lecture Halls (`Sage Green`)
     * Seminar Rooms (`Coral`)
2. **Kartu `Rule Constraints Active`**:
   * *Toggle switch* untuk mengaktifkan/menonaktifkan aturan pada mesin penjadwalan:
     * `Room Cap Match` (Kapasitas ruang $\ge$ jumlah mahasiswa)
     * `Travel Time Margin` (Jeda waktu antar ruang/gedung untuk dosen)
     * `No Back-to-Back Labs` (Mencegah sesi praktikum berturut-turut tanpa jeda)
3. **Kartu `Next Session`**:
   * Informasi singkat sesi terdekat (contoh: `CS-402 in Lab 201` — `in 15m`).

---

## 3. Kebutuhan Fungsional & Aturan Logika (*Rule Engine*)

### 3.1 Fitur Inti

1. **Manajemen Data Master (CRUD):** Ruang/Lab (nama, tipe, kapasitas), Dosen, Mata Kuliah/Kelas (jumlah peserta, durasi, prioritas).
2. **Deteksi Bentrok *Real-Time* (*Hard Constraints*):**
   * **Bentrok Ruang & Waktu:** Dua jadwal $A$ dan $B$ di ruang yang sama tidak boleh saling tumpang tindih pada hari yang sama.

     $$
     start_A < end_B \quad \land \quad end_A > start_B
     $$
   * **Bentrok Dosen (*Double-Booking*):** Satu dosen tidak boleh mengajar di dua ruang berbeda pada interval waktu yang beririsan.
   * **Validasi Kapasitas (`Room Cap Match`):** Kapasitas ruang harus memenuhi jumlah mahasiswa:

     $$
     Kapasitas\_Ruang \ge Jumlah\_Mahasiswa
     $$
3. **Aturan Tambahan (*Soft Constraints* via Toggle):**
   * `Travel Time Margin`: Memberikan jeda minimal 15–30 menit jika dosen berpindah ruang.
   * `No Back-to-Back Labs`: Mencegah kelas praktikum di lab yang sama tanpa jeda.
4. **Fitur `Auto-Allocate` (Rekomendasi Slot Otomatis):**
   * Memproses daftar pada `Allocation Queue & Requests` berdasarkan prioritas (`High` terlebih dahulu).
   * Mencari kombinasi `(Hari, Jam, Ruang)` pertama yang memenuhi seluruh *constraint* aktif tanpa menimbulkan bentrok baru.
5. **Log Konflik (`Conflict Log`):**
   * Mencatat riwayat bentrok yang terdeteksi beserta alasan pelanggaran aturan dan tindakan resolusinya.

---

## 4. Rancangan Database (MySQL)

Berikut skema tabel relasional inti yang ringan untuk Laragon/MySQL:

1. **`rooms`**: `id`, `code`, `name`, `category` (`Computer Lab`, `Lecture Hall`, `Seminar Room`), `capacity`, `status`
2. **`lecturers`**: `id`, `nip`, `name`, `department`
3. **`courses`**: `id`, `code`, `name`, `student_count`, `duration_minutes`, `preferred_category`, `lecturer_id`
4. **`schedules`**: `id`, `course_id`, `room_id`, `day_of_week` (`Mon`–`Fri`), `start_time`, `end_time`, `status` (`Scheduled`, `Conflict`)
5. **`allocation_requests`**: `id`, `course_id`, `priority` (`High`, `Normal`), `request_status` (`Pending`, `Allocated`, `Rejected`), `created_at`
6. **`constraint_rules`**: `id`, `rule_key` (`room_cap_match`, `travel_time_margin`, `no_back_to_back_labs`), `label`, `is_active` (`0`/`1`)
7. **`conflict_logs`**: `id`, `schedule_id`, `conflict_type`, `description`, `resolved` (`0`/`1`), `created_at`

---

## 5. Pembagian Peran Tim (Untuk Evaluasi Per Anggota)

| Peran / Anggota | Modul yang Dikerjakan | Poin yang Dikuasai Saat Evaluasi |
| :--- | :--- | :--- |
| **Anggota 1 (Backend & Rule Engine)** | Logika deteksi bentrok, `Auto-Allocate`, API/endpoint toggle aturan (`constraint_rules`) | Rumus irisan interval waktu, query SQL deteksi bentrok, alur prioritas antrean |
| **Anggota 2 (Database & Data Master)** | Skema relasi MySQL, CRUD ruang/dosen/matkul, manajemen `allocation_requests` & `conflict_logs` | Normalisasi tabel, *foreign key*, integritas data & penanganan *edge case* |
| **Anggota 3 (Frontend Bento UI)** | Implementasi CSS Bento Grid (Warm Off-white, Sage, Coral, Navy), *Master Weekly Allocation*, Donut Chart okupansi | Responsivitas grid, visualisasi data dinamis dari PHP/JSON, interaksi tab & *toggle* |

---

## 6. Skenario Uji Demo (*Test Cases* untuk Sidang)

1. **Uji Bentrok Ruang:** Masukkan dua jadwal berbeda ke `Lab 302` di hari dan jam yang beririsan → *System Status* otomatis berubah dari `Fully Optimized` menjadi `1 Conflict` dan muncul di `Live Conflict Detector`.
2. **Uji Bentrok Dosen:** Jadwalkan satu dosen di dua ruang berbeda pada jam yang sama → Sistem menolak atau menandai *Lecturer Double-Booking*.
3. **Uji Toggle `Room Cap Match`:** Masukkan kelas berkapasitas 50 mahasiswa ke `Meeting Room 3` (15 kursi) saat toggle aktif → Sistem memberi peringatan *Over-Capacity*.
4. **Uji `Auto-Allocate`:** Klik tombol `Auto-Allocate` untuk item berprioritas `High` di `Allocation Queue & Requests` → Sistem otomatis menempatkannya pada slot kosong di `Master Weekly Allocation`.