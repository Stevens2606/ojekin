# Membuat ojekin-hosting.zip untuk hosting tanpa SSH (HelioHost): kode dari commit terakhir + vendor tanpa paket dev.
# Jalankan dari folder proyek:  powershell -ExecutionPolicy Bypass -File scripts\paket-hosting.ps1
# Isi .env, database, dan perubahan yang belum di-commit TIDAK ikut. Panduan: docs/HOSTING.md
$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
$zip = Join-Path $root 'ojekin-hosting.zip'
$work = Join-Path ([IO.Path]::GetTempPath()) ('ojekin-paket-' + [guid]::NewGuid().ToString('N'))
$code = Join-Path $work 'ojekin'

function Invoke-Checked([string] $what, [scriptblock] $command) {
    & $command
    if ($LASTEXITCODE -ne 0) { throw "$what gagal (kode $LASTEXITCODE)." }
}

$phpVersion = ((& php -r 'echo PHP_VERSION;') -split '\.')[0..1] -join '.'
if ($phpVersion -ne '8.3') {
    throw "PHP di laptop $phpVersion, sedangkan HelioHost Johnny memakai 8.3. Pakai PHP 8.3 supaya vendor cocok."
}
if (git -C $root status --porcelain) {
    Write-Warning 'Ada perubahan yang belum di-commit; yang dipaketkan hanya commit terakhir.'
}

try {
    New-Item -ItemType Directory -Path $code | Out-Null
    $archive = Join-Path $work 'kode.tar'
    Invoke-Checked 'git archive' { git -C $root archive --format=tar -o $archive HEAD }
    Invoke-Checked 'Ekstrak kode' { tar -xf $archive -C $code }
    Remove-Item $archive
    # Aplikasi Flutter, tes, dan dokumen tidak dibutuhkan server.
    foreach ($skip in 'mobile', 'tests', 'docs', 'scripts') {
        Remove-Item -Recurse -Force (Join-Path $code $skip) -ErrorAction SilentlyContinue
    }

    Push-Location $code
    try {
        Invoke-Checked 'composer install' { composer install --no-dev --optimize-autoloader --no-interaction --no-progress }
        Invoke-Checked 'Cek syarat PHP' { composer check-platform-reqs --no-dev }
    } finally {
        Pop-Location
    }

    if (Test-Path $zip) { Remove-Item $zip }
    # tar bawaan Windows menulis zip dengan "/" di nama berkas, jadi aman diekstrak di Linux.
    Invoke-Checked 'Membuat zip' { tar -a -c -f $zip -C $work ojekin }
    $size = [math]::Round((Get-Item $zip).Length / 1MB, 1)
    Write-Host "Selesai: $zip ($size MB). Unggah dan ekstrak di File Manager Plesk (lihat docs/HOSTING.md)."
} finally {
    Remove-Item -Recurse -Force $work -ErrorAction SilentlyContinue
}
