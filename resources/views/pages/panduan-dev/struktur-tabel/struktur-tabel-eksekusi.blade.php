{{-- Partial: Cara upgrade skema produksi — satu skrip database/sql/upgrade-produksi/upgrade_siklik_php82.sql --}}
<div class="mb-2 text-xs font-semibold tracking-wide text-indigo-600 uppercase dark:text-indigo-400">05 — Operasional</div>
<h1 class="mb-3 text-2xl font-bold text-gray-900 dark:text-white">Cara Upgrade Skema di Server Lain</h1>
<p class="max-w-3xl mb-4 text-sm">
    Sejak 3 Desember 2026 semua perubahan skema (rename prefix SK, FK & pembersihan tahap 3, fitur lanjutan, perubahan
    Desember, primary key) digabung menjadi <b>satu skrip</b>. Ada dua keadaan:
</p>

<ul class="max-w-3xl mb-6 space-y-2 text-sm list-disc list-inside">
    <li><b>Schema produksi lama</b> (nama <code>RSMST_</code>/<code>TKMST_</code>/…, data asli):
        <code>database/sql/upgrade-produksi/upgrade_siklik_php82.sql</code>.</li>
    <li><b>Schema kosong</b> (instalasi pertama): <code>database/sql/create-siklik/siklik_ddl_lengkap.sql</code>
        (dibuat ulang <code>php artisan siklik:ddl-create</code> dari DB pengembangan).</li>
</ul>

<ol class="max-w-3xl mb-6 space-y-3 text-sm list-decimal list-inside">
    <li><b>Backup</b> schema dan hentikan aplikasi yang menulis.
        <pre class="p-3 mt-2 overflow-x-auto text-xs text-gray-100 bg-gray-900 rounded-lg">exp siklik/&lt;pwd&gt;@//host:1521/orcl file=backup_sebelum_upgrade.dmp owner=siklik statistics=none</pre></li>
    <li><b>Jalankan skrip upgrade</b> sebagai pemilik schema, simpan lognya.
        <pre class="p-3 mt-2 overflow-x-auto text-xs text-gray-100 bg-gray-900 rounded-lg">cd database/sql/upgrade-produksi
echo exit | sqlplus -S siklik/&lt;pwd&gt;@//host:1521/orcl @upgrade_siklik_php82.sql &gt; upgrade.log
grep -n "!!\|GAGAL\|ORA-" upgrade.log</pre>
        Baris <code>dilewati</code> = langkah itu sudah pernah dikerjakan. Baris <code>!!</code> = perlu dilihat.</li>
    <li><b>Langkah artisan</b> di server aplikasi. <code>siklik:upgrade-data</code> menggabungkan semua perubahan data
        sekali jalan (integrasi .env, JSON EMR legacy, nomor racikan, folder TTD); uji dulu tanpa <code>--jalankan</code>.
        <pre class="p-3 mt-2 overflow-x-auto text-xs text-gray-100 bg-gray-900 rounded-lg">php artisan akses:sinkron
php artisan siklik:upgrade-data
php artisan siklik:upgrade-data --jalankan</pre></li>
    <li><b>Jalankan ulang skrip upgrade</b> sekali lagi: bagian 6 baru memindah PK racikan ke <code>RJOBAT_DTL</code>
        setelah nomor racikan lama diunikkan.</li>
</ol>

<div class="max-w-3xl mb-6 overflow-hidden border border-gray-200 rounded-xl dark:border-gray-700">
    <div class="px-4 py-2 text-xs font-semibold text-gray-500 uppercase bg-gray-50 dark:bg-gray-900 dark:text-gray-400">Kenapa aman dijalankan ulang</div>
    <div class="px-4 py-3 text-sm text-gray-700 dark:text-gray-300">
        Tiap langkah memeriksa keadaan dulu. Perintah DDL sederhana lewat prosedur bantu <code>UPG_DDL</code> yang
        melewati kesalahan "sudah dikerjakan" (objek sudah ada, sudah diganti nama, sudah dibuang) dan menghentikan
        skrip untuk kesalahan lain. FK yang gagal karena data yatim dipasang <code>ENABLE NOVALIDATE</code> dan dicetak.
        Pakai <b>SQL*Plus</b>, bukan DBeaver: view dan PL/SQL memakai terminator <code>/</code>.
    </div>
</div>

<h2 class="mb-2 text-lg font-semibold text-gray-900 dark:text-white">Verifikasi sesudah eksekusi</h2>
<pre class="max-w-3xl p-4 mb-6 overflow-x-auto text-xs text-gray-100 bg-gray-900 rounded-xl">-- tidak boleh ada tabel berpola lama
SELECT table_name FROM user_tables
 WHERE REGEXP_LIKE(table_name, '^(DI|IM|LB|RS|SC|TK)(MST|TXN|ACC|VIEW)_');

-- tidak boleh ada objek INVALID
SELECT object_type, object_name FROM user_objects WHERE status = 'INVALID';</pre>

<p class="max-w-3xl text-sm">
    Riwayat & alasan tiap perubahan: <code>docs/migrasi-skema-data.md</code>. Kalau gagal di tengah, perbaiki
    penyebabnya lalu jalankan ulang skrip yang sama; untuk mundur total, pulihkan dari backup langkah 1.
</p>
