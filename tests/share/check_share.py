"""Deljenje rezultata kviza preko HTTP-a (lokalno ili produkcija).  python3 -I tests/share/check_share.py BASE_URL

Uzima prvi kviz iz sitemap-a, broj pitanja iz REST-a, pa proverava <head> i traku sa i bez ?rezultat=.
Brojač deljenja ne dira; jedino nacrta karticu za jedan rezultat (kao prvi posetilac), pa sme na produkciju.
"""
import re, sys, json, html, urllib.request, urllib.error

BASE = sys.argv[1].rstrip('/')
UA = {'User-Agent': 'Mozilla/5.0 (compatible; ygv-share-check)'}
fails = 0


def get(url):
    req = urllib.request.Request(url, headers=UA)
    try:
        with urllib.request.urlopen(req, timeout=60) as r:
            return r.status, r.read(), r.headers.get('Content-Type', '')
    except urllib.error.HTTPError as e:
        return e.code, e.read(), e.headers.get('Content-Type', '')


def text(url):
    st, body, _ = get(url)
    return st, body.decode('utf-8', 'replace')


def ok(name, cond, detail=''):
    global fails
    if cond:
        print(f'PASS  {name}')
    else:
        fails += 1
        print(f'FAIL  {name}  {detail}')


def meta(body, attr, key):
    m = re.search(r'<meta\s+%s=["\']%s["\']\s+content=["\']([^"\']*)["\']' % (attr, re.escape(key)), body)
    return html.unescape(m.group(1)) if m else None


def canonical(body):
    m = re.search(r'<link\s+rel=["\']canonical["\']\s+href=["\']([^"\']+)["\']', body)
    return m.group(1) if m else None


st, sm = text(f'{BASE}/wp-sitemap-posts-quiz-1.xml')
locs = re.findall(r'<loc>([^<]+)</loc>', sm)
ok('sitemap kvizova', st == 200 and bool(locs), f'status {st}')
if not locs:
    sys.exit(1)
quiz = locs[0]

st, plain = text(quiz)
ok('stranica kviza 200', st == 200, f'status {st}')
m = re.search(r'class="ygv-landing-cta ygv-quiz-start-btn"\s+data-quiz-id="(\d+)"', plain)
ok('id kviza na stranici', bool(m))
qid = m.group(1) if m else '0'

st, api_raw = text(f'{BASE}/wp-json/yugovote/v1/quiz/{qid}')
api = json.loads(api_raw) if st == 200 else {}
total = len(api.get('questions') or [])
ok('API: pitanja', total > 0, f'status {st}')
ok('API: permalink = stranica kviza', api.get('permalink') == quiz, f"{api.get('permalink')} != {quiz}")

score = max(0, total - 2)
share = f'{quiz}?rezultat={score}-{total}'

# ---------- obična stranica: bez izmena ----------
ok('bez parametra: og:url = stranica', meta(plain, 'property', 'og:url') == quiz)
ok('bez parametra: nema trake', 'ygv-landing-challenge' not in plain)
ok('bez parametra: slika nije kartica', '/ygv-share/' not in (meta(plain, 'property', 'og:image') or ''))

# ---------- link sa rezultatom ----------
st, body = text(share)
ok('link sa rezultatom 200', st == 200, f'status {st}')
og_title = meta(body, 'property', 'og:title') or ''
ok('og:title sa rezultatom', og_title.startswith(f'Moj rezultat: {score}/{total} na kvizu „'), og_title)
ok('og:url = link sa rezultatom', meta(body, 'property', 'og:url') == share, meta(body, 'property', 'og:url'))
ok('canonical = čista stranica', canonical(body) == quiz, canonical(body))
img = meta(body, 'property', 'og:image') or ''
ok('og:image = kartica', bool(re.search(rf'/ygv-share/quiz-{qid}-{score}-{total}-[a-f0-9]{{10}}\.jpg$', img)), img)
ok('twitter:image = kartica', meta(body, 'name', 'twitter:image') == img)
ok('og:image ista šema kao sajt (bez 301 na https)', img.startswith(BASE.split('://')[0] + '://'), img)
ok('og:image dimenzije', (meta(body, 'property', 'og:image:width'), meta(body, 'property', 'og:image:height')) == ('1200', '630'))
ok('traka izazova', f'Izazov: <strong>{score}/{total}</strong>' in body)
ok('nema noindex (canonical je dovoljan)', 'noindex' not in (meta(body, 'name', 'robots') or ''))

st, jpg, ctype = get(img) if img else (0, b'', '')
ok('kartica se otvara (JPEG)', st == 200 and jpg[:3] == b'\xff\xd8\xff' and 'image/jpeg' in ctype, f'status {st} {ctype}')
ok('kartica nije prazna', len(jpg) > 15000, f'{len(jpg)} B')

# ---------- neispravni parametri → obična stranica ----------
for bad in [f'{total + 1}-{total}', f'{score}-{total + 5}', 'abc', '1-0']:
    st, b = text(f'{quiz}?rezultat={bad}')
    ok(f'neispravno {bad}: obična stranica', st == 200 and meta(b, 'property', 'og:url') == quiz and 'ygv-landing-challenge' not in b)

print(f'\n{fails} FAIL' if fails else '\nSVE PASS')
sys.exit(1 if fails else 0)
