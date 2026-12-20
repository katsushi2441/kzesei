#!/usr/bin/env python3
"""画面を通しで確かめる。
デモの置き場（tests/serve_local.sh <ポート> demo）:
  説明のページ → ホーム（見本）→ かんばん → 不適合を受け付ける → なぜなぜ分析（足す・枝・根本原因）→ 是正処置と期限 → 報告書（標準・8D）
  → 特性要因図（取り込み）→ FMEA（RPN・CSV の出し入れ・入力の誤り）→ 管理図（作る・印・誤り）→ 4M変更 → 期限の一覧 → CSV → スマホ幅
普通の置き場（tests/serve_local.sh <ポート>・合言葉 localtest・AI の窓口の合言葉 testtoken123）も --plain で:
  ログイン → 不適合を1件 → AI の窓口（?api=mcp）を合言葉あり・なしで → MCP のブリッジ（kzesei_mcp.php）を stdio で
  --ai を付けると、普通の置き場で AI のなぜの候補を出して1つ採る（serve_local.sh を KZ_TEST_AI つきで起動しておく）
  /usr/bin/python3 tests/e2e.py [デモの URL] [--plain 普通の URL] [--ai] [--demo-ai]
撮影は outputs/shots/e2e_*.png。
"""
import json
import os
import pathlib
import re
import subprocess
import sys
import urllib.request

from playwright.sync_api import sync_playwright

ROOT = pathlib.Path(__file__).resolve().parent.parent
argv = sys.argv[1:]
AI = "--ai" in argv
DEMO_AI = "--demo-ai" in argv   # デモに AI を設定してあるとき（proto の公開デモ）
argv = [a for a in argv if a not in ("--ai", "--demo-ai")]
PLAIN = None
if "--plain" in argv:
    i = argv.index("--plain"); PLAIN = argv[i + 1]; del argv[i:i + 2]
URL = argv[0] if argv else "http://127.0.0.1:18402/kzesei.php"
LP = URL.rsplit("/", 1)[0] + "/"
SHOTS = ROOT / "outputs" / "shots"
SHOTS.mkdir(parents=True, exist_ok=True)
errors, n = [], [0]


def check(what, got, want):
    n[0] += 1
    ok = got == want
    print(f"  {'OK' if ok else 'NG'}  {what}: {got!r}" + ("" if ok else f"（答え {want!r}）"))
    if not ok:
        errors.append(what)


def no_overflow(page):
    return page.evaluate("document.scrollingElement.scrollWidth <= window.innerWidth + 1")


def shot(page, name, full=True):
    page.screenshot(path=str(SHOTS / f"e2e_{name}.png"), full_page=full)


def mcp(url, token, cmd, args=None):
    req = urllib.request.Request(url + "?api=mcp", data=json.dumps({"cmd": cmd, "args": args or {}}).encode(), method="POST",
                                 headers={"Content-Type": "application/json", **({"X-KZESEI-Token": token} if token else {})})
    try:
        with urllib.request.urlopen(req, timeout=30) as r:
            return r.status, json.loads(r.read())
    except urllib.error.HTTPError as e:
        return e.code, json.loads(e.read() or b"{}")


with sync_playwright() as p:
    b = p.chromium.launch()
    ctx = b.new_context(viewport={"width": 1280, "height": 900}, locale="ja-JP", accept_downloads=True)
    page = ctx.new_page()
    page.on("pageerror", lambda e: errors.append(f"JS: {e}"))
    page.on("dialog", lambda d: d.accept())

    def dl(url):
        with page.expect_download() as d:
            page.evaluate("u => { const a = document.createElement('a'); a.href = u; document.body.appendChild(a); a.click(); a.remove(); }", url)
        return pathlib.Path(d.value.path()).read_text(encoding="utf-8-sig")

    def go(q):
        page.goto(URL + ("?" + q if q else ""))

    print("■ 説明のページ")
    page.goto(LP)
    check("題名に なぜなぜ分析・是正処置報告書", all(k in page.title() for k in ("なぜなぜ分析", "是正処置報告書")), True)
    check("noindex が無い", page.locator("meta[name=robots][content*=noindex]").count(), 0)
    check("説明のページに「無料」と書いていない", "無料" in ctx.request.get(LP).text(), False)
    check("JSON-LD が読める", json.loads(page.locator("script[type='application/ld+json']").inner_text())["@graph"][1]["name"], "Kurage 是正処置・なぜなぜ分析台帳")
    shot(page, "lp")
    page.click("a.btn:has-text('デモを開く')")
    page.wait_for_url(re.compile(r"kzesei\.php"))

    print("■ ホーム（見本のデータ）")
    body = page.inner_text("body")
    check("ヘッダーに製品名", "Kurage 是正処置・なぜなぜ分析台帳" in page.inner_text("header"), True)
    check("マスコットの画像が読める", page.evaluate("(() => { const i = document.querySelector('a.brand img'); return i.complete && i.naturalWidth > 0; })()"), True)
    check("デモの注意", "これはデモです" in body, True)
    over0 = int(page.locator("a.stat").nth(1).locator("b").inner_text())
    check("期限が過ぎた是正処置（見本で 1 件）", over0, 1)
    check("直近の5点に印がある管理図（見本で 1）", page.locator("a.stat").nth(5).locator("b").inner_text(), "1")
    shot(page, "home")

    print("■ かんばん")
    go("p=ncrs")
    check("6つの列", page.locator(".kcol").count(), 6)
    check("期限切れの印が付いたカード", page.locator(".kcard.over").count(), 1)
    shot(page, "kanban")

    print("■ 不適合を受け付ける")
    go("p=ncr_edit")
    page.fill("input[name=title]", "試験用：ハウジングの割れ（e2e）")
    page.select_option("select[name=kind]", "inprocess")
    page.fill("input[name=product]", "KH-9000 ハウジング")
    page.fill("textarea[name=description]", "組立後の検査で、ボス根元に割れが 3 個見つかった。")
    page.fill("textarea[name=containment]", "当日の生産品を全数検査した。")
    page.click("button:has-text('保存')")
    page.wait_for_url(re.compile(r"p=ncr&id=\d+"))
    nid = int(re.search(r"id=(\d+)", page.url).group(1))
    check("保存できた", "保存しました" in page.inner_text("body"), True)
    check("番号が NC-年-006", re.search(r"NC-\d{4}-006", page.inner_text("body")) is not None, True)

    print("■ なぜなぜ分析")
    go(f"p=why&id={nid}")
    page.fill("input[name=new_text]", "ボス根元に応力が集中したから")
    page.select_option("select[name=new_cat]", "method")
    page.click("button:has-text('保存')")
    page.wait_for_load_state()
    check("なぜ1が入った", page.locator(".wnode .lvl:has-text('なぜ1')").count(), 2)  # 入れた1つ＋新しく足す欄
    page.click("button:has-text('＋ この下のなぜ')")
    page.wait_for_load_state()
    empty = page.locator(".wnode input[type=text][value='']").first
    empty.fill("ボス根元に R が無い設計だったから")
    page.click("button:has-text('保存')")
    page.wait_for_load_state()
    # 枝分かれ：なぜ1の下にもう1つ
    page.locator("button:has-text('＋ この下のなぜ')").first.click()
    page.wait_for_load_state()
    page.locator(".wnode input[type=text][value='']").first.fill("ウェルドラインがボス根元に来ていたから")
    page.click("button:has-text('保存')")
    page.wait_for_load_state()
    check("なぜ2が2つ（枝分かれ）", page.locator(".wnode .lvl:has-text('なぜ2')").count(), 2)
    page.locator(".wnode:has(input[value='ボス根元に R が無い設計だったから']) input[type=checkbox][name$='[root]']").check()
    page.click("button:has-text('保存')")
    page.wait_for_load_state()
    check("根本原因までの道筋", "ボス根元に応力が集中したから → ボス根元に R が無い設計だったから" in page.inner_text("body"), True)
    # 5段まで：深く足していって5段目で「＋」が出ない
    for k in range(3):
        page.locator(".wnode:has(input[value='ボス根元に R が無い設計だったから']) button:has-text('＋ この下のなぜ')" if k == 0 else f".wnode:has(input[value='深さ{k + 2}']) button:has-text('＋ この下のなぜ')").click()
        page.wait_for_load_state()
        page.locator(".wnode input[type=text][value='']").first.fill(f"深さ{k + 3}")
        page.click("button:has-text('保存')")
        page.wait_for_load_state()
    check("5段目まで入る", page.locator(".wnode .lvl:has-text('なぜ5')").count(), 1)
    check("5段目には「＋ この下のなぜ」が無い", page.locator(".wnode:has(input[value='深さ5']) button:has-text('＋ この下のなぜ')").count(), 0)
    if DEMO_AI:
        check("デモの AI のボタンが出る", page.locator("button:has-text('AI')").count() >= 1, True)
        page.locator("button:has-text('AI')").first.click(); page.wait_for_load_state(timeout=180000)
        body = page.inner_text("body")
        print("    AI の結果:", " ".join(l for l in body.splitlines() if "候補" in l)[:200])
        check("AI の候補でエラーが出ない", any(w in body for w in ("失敗", "エラー", "できませんでした")), False)
        page.goto(page.url); page.wait_for_load_state()
    else:
        check("AI の設定が無いときは AI のボタンが無い", page.locator("button:has-text('AI')").count(), 0)
    shot(page, "why")

    print("■ 是正処置と期限")
    go(f"p=ncr_edit&id={nid}")
    page.fill("input[name='act[0][what]']", "ボス根元に R0.5 を付ける金型修正")
    page.fill("input[name='act[0][owner]']", "金型 試験")
    page.fill("input[name='act[0][due]']", "2020-01-10")
    page.select_option("select[name=status]", "act")
    page.fill("textarea[name=root_cause]", "設計でボス根元に R が無かった。")
    page.click("button:has-text('保存')")
    page.wait_for_url(re.compile(r"p=ncr&id="))
    check("是正処置の期限切れが出る", "日過ぎた" in page.inner_text("body"), True)
    go("")
    check("ホームの期限切れが 1 つ増えた", int(page.locator("a.stat").nth(1).locator("b").inner_text()), over0 + 1)
    go(f"p=ncr&id={nid}")
    page.select_option("form:has(input[name=only_status]) select[name=status]", "verify")
    page.click("button:has-text('状態を変える')")
    page.wait_for_load_state()
    check("状態を変えた", "状態を「効果の確認」にしました" in page.inner_text("body"), True)
    shot(page, "ncr")

    print("■ 報告書")
    go("p=report&id=1&style=std")
    t = page.inner_text("body")
    check("標準：ISO 9001:2015 の 10.2 の注", "ISO 9001:2015 の 10.2" in t, True)
    check("標準：根本原因の道筋", "温調回路の清掃が金型保全の計画に入っていなかったから" in t, True)
    check("標準：有効性のレビューの欄", "是正処置の有効性のレビュー" in t, True)
    page.emulate_media(media="print"); shot(page, "report_std"); page.emulate_media(media="screen")
    go("p=report&id=1&style=8d")
    t = page.inner_text("body")
    check("8D：D0〜D8 がそろう", all(f"D{k}" in t for k in range(9)), True)
    page.emulate_media(media="print"); shot(page, "report_8d"); page.emulate_media(media="screen")

    print("■ 特性要因図")
    go("p=fish_view&id=1")
    check("SVG の図", page.locator(".svgbox svg").count(), 1)
    check("6つの大骨の名前", all(page.locator(f".svgbox svg text:text-is('{c}')").count() == 1 for c in ("人", "機械", "材料", "方法", "測定", "環境")), True)
    page.emulate_media(media="print"); shot(page, "fish_print"); page.emulate_media(media="screen")
    go(f"p=fish_edit&ncr={nid}")
    page.click("button:has-text('なぜなぜ分析から取り込む')")
    page.wait_for_load_state()
    check("なぜなぜ分析から取り込む（分類の付いた1つ）", "1 個を入れました" in page.inner_text("body"), True)
    page.fill("textarea[name=c_material]", "ABS のロット\n  再生材の比率")
    page.click("button:has-text('保存して図を見る')")
    page.wait_for_url(re.compile(r"p=fish_view"))
    check("取り込んだ要因が図に出る", page.locator(".svgbox svg text:has-text('ボス根元に応力が集中したから')").count() >= 1, True)
    check("小骨が図に出る", page.locator(".svgbox svg text:has-text('再生材の比率')").count(), 1)
    shot(page, "fish_new")

    print("■ FMEA")
    go("p=fmea&id=1")
    check("RPN が出る（材料乾燥 7×5×5=175）", page.locator("table.inp tr").nth(1).locator(".lv").first.inner_text(), "175")
    shot(page, "fmea")
    csv = dl(URL + "?p=csv&t=fmea&id=1")
    check("FMEA の CSV の見出し", csv.splitlines()[0].startswith("工程・機能,故障モード"), True)
    check("FMEA の CSV に RPN", "175" in csv, True)
    page.fill("textarea[name=csv_text]", csv)
    page.check("input[name=mode][value=append]")
    page.click("button:has-text('取り込む')")
    page.wait_for_load_state()
    check("CSV を後ろに足した（8 行）", "8 行を取り込みました" in page.inner_text("body"), True)
    page.fill("textarea[name=csv_text]", "故障モード,S\nヒケ,11")
    page.click("button:has-text('取り込む')")
    page.wait_for_load_state()
    check("S が 11 は止める", "1〜10 の整数" in page.inner_text(".err"), True)
    go("p=fmea_print&id=1")
    page.emulate_media(media="print"); shot(page, "fmea_print"); page.emulate_media(media="screen")
    go("p=fmeas")
    check("目立たせる行の一覧", page.locator("h2:has-text('目立たせる行')").count(), 1)

    print("■ 管理図")
    go("p=chart&id=1")
    check("X̄ と R の2つの図", page.locator(".svgbox svg").count(), 2)
    check("印の付いた点がある", page.locator("table tr").count() > 1, True)
    shot(page, "chart_xr")
    go("p=chart&id=2")
    check("p 管理図に印（ルール1）", "ルール1" in page.inner_text("body"), True)
    shot(page, "chart_p")
    go("p=chart_edit")
    page.fill("input[name=title]", "試験 p 管理図")
    page.check("input[name=kind][value=p]")
    page.fill("textarea[name=data]", "日,数,不適合\n" + "\n".join(f"{d},500,{5 if d != 8 else 30}" for d in range(1, 13)))
    page.click("button:has-text('保存して管理図を見る')")
    page.wait_for_url(re.compile(r"p=chart&id="))
    t = page.inner_text("body")
    check("12 群を保存", "12 群" in t, True)
    check("8 群目にルール1の印", page.locator("table tr:has(td.n:text-is('8'))").count(), 1)
    go("p=chart_edit")
    page.fill("input[name=title]", "試験 誤り")
    page.fill("textarea[name=data]", "a,1,2,3\nb,1,2")
    page.click("button:has-text('保存して管理図を見る')")
    page.wait_for_load_state()
    check("群の大きさがそろっていないと止める", "そろっていません" in page.inner_text(".err"), True)

    print("■ 4M変更")
    go("p=changes")
    check("初物確認が無いものが出る", "初物確認の記録が無い" in page.inner_text("body"), True)
    go("p=change_edit")
    page.fill("input[name=title]", "試験：成形機の交換")
    page.select_option("select[name=cat]", "machine")
    page.fill("input[name=planned_on]", "2020-02-01")
    page.click("button:has-text('保存')")
    page.wait_for_load_state()
    check("4M変更を保存（CH-年-004）", re.search(r"CH-\d{4}-004", page.inner_text("body")) is not None, True)
    go("p=change_print&id=1")
    shot(page, "change_print")

    print("■ 期限の一覧と CSV")
    go("p=due")
    t = page.inner_text("body")
    check("期限の一覧に試験の処置", "ボス根元に R0.5 を付ける金型修正" in t, True)
    check("期限の一覧に4M変更の予定日過ぎ", "予定日（2020-02-01）を過ぎた" in t, True)
    shot(page, "due")
    csv = dl(URL + "?p=csv&t=ncr")
    check("不適合の CSV に6件＋見出し", len([l for l in csv.splitlines() if re.match(r'^NC-', l)]), 6)
    check("不適合の CSV に根本原因の道筋", "ボス根元に応力が集中したから → ボス根元に R が無い設計だったから" in csv, True)

    print("■ スマホ幅")
    m = b.new_context(viewport={"width": 390, "height": 844}, locale="ja-JP", is_mobile=True, has_touch=True, device_scale_factor=2)
    m.add_cookies(ctx.cookies())
    mp = m.new_page()
    for q, name in (("", "home"), ("p=ncrs", "kanban"), (f"p=why&id={nid}", "why"), ("p=ncr&id=1", "ncr"), ("p=chart&id=1", "chart"), ("p=fish_view&id=1", "fish"), ("p=fmea&id=1", "fmea"), ("p=report&id=1&style=std", "report")):
        mp.goto(URL + ("?" + q if q else ""))
        check(f"スマホ幅で横にはみ出さない（{name}）", no_overflow(mp), True)
        mp.screenshot(path=str(SHOTS / f"e2e_m_{name}.png"), full_page=True)
    mp.goto(LP)
    check("スマホ幅で横にはみ出さない（説明のページ）", no_overflow(mp), True)
    mp.screenshot(path=str(SHOTS / "e2e_m_lp.png"), full_page=True)
    m.close()

    if PLAIN:
        print("■ 普通の置き場（合言葉・AI の窓口）")
        pc = b.new_context(viewport={"width": 1280, "height": 900}, locale="ja-JP")
        pp = pc.new_page()
        pp.goto(PLAIN)
        check("合言葉の画面", pp.locator("input[name=pass]").count(), 1)
        pp.fill("input[name=pass]", "wrong"); pp.click("button:has-text('入る')"); pp.wait_for_load_state()
        check("違う合言葉では入れない", "合言葉が違います" in pp.inner_text("body"), True)
        pp.fill("input[name=pass]", "localtest"); pp.click("button:has-text('入る')"); pp.wait_for_load_state()
        check("入れた", "是正処置・なぜなぜ分析の台帳" in pp.inner_text("body"), True)
        pp.goto(PLAIN + "?p=ncr_edit")
        pp.fill("input[name=title]", "窓口の試験：外観のキズ")
        pp.fill("textarea[name=description]", "梱包前の外観検査で、成形品の表面にキズが 20 個見つかった。取り出しロボットのチャックの当たる位置と同じ場所。")
        pp.fill("input[name='act[0][what]']", "チャックに保護材を付ける"); pp.fill("input[name='act[0][due]']", "2020-03-01")
        pp.click("button:has-text('保存')"); pp.wait_for_url(re.compile(r"p=ncr&id="))
        pid = int(re.search(r"id=(\d+)", pp.url).group(1))
        st, j = mcp(PLAIN, "", "overdue"); check("窓口：合言葉なしは 401", st, 401)
        st, j = mcp(PLAIN, "bad", "overdue"); check("窓口：違う合言葉は 401", st, 401)
        st, j = mcp(PLAIN, "testtoken123", "overdue"); check("窓口：期限切れの処置", (st, [a["what"] for a in j["result"]["actions"]]), (200, ["チャックに保護材を付ける"]))
        st, j = mcp(PLAIN, "testtoken123", "ncrs", {"status": "受付"}); check("窓口：不適合の一覧（受付）", (st, len(j["result"])), (200, 1))
        st, j = mcp(PLAIN, "testtoken123", "ncr", {"id": pid}); check("窓口：不適合1件", j["result"]["title"], "窓口の試験：外観のキズ")
        st, j = mcp(PLAIN, "testtoken123", "spc_signals"); check("窓口：管理図（まだ無い）", (st, j["result"]["charts"]), (200, []))
        st, j = mcp(PLAIN, "testtoken123", "nope"); check("窓口：知らない cmd は 400", st, 400)
        st, j = mcp(URL, "testtoken123", "overdue"); check("デモでは窓口が閉じている", st, 404)
        print("■ MCP のブリッジ（stdio）")
        msgs = [{"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"protocolVersion": "2025-06-18"}}, {"jsonrpc": "2.0", "method": "notifications/initialized"},
                {"jsonrpc": "2.0", "id": 2, "method": "tools/list"}, {"jsonrpc": "2.0", "id": 3, "method": "tools/call", "params": {"name": "kz_overdue", "arguments": {}}}]
        out = subprocess.run(["php", str(ROOT / "public" / "kzesei_mcp.php")], input="\n".join(json.dumps(x) for x in msgs) + "\n", capture_output=True, text=True, timeout=60,
                             env={**os.environ, "KZESEI_URL": PLAIN, "KZESEI_TOKEN": "testtoken123"}).stdout.strip().splitlines()
        rs = [json.loads(x) for x in out]
        check("ブリッジ：返事は3つ（通知には返さない）", len(rs), 3)
        check("ブリッジ：窓口は6つ", len(rs[1]["result"]["tools"]), 6)
        check("ブリッジ：kz_overdue", "チャックに保護材を付ける" in rs[2]["result"]["content"][0]["text"], True)
        if AI:
            print("■ AI のなぜの候補（普通の置き場）")
            pp.goto(PLAIN + f"?p=why&id={pid}")
            with pp.expect_navigation(timeout=200000):
                pp.click("button:has-text('AI になぜ1の候補を出させる')", no_wait_after=True)
            cands = pp.locator("input[name$='[on]']").count()
            if cands < 3 and pp.locator(".err").count(): print("    （画面の知らせ）", pp.locator(".err").first.inner_text())
            check("AI の候補が出た（3つ以上）", cands >= 3, True)
            pp.screenshot(path=str(SHOTS / "e2e_ai.png"), full_page=True)
            if cands:
                pp.locator("input[name$='[on]']").first.check()
                pp.click("button:has-text('選んだものを足す')"); pp.wait_for_load_state()
                check("選んだ候補を1つ足した", "選んだ 1 個のなぜを足しました" in pp.inner_text("body"), True)
                pp.goto(PLAIN + f"?p=ncr&id={pid}")
                check("「AI の候補から」の印", pp.locator(".tag.ai").count(), 1)
        pc.close()
    b.close()

print("\n" + (f"NG {len(errors)} / {n[0]}\n  " + "\n  ".join(errors) if errors else f"すべて OK（{n[0]} 件）"))
sys.exit(1 if errors else 0)
