#!/usr/bin/env python3
"""一次情報との突き合わせ：ksolar_seido.php の境の出力・保存年数・標識の出力・調査の頻度を、e-Gov 法令API v2 の条文と版で確かめる。
  /usr/bin/python3 tests/verify_egov.py          （e-Gov から取り直して outputs/egov/ に置く）
  /usr/bin/python3 tests/verify_egov.py --cache  （手元に取ってあるものを使う）
版（law_revision_id）が ksolar_seido.php と違えば NG にする（新しい版が出たら条文を読み直して、seido と data/NOTICE.md を直す）。
産業保安監督部の公表ページ（2023年3月20日・FIT 認定の既設は届出が要らない）は API が無いので、data/NOTICE.md に取得日と文言を残している。
"""
import json
import pathlib
import re
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT / "scripts"))
from egov_fetch import LAWS, fetch  # noqa: E402
from egov_text import article, load, txt  # noqa: E402

EG = ROOT / "outputs" / "egov"
if "--cache" not in sys.argv:
    for i in LAWS:
        fetch(i)
php = subprocess.run(["php", "-r", "require '" + str(ROOT / "public" / "ksolar_seido.php") + "'; echo json_encode(array('laws' => ksl_laws(), 'c' => array('ip' => KSL_KW_IPPAN, 'sh' => KSL_KW_SHOKIBO, 'jm' => KSL_KW_JIKO_MAX, 'keep' => KSL_JIKO_KEEP_YEARS, 'sign' => KSL_SIGN_KW, 'chosa' => KSL_IPPAN_CHOSA_YEARS)), JSON_UNESCAPED_UNICODE);"], capture_output=True, text=True, check=True)
S = json.loads(php.stdout); C = S["c"]
bad, n = [], [0]
KAN = {10: "十", 20: "二十", 50: "五十", 2000: "二千", 4: "四", 5: "五"}


def check(what, ok):
    n[0] += 1
    print(f"  {'OK' if ok else 'NG'}  {what}")
    if not ok:
        bad.append(what)


def law(key):
    l = S["laws"][key]; d, root = load(EG / f"{l['id']}.json")
    check(f"{l['name']} の版が {l['ver']}", d["revision_info"]["law_revision_id"] == l["ver"])
    return root


def art(root, num):
    a = article(root, num)
    return re.sub(r"\s+", "", txt(a)) if a is not None else ""


print("■ 電気事業法")
r = law("jigyo")
a38 = art(r, "38")
check("第38条第1項 一般用電気工作物・小規模発電設備", "「一般用電気工作物」とは" in a38 and "小規模発電設備" in a38)
check("第38条第3項 小規模事業用電気工作物（出力が…以上）", "「小規模事業用電気工作物」とは" in a38 and "出力が第一項第二号イの経済産業省令で定める出力以上" in a38)
check("第46条 小規模事業用電気工作物の届出（使用の開始前）", "小規模事業用電気工作物を設置する者は、当該小規模事業用電気工作物の使用の開始前に" in art(r, "46"))
a512 = art(r, "51_2")
check("第51条の2 使用前自己確認・結果の届出（使用の開始前）", "自ら確認しなければならない" in a512 and "使用の開始前に" in a512)
check("第57条 電線路維持運用者の調査", "一般用電気工作物が前条第一項の経済産業省令で定める技術基準に適合しているかどうかを調査しなければならない" in art(r, "57"))
print("■ 電気事業法施行規則")
r = law("jigyo_r")
a48 = art(r, "48")
check(f"第48条第2項第1号 太陽電池発電設備であって出力{C['sh']}kW 未満（小規模発電設備）", f"太陽電池発電設備であって出力{KAN[C['sh']]}キロワット未満のもの" in a48)
check(f"第48条第2項ただし書 合計が{C['sh']}kW 以上は除く", f"それらの設備の出力の合計が{KAN[C['sh']]}キロワット以上となるものを除く" in a48)
check(f"第48条第4項第1号 太陽電池発電設備 {C['ip']}kW", f"太陽電池発電設備{KAN[C['ip']]}キロワット" in a48)
check("第48条第1項 低圧は600V", "六百ボルト" in a48)
a57 = art(r, "57")
check("第57条 様式第46の2・点検の頻度", "様式第四十六の二" in a57 and "点検の頻度" in a57)
check("第74条 使用前自己確認は別表第六", "別表第六" in art(r, "74"))
tb6 = ""
for t in r.iter("AppdxTable"):
    s = re.sub(r"\s+", "", txt(t))
    if s.startswith("別表第六"):
        tb6 = s
check(f"別表第六 太陽電池 出力{C['ip']}kW 以上{C['jm']}kW 未満", f"太陽電池発電所又は太陽電池発電設備であって、出力{KAN[C['ip']]}キロワット以上{KAN[C['jm']]}キロワット未満のもの" in tb6)
a78 = art(r, "78")
check(f"第78条 様式第53・記録は{C['keep']}年間保存", "様式第五十三" in a78 and f"{KAN[C['keep']]}年間保存" in a78)
a96 = art(r, "96")
check(f"第96条 一般用の調査 {C['chosa']}年に1回以上", f"{KAN[C['chosa']]}年に一回以上" in a96 and "五年に一回以上" in a96)
print("■ 再エネ特措法・同施行規則")
law("fit")
r = law("fit_r")
a5 = art(r, "5")
check("施行規則 第5条第1項第3号 保守点検及び維持管理・柵又は塀", "適切に保守点検及び維持管理するため、柵又は塀の設置" in a5)
check(f"第5条第1項第5号 標識（{C['sign']}kW 未満・屋根は除く）", "標識を掲げるものであること" in a5 and f"その出力が{KAN[C['sign']]}キロワット未満のもの又は屋根に設けるものは除く" in a5)
check("第5条第1項第7号 発電量・運転費用の情報の提供", "発電した再生可能エネルギー電気の量に関する情報及び当該発電設備の運転に要する費用に関する情報" in a5)
print(f"\n確かめた数: {n[0]}  違い: {len(bad)}")
for b in bad:
    print("  NG:", b)
sys.exit(1 if bad else 0)
