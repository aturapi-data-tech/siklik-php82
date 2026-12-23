<?php

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Gate;
use App\Http\Traits\SATUSEHAT\PractitionerTrait;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;

new class extends Component {
    use WithFileUploads, WithRenderVersioningTrait, PractitionerTrait;

    #[Locked] // klien tak bisa membalik mode utk lolos cek tambah/ubah
    public string $formMode = 'create';
    #[Locked]
    public bool $isFormLocked = false;
    #[Locked] // kunci record yang di-UPDATE/DELETE
    public ?int $userId = null;

    public array $renderVersions = [];
    protected array $renderAreas = ['modal'];

    public string $myuser_code = '';
    public string $myuser_name = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';
    public string $myuser_sip = '';

    /* ── NIK + IHS Practitioner SATUSEHAT untuk petugas non-dokter; dipakai App\Support\IhsPetugas ── */
    public string $myuser_nik = '';
    public string $myuser_ihs = '';

    /* ── Kasir ID — diisi via LOV kasir (SKMST_KASIRS) ── */
    public ?string $kasirId = null;
    public ?string $kasirName = null; // tampilan saja, tidak disimpan ke users

    public $myuser_ttd_image = null;
    public ?string $existing_ttd_image = null;

    public function mount(): void
    {
        $this->registerAreas(['modal']);
    }

    /* ── Open create ── */

    #[On('userControl.openCreate')]
    #[Authorize('database-monitor.user-control.tambah')]
    public function openCreate(): void
    {
        $this->resetForm();
        $this->formMode = 'create';
        $this->resetValidation();
        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'user-control-actions');
        $this->dispatch('focus-myuser-code');
    }

    /* ── Open edit ── */

    #[On('userControl.openEdit')]
    public function openEdit(?int $userId = null): void
    {
        if ($userId === null) {
            $this->dispatch('toast', type: 'error', message: 'ID user tidak valid.');
            return;
        }

        $this->resetForm();
        $this->formMode = 'edit';
        $this->resetValidation();

        $user = DB::table('users')->where('id', $userId)->first();
        if (!$user) {
            $this->dispatch('toast', type: 'error', message: 'User tidak ditemukan.');
            return;
        }

        $this->userId = $user->id;
        $this->myuser_code = $user->myuser_code ?? '';
        $this->myuser_name = $user->myuser_name ?? '';
        $this->email = $user->email ?? '';
        $this->myuser_sip = $user->myuser_sip ?? '';
        $this->myuser_nik = $user->myuser_nik ?? '';
        $this->myuser_ihs = $user->myuser_ihs ?? '';
        $this->existing_ttd_image = $user->myuser_ttd_image ?? null;
        $this->kasirId = $user->kasir_id ? (string) $user->kasir_id : null;
        $this->kasirName = null;

        if ($this->kasirId) {
            // Siklik: emp_id user dipetakan ke kasir_id di SKMST_KASIRS.
            $kasir = DB::table('skmst_kasirs')->select('kasir_name')->where('kasir_id', $this->kasirId)->first();
            $this->kasirName = $kasir?->kasir_name ?? null;
        }

        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'user-control-actions');
        $this->dispatch('focus-myuser-code');
    }

    /* ── Delete dari grid ── */

    #[On('userControl.requestDelete')]
    #[Authorize('database-monitor.user-control.hapus')]
    public function deleteFromGrid(int $userId): void
    {
        $this->userId = $userId;
        $this->hapus();
    }

    /* ── LOV Employer selected ── */

    #[On('lov.selected.kasir-user-control')]
    public function onKasirSelected(string $target, ?array $payload): void
    {
        if ($payload === null) {
            $this->kasirId = null;
            $this->kasirName = null;
        } else {
            // lov-kasir payload bawa kasir_id (native) + emp_id (alias compat).
            $this->kasirId = $payload['kasir_id'] ?? $payload['emp_id'] ?? null;
            $this->kasirName = $payload['kasir_name'] ?? $payload['emp_name'] ?? null;
        }

        $this->resetErrorBag('kasirId');
    }

    /* ── Validasi ── */

    protected function rules(): array
    {
        $rules = [
            'myuser_code' => 'required|string|max:50|unique:users,myuser_code',
            'myuser_name' => 'required|string|max:100',
            'email' => 'required|email|max:100|unique:users,email',
            'myuser_sip' => 'nullable|string|max:50',
            'myuser_nik' => 'nullable|digits:16',
            'myuser_ihs' => 'nullable|string|max:50',
            'kasirId'    => 'nullable|string|max:25',
            'myuser_ttd_image' => 'nullable|image|max:1024',
        ];

        if ($this->formMode === 'create') {
            $rules['password'] = 'required|string|min:6|confirmed';
        } else {
            $rules['myuser_code'] = 'required|string|max:50|unique:users,myuser_code,' . $this->userId;
            $rules['email'] = 'required|email|max:100|unique:users,email,' . $this->userId;
            $rules['password'] = 'nullable|string|min:6|confirmed';
        }

        return $rules;
    }

    protected function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'unique' => ':attribute sudah digunakan.',
            'email' => 'Format email tidak valid.',
            'min' => ':attribute minimal :min karakter.',
            'confirmed' => 'Konfirmasi password tidak cocok.',
            'image' => 'File harus berupa gambar (jpg, png, jpeg).',
            'max' => 'Ukuran file maksimal 1MB.',
            'myuser_nik.digits' => ':attribute harus 16 digit angka.',
            'myuser_ihs.max' => ':attribute maksimal :max karakter.',
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'myuser_code' => 'Kode User',
            'myuser_name' => 'Nama User',
            'email' => 'Email',
            'password' => 'Password',
            'myuser_sip' => 'SIP',
            'myuser_nik' => 'NIK',
            'myuser_ihs' => 'IHS SATUSEHAT',
            'kasirId'    => 'Kasir',
            'myuser_ttd_image' => 'Gambar TTD',
        ];
    }

    /* ── Simpan ── */

    public function save(): void
    {
        Gate::authorize($this->formMode === 'create' ? 'database-monitor.user-control.tambah' : 'database-monitor.user-control.ubah');

        if ($this->isFormLocked) {
            $this->dispatch('toast', type: 'error', message: 'Form read-only.');
            return;
        }

        $this->validate();

        try {
            DB::transaction(function () {
                $data = [
                    'myuser_code' => $this->myuser_code,
                    'myuser_name' => $this->myuser_name,
                    'name' => $this->myuser_name,
                    'email' => $this->email,
                    'myuser_sip' => $this->myuser_sip,
                    'myuser_nik' => trim($this->myuser_nik) ?: null,
                    'myuser_ihs' => trim($this->myuser_ihs) ?: null,
                    'kasir_id' => $this->kasirId ?: null,
                    'updated_at' => DB::raw('SYSDATE'),
                ];

                if (!empty($this->password)) {
                    $data['password'] = Hash::make($this->password);
                }

                if ($this->myuser_ttd_image) {
                    $ext = $this->myuser_ttd_image->getClientOriginalExtension();
                    $fileName = 'ttd_' . $this->myuser_code . '_' . time() . '.' . $ext;
                    $path = $this->myuser_ttd_image->storeAs(\App\Support\TtdUser::FOLDER, $fileName, 'public');
                    $data['myuser_ttd_image'] = $path;

                    if ($this->formMode === 'edit' && $this->existing_ttd_image) {
                        \Storage::disk('public')->delete($this->existing_ttd_image);
                    }
                } elseif ($this->formMode === 'edit') {
                    unset($data['myuser_ttd_image']);
                }

                if ($this->formMode === 'create') {
                    $data['created_at'] = DB::raw('SYSDATE');
                    $data['email_verified_at'] = null;
                    $data['remember_token'] = null;
                    DB::table('users')->insert($data);
                    $message = 'User berhasil ditambahkan.';
                } else {
                    DB::table('users')->where('id', $this->userId)->update($data);
                    $message = 'User berhasil diperbarui.';
                }

                $this->dispatch('toast', type: 'success', message: $message);
            });

            $this->closeModal();
            $this->dispatch('refresh-after-user-control.saved');
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal: ' . $e->getMessage());
        }
    }

    /* ── Hapus ── */

    public function hapus(): void
    {
        Gate::authorize('database-monitor.user-control.hapus');

        if (!$this->userId) {
            return;
        }

        try {
            DB::transaction(function () {
                $user = DB::table('users')->where('id', $this->userId)->first();
                if ($user && $user->myuser_ttd_image) {
                    \Storage::disk('public')->delete($user->myuser_ttd_image);
                }
                // Siklik tdk punya user_kas (sirus-only) — skip cascade.
                DB::table('users')->where('id', $this->userId)->delete();
            });

            $this->dispatch('toast', type: 'success', message: 'User berhasil dihapus.');
            $this->closeModal();
            $this->dispatch('refresh-after-user-control.saved');
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal hapus: ' . $e->getMessage());
        }
    }

    /* ── Close & reset ── */

    /**
     * Ambil IHS Practitioner dari SATUSEHAT lewat NIK (search-only, pola master dokter UpdateDoctorUuid).
     * Practitioner tidak bisa dibuat lewat API — nakes harus sudah terdaftar (SISDMK/SATUSEHAT).
     * Hanya mengisi isian; tersimpan saat Simpan.
     */
    public function ambilIhsDariNik(): void
    {
        Gate::authorize($this->formMode === 'create' ? 'database-monitor.user-control.tambah' : 'database-monitor.user-control.ubah');

        $nik = trim($this->myuser_nik);
        if (!preg_match('/^\d{16}$/', $nik)) {
            $this->addError('myuser_nik', 'Isi NIK 16 digit dulu.');
            return;
        }
        $this->resetErrorBag('myuser_nik');

        try {
            $this->initializeSatuSehat();
            $idList = collect($this->searchPractitioner(['nik' => $nik])['entry'] ?? [])->pluck('resource.id')->filter()->values();

            if ($idList->isEmpty()) {
                $this->dispatch('toast', type: 'warning', message: "Tidak ada nakes di SATUSEHAT dengan NIK itu. Pastikan sudah terdaftar di SISDMK/SATUSEHAT.");
                return;
            }
            if ($this->myuser_ihs !== '' && $idList->contains($this->myuser_ihs)) {
                $this->dispatch('toast', type: 'info', message: 'IHS sudah sesuai dengan data SATUSEHAT.');
                return;
            }

            $ihsLama = $this->myuser_ihs;
            $this->myuser_ihs = (string) $idList->first();
            $this->dispatch('toast', type: 'success', message: $ihsLama === ''
                ? "IHS diisi {$this->myuser_ihs}. Tekan Simpan untuk menyimpan."
                : "IHS lama ({$ihsLama}) tidak ditemukan; diganti {$this->myuser_ihs}. Tekan Simpan untuk menyimpan.");
        } catch (\Throwable $exception) {
            $this->dispatch('toast', type: 'error', message: 'Gagal mengambil IHS: ' . $exception->getMessage());
        }
    }

    public function closeModal(): void
    {
        $this->resetValidation();
        $this->resetForm();
        $this->dispatch('close-modal', name: 'user-control-actions');
    }

    protected function resetForm(): void
    {
        $this->resetVersion();
        $this->isFormLocked = false;
        $this->formMode = 'create';
        $this->userId = null;
        $this->existing_ttd_image = null;
        $this->kasirId = null;
        $this->kasirName = null;
        $this->reset(['myuser_code', 'myuser_name', 'email', 'password', 'password_confirmation', 'myuser_sip', 'myuser_nik', 'myuser_ihs', 'myuser_ttd_image']);
    }
};
?>

<div>
    <x-modal name="user-control-actions" size="full" height="full" focusable>
        <div class="flex flex-col min-h-[calc(100vh-8rem)]"
            wire:key="{{ $this->renderKey('modal', [$formMode, $userId ?? 'new']) }}">

            {{-- ── HEADER ── --}}
            <x-modul-dokumen.header :judul="$formMode === 'edit' ? 'Ubah User' : 'Tambah User Baru'"
                :readOnly="$isFormLocked"
                ikon="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z">
                Kelola data pengguna dan hak akses sistem.
                <x-slot:badge>
                    <x-badge :variant="$formMode === 'edit' ? 'warning' : 'success'">
                        {{ $formMode === 'edit' ? 'Mode: Edit' : 'Mode: Tambah' }}
                    </x-badge>
                </x-slot:badge>
            </x-modul-dokumen.header>

            {{-- ── BODY ── --}}
            <div class="flex-1 px-4 py-4 overflow-y-auto bg-gray-50/70 dark:bg-gray-950/20" x-data
                x-on:focus-myuser-code.window="$nextTick(() => setTimeout(() => $refs.inputMyuserCode?.querySelector('input')?.focus(), 150))">
                <div class="max-w-full mx-auto p-1">
                    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">

                        {{-- ═══ KOLOM KIRI ═══ --}}
                        <div
                            class="p-6 space-y-5 bg-white border border-gray-200 shadow-sm rounded-2xl dark:bg-gray-900 dark:border-gray-700">

                            {{-- Kode User --}}
                            <div x-ref="inputMyuserCode">
                                <x-input-label value="Kode User *" class="mb-1" />
                                <x-text-input wire:model="myuser_code" class="w-full"
                                    placeholder="Contoh: DR001, ADM001, PRW001" :error="$errors->has('myuser_code')"
                                    x-on:keydown.enter.prevent="$nextTick(() => $refs.inputMyuserName?.querySelector('input')?.focus())" />
                                <x-input-error :messages="$errors->get('myuser_code')" class="mt-1" />
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    📌 Jika user adalah <strong>Dokter</strong>, isi sama persis dengan kode dokter di
                                    master dokter.
                                </p>
                            </div>

                            {{-- Nama User --}}
                            <div x-ref="inputMyuserName">
                                <x-input-label value="Nama User *" class="mb-1" />
                                <x-text-input wire:model="myuser_name" class="w-full" placeholder="Nama lengkap"
                                    :error="$errors->has('myuser_name')"
                                    x-on:keydown.enter.prevent="$nextTick(() => $refs.inputEmail?.querySelector('input')?.focus())" />
                                <x-input-error :messages="$errors->get('myuser_name')" class="mt-1" />
                            </div>

                            {{-- Email --}}
                            <div x-ref="inputEmail">
                                <x-input-label value="Email *" class="mb-1" />
                                <x-text-input wire:model="email" type="email" class="w-full"
                                    placeholder="user@rumahsakit.com" :error="$errors->has('email')"
                                    x-on:keydown.enter.prevent="$nextTick(() => $refs.lovEmployer?.querySelector('input')?.focus())" />
                                <x-input-error :messages="$errors->get('email')" class="mt-1" />
                            </div>

                            {{-- LOV Kasir (mapping user → SKMST_KASIRS.kasir_id) --}}
                            <div x-ref="lovKasir">
                                <livewire:lov.kasir.lov-kasir target="kasir-user-control" label="Kasir"
                                    :initialEmpId="$kasirId"
                                    wire:key="lov-kasir-{{ $userId ?? 'new' }}-{{ $renderVersions['modal'] ?? 0 }}" />
                                <x-input-error :messages="$errors->get('kasirId')" class="mt-1" />
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    🔑 Mapping user → kasir. Dipakai otomatis saat insert transaksi
                                    (kolom <code class="font-mono">kasir_id</code> di tabel txn).
                                </p>
                            </div>

                        </div>

                        {{-- ═══ KOLOM KANAN ═══ --}}
                        <div
                            class="p-6 space-y-5 bg-white border border-gray-200 shadow-sm rounded-2xl dark:bg-gray-900 dark:border-gray-700">

                            {{-- SIP --}}
                            <div x-ref="inputSip">
                                <x-input-label value="SIP (Surat Izin Praktik) — Khusus Dokter" class="mb-1" />
                                <x-text-input wire:model="myuser_sip" class="w-full" placeholder="Nomor SIP dokter"
                                    :error="$errors->has('myuser_sip')"
                                    x-on:keydown.enter.prevent="$nextTick(() => $refs.inputPassword?.querySelector('input')?.focus())" />
                                <x-input-error :messages="$errors->get('myuser_sip')" class="mt-1" />
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    🩺 Kosongkan jika user bukan dokter.
                                </p>
                            </div>

                            {{-- NIK + IHS SATUSEHAT — nakes non-dokter (apoteker, gizi, perawat, penunjang) --}}
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <x-input-label value="NIK" class="mb-1" />
                                    <x-text-input wire:model="myuser_nik" class="w-full" placeholder="16 digit" maxlength="16"
                                        :error="$errors->has('myuser_nik')" />
                                    <x-input-error :messages="$errors->get('myuser_nik')" class="mt-1" />
                                </div>
                                <div>
                                    <x-input-label value="IHS SATUSEHAT (Practitioner)" class="mb-1" />
                                    <div class="flex gap-1">
                                        <x-text-input wire:model="myuser_ihs" class="w-full" placeholder="Ambil dari NIK"
                                            :error="$errors->has('myuser_ihs')" />
                                        <x-primary-button type="button" wire:click.prevent="ambilIhsDariNik"
                                            wire:loading.attr="disabled" wire:target="ambilIhsDariNik"
                                            title="Ambil IHS dari SATUSEHAT berdasarkan NIK" class="!px-3 shrink-0">
                                            <span wire:loading.remove wire:target="ambilIhsDariNik">
                                                <x-ikon nama="muat-ulang" />
                                            </span>
                                            <span wire:loading wire:target="ambilIhsDariNik"><x-loading /></span>
                                        </x-primary-button>
                                    </div>
                                    <x-input-error :messages="$errors->get('myuser_ihs')" class="mt-1" />
                                </div>
                                <p class="text-xs sm:col-span-2 text-muted dark:text-gray-400">
                                    Untuk nakes non-dokter (apoteker, gizi, perawat, penunjang) supaya tercatat sebagai PPA di SATUSEHAT
                                    (mis. penelaah resep). Dokter cukup di Master Dokter.
                                </p>
                            </div>

                            {{-- Password --}}
                            <div x-ref="inputPassword">
                                <x-input-label
                                    value="{{ $formMode === 'create' ? 'Password *' : 'Password (kosongkan jika tidak diubah)' }}"
                                    class="mb-1" />
                                <x-text-input wire:model="password" type="password" class="w-full"
                                    placeholder="Minimal 6 karakter" :error="$errors->has('password')"
                                    x-on:keydown.enter.prevent="$nextTick(() => $refs.inputPasswordConfirmation?.querySelector('input')?.focus())" />
                                <x-input-error :messages="$errors->get('password')" class="mt-1" />
                            </div>

                            {{-- Konfirmasi Password --}}
                            <div x-ref="inputPasswordConfirmation">
                                <x-input-label value="Konfirmasi Password" class="mb-1" />
                                <x-text-input wire:model="password_confirmation" type="password" class="w-full"
                                    placeholder="Ulangi password" :error="$errors->has('password_confirmation')"
                                    x-on:keydown.enter.prevent="$nextTick(() => $refs.inputTtd?.focus())" />
                                <x-input-error :messages="$errors->get('password_confirmation')" class="mt-1" />
                            </div>

                            {{-- TTD --}}
                            <div x-ref="inputTtd">
                                <x-input-label value="Gambar Tanda Tangan" class="mb-1" />
                                <input type="file" wire:model="myuser_ttd_image"
                                    class="w-full text-sm border-gray-300 rounded-lg" accept="image/*" />
                                @if ($existing_ttd_image)
                                    <div class="mt-2">
                                        <img src="{{ asset('storage/' . $existing_ttd_image) }}"
                                            class="h-16 border rounded" alt="TTD existing">
                                        <p class="mt-1 text-xs text-gray-500">
                                            Gambar saat ini. Upload baru untuk mengganti.
                                        </p>
                                    </div>
                                @endif
                                <x-input-error :messages="$errors->get('myuser_ttd_image')" class="mt-1" />
                            </div>

                            {{-- Card karyawan terpilih --}}
                            @if ($kasirId && $kasirName)
                                <div
                                    class="p-3 border border-emerald-200 rounded-xl bg-emerald-50 dark:border-emerald-800/40 dark:bg-emerald-900/10">
                                    <p class="mb-1 text-xs font-semibold text-emerald-600 dark:text-emerald-400">
                                        Karyawan terhubung
                                    </p>
                                    <p class="text-sm font-semibold text-emerald-800 dark:text-emerald-200">
                                        {{ $kasirName }}
                                    </p>
                                    <p class="text-xs font-mono text-emerald-600 dark:text-emerald-400">
                                        {{ $kasirId }}
                                    </p>
                                </div>
                            @endif

                        </div>
                    </div>
                </div>
            </div>

            {{-- ── FOOTER ── --}}
            <div
                class="sticky bottom-0 z-10 px-6 py-4 bg-white border-t border-gray-200 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex justify-between">
                    <div>
                        @if ($formMode === 'edit' && !$isFormLocked && auth()->user()?->can('database-monitor.user-control.hapus'))
                            <x-confirm-button variant="danger" action="hapus()" title="Hapus User"
                                message="Yakin ingin menghapus user ini? Semua data terkait termasuk akses kas akan dihapus."
                                confirmText="Ya, hapus" cancelText="Batal">
                                <x-ikon nama="hapus" /> Hapus User
                            </x-confirm-button>
                        @endif
                    </div>
                    <div class="flex gap-3">
                        <x-secondary-button wire:click="closeModal"><x-ikon nama="batal" /> Batal</x-secondary-button>
                        @if (!$isFormLocked && auth()->user()?->can($formMode === 'create' ? 'database-monitor.user-control.tambah' : 'database-monitor.user-control.ubah'))
                            <x-primary-button wire:click.prevent="save" wire:loading.attr="disabled"
                                wire:target="save" class="min-w-[100px]">
                                <span wire:loading.remove class="inline-flex items-center gap-1.5"><x-ikon nama="simpan" /> {{ $formMode === 'edit' ? 'Perbarui' : 'Simpan' }}</span>
                                <span wire:loading><x-loading /> Menyimpan...</span>
                            </x-primary-button>
                        @endif
                    </div>
                </div>
            </div>

        </div>
    </x-modal>
</div>
