"""Offline browser regression for the desktop offer price layout.

Run: python3 scripts/test_offer_price_layout.py (requires Playwright/Chromium).
The fixture contains no production data, scripts, or network requests.
"""
from pathlib import Path
import shutil
from playwright.sync_api import sync_playwright

CSS = Path(__file__).resolve().parents[1] / 'server' / 'seo-structure.css'
FIXTURE = r'''
<style>
* { box-sizing: border-box; }
body { margin: 0; font: 16px Arial, sans-serif; }
.offer { display: flex; flex-direction: column; gap: 16px;
         width: min(520px, calc(100vw - 32px)); margin: 16px auto; }
.items-end { display: flex; flex-direction: column; align-items: flex-end; }
.widget { width: 500px; max-width: 100%; height: 24px; }
h1 { font-size: 22px; margin: 0; }
@media (min-width:768px) { .md\:flex-row { flex-direction: row; } }
</style>
<div class="offer md:flex-row">
  <div><h1 id="rentmor-main-heading">Sprzęt do wynajęcia</h1><div class="widget"></div></div>
  <div class="items-end"><span>123 zł / doba</span><span>Kaucja: 456 zł</span></div>
</div>
'''


def main():
    with sync_playwright() as pw:
        browser = pw.chromium.launch(executable_path=shutil.which('chromium') or None)
        try:
            page = browser.new_page()
            page.route('**/*', lambda route: route.abort())
            for width in (320, 390, 768, 980, 1280):
                page.set_viewport_size({'width': width, 'height': 600})
                page.set_content(FIXTURE + '<style>' + CSS.read_text(encoding='utf-8') + '</style>')
                layout = page.locator('.offer').evaluate('''el => {
                    const [title, price] = el.children;
                    const a = getComputedStyle(title), b = getComputedStyle(price);
                    return {direction: getComputedStyle(el).flexDirection,
                        minWidth: a.minWidth, shrink: b.flexShrink, space: b.whiteSpace,
                        fits: el.scrollWidth <= el.clientWidth + 1};
                }''')
                if width >= 768:
                    assert layout == {'direction': 'row', 'minWidth': '0px',
                                      'shrink': '0', 'space': 'nowrap', 'fits': True}, (width, layout)
                else:
                    assert layout['direction'] == 'column' and layout['shrink'] == '1' \
                        and layout['space'] == 'normal' and layout['fits'], (width, layout)
                print(f'PASS {width}px')
        finally:
            browser.close()


if __name__ == '__main__':
    main()
