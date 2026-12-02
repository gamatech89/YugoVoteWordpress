# Deljenje rezultata kviza + sitnice dvoboja i debug-a

Datum: 2026-12-02. Korisnik je izabrao varijantu A („link sa karticom rezultata“) i rekao „radi kako misliš da je najbolje“, pa su sve odluke ispod Claude-ove, osim izbora varijante.

## Zašto

Igrač posle kviza nema kako da podeli rezultat. Svako deljenje je besplatna reklama u Viber/WhatsApp/Messenger grupama, a sajt upravo dobio IG/TikTok/YouTube naloge. Cilj: više posetilaca preko deljenja, bez promene SEO-a.

## Šta korisnik vidi

1. Na ekranu rezultata (prozor kviza, `js/quizzes/main.js`) glavno dugme postaje **„Podeli rezultat“**, a „Pokušaj ponovo“ je sporedno.
   - Telefon: otvara meni za deljenje (Web Share API).
   - Računar (nema Web Share): ispod dugmeta se otvara red „Kopiraj link · WhatsApp · Facebook“.
   - Tekst: `Moj rezultat: 8/10 na kvizu „Naslov“. Možeš li bolje?` (za 10/10: „Možeš li i ti?“). Bez roda („osvojio/la“).
2. Link je stranica kviza sa parametrom: `/quiz/<slug>/?rezultat=8-10`.
3. Pregled linka u četu je generisana slika 1200×630 u stilu `og-default.jpg`: krem pozadina, traka u 4 boje logoa, levo slika kviza, desno logo, „MOJ REZULTAT“, veliki **8/10**, naslov kviza, koral dugme „Možeš li bolje?“. Bitan sadržaj (8/10) je i u kvadratnom isečku iz sredine (Viber/WhatsApp sličice).
4. Ko otvori link vidi običnu stranicu kviza i iznad dugmeta traku „Izazov: 8/10. Možeš li bolje?“.

## Kako (odluke)

- **Validacija parametra:** `^\d{1,2}-\d{1,2}$`, ukupno mora biti tačno broj pitanja koji kviz zaista daje (`min(_num_questions, broj izabranih pitanja)`, isti podrazumevani broj kao API = 3), poen 0..ukupno. Sve ostalo → obična stranica, bez trake i bez posebne slike. Tako po kvizu postoji najviše ukupno+1 slika (danas 152 kviza × 11).
- **Slika:** PHP GD + FreeType (proveren na produkciji: `imagettftext`, webp). Crta se jednom, pri prvom prikazu stranice sa parametrom, u `uploads/ygv-share/quiz-<id>-<poen>-<ukupno>-<heš>.jpg`. Heš = verzija dizajna + naslov + boja + slika kviza, pa promena naslova ili slike pravi novu karticu. Stare verzije iste kombinacije brišu se tek posle 8 dana (duže od javnog keša od 7 dana: keširana stranica još može da pokazuje na staru karticu, npr. posle promene boje kategorije). Crtanje na 2× pa smanjenje (glatke ivice). Ako crtanje ne uspe → slika kviza, tekstovi i dalje sa rezultatom.
- **Fontovi:** statični Oswald Bold i Medium izvučeni iz varijabilnog Oswalda (OFL, licenca uz fajlove) u `assets/fonts/`. Chendolle nema dijakritiku, Jockey One nije u repou.
- **SEO:** canonical ostaje čista stranica kviza (core). `og:url` je link sa rezultatom (Facebook inače čita og:url i povukao bi običnu sliku). `og:title`/`og:description`/`og:image`/`twitter:*` opisuju rezultat. Bez noindex-a (canonical je dovoljan). Za stranicu bez parametra izlaz se ne menja.
- **Keš:** LiteSpeed čuva svaku varijantu URL-a posebno (`rezultat` nije u drop_qs listi, provereno na produkciji).
- **Brojač:** `POST /wp-json/yugovote/v1/quiz/<id>/share` uvećava `_ygv_share_count`; kolona „Deljenja“ u admin listi kvizova. Bez prijave (gosti), zloupotreba samo naduvava broj.
- **API kviza** dobija `permalink` (prozor kviza se otvara i sa početne i arhive, pa link mora biti stranica kviza, ne trenutna). Ukupno šalje JS (broj odigranih pitanja), a server ga proverava.

## Sitnice (iz 24.11.)

1. **Dvoboji, UNIQUE (showdown_id, user_id):** šema v3. Pre dodavanja ključa brišu se duplikati prijavljenih (zadržava se najstariji red; na produkciji 0 duplikata od 210 redova). `save_session` grešku duplikata vraća kao „već odigrano“. Gosti (user_id NULL) nisu obuhvaćeni, MySQL dozvoljava više NULL-ova.
2. **Kolačić gosta:** briše se posle prijave (kad se glasovi prebace na nalog) i pri odjavi. `js/showdown.js` ga ne pravi za prijavljene (`body.logged-in`).
3. **Arena bez JS-a:** `.sd-page.is-checking` je sakriven dok JS ne odgovori. Bez JS-a (`<noscript>`) odmah poruka umesto prazne arene; ako se JS ne učita/pukne, posle 10 s CSS sam pokaže naslov i poruku „Dvoboj se nije učitao…“. Arena se bez JS-a ne može igrati, pa se ne pokazuje prazna.
4. **Debug na produkciji:** `WP_DEBUG` i `WP_DEBUG_LOG` na `false` u `wp-config.php` (rezervna kopija pre izmene). Radi se tek uz puštanje.

## Nije u ovom krugu

- Slika za IG/TikTok story (varijanta C) — kasnije.
- Deljenje rezultata dvoboja i lista.
- UNIQUE za goste (traži NULL umesto '' u guest_token).

## Provere

- `tests/share/test-share.php` (u kontejneru): validacija parametra, ukupno, URL, slika nastaje i ima 1200×630, heš se menja sa naslovom, kontekst/glava stranice sa i bez parametra, traka, brojač, API polja.
- `tests/guest/test-showdown.php` + novi test za šemu v3, kolačić i fallback arene.
- Postojeći `tests/seo/*` i `check_head.py` moraju i dalje da prolaze (stranica bez parametra nepromenjena).
- Ručno: pregled kartica za nekoliko kvizova (svetla/tamna boja kategorije, dug naslov, bez slike).

## Puštanje na produkciju (tek uz izričito „pusti na produkciju“)

1. Rezervne kopije na serveru:
   - tabela dvoboja u JSON: `wp eval` → `~/backups/showdown-sessions-pre-v3-<datum>.json` (`wp db export` tamo ne radi);
   - `cp wp-config.php ~/backups/wp-config-pre-debug-off-<datum>.php`.
2. Merge `kviz-deljenje` u main, push, `bash scripts/deploy-theme.sh`.
3. Prvi zahtev pokreće šemu v3: proveriti `yuv_showdown_db_version` = 3, indeks `uniq_showdown_user` i isti broj redova kao pre.
4. `wp-config.php`: `WP_DEBUG` i `WP_DEBUG_LOG` na `false`.
5. `wp litespeed-purge all`.
6. Provere: `python3 -I tests/share/check_share.py https://yugovote.com`, `bash tests/seo/check-head.sh https://yugovote.com`, `bash tests/guest/check-guest-ajax.sh https://yugovote.com`.
7. Ručno: link sa rezultatom u Facebook Sharing Debugger-u i u Viber/WhatsApp poruci sebi.

Lokalno: `check-head.sh` ima 3 FAIL-a za futer (stari @yugo_vote, nema TikTok/YouTube) jer je futer menjan direktno u produkcijskoj bazi 26.11. — nije vezano za ovu izmenu.
