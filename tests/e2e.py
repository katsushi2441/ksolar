#!/usr/bin/env python3
"""画面を通しで確かめる（playwright・/usr/bin/python3）。
デモの置き場（tests/serve_local.sh <ポート> demo）:
  説明のページ → ホーム（見本）→ お客様 → お客様を足す → 設備を足す（区分の目安・手続き）→ 保証を足す → 発電量の手入力 → 発電量の CSV（複数台・1台の日ごと・見出し違い）
  → 点検を記録（項目・写真・次の予定）→ 点検報告書の印刷 → AI の下書きを確かめて記録にする → 期限の一覧 → CSV の書き出し → 印刷（設備台帳・予定表）→ 決まりと出どころ → スマホ幅
普通の置き場（tests/serve_local.sh <ポート>・合言葉 localtest・AI の窓口の合言葉 testtoken123）も --plain で:
  ログイン前は入れない → noindex → ログイン → AI の窓口（?api=mcp）を合言葉あり・なし、下書き
  /usr/bin/python3 tests/e2e.py http://127.0.0.1:18409/ksolar.php --plain http://127.0.0.1:18410/ksolar.php
公開したデモは  /usr/bin/python3 tests/e2e.py https://proto.exbridge.jp/ksolar/ksolar.php
撮影は outputs/shots/、印刷は outputs/print/（PNG と PDF）。
"""
import json
import pathlib
import re
import sys
import urllib.request

from PIL import Image, ImageDraw
from playwright.sync_api import sync_playwright

ROOT = pathlib.Path(__file__).resolve().parent.parent
argv = sys.argv[1:]
PLAIN = None
if "--plain" in argv:
    i = argv.index("--plain"); PLAIN = argv[i + 1]; del argv[i:i + 2]
URL = argv[0] if argv else "http://127.0.0.1:18409/ksolar.php"
LP = URL.rsplit("/", 1)[0] + "/"
SHOTS = ROOT / "outputs" / "shots"; SHOTS.mkdir(parents=True, exist_ok=True)
PRINT = ROOT / "outputs" / "print"; PRINT.mkdir(parents=True, exist_ok=True)
PHOTO = ROOT / "outputs" / "e2e_photo.png"
im = Image.new("RGB", (640, 420), "#2b4a6f"); dr = ImageDraw.Draw(im)
for x in range(0, 640, 80):
    dr.line([(x, 0), (x, 420)], fill="#9fb4cc", width=3)
for y in range(0, 420, 70):
    dr.line([(0, y), (640, y)], fill="#9fb4cc", width=3)
dr.line([(330, 120), (380, 200), (360, 260)], fill="#ffffff", width=4)
im.save(PHOTO)
NOTIMG = ROOT / "outputs" / "e2e_not_image.png"; NOTIMG.write_bytes(b"this is not an image")
errors, n = [], [0]


def check(what, got, want):
    n[0] += 1
    ok = got == want
    print(f"  {'OK' if ok else 'NG'}  {what}: {got!r}" + ("" if ok else f"（答え {want!r}）"))
    if not ok:
        errors.append(what)


def no_overflow(page):
    """ページが横にはみ出さない（横に送れる表の箱 .scroll-x / .scroll の中は除く）。"""
    return page.evaluate("""() => { const w = window.innerWidth;
        if (document.scrollingElement.scrollWidth > w + 1 || document.body.scrollWidth > w + 1) return false;
        return ![...document.querySelectorAll('body *')].some(e => !e.closest('.scroll-x,.scroll,#kurage-partner-bar,.kpb') && e.getBoundingClientRect().right > w + 2); }""")


def mcp(url, token, cmd, args=None):
    req = urllib.request.Request(url + "?api=mcp", data=json.dumps({"cmd": cmd, "args": args or {}}).encode(), method="POST",
                                 headers={"Content-Type": "application/json", **({"X-KSOLAR-Token": token} if token else {})})
    try:
        with urllib.request.urlopen(req, timeout=30) as r:
            return r.status, json.loads(r.read())
    except urllib.error.HTTPError as e:
        return e.code, json.loads(e.read() or b"{}")


with sync_playwright() as p:
    b = p.chromium.launch()
    ctx = b.new_context(viewport={"width": 1280, "height": 900}, locale="ja-JP", accept_downloads=True, user_agent="Mozilla/5.0 (X11; Linux x86_64) Chrome/130 e2e-browser")
    page = ctx.new_page()
    page.on("pageerror", lambda e: errors.append(f"JS: {e}"))
    page.on("dialog", lambda d: d.accept())

    def dl(url):
        with page.expect_download() as d:
            page.evaluate("u => { const a = document.createElement('a'); a.href = u; document.body.appendChild(a); a.click(); a.remove(); }", url)
        return pathlib.Path(d.value.path()).read_text(encoding="utf-8-sig")

    def body():
        return page.inner_text("body")

    def save(label="保存"):
        page.click(f"button:text-is('{label}')")
        page.wait_for_load_state()

    print("■ 説明のページ")
    r = page.goto(LP)
    check("説明のページ 200", r.status, 200)
    check("題名に太陽光発電の保守点検", "太陽光発電の保守点検" in page.title(), True)
    check("noindex が無い", page.locator('meta[name="robots"]').get_attribute("content"), "index,follow,max-image-preview:large")
    check("OGP 画像", page.locator('meta[property="og:image"]').get_attribute("content").endswith("ksolar-ogp.png"), True)
    t = body()
    check("区分の表（10kW・50kW）", "10kW 未満" in t and "10kW 以上 50kW 未満" in t, True)
    check("「無料」と書いていない", "無料" not in t.replace("登録無料", ""), True)  # proto の共通の誘導枠（販売代理店の募集）は製品の文ではない
    check("横にはみ出さない", no_overflow(page), True)
    page.screenshot(path=str(SHOTS / "e2e_01_lp.png"), full_page=True)

    print("■ ホーム（見本）")
    r = page.goto(URL)
    t = body()
    check("デモの注意", "これはデモです" in t, True)
    check("デモの画面は noindex を出さない", r.headers.get("x-robots-tag"), None)
    check("発電の落ち込みが出る（見本花子様）", "見本 花子 様（見本）" in t, True)
    check("AI の下書きの数", "AI の下書き" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_02_home.png"), full_page=True)

    print("■ お客様と設備（見本）")
    page.click("nav.tabs >> text=お客様")
    check("見本のお客様8件", sum(1 for x in ("海月 一郎", "見本 花子", "くらげ精工", "見本ファーム", "海月物流", "日向 次郎", "見本 三郎", "くらげ書店") if x in body()), 8)
    page.screenshot(path=str(SHOTS / "e2e_03_customers.png"), full_page=True)
    page.click("nav.tabs >> text=設備")
    t = body()
    check("区分の食い違いの印", "出力と食い違い" in t, True)
    check("自家用（海月物流）", "自家用" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_04_systems.png"), full_page=True)
    page.click("text=山辺町の野立て")
    t = body()
    check("野立ての柵がまだ", "柵・塀を設ける" in t and "まだ" in t, True)
    check("2019年の FIT は基礎情報の届出が要らない", "要らない" in t, True)
    check("発電量の棒グラフ", page.locator("svg.chart rect").count() >= 20, True)
    page.screenshot(path=str(SHOTS / "e2e_05_system_ground.png"), full_page=True)

    print("■ お客様を足す → 設備を足す")
    page.goto(URL + "?p=customers")
    page.click("text=＋ お客様を足す")
    page.fill("#f_name", "試験 電気 様（e2e）"); page.fill("#f_kana", "しけん でんき"); page.fill("#f_tel", "000-0000-0000"); page.select_option("#f_pref", "愛知県"); page.fill("#f_address", "見本市試験町1（架空）")
    save()
    check("お客様の画面に移った", "試験 電気 様（e2e）" in body(), True)
    page.click("text=＋ 設備を足す")
    page.fill("#f_name", "e2e の倉庫の屋根"); page.select_option("#f_place_kind", "factory"); page.select_option("#f_pref", "愛知県"); page.fill("#f_address", "見本市試験町1（架空）")
    page.fill("#f_panel_maker", "試験ソーラー"); page.fill("#f_panel_count", "70"); page.fill("#f_panel_kw", "２８．０"); page.fill("#f_pcs_kw", "27.5"); page.fill("#f_legal_kw", "27.5")
    page.fill("#f_batt_maker", "試験蓄電"); page.fill("#f_batt_kwh", "12.8")
    page.fill("#f_installed_on", "2025/11/1"); page.fill("#f_start_on", "令和7年11月10日"); page.fill("#f_inspect_months", "12")
    page.select_option("#f_fit_kind", "fit"); page.fill("#f_fit_id", "E2E000001"); page.fill("#f_fit_start", "2025-11-10"); page.fill("#f_fit_end", "2045-11-09")
    page.screenshot(path=str(SHOTS / "e2e_06_system_form.png"), full_page=True)
    save()
    t = body()
    check("設備が入った", "e2e の倉庫の屋根" in t, True)
    check("出力から小規模事業用の目安", "小規模事業用（出力からの目安）" in t, True)
    check("基礎情報の届出がまだ", "基礎情報の届出" in t, True)
    check("和暦の使用開始を揃えた", "2025-11-10" in t, True)
    check("次の点検は使用開始から12か月", "2026-11-10" in t, True)
    sys_url = page.url
    sid = re.search(r"id=(\d+)", sys_url).group(1)
    page.screenshot(path=str(SHOTS / "e2e_07_system.png"), full_page=True)
    page.click("text=＋ 保証を足す")
    page.select_option("#f_kind", "pcs"); page.fill("#f_maker", "試験電機"); page.fill("#f_until", "2027-01-20"); page.fill("#f_cond", "延長保証")
    save()
    check("保証が入り、近いと出る", "試験電機" in body() and "あと" in body(), True)

    print("■ 発電量（手入力・CSV）")
    page.goto(URL + f"?p=gen&system={sid}")
    page.fill("input[name='kwh[2026-10]']", "2,950")
    page.fill("input[name='kwh[2026-11]']", "２１００")
    page.fill("input[name='kwh[2026-09]']", "abc")
    save()
    t = body()
    check("2か月を保存・読めない月を知らせる", "2か月分を保存しました" in t and "2026-09" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_08_gen.png"), full_page=True)
    page.goto(URL + "?p=gen_csv")
    page.fill("textarea[name=csv_text]", f"設備ID,年月,発電量\n{sid},2025-10,3100\n{sid},2025-11,2900\n99999,2025-11,1\n")
    save("取り込む")
    check("複数台の CSV（知らない設備は飛ばす）", "2か月分を入れました" in body() and "飛ばした行 1件" in body(), True)
    page.goto(URL + "?p=gen_csv")
    page.select_option("select[name=system]", sid)
    page.fill("textarea[name=csv_text]", "日付,発電量(kWh)\n2026/12/01,61.5\n2026/12/02,40.5\n")
    save("取り込む")
    check("1台の日ごとの CSV を月に足した", "1か月分を入れました" in body(), True)
    page.fill("textarea[name=csv_text]", "月日,量\n2026-08,1\n")
    page.select_option("select[name=system]", sid)
    save("取り込む")
    check("見出しが違えば列を選ぶ案内", "列を選ぶ" in body(), True)
    page.screenshot(path=str(SHOTS / "e2e_09_gen_csv.png"), full_page=True)
    page.goto(URL + f"?p=gen&system={sid}")
    t = body()
    check("前年同月との比べ（2026-11 は -27.6％）", "-27.6％" in t, True)
    page.goto(URL + "?p=due")
    check("落ち込みの一覧に試験の設備", "試験 電気 様（e2e）・e2e の倉庫の屋根" in body(), True)

    print("■ 点検を記録（写真・次の予定）→ 点検報告書")
    page.goto(URL + f"?p=insp_edit&system={sid}")
    page.fill("#f_done_on", "2026-12-15"); page.fill("#f_inspector", "e2e 電工"); page.select_option("#f_result", "watch"); page.fill("#f_insul", "絶縁抵抗 各回路 100MΩ 以上")
    page.fill("#f_findings", "北東の1枚に影（e2e）。11月の落ち込みは天気の影響も"); page.fill("#f_actions", "1か月後に発電量を見て再訪"); page.fill("#f_next_on", "2027-01-20")
    page.check("input[name='chk[panel]'][value='ng']"); page.check("input[name='chk[pcs]'][value='ok']"); page.check("input[name='chk[fence]'][value='na']")
    page.set_input_files("input[name='photo[]']", str(NOTIMG))
    save("保存して続ける（写真を足す）")
    check("画像でないファイルは受け付けない", "JPEG か PNG" in body(), True)
    page.set_input_files("input[name='photo[]']", str(PHOTO)); page.fill("input[name='caption[]']", "北東のパネル（e2e）")
    save("保存して続ける（写真を足す）")
    check("写真が付いた", page.locator(".photos img").count(), 1)
    insp_url = page.url
    insp_id = re.search(r"id=(\d+)", insp_url).group(1)
    page.screenshot(path=str(SHOTS / "e2e_10_insp.png"), full_page=True)
    src = page.locator(".photos img").first.get_attribute("src")
    rr = page.request.get(page.url.split("?")[0] + "?" + src.split("?", 1)[1])
    check("写真を開ける（image/png）", rr.headers.get("content-type"), "image/png")
    page.goto(sys_url)
    t = body()
    check("次の予定（2027-01-20）の予定を作った", "2027-01-20" in t, True)
    r = page.goto(URL + f"?p=print&f=report&id={insp_id}")
    check("点検報告書 200", r.status, 200)
    t = body()
    check("報告書にお客様・所見・発電量・保証・次の点検", all(x in t for x in ("試験 電気 様（e2e）", "北東の1枚に影", "直近12か月", "試験電機", "次の点検の目安")), True)
    check("報告書に写真", page.locator(".ph img").count(), 1)
    check("前年の記録が欠けた月があれば前年の合計を出さない", "前年の合計は出していません" in t, True)
    page.screenshot(path=str(PRINT / "report.png"), full_page=True)
    page.pdf(path=str(PRINT / "report.pdf"), format="A4", print_background=True, prefer_css_page_size=True)

    print("■ AI の下書きを確かめて記録にする")
    page.goto(URL + "?p=inspections&st=draft")
    check("下書きの一覧（見本花子様）", "見本 花子 様（見本）" in page.locator("table").first.inner_text(), True)
    page.click("text=記録する")
    check("下書きの注意", "AI の下書きです" in body(), True)
    page.screenshot(path=str(SHOTS / "e2e_11_draft.png"), full_page=True)
    r = page.goto(URL + "?p=print&f=report&id=" + re.search(r"id=(\d+)", page.url).group(1))
    check("下書きは報告書にできない", r.status, 404)
    page.go_back()
    dpage = page.url
    page.fill("#f_done_on", "2026-12-20"); page.fill("#f_next_on", "2027-03-03")
    save("下書きのまま保存")
    page.goto(URL + "?p=inspections&st=plan")
    check("下書きのまま保存しても次の予定を作らない", "2027-03-03" in body(), False)
    page.goto(dpage)
    page.fill("#f_done_on", "2026-12-20"); page.select_option("#f_result", "done_repair"); page.fill("#f_actions", "パワコンのエラーを解除して再起動（e2e）")
    save("確かめて記録にする")
    page.goto(URL + "?p=inspections&st=draft")
    check("下書きが残っていない（一覧の表に出ない）", page.locator("table").count() == 0 or "見本 花子 様（見本）" not in page.locator("table").first.inner_text(), True)

    page.goto(URL + "?p=inspections&st=plan")
    check("確かめて記録にしたら次の予定を作る", "2027-03-03" in body(), True)
    page.goto(URL + "?p=settings")
    page.fill("input[name=soon_drop]", "150"); save("保存")
    check("範囲の外の設定は知らせる", "保存しなかった値があります" in body(), True)
    page.fill("input[name=soon_drop]", "20"); save("保存")

    print("■ 期限の一覧")
    page.click("nav.tabs >> text=期限の一覧")
    t = body()
    check("点検の予定が過ぎた（くらげ書店）", "くらげ書店" in t, True)
    check("手続き（くらげ精工の使用前自己確認）", "くらげ精工株式会社（架空）" in t and "使用前自己確認" in t, True)
    check("保証（見本ファームのパワコン）", "見本ファーム合同会社（架空）・山辺町の野立て" in t, True)
    check("調達期間の終わり（海月様）", "海月 一郎 様（見本）・自宅の屋根" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_12_due.png"), full_page=True)

    print("■ CSV の書き出し")
    csv = dl(URL + "?p=csv&t=systems")
    check("設備の CSV に試験の設備と区分", "e2e の倉庫の屋根" in csv and "小規模事業用" in csv, True)
    csv = dl(URL + "?p=csv&t=gen")
    check("発電量の CSV に試験の値", any(l.startswith(f"{sid},") and ",2026-11,2100," in l for l in csv.splitlines()), True)
    csv = dl(URL + "?p=csv&t=inspections")
    check("点検の CSV に悪かった項目", "パネル（割れ・汚れ・影・ホットスポットの跡）" in csv, True)
    csv = dl(URL + "?p=csv&t=due")
    check("期限の CSV に行がある", len(csv.splitlines()) > 5, True)
    csv = dl(URL + "?p=csv&t=customers")
    check("お客様の CSV", "試験 電気 様（e2e）" in csv, True)

    print("■ 印刷")
    for name, u, landscape in (("systems", URL + "?p=print&f=systems", True), ("plan", URL + "?p=print&f=plan", False)):
        r = page.goto(u)
        check(f"印刷 {name} 200", r.status, 200)
        page.screenshot(path=str(PRINT / f"{name}.png"), full_page=True)
        page.pdf(path=str(PRINT / f"{name}.pdf"), format="A4", landscape=landscape, print_background=True, prefer_css_page_size=True)

    print("■ 決まりと出どころ")
    page.goto(URL + "?p=rules")
    t = body()
    check("e-Gov の版を出す（電気事業法施行規則）", "407M50000400077_20261202_508M60000400086" in t, True)
    check("産業保安監督部の公表ページ", "九州産業保安監督部" in t, True)
    check("未確認のことを出す", "未確認" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_13_rules.png"), full_page=True)

    print("■ デモで AI の窓口は開かない")
    st, js = mcp(URL, "testtoken123", "summary")
    check("デモの窓口は 404", st, 404)

    print("■ スマホ幅（390px）")
    m = b.new_context(viewport={"width": 390, "height": 844}, locale="ja-JP", device_scale_factor=2, is_mobile=True, user_agent="Mozilla/5.0 (iPhone) e2e-mobile")
    mp = m.new_page()
    for name, u in (("lp", LP), ("home", URL), ("customers", URL + "?p=customers"), ("systems", URL + "?p=systems"), ("system", URL + "?p=system&id=4"), ("system_edit", URL + "?p=system_edit&id=4"),
                    ("gen", URL + "?p=gen&system=2"), ("gen_csv", URL + "?p=gen_csv"), ("inspections", URL + "?p=inspections"), ("insp_edit", URL + "?p=insp_edit&system=1"), ("due", URL + "?p=due"), ("rules", URL + "?p=rules")):
        mp.goto(u)
        check(f"スマホで横にはみ出さない（{name}）", no_overflow(mp), True)
        mp.screenshot(path=str(SHOTS / f"e2e_m_{name}.png"), full_page=True)
    m.close()

    if PLAIN:
        print("■ 普通の置き場（合言葉）")
        pc = b.new_context(viewport={"width": 1280, "height": 900}, locale="ja-JP")
        pp = pc.new_page()
        r = pp.goto(PLAIN)
        check("ログインの画面", "合言葉" in pp.inner_text("body"), True)
        check("noindex（見出し）", "noindex" in (r.headers.get("x-robots-tag") or ""), True)
        check("noindex（meta）", "noindex" in (pp.locator('meta[name="robots"]').get_attribute("content") or ""), True)
        pp.goto(PLAIN + "?p=systems")
        check("入る前は台帳を見せない", "ログアウト" not in pp.inner_text("body") and "合言葉" in pp.inner_text("body"), True)
        pp.fill("input[name=pass]", "違う合言葉"); pp.click("button:has-text('入る')")
        check("違う合言葉では入れない", "ログアウト" not in pp.inner_text("body"), True)
        pp.fill("input[name=pass]", "localtest"); pp.click("button:has-text('入る')")
        check("入れた", "ログアウト" in pp.inner_text("body"), True)
        check("普通の置き場には見本が入っていない", "見本 花子" not in pp.inner_text("body"), True)
        pp.screenshot(path=str(SHOTS / "e2e_20_plain_home.png"), full_page=True)
        pp.goto(PLAIN + "?p=customer_edit")
        pp.fill("#f_name", "窓口 試験 様"); pp.click("button:text-is('保存')"); pp.wait_for_load_state()
        pp.click("text=＋ 設備を足す")
        pp.fill("#f_name", "窓口の屋根"); pp.fill("#f_legal_kw", "4.5"); pp.fill("#f_start_on", "2026-01-10"); pp.click("button:text-is('保存')"); pp.wait_for_load_state()
        psid = int(re.search(r"id=(\d+)", pp.url).group(1))

        print("■ AI の窓口（MCP）")
        st, js = mcp(PLAIN, "", "summary")
        check("合言葉なしは 401", st, 401)
        st, js = mcp(PLAIN, "wrong", "summary")
        check("違う合言葉は 401", st, 401)
        st, js = mcp(PLAIN, "testtoken123", "summary")
        check("合言葉ありは 200", st, 200)
        check("概要：設備1件", js["result"]["systems"], 1)
        st, js = mcp(PLAIN, "testtoken123", "systems", {"system_id": psid})
        check("設備：一般用（目安）", (js["result"]["system"]["kubun"], js["result"]["system"]["kubun_is_guess"]), ("一般用電気工作物", True))
        check("目安の注記", "最終判断は設置者と電気工事会社" in js["result"]["note"], True)
        st, js = mcp(PLAIN, "testtoken123", "draft_inspection", {"system_id": psid, "planned_on": "2027-01-15", "findings": "窓口からの下書き", "by": "e2e"})
        check("下書きを作れる", st == 200 and js["result"]["draft_id"] > 0, True)
        pp.goto(PLAIN + "?p=inspections&st=draft")
        check("画面の下書きの一覧に出る", "窓口 試験 様・窓口の屋根" in pp.locator("table").first.inner_text(), True)
        st, js = mcp(PLAIN, "testtoken123", "rules")
        check("決まりを返す（10kW・50kW）", (js["result"]["kubun_kw"]["ippan_under"], js["result"]["kubun_kw"]["shokibo_under"]), (10, 50))
        st, js = mcp(PLAIN, "testtoken123", "nope")
        check("知らない命令は 400", st, 400)
        pc.close()

    b.close()

print(f"\n確かめた数: {n[0]}  違い: {len(errors)}")
for e in errors:
    print("  NG:", e)
sys.exit(1 if errors else 0)
