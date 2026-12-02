{{-- Partial coding-anamnesa-rj — Alergi: di siklik dikode di EMR Anamnesa (Ya/Tidak + LOV SNOMED,
     lihat skill master-pasien bagian alergi). Di sini BACA SAJA supaya bentuk data alergi tetap milik
     siklik (sirus mengisi daftar multi-alergen di layar ini — sengaja tidak diport). --}}
<x-satu-sehat.baris-baca label="Alergi" :isi="$bacaEmr['alergi'] ?? ''" :kode="$bacaEmr['alergiKode'] ?? null" />
