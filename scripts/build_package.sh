#!/usr/bin/env bash
# 配布用の zip を作る（設定の見本・説明書つき。合言葉・データ・デモの設定と見本は入れない）
set -euo pipefail
cd "$(dirname "$0")/.."
out=outputs/kurage-solar.zip; tmp=$(mktemp -d); d="$tmp/kurage-solar"
mkdir -p "$d/docs"
cp public/ksolar.php public/ksolar_seido.php public/ksolar_print.php public/ksolar_mcp.php public/ksolar_config.php.example public/ksolar-mascot.png public/.htaccess README.md LICENSE "$d/"
cp data/NOTICE.md "$d/NOTICE.md"
cp docs/01_setup.md docs/02_ai_mcp.md "$d/docs/"
for f in ksolar.php ksolar_seido.php ksolar_print.php ksolar_mcp.php; do php -l "$d/$f" >/dev/null; done
[ ! -e "$d/ksolar_config.php" ] && [ ! -e "$d/ksolar_data" ] && [ ! -e "$d/demo_seed" ] || { echo "設定かデータが混ざった。止める" >&2; exit 1; }
if find "$d" -name '*.sqlite*' | grep -q .; then echo "データベースが混ざった。止める" >&2; exit 1; fi
if grep -rqE 'sk-[A-Za-z0-9]{20}|KSL_API_TOKEN'"'"', *'"'"'[0-9a-f]{16}' "$d"; then echo "鍵らしい文字がある。止める" >&2; exit 1; fi
rm -f "$out"; (cd "$tmp" && zip -qr - kurage-solar) > "$out"; rm -rf "$tmp"
unzip -l "$out" | tail -3
