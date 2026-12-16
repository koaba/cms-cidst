# Rejoue les tests Feature comme si on etait un jour de fete (lot A7c). Ne modifie ni le code, ni la base, ni git.
#   powershell -ExecutionPolicy Bypass -File scripts\rejouer-fetes.ps1                 (les 5 fetes, ~30 min)
#   powershell -ExecutionPolicy Bypass -File scripts\rejouer-fetes.ps1 -Fete nouvelan   (une seule)
param(
    [ValidateSet('toutes', 'noel', 'nouvelan', 'paques', 'pentecote', 'independance')]
    [string]$Fete = 'toutes'
)

$dates = [ordered]@{
    noel         = '2026-12-20'
    nouvelan     = '2026-12-31'
    paques       = '2027-03-25'
    pentecote    = '2027-05-14'
    independance = '2027-06-20'
}
$choix = @(if ($Fete -eq 'toutes') { $dates.Keys } else { $Fete })

Set-Location (Split-Path $PSScriptRoot -Parent)
$avant = @{}
foreach ($nom in 'TEMP', 'TMP', 'CIDST_JOUR_FETE', 'FESTIVALS_ENABLED') {
    $avant[$nom] = [Environment]::GetEnvironmentVariable($nom)
}

$bilan = @()
try {
    $env:TEMP = Join-Path $PWD 'storage\framework\tmp'
    $env:TMP = $env:TEMP
    New-Item -ItemType Directory -Force $env:TEMP | Out-Null
    $env:FESTIVALS_ENABLED = 'true'
    php artisan view:clear | Out-Host

    foreach ($cle in $choix) {
        Write-Host ''
        Write-Host "===== $cle ($($dates[$cle])) =====" -ForegroundColor Cyan
        $env:CIDST_JOUR_FETE = $dates[$cle]
        $journal = Join-Path $env:TEMP "rejeu-$cle.txt"
        php vendor/bin/pest tests/Feature --parallel --processes=4 --compact | Tee-Object -FilePath $journal | Out-Host
        if ($LASTEXITCODE -eq 0) {
            $bilan += "OK     $cle ($($dates[$cle]))"
        } else {
            $bilan += "ECHEC  $cle ($($dates[$cle]))  detail : $journal"
        }
    }
} finally {
    foreach ($nom in $avant.Keys) {
        [Environment]::SetEnvironmentVariable($nom, $avant[$nom])
    }
}

Write-Host ''
Write-Host '===== BILAN ====='
$bilan | ForEach-Object { Write-Host $_ }
if ($bilan -match '^ECHEC') { exit 1 }
exit 0
