<?php
// Bantuan → Tutorial: tutorial pengguna, isi dibaca dari docs/tutorial/NN-*.md (App\Support\Tutorial\Tutorial).
// Halaman baca saja — tanpa aksi tulis. Menambah bagian cukup menambah berkas .md di docs/tutorial.

use Livewire\Component;
use Livewire\Attributes\Computed;
use App\Support\Tutorial\Tutorial;

new class extends Component {
    public string $bagian = '';

    public function mount(?string $bagian = null): void
    {
        $daftar = Tutorial::daftar();
        $this->bagian = Tutorial::ada($bagian) ? $bagian : (string) array_key_first($daftar);
    }

    #[Computed]
    public function daftar(): array
    {
        return Tutorial::daftar();
    }

    #[Computed]
    public function isi(): ?array
    {
        return $this->bagian !== '' && Tutorial::ada($this->bagian) ? Tutorial::bagian($this->bagian) : null;
    }
};
?>

<div>
    <x-page-title title="Tutorial SIKLIK"
        subtitle="Panduan memakai siklik langkah demi langkah — dari setup, master, sampai pelayanan" />

    @php
        $daftar = $this->daftar;
        $kunci = array_keys($daftar);
        $posisi = array_search($bagian, $kunci, true);
        $sebelum = $posisi !== false && $posisi > 0 ? $kunci[$posisi - 1] : null;
        $sesudah = $posisi !== false && $posisi < count($kunci) - 1 ? $kunci[$posisi + 1] : null;
        $isi = $this->isi;
    @endphp

    <div class="w-full min-h-[calc(100vh-5rem)] bg-white dark:bg-gray-800">
        <div class="px-6 pt-4 pb-16">
            @if ($daftar === [])
                <p class="text-sm text-gray-500">Belum ada tutorial. Tambahkan berkas <code>docs/tutorial/01-judul.md</code>.</p>
            @else
                <div class="grid grid-cols-1 gap-8 lg:grid-cols-[240px_1fr] xl:grid-cols-[240px_1fr_200px]">

                    {{-- Daftar bagian --}}
                    <aside class="self-start lg:sticky lg:top-24">
                        <div class="px-3 mb-1 text-xs font-semibold tracking-wide text-gray-400 uppercase dark:text-gray-500">Bagian</div>
                        <nav class="space-y-0.5">
                            @foreach ($daftar as $slug => $judul)
                                <a href="{{ route('bantuan.tutorial', $slug) }}" wire:navigate
                                    class="flex gap-2 px-3 py-1.5 text-sm rounded-lg transition-colors
                                        {{ $slug === $bagian
                                            ? 'bg-gray-100 font-semibold text-gray-900 dark:bg-gray-700 dark:text-white'
                                            : 'text-gray-600 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-gray-700/50' }}">
                                    <span class="font-mono text-gray-400">{{ (int) substr($slug, 0, 2) }}.</span>
                                    <span>{{ preg_replace('/^Bagian\s+\d+:\s*/u', '', $judul) }}</span>
                                </a>
                            @endforeach
                        </nav>
                    </aside>

                    {{-- Isi bagian --}}
                    <article class="min-w-0">
                        @if ($isi)
                            <h1 class="mb-4 text-2xl font-bold text-gray-900 dark:text-white">{{ $isi['judul'] }}</h1>
                            <div class="md-doc md-tutorial">{!! $isi['html'] !!}</div>

                            <div class="flex items-center justify-between gap-4 pt-6 mt-10 border-t border-gray-200 dark:border-gray-700">
                                @if ($sebelum)
                                    <a href="{{ route('bantuan.tutorial', $sebelum) }}" wire:navigate
                                        class="text-sm text-gray-600 hover:text-gray-900 dark:text-gray-300 dark:hover:text-white">
                                        ← {{ $daftar[$sebelum] }}</a>
                                @else
                                    <span></span>
                                @endif
                                @if ($sesudah)
                                    <a href="{{ route('bantuan.tutorial', $sesudah) }}" wire:navigate
                                        class="text-sm font-semibold text-right text-brand-green hover:underline dark:text-brand-lime">
                                        {{ $daftar[$sesudah] }} →</a>
                                @endif
                            </div>
                        @endif
                    </article>

                    {{-- Di halaman ini --}}
                    @if ($isi && $isi['isi'] !== [])
                        <aside class="self-start hidden xl:block xl:sticky xl:top-24">
                            <div class="px-3 mb-1 text-xs font-semibold tracking-wide text-gray-400 uppercase dark:text-gray-500">Di halaman ini</div>
                            <nav class="space-y-0.5">
                                @foreach ($isi['isi'] as $id => $teks)
                                    <a href="#{{ $id }}" class="block px-3 py-1 text-xs text-gray-600 rounded hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-gray-700/50">{{ $teks }}</a>
                                @endforeach
                            </nav>
                        </aside>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>
