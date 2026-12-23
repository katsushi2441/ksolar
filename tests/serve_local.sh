#!/usr/bin/env bash
# 手元で画面を試す: tests/serve_local.sh ポート [demo]
# ポートは決める前に ss -ltn で空きを確かめる（18300番台→18400番台の空きの最若番号）。常駐させない。試験が終わったら止める。
# outputs/local/ に public の写し（シンボリックリンク）と試験用の設定を置いて php -S で開く。データは outputs/local/ksolar_data（demo のときは outputs/local_demo/）
set -euo pipefail
cd "$(dirname "$0")/.."
port=${1:?ポート}; d=outputs/local${2:+_$2}; mkdir -p "$d"
for f in ksolar.php ksolar_seido.php ksolar_print.php ksolar-mascot.png; do ln -sf "$PWD/public/$f" "$d/$f"; done
ln -sfn "$PWD/demo/demo_seed" "$d/demo_seed"
ln -sf "$PWD/demo/index.php" "$d/index.php"
[ -f outputs/ksolar-ogp.png ] && ln -sf "$PWD/outputs/ksolar-ogp.png" "$d/ksolar-ogp.png"
if [ "${2:-}" = demo ]; then
  printf "<?php\ndefine('KSL_DEMO', true);\ndefine('KSL_ORG_NAME', 'くらげ電設（デモ・架空）');\n" > "$d/ksolar_config.php"
else
  printf "<?php\ndefine('KSL_API_TOKEN', 'testtoken123');\ndefine('KSL_PASS', 'localtest');\ndefine('KSL_ORG_NAME', '試験電設株式会社');\ndefine('KSL_ORG_TEL', '000-0000-0000');\n" > "$d/ksolar_config.php"
fi
exec php -S 127.0.0.1:$port -t "$d"
