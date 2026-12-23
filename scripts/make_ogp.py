#!/usr/bin/env python3
"""デモの OGP 画像（1200×630）を作る: /usr/bin/python3 scripts/make_ogp.py → outputs/ksolar-ogp.png
看板は検索の言葉（太陽光の保守点検）をいちばん大きく。マスコットは public/ksolar-mascot.png をそのまま（変形させない）。"""
import base64, pathlib
from playwright.sync_api import sync_playwright
ROOT = pathlib.Path(__file__).resolve().parent.parent
m = base64.b64encode((ROOT / "public" / "ksolar-mascot.png").read_bytes()).decode()
html = f"""<!doctype html><html lang="ja"><meta charset="utf-8"><style>
body{{margin:0;width:1200px;height:630px;background:#fdf8f1;font-family:"Noto Sans CJK JP","Noto Sans JP",sans-serif;color:#2a1b0c}}
.w{{position:absolute;inset:0;padding:60px 70px;border-top:18px solid #b45309}}
.k{{font-size:128px;font-weight:900;line-height:1.1;color:#92400e;letter-spacing:.02em}}
.s{{font-size:44px;font-weight:800;margin-top:22px;line-height:1.45}}
.t{{font-size:30px;font-weight:700;margin-top:14px;color:#5b4630}}
.b{{position:absolute;left:70px;bottom:44px;font-size:34px;font-weight:900;display:flex;flex-direction:column;gap:6px}}
.b small{{font-size:24px;font-weight:700;color:#6b5b4b}}
img{{position:absolute;right:70px;bottom:48px;height:240px;width:auto}}
</style><div class="w"><div class="k">太陽光の保守点検</div><div class="s">お客様の太陽光・蓄電池の<br>点検の記録と発電量の見守り</div>
<div class="t">点検報告書の印刷・保証と調達期間の期限<br>小規模事業用電気工作物の届出の確認</div>
<div class="b">Kurage 太陽光見守り台帳<small>株式会社エクスブリッジ</small></div><img src="data:image/png;base64,{m}" alt=""></div></html>"""
with sync_playwright() as p:
    b = p.chromium.launch(); pg = b.new_page(viewport={"width": 1200, "height": 630}); pg.set_content(html)
    (ROOT / "outputs").mkdir(exist_ok=True); pg.screenshot(path=str(ROOT / "outputs" / "ksolar-ogp.png")); b.close()
print(ROOT / "outputs" / "ksolar-ogp.png")
