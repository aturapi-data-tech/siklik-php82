<?php

use Livewire\Component;

// Panduan dev: API SIKEU (aplikasi keuangan, BACA SAJA) — siklik sebagai SERVER, kontrak sama dengan sirus-php82.
// Halaman referensi tanpa state form. Sumber isi: docs/api-sikeu.md, routes/api-sikeu.php,
// Api\Sikeu\JurnalApiController, Middleware\AuthSikeuApi, Support\Api\{Jwt,JwtSikeu}.
// Gaya halaman mengikuti panduan Rujukan Kompetensi (sidebar Alpine + section).
new class extends Component {
    public function snippets(): array
    {
        return [

'arsitektur' => <<<'TXT'
  SIKEU (keuangan)                       siklik (DB Oracle siklik)
  ┌───────────────────────────┐          ┌──────────────────────────────────────────────
  │ klien API (sama untuk      │ POST /api/sikeu/token ──►  JurnalApiController@token
  │ sirus & siklik)            │ Bearer <jwt>               ├─ users.name + password, role 'Api Sikeu'
  │  akun / cabang / jurnal /  │ GET /api/sikeu/... ──►     ├─ AuthSikeuApi (secret→IP→JWT→role)
  │  saldo-awal → snapshot     │   ◄── JSON ──              └─ Jurnal::barisCabang (1 SELECT / cabang)
  └───────────────────────────┘          └──────────────────────────────────────────────
  Tidak ada endpoint tulis. Mesin jurnal tetap SATU: App\Support\Keuangan\Jurnal + JurnalCabang.
TXT,

'env' => <<<'TXT'
# .env siklik — kosongkan SIKEU_API_JWT_SECRET untuk mematikan API (route tidak dimuat → 404)
SIKEU_API_JWT_SECRET=<acak ≥ 32 karakter, mis. openssl rand -hex 32>
SIKEU_API_TOKEN_TTL=3600          # detik
SIKEU_API_IP_WHITELIST=           # kosong = semua IP; isi IP server SIKEU (disarankan)
SIKEU_API_HOST=                   # host khusus (tanpa https://); disarankan bila host siklik terbuka ke internet
SIKEU_API_ROLE="Api Sikeu"

# Akun API dibuat SEKALI (role + user dibuat oleh perintah ini, bukan seeder):
php artisan sikeu-api:akun sikeu-jurnal
#   → salin ke .env SIKEU: SIKEU_API_USER=sikeu-jurnal  SIKEU_API_PASSWORD=<dicetak sekali>
php artisan config:clear
TXT,

'endpoint' => <<<'TXT'
POST /api/sikeu/token    username=sikeu-jurnal&password=…
→ 200 {"token":"eyJ…","token_type":"Bearer","expires_in":3600}
  payload: {"iss":"siklik","aud":"sikeu","sub":"sikeu-jurnal","iat":…,"exp":…,"jti":"…"}

GET /api/sikeu/akun
→ {"akun":[{"acc_id":"1111","acc_name":"KAS BESAR","acc_group":"1","active_status":"1","dk_status":"D","kas_status":"1"}, …]}
  skacc_accountses: acc_desc→acc_name · gra_id→acc_group · acc_dk_status→dk_status (nama field sirus)

GET /api/sikeu/cabang
→ {"api_versi":1,"sumber_sistem":"siklik","jumlah":46,
   "cabang":[{"no":2,"kunci":"38c4838aa556","sumber":"ACCOUNTS","label":"'SLS TRANSAKSI'"}, …]}

GET /api/sikeu/jurnal/2026/08?cabang=10
→ {"tahun":"2026","bulan":"08","cabang":{"no":10,"kunci":"bc83dd6e20cf","sumber":"ACCOUNTS"},"jumlah":17,
   "baris":[{"txn_name":"RCV TRANSAKSI","txn_acc":"1141","txn_acc_k":"2101","shift":"1",
             "txn_date":"2026-08-06 17:31:38","txn_d":344060,"txn_k":0}, …]}

GET /api/sikeu/saldo-awal/2026
→ {"tahun":"2026","jumlah":27,"saldo":[{"acc_id":"1111","acc_name":"KAS BESAR","dk_status":"D","sa_acc_d":0,"sa_acc_k":0}, …]}
TXT,

'uji' => <<<'TXT'
B=https://<host-siklik>/api/sikeu
T=$(curl -s -X POST $B/token -H 'Accept: application/json' \
      -d 'username=sikeu-jurnal&password=<password>' | python3 -c 'import sys,json;print(json.load(sys.stdin)["token"])')
curl -s $B/cabang -H "Authorization: Bearer $T" | head -c 300
curl -s "$B/jurnal/2026/08?cabang=0" -H "Authorization: Bearer $T" | head -c 300

# yang HARUS ditolak
curl -s -o /dev/null -w '%{http_code}\n' $B/akun                                         # 401 tanpa token
curl -s -o /dev/null -w '%{http_code}\n' -X POST $B/token -d 'username=admin&password=x'  # 401 bukan akun API
TXT,

'masalah' => <<<'TXT'
Gejala                                   Periksa di siklik
───────────────────────────────────────  ─────────────────────────────────────────────────────
404 semua endpoint                       SIKEU_API_JWT_SECRET kosong / < 32 karakter; SIKEU_API_HOST beda host;
                                         route:cache lama → php artisan route:cache ulang
503 "API SIKEU tidak aktif"              secret terhapus setelah route di-cache
401 saat token                           user ada? punya role 'Api Sikeu'? password = hasil sikeu-api:akun?
401 "Token tidak sah atau kedaluwarsa"   minta token baru; secret diganti → semua token batal
401 "Akun API SIKEU tidak aktif"         role 'Api Sikeu' dicabut (cara menonaktifkan akun di siklik)
403 "IP tidak diizinkan"                 SIKEU_API_IP_WHITELIST tidak memuat IP server SIKEU
422                                      periode bukan /YYYY/01-12 atau ?cabang= di luar 0..jumlah-1
429                                      > 600 request/menit atau > 10 token/menit dari satu IP
TXT,

        ];
    }
};
?>

<div>
    <x-page-title title="API SIKEU"
        subtitle="Panduan dev: API baca-saja untuk aplikasi keuangan SIKEU — token JWT, akun, cabang jurnal, saldo awal" />

    @php
        $snippet = $this->snippets();
        $menuGroups = [
            'Mulai' => [
                'pendahuluan' => 'Apa itu API SIKEU',
                'arsitektur' => 'Arsitektur & Peta File',
            ],
            'Cara Kerja' => [
                'endpoint' => 'Endpoint & Bentuk Data',
                'keamanan' => 'Pengaman & Akun',
            ],
            'Operasional' => [
                'setup' => 'Setup & Uji',
                'masalah' => 'Masalah & Penanganan',
            ],
        ];
        $labels = array_merge(...array_values($menuGroups));
        $kotakKode = 'p-4 overflow-x-auto text-xs leading-relaxed text-gray-100 bg-gray-900 rounded-lg dark:bg-gray-950';
    @endphp

    <div class="w-full min-h-[calc(100vh-5rem)] bg-white dark:bg-gray-800"
        x-data='{
            section: "pendahuluan",
            order: @json(array_keys($labels)),
            labels: @json($labels),
            idx() { return this.order.indexOf(this.section) },
            go(s) {
                this.section = s;
                history.replaceState(null, "", "#" + s);
                window.scrollTo({ top: 0, behavior: "smooth" });
            },
            init() {
                const h = window.location.hash.slice(1);
                if (this.order.includes(h)) this.section = h;
            }
        }'>
        <div class="px-6 pt-4 pb-16">
            <div class="grid grid-cols-1 gap-8 lg:grid-cols-[240px_1fr]">

                {{-- ============ SIDEBAR ============ --}}
                <aside class="self-start lg:sticky lg:top-24">
                    @foreach ($menuGroups as $group => $items)
                        <div class="mb-5">
                            <div
                                class="px-3 mb-1 text-xs font-semibold tracking-wide text-gray-400 uppercase dark:text-gray-500">
                                {{ $group }}</div>
                            <div class="space-y-0.5">
                                @foreach ($items as $key => $label)
                                    <button type="button" x-on:click="go('{{ $key }}')"
                                        class="block w-full px-3 py-1.5 text-sm text-left rounded-lg transition-colors"
                                        :class="section === '{{ $key }}'
                                            ? 'bg-gray-100 font-semibold text-gray-900 dark:bg-gray-700 dark:text-white'
                                            : 'text-gray-600 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-gray-700/50'">
                                        {{ $label }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endforeach

                    <div
                        class="px-3 pt-4 text-xs leading-relaxed text-gray-500 border-t border-gray-200 dark:border-gray-700 dark:text-gray-400">
                        Dokumen: <code>docs/api-sikeu.md</code><br>
                        Kode: <code>Api\Sikeu\JurnalApiController</code><br>
                        Kontrak sama dengan sirus-php82 (SIKEU memakai satu klien untuk keduanya).
                    </div>
                </aside>

                {{-- ============ KONTEN ============ --}}
                <main class="min-w-0 space-y-4 text-sm text-gray-700 dark:text-gray-200">
                    <section x-show="section === 'pendahuluan'" x-cloak class="space-y-4">
                        <h2 class="text-xl font-semibold text-gray-900 dark:text-white">Apa itu API SIKEU</h2>
                        <p class="max-w-3xl">
                            <strong>SIKEU</strong> adalah aplikasi keuangan yang menarik jurnal siklik per cabang per bulan,
                            menyimpannya sebagai <em>snapshot</em> (cutoff) di skemanya sendiri, dan membandingkan antar versi.
                            siklik di sini adalah <strong>server baca-saja</strong>: menerbitkan token, mengirim bagan akun,
                            katalog cabang jurnal, baris jurnal, dan saldo awal. Tidak ada endpoint yang menulis.
                        </p>
                        <ul class="max-w-3xl space-y-1 list-disc ps-5">
                            <li>Dimuat hanya bila <code>SIKEU_API_JWT_SECRET</code> ≥ 32 karakter — instalasi tanpa SIKEU tidak membuka pintu apa pun.</li>
                            <li>Satu panggilan jurnal = satu cabang = satu SELECT tanpa UNION (aman dari wrong-result Oracle 10.2.0.1).</li>
                            <li>Cabang semu HPP tidak dikirim (SIKEU menghitung HPP sendiri); <code>shift</code> selalu <code>"1"</code>.</li>
                            <li>Angka dikirim mentah (float), sama dengan mesin Buku Besar / Laba Rugi / Neraca siklik.</li>
                        </ul>
                    </section>

                    <section x-show="section === 'arsitektur'" x-cloak class="space-y-4">
                        <h2 class="text-xl font-semibold text-gray-900 dark:text-white">Arsitektur &amp; Peta File</h2>
                        <pre class="{{ $kotakKode }}">{{ $snippet['arsitektur'] }}</pre>
                        <ul class="max-w-3xl space-y-1 list-disc ps-5">
                            <li><code>bootstrap/app.php</code> (<code>then:</code>) — prefix <code>/api/sikeu</code>, middleware <code>throttle:sikeu-api</code>, host opsional <code>SIKEU_API_HOST</code></li>
                            <li><code>routes/api-sikeu.php</code> — token + empat endpoint data</li>
                            <li><code>app/Http/Middleware/AuthSikeuApi.php</code> — secret (503) → IP (403) → JWT (401) → role (401)</li>
                            <li><code>app/Support/Api/Jwt.php</code>, <code>JwtSikeu.php</code> — HS256, <code>iss=siklik</code>, <code>aud=sikeu</code></li>
                            <li><code>app/Support/Keuangan/Jurnal.php</code> — <code>barisCabang()</code>, <code>kunciCabang()</code></li>
                            <li><code>app/Providers/AppServiceProvider.php</code> — limiter <code>sikeu-api</code> 600/mnt, <code>sikeu-token</code> 10/mnt per IP</li>
                            <li><code>app/Console/Commands/BuatAkunApiSikeu.php</code> — <code>sikeu-api:akun</code></li>
                        </ul>
                    </section>

                    <section x-show="section === 'endpoint'" x-cloak class="space-y-4">
                        <h2 class="text-xl font-semibold text-gray-900 dark:text-white">Endpoint &amp; Bentuk Data</h2>
                        <pre class="{{ $kotakKode }}">{{ $snippet['endpoint'] }}</pre>
                        <ul class="max-w-3xl space-y-1 list-disc ps-5">
                            <li><code>kunci</code> = 12 heksa sha1 definisi cabang di <code>JurnalCabang</code> — kenali cabang lewat kunci, bukan nomor.</li>
                            <li><code>sumber</code> selalu <code>ACCOUNTS</code> (padanan view <code>SKVIEW_ACCOUNTS</code>).</li>
                            <li>Akun konfigurasi yang belum dipetakan di <code>skacc_confacctxns</code> keluar <code>null</code>; barisnya tetap dikirim.</li>
                            <li>Saldo awal: nilai bertanda = <code>sa_acc_d − sa_acc_k</code>; total D/K tidak dijamin seimbang.</li>
                        </ul>
                    </section>

                    <section x-show="section === 'keamanan'" x-cloak class="space-y-4">
                        <h2 class="text-xl font-semibold text-gray-900 dark:text-white">Pengaman &amp; Akun</h2>
                        <ul class="max-w-3xl space-y-1 list-disc ps-5">
                            <li>Akun API = user tabel <code>users</code> (dikenali dari <code>name</code>) ber-role <strong>Api Sikeu</strong>; role &amp; user dibuat oleh <code>php artisan sikeu-api:akun</code>, bukan seeder.</li>
                            <li>Tabel <code>USERS</code> siklik tidak punya <code>ACTIVE_STATUS</code>: menonaktifkan akun = <strong>cabut role Api Sikeu</strong> di User Control (berlaku seketika) atau ganti password (token lama tetap sah sampai kedaluwarsa).</li>
                            <li>Akun API ditolak login web (<code>LoginRequest</code>).</li>
                            <li>API antrean BPJS (Mobile JKN) ada di <code>/api/...</code> host yang sama. Bila host siklik terbuka ke internet, isi <code>SIKEU_API_HOST</code> dan/atau <code>SIKEU_API_IP_WHITELIST</code> (whitelist berlaku juga untuk <code>/token</code>).</li>
                            <li>Rahasia <code>SIKEU_API_JWT_SECRET</code> terpisah dari <code>BPJS_JWT_SECRET</code>; menggantinya membatalkan semua token.</li>
                        </ul>
                    </section>

                    <section x-show="section === 'setup'" x-cloak class="space-y-4">
                        <h2 class="text-xl font-semibold text-gray-900 dark:text-white">Setup &amp; Uji</h2>
                        <pre class="{{ $kotakKode }}">{{ $snippet['env'] }}</pre>
                        <pre class="{{ $kotakKode }}">{{ $snippet['uji'] }}</pre>
                    </section>

                    <section x-show="section === 'masalah'" x-cloak class="space-y-4">
                        <h2 class="text-xl font-semibold text-gray-900 dark:text-white">Masalah &amp; Penanganan</h2>
                        <pre class="{{ $kotakKode }}">{{ $snippet['masalah'] }}</pre>
                    </section>

                    {{-- ============ NAV BAWAH ============ --}}
                    <div
                        class="flex items-center justify-between pt-5 mt-12 border-t border-gray-200 dark:border-gray-700">
                        <button type="button" x-show="idx() > 0" x-on:click="go(order[idx() - 1])"
                            class="px-3 py-1.5 text-sm rounded-lg text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700">
                            &larr; <span x-text="labels[order[idx() - 1]]"></span>
                        </button>
                        <span x-show="idx() <= 0"></span>
                        <button type="button" x-show="idx() < order.length - 1" x-on:click="go(order[idx() + 1])"
                            class="px-3 py-1.5 text-sm font-semibold rounded-lg text-gray-900 bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 dark:text-white dark:hover:bg-gray-600">
                            <span x-text="labels[order[idx() + 1]]"></span> &rarr;
                        </button>
                    </div>
                </main>
            </div>
        </div>
    </div>
</div>
