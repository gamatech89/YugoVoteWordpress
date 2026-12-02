#!/usr/bin/env python3
"""Arhive (2.12.) preko HTTP-a. Bezbedno i za produkciju (samo GET).
   python3 -I tests/archives/check_archives.py http://yugovote.local:8080
   python3 -I tests/archives/check_archives.py https://yugovote.com
"""
import html, re, sys, urllib.request

BASE = (sys.argv[1] if len(sys.argv) > 1 else 'http://yugovote.local:8080').rstrip('/')
fails = 0

def ok(name, cond, extra=''):
    global fails
    print(('PASS  ' if cond else 'FAIL  ') + name + ('' if cond else f'\n      {extra}'))
    if not cond:
        fails += 1

def get(url):
    req = urllib.request.Request(url, headers={'User-Agent': 'ygv-archives-check'})
    try:
        with urllib.request.urlopen(req, timeout=60) as r:
            return r.status, r.read().decode('utf-8', 'replace')
    except urllib.error.HTTPError as e:
        return e.code, ''

def h1s(b):
    return [html.unescape(re.sub(r'<[^>]+>', '', m)).strip() for m in re.findall(r'<h1[^>]*>(.*?)</h1>', b, re.S)]

def canonical(b):
    return re.findall(r'<link[^>]+rel=["\']canonical["\'][^>]*href=["\']([^"\']+)', b)

def first_term(tax):
    st, b = get(f'{BASE}/wp-sitemap-taxonomies-{tax}-1.xml')
    m = re.search(r'<loc>([^<]+)</loc>', b)
    return m.group(1) if m else ''

pages = [
    ('liste', BASE + '/liste/', 'ygv-child-list-card', 24, 'Sve rang liste za glasanje'),
    ('vip', BASE + '/vip-osobe/', 'ygv-vip-card', 1, 'VIP liste poznatih ličnosti'),
    ('kategorija kvizova', first_term('quiz_category'), 'ygv-quiz-card', 1, None),
    ('kategorija stavki', BASE + '/voting-item-category/pesme/', 'ygv-item-card', 36, 'Pesme'),
]

for name, url, card, min_cards, title in pages:
    if not url:
        ok(f'{name}: URL', False, 'nema u sitemap-u'); continue
    st, b = get(url)
    ok(f'{name}: HTTP 200', st == 200, f'{st} {url}')
    hs = h1s(b)
    ok(f'{name}: tačno jedan H1', len(hs) == 1, str(hs))
    if title:
        ok(f'{name}: H1 „{title}“', hs[:1] == [title], str(hs))
    n = len(re.findall(r'class="[^"]*\b' + card + r'\b(?!__)', b))
    ok(f'{name}: kartice ({card}) ≥ {min_cards}', n >= min_cards, str(n))
    ok(f'{name}: novi hero', 'ygv-arch-hero' in b)
    ok(f'{name}: archives.css', '/css/archives.css' in b)
    ok(f'{name}: nema sirove Hello arhive', 'class="page-header"' not in b and 'entry-title' not in b)
    ok(f'{name}: canonical bez parametara', len(canonical(b)) == 1 and '?' not in canonical(b)[0], str(canonical(b)))

# straničenje i redosled
st, b = get(BASE + '/liste/page/2/')
ok('liste strana 2: HTTP 200', st == 200, str(st))
ok('liste strana 2: canonical na samu sebe', any('/liste/page/2/' in c for c in canonical(b)), str(canonical(b)))
ok('liste strana 2: H1 isti', h1s(b) == ['Sve rang liste za glasanje'], str(h1s(b)))

def titles(b, cls):
    return re.findall(r'class="' + cls + r'">([^<]+)<', b)

st, pop = get(BASE + '/liste/')
st2, new = get(BASE + '/liste/?redosled=najnovije')
tp, tn = titles(pop, 'ygv-child-list-card__title'), titles(new, 'ygv-child-list-card__title')
ok('liste: „Najnovije“ menja redosled', st2 == 200 and tp and tn and tp != tn, f'{tp[:3]} / {tn[:3]}')
ok('liste: link „Najnovije“ je nofollow', bool(re.search(r'href="[^"]*redosled=najnovije"[^>]*rel="nofollow"', pop)))
votes = [int(v.replace('.', '')) for v in re.findall(r'ygv-child-list-card__votes"><strong>([\d.]+)</strong>', pop)]
ok('liste: najpopularnije prve (glasovi opadaju)', votes == sorted(votes, reverse=True) and len(votes) >= 24, str(votes[:6]))

st, items = get(BASE + '/voting-item-category/pesme/')
iv = [int(v.replace('.', '')) for v in re.findall(r'ygv-item-card__meta"><strong>([\d.]+)</strong>', items)]
ok('stavke: najviše glasova prve', iv == sorted(iv, reverse=True) and len(iv) >= 2, str(iv[:6]))
st, abc = get(BASE + '/voting-item-category/pesme/?redosled=abeceda')
ok('stavke: po abecedi bez rangova', st == 200 and 'ygv-item-card__rank' not in abc)

st, _ = get(BASE + '/liste/page/9999/')
ok('liste: nepostojeća strana = 404', st == 404, str(st))

print('\nSVE PASS' if not fails else f'\n{fails} FAIL')
sys.exit(1 if fails else 0)
