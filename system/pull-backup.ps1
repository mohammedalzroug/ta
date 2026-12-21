# سحب آخر نسخة احتياطية من خادم رَصين إلى كمبيوتر المحل (يُشغَّل يومياً من «جدولة المهام» في ويندوز).
# الإعداد مرة واحدة (الشرح في docs/server-quick-start-ar.md، قسم النسخ الاحتياطية):
#   1) ssh-keygen -t ed25519        (اضغط Enter لكل الأسئلة)
#   2) type $env:USERPROFILE\.ssh\id_ed25519.pub | ssh root@102.203.200.252 "cat >> ~/.ssh/authorized_keys"
#   3) جرّبه:  powershell -ExecutionPolicy Bypass -File pull-backup.ps1
param(
    [string]$Server = "root@102.203.200.252",
    [string]$Dest = "$env:USERPROFILE\Documents\RaseenBackups",
    [int]$Keep = 30
)
$ErrorActionPreference = "Stop"
New-Item -ItemType Directory -Force -Path $Dest | Out-Null
$log = Join-Path $Dest "pull-backup.log"
function Log($m) { "$(Get-Date -Format 'yyyy-MM-dd HH:mm') $m" | Add-Content -Encoding UTF8 $log; Write-Host $m }
try {
    $latest = (ssh -o BatchMode=yes -o ConnectTimeout=20 $Server "ls -1t /root/backups/daily/raseen-*.tar.gz 2>/dev/null | head -1").Trim()
    if (-not $latest) { throw "لا توجد نسخ على الخادم" }
    $name = Split-Path $latest -Leaf
    $target = Join-Path $Dest $name
    if (Test-Path $target) { Log "موجودة مسبقاً: $name"; exit 0 }
    scp -o BatchMode=yes -q "${Server}:$latest" "$target.part"
    if ($LASTEXITCODE -ne 0) { throw "فشل النسخ (scp)" }
    Move-Item -Force "$target.part" $target
    Get-ChildItem $Dest -Filter "raseen-*.tar.gz" | Sort-Object LastWriteTime -Descending | Select-Object -Skip $Keep | Remove-Item -Force
    Log "تم: $name ($([math]::Round((Get-Item $target).Length / 1MB, 1)) MB)"
} catch {
    Log "فشل: $($_.Exception.Message)"
    exit 1
}
