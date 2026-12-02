# Arhive, igranje, deljenje liste, brzina — 2.12.2026

Grana `arhive-igranje`. Korisnik: „okej radi sve i push na live“ (svih 6 predloga + produkcija).

## Zašto
Posle deljenja rezultata kviza (2.12., ujutru): više igranja po poseti, više dolazaka preko deljenja,
sređene „sirove“ Hello arhive (SEO etapa 3) i brži sajt.

## Šta je urađeno
1. **Brojač igranja kviza** — `_ygv_play_count` (/start), `_ygv_finish_count` (/submit), atomski `meta_value+1`
   (`inc/helpers/post-counters.php`). Admin: kolone „Odigrano“, „Do kraja (N %)“, „Deljenja“, sortiranje
   preko LEFT JOIN-a (ne `meta_query` OR/NOT EXISTS — pogrešan redosled za postove bez ključa).
2. **„Sledeći kviz“** na ekranu rezultata — API vraća `next` (ista kategorija prvo, pa ostatak sajta;
   gostima prvo kvizovi bez naloga, pa najigraniji). JS preskače kvizove odigrane u ovoj poseti
   (sessionStorage), prikazuje 3; klik pokreće kviz bez napuštanja stranice.
3. **Arhive** `/liste/`, `/vip-osobe/`, kategorije kvizova i stavki: hero, čipovi kategorija, redosled
   (`?redosled=`, nofollow, canonical čist), straničenje (24/36), 404 za nepostojeću stranu.
4. **Deljenje liste „Moj broj 1“** — `?glas=<stavka>` (mora biti na listi): kartica 1200×630 (isti crtač
   i keš kao kviz, izgled „pick“), naslov/opis/og:url za taj izbor, traka „Izazov“ na stranici,
   dugmad u heroju i panelu „Moji glasovi“, brojač `POST /yugovote/v1/list/<id>/share`.
   Odstupanje od predloga: kartica prikazuje posetiočev broj 1, ne trenutni top 3 — lični izazov se
   više deli, a top 3 se menja posle svakog glasa (keš kartica bi zastarevao).
5. **Poziv gostu za nalog** — posle 3. glasa u poseti, 3,8 s posle poruke „Glas zabeležen“,
   najviše jednom nedeljno (localStorage), nikad prijavljenima.
6. **Brzina** (`inc/perf.php`): CSS u `<head>` (CLS zaglavlja), uske tranzicije umesto `all` na
   ~1.000 dugmića liste (TBT), lazy slike i `medium_large` za male kartice (1. slajd heroja ostaje eager,
   bez `fetchpriority` — Elementor ga duplira), loader do DOMContentLoaded, bez Google Fonts
   (Inter/Jockey One već lokalno preko Elementora), Remix ikonice bez blokiranja.
7. **Sadržaj** (`scripts/content/fix-2026-12-02.php`, probni rad + rezervna kopija): Tvrđava sa
   Andrićeve liste (sa njenih 15 glasova), „Blaže Koneski“, „Roman o Londonu“; slugovi ostaju.

## Namerno nije rađeno
- Luis/„pobedio je i na Evroviziji. Jeste.“ (lista 35773) — uredničko zezanje; menja se samo uz odluku vlasnika.
- LiteSpeed optimizacije (lazy, min CSS/JS) — podešavanje plugina je odluka vlasnika.
- Search Console — treba Google nalog vlasnika (sitemap: `/wp-sitemap.xml`).

## Testovi
`tests/stats/test-quiz-stats.php`, `tests/archives/test-archives.php`, `tests/archives/check_archives.py`,
`tests/share/test-list-share.php`, plus postojeći SEO/gost/share testovi.
