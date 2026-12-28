#!/usr/bin/env python3
"""Runs every plugin version through every configuration and prints one table."""
import html, http.cookiejar, json, pathlib, re, subprocess, urllib.parse, urllib.request

HERE = pathlib.Path(__file__).resolve().parent
SITE = "http://localhost:8097"
VISITS = 5
OLD_URL = "https://api.realreviewsbyrp.com/6wlgncta5/OtherClient"
# version folder -> commit it is exported from (None: the working tree)
VERSIONS = {"rr-4.1": "73aabea", "rr-4.9": "571372a", "rr-5.0": "27624ec", "rr-current": "origin/master", "rr-fixed": None}
# scenario -> (options saved in WordPress, probe mode)
SCENARIOS = {
    "configured (control)": ({"real_reviews_company_id": "Com0000demo"}, ""),
    "left by 3.6: only api_url": ({"real_reviews_api_url": OLD_URL}, ""),
    "nothing saved": ({}, ""),
    "company saved empty": ({"real_reviews_company_id": ""}, ""),
    "company does not exist": ({"real_reviews_company_id": "NoExiste999"}, ""),
    "configured, API down": ({"real_reviews_company_id": "Com0000demo"}, "api-down"),
    "configured, cannot store": ({"real_reviews_company_id": "Com0000demo"}, "no-store"),
}

def sh(*cmd):
    done = subprocess.run(cmd, cwd=HERE, capture_output=True, text=True)
    if done.returncode: raise SystemExit(f"{' '.join(cmd)}\n{done.stdout}{done.stderr}")
    return done.stdout

def wp(*args): return sh("docker", "compose", "exec", "-T", "cli", "wp", *args)
def web(script): return sh("docker", "compose", "exec", "-T", "wordpress", "sh", "-c", script)

def requests_log():
    return web("cat /tmp/rr-probe.log 2>/dev/null; rm -f /tmp/rr-probe.log").split()

browser = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

def get(path, opener=urllib.request): 
    fetch = opener.urlopen if opener is urllib.request else opener.open
    return fetch(SITE + path, timeout=60).read().decode()

def login():
    get("/wp-login.php", browser)
    data = urllib.parse.urlencode({"log": "admin", "pwd": "admin", "testcookie": 1}).encode()
    browser.open(SITE + "/wp-login.php", data, timeout=60).read()

def seo_block(page):
    for block in re.findall(r'<script type="application/ld\+json">(.*?)</script>', page, re.S):
        if '"LocalBusiness"' in block:
            data = json.loads(block)
            return f'"{data["name"]}", {len(data["review"])} reviews'
    return "none"

def visible(page):
    found = re.search(r"<p>((?:Error:|No reviews|No valid)[^<]*)</p>", page)
    return html.unescape(found[1]) if found else ("reviews" if "rr_grid_" in page else "?")

def admin_view(slug):
    page = get(f"/wp-admin/admin.php?page={slug}", browser)
    field = re.search(r'name="real_reviews_company_id"\s+value="([^"]*)"', page)
    get("/wp-admin/index.php", browser)  # a cache that does not last is seen from the third page on
    # Settings screen, and the WordPress desktop, where an administrator would see a notice
    both = page + get("/wp-admin/index.php", browser)
    warns = re.findall(r'<div[^>]*class="[^"]*(?:notice-(?:error|warning)|rr-flash|rr-warn)[^"]*"[^>]*>(.*?)</div>', both, re.S)
    texts = [re.sub(r"<[^>]+>|\s+", " ", w).strip()[:80] for w in warns]
    # WordPress core has its own notices: keep the ones about this plugin
    return (field[1] if field else "?"), [t for t in texts if re.search(r"review|company|reseña|empresa", t, re.I)]

def run():
    pages = {p["post_name"]: p["ID"] for p in json.loads(wp("post", "list", "--post_type=page", "--fields=ID,post_name", "--format=json"))}
    login()
    rows = []
    for version in VERSIONS:
        wp("plugin", "deactivate", "--all")
        wp("plugin", "activate", version)
        for scenario, (options, mode) in SCENARIOS.items():
            wp("eval", "foreach (['real_reviews_company_id','real_reviews_api_url','rr_probe_mode','rr_cache_check'] as $o) delete_option($o);"
               "global $wpdb; $wpdb->query(\"DELETE FROM $wpdb->options WHERE option_name LIKE '%transient%'\");"
               f"foreach (json_decode('{json.dumps(options)}', true) as $k => $v) update_option($k, $v);"
               f"if ('{mode}') update_option('rr_probe_mode', '{mode}');")
            requests_log()
            plain = [get(f"/?page_id={pages['plain']}") for _ in range(VISITS)][-1]
            sent = requests_log()
            grid = get(f"/?page_id={pages['grid']}")
            field, warnings = admin_view("real-reviews-settings")
            rows.append({"version": version, "scenario": scenario, "requests": len(sent), "asked": sorted(set(sent)),
                         "seo": seo_block(plain), "grid": visible(grid), "field": field, "warnings": warnings})
            r = rows[-1]
            print(f"{version:11} {scenario:27} req {r['requests']}/{VISITS} {','.join(r['asked']):24} seo: {r['seo']:28} grid: {r['grid'][:48]:48} panel: {field!r} warn: {warnings}")
    (HERE / "evidence").mkdir(exist_ok=True)
    (HERE / "evidence" / "results.json").write_text(json.dumps(rows, indent=1, ensure_ascii=False))

def setup():
    for version, commit in VERSIONS.items():
        target = HERE / "versions" / version
        target.mkdir(parents=True, exist_ok=True)
        pack = ["git", "archive", commit] if commit else ["tar", "-c"]
        archive = subprocess.run([*pack, "real-reviews-suite.php", "includes", "assets"], cwd=HERE.parents[2], capture_output=True, check=True)
        subprocess.run(["tar", "-x", "-C", str(target)], input=archive.stdout, check=True)
    sh("docker", "compose", "up", "-d", "--wait")
    for _ in range(30):
        if subprocess.run(["docker", "compose", "exec", "-T", "cli", "test", "-f", "wp-config.php"], cwd=HERE, capture_output=True).returncode == 0: break
        subprocess.run(["sleep", "1"])
    wp("core", "install", f"--url={SITE}", "--title=Test Business", "--admin_user=admin", "--admin_password=admin", "--admin_email=admin@example.test", "--skip-email")
    if not json.loads(wp("post", "list", "--post_type=page", "--name=grid", "--format=json")):
        wp("post", "create", "--post_type=page", "--post_status=publish", "--post_title=Plain", "--post_name=plain", "--post_content=No shortcode here")
        wp("post", "create", "--post_type=page", "--post_status=publish", "--post_title=Grid", "--post_name=grid", "--post_content=[real_reviews]")

if __name__ == "__main__":
    setup()
    run()
