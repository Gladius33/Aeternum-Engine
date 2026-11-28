"""Real UI acceptance, isolated database and loopback only.
No route mocking; assertions cover real server responses and browser state."""
import os
from playwright.sync_api import sync_playwright, expect

BASE = "http://127.0.0.1:18733"
assert os.environ.get("WP_TEST_ISOLATED") == "YES"
invite = os.environ["WP_ALPHA_INVITE"]

def register(page, user):
    page.goto(BASE + "/play")
    page.locator("#username").fill(user)
    page.locator("#password").fill("browser-test-password-" + user)
    page.locator("#invite").fill(invite)
    page.locator("#register").click()
    expect(page.locator("#game")).to_be_visible(timeout=60000)
    expect(page.locator("#status")).to_contain_text("Univers publics", timeout=60000)

def international(page, country):
    page.locator("#international-btn").click()
    expect(page.locator("#status")).to_contain_text("Univers internationaux", timeout=60000)
    page.locator("#international-country").select_option(country)
    page.locator("#international-join button").click()
    expect(page.locator("#international-dashboard")).to_be_visible(timeout=60000)
    expect(page.locator("#status")).to_contain_text("Publication internationale", timeout=60000)

with sync_playwright() as p:
    browser = p.chromium.launch(headless=True)
    a = browser.new_context(viewport={"width": 390, "height": 844})
    b = browser.new_context(viewport={"width": 1280, "height": 900})
    first, second = a.new_page(), b.new_page()
    errors = []
    for page in (first, second):
        page.on("pageerror", lambda error: errors.append(str(error)))
        page.set_default_timeout(60000)
    register(first, "browser-wp133-fr")
    first.locator("#fiction-name").fill("Camille Navigation")
    first.locator("#join button").click()
    expect(first.locator("#dashboard")).to_be_visible(timeout=60000)
    expect(first.locator("#status")).to_contain_text("État publié", timeout=60000)
    expect(first.locator("#career")).to_contain_text("Camille Navigation")
    if first.get_by_role("button", name="Effectuer cette activité").is_visible():
        first.get_by_role("button", name="Effectuer cette activité").click()
        expect(first.locator("#career")).to_contain_text("Prochaine activité disponible", timeout=60000)
    international(first, "FR")
    register(second, "browser-wp133-de")
    international(second, "DE")
    assert first.locator("#international-title").inner_text().split(" · ")[0] == second.locator("#international-title").inner_text().split(" · ")[0]
    second.locator("#international-diplomacy select").nth(0).select_option("state_fr")
    second.locator("#international-diplomacy select").nth(1).select_option("dialogue")
    second.get_by_role("button", name="Envoyer", exact=True).click()
    expect(second.locator("#international-history")).to_contain_text("Dialogue", timeout=60000)
    first.locator("#refresh").click()
    expect(first.locator("#international-incoming")).to_contain_text("Dialogue", timeout=60000)
    first.get_by_role("button", name="Accepter en principe").click()
    expect(first.locator("#international-incoming")).to_contain_text("Aucune en attente", timeout=60000)
    second.get_by_role("button", name="Déposer le projet", exact=True).click()
    expect(second.locator("#international-observations")).to_contain_text("filed", timeout=60000)
    second.get_by_role("button", name="Score transversal global", exact=True).click()
    expect(second.locator("#international-ranking")).to_contain_text("Global, postes exécutifs", timeout=60000)
    # Real responsive layout and session boundary.
    assert first.evaluate("document.documentElement.scrollWidth <= window.innerWidth + 1")
    second.locator("#logout").click()
    expect(second.locator("#auth")).to_be_visible()
    expect(second.locator("#international-dashboard")).to_be_hidden()
    expect(second.locator("#international-observations")).to_be_empty()
    assert not errors, errors
    browser.close()
print("PASS WP133 real browser: registration, career, shared FR/DE, diplomacy, budget, combined rankings, mobile, logout")
