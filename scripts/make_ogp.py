"""デモの OGP 画像（1200x630）を作る: /usr/bin/python3 scripts/make_ogp.py → demo/kzesei-ogp.png"""
import base64, pathlib
from playwright.sync_api import sync_playwright
root = pathlib.Path(__file__).resolve().parent.parent
mascot = base64.b64encode((root / "public/kzesei-mascot.png").read_bytes()).decode()
html = f"""<!DOCTYPE html><html lang="ja"><meta charset="utf-8"><style>
body{{margin:0;width:1200px;height:630px;font-family:'Noto Sans JP','Hiragino Sans',sans-serif;background:#f4f8f7;color:#16201f}}
.w{{position:relative;box-sizing:border-box;width:1200px;height:630px;padding:56px 64px;border-top:14px solid #0f766e}}
.brand{{display:flex;align-items:center;gap:16px;font-size:30px;font-weight:700;color:#0b524c}}
.brand img{{width:64px;height:72px;object-fit:contain}}
h1{{font-size:92px;line-height:1.15;margin:34px 0 18px;font-weight:900;letter-spacing:-1px}}
h1 small{{display:block;font-size:56px;color:#0f766e;margin-top:6px}}
p{{font-size:30px;margin:0;color:#3a4745;line-height:1.5}}
.tags{{position:absolute;left:64px;bottom:48px;display:flex;gap:12px}}
.tags span{{background:#fff;border:2px solid #0f766e;color:#0b524c;border-radius:999px;padding:8px 22px;font-size:26px;font-weight:700}}
</style><div class="w"><div class="brand"><img src="data:image/png;base64,{mascot}">Kurage 是正処置・なぜなぜ分析台帳</div>
<h1>なぜなぜ分析と<small>是正処置報告書を1つの台帳に</small></h1>
<p>不適合の受付から効果の確認までを記録し、報告書（8D 対応）を印刷します。</p>
<div class="tags"><span>特性要因図</span><span>工程FMEA</span><span>管理図</span><span>4M変更</span></div></div></html>"""
with sync_playwright() as p:
    b = p.chromium.launch(); pg = b.new_page(viewport={"width": 1200, "height": 630})
    pg.set_content(html); pg.wait_for_timeout(300)
    pg.screenshot(path=str(root / "demo/kzesei-ogp.png")); b.close()
print(root / "demo/kzesei-ogp.png")
