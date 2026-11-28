"""Real France-only public browser profile, against isolated MariaDB."""
import os
from playwright.sync_api import sync_playwright, expect
assert os.environ.get("WP_TEST_ISOLATED") == "YES"
base = "http://127.0.0.1:18733"
with sync_playwright() as p:
    browser = p.chromium.launch(headless=True)
    pages = [browser.new_context(viewport={"width":390,"height":844}).new_page(),
             browser.new_context(viewport={"width":1280,"height":900}).new_page()]
    errors = []
    for n, page in enumerate(pages):
        page.on("pageerror", lambda e: errors.append(str(e)))
        page.set_default_timeout(60000)
        page.goto(base+"/play")
        page.locator("#username").fill("fr-v1-browser-"+str(n))
        page.locator("#password").fill("fr-v1-browser-password-"+str(n))
        page.locator("#invite").fill(os.environ["WP_ALPHA_INVITE"])
        page.locator("#register").click()
        expect(page.locator("#status")).to_contain_text("Univers publics")
        expect(page.locator("#international-btn")).to_be_hidden()
        expect(page.locator("#release-label")).to_contain_text("V1 France")
        blocked=page.evaluate("""async () => (await fetch('/api/v1/universes/join',
            {method:'POST',headers:{Authorization:'Bearer '+token,'Content-Type':'application/json'},
             body:JSON.stringify({country:'DE'})})).status""")
        assert blocked==404, blocked
        page.locator("#fiction-name").fill("Carrière France "+str(n))
        page.locator("#join button").click()
        expect(page.locator("#dashboard")).to_be_visible()
        expect(page.locator("#status")).to_contain_text("État publié")
        expect(page.locator("#french-procedures")).to_contain_text("Prochaine élection")
        expect(page.locator("#french-procedures")).to_contain_text("Financement de la Sécurité sociale")
        expect(page.locator("#career-diplomacy")).to_contain_text("partenaires étrangers")
        assert page.evaluate("document.documentElement.scrollWidth <= window.innerWidth + 1")
    assert pages[0].locator("#world-title").inner_text().split(" · ")[0]==pages[1].locator("#world-title").inner_text().split(" · ")[0]
    pages[0].locator("#global-rank-refresh").click()
    expect(pages[0].locator("#global-competition")).to_contain_text("Classement global France")
    assert not errors, errors
    browser.close()
print("PASS France V1 browser scope, shared career, constitution, budget, diplomacy and rank")
