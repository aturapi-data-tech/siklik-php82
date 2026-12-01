<div class="pt-0">
    {{-- Satu tampilan saja: Perawat → form isian Tanda Vital, walau juga Dokter (user dengan
         dua role dulu melihat dua tampilan sekaligus). Selain itu → tampilan dokter. --}}
    @if (auth()->user()->hasRole('Perawat'))
        @include('pages.transaksi.rj.emr-rj.pemeriksaan.tabs.umum-tab-perawat-view')
    @else
        @include('pages.transaksi.rj.emr-rj.pemeriksaan.tabs.umum-tab-dokter-view')
    @endif

    @include('pages.transaksi.rj.emr-rj.pemeriksaan.tabs.fisik-tab')
    @include('pages.transaksi.rj.emr-rj.pemeriksaan.tabs.suspek-akibat-kercelakaan-kerja-tab')
    @include('pages.transaksi.rj.emr-rj.pemeriksaan.tabs.uji-fungsi-tab')
    @include('pages.transaksi.rj.emr-rj.pemeriksaan.tabs.penunjang-tab')
    @include('pages.transaksi.rj.emr-rj.pemeriksaan.tabs.fungsional-tab')
</div>
