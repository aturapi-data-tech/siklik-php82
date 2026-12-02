# Sumber gambar tutorial

Gambar diagram di `docs/tutorial/img/` yang dibuat dari HTML (bukan tangkapan layar aplikasi).
Gaya memakai **kelas Tailwind + token desain siklik** (`tailwind.config.cjs`: `bg-canvas`, `text-ink`,
`bg-brand-green`, `border-hairline`, …) — jangan menulis CSS sendiri.

## Alur Rawat Jalan (Bagian 0)

`alur-rawat-jalan.html` → `img/00-alur-rawat-jalan.png` — pola alur bertahap sirus (panduan-dev/alur-pelayanan).

```bash
cd docs/tutorial/sumber
# 1. CSS Tailwind dari konfigurasi proyek, hanya kelas yang dipakai berkas ini
printf '@tailwind base;\n@tailwind components;\n@tailwind utilities;\n' > /tmp/mindmap-in.css
npx tailwindcss -c ../../../tailwind.config.cjs --content alur-rawat-jalan.html \
    -i /tmp/mindmap-in.css -o mindmap.css
# 2. Render 2x (tajam), buang sisa kanvas, beri tepi warna canvas
google-chrome --headless=new --hide-scrollbars --force-device-scale-factor=2 --window-size=1400,1400 \
    --virtual-time-budget=5000 --screenshot=/tmp/alur.png "file://$PWD/alur-rawat-jalan.html"
convert /tmp/alur.png -trim +repage -bordercolor '#f6f8f5' -border 80 ../img/00-alur-rawat-jalan.png
rm mindmap.css
```
