# Izdaja nove različice

Push oznake (tag) `vX.Y.Z` na GitHub = posodobitev se ponudi **vsem** stranem v ~1 uri. Zato je push zadnji korak.

## 1. Priprava (lokalno)
1. Spremembe so commitane na `main`, mapa je čista (`git status` brez sprememb).
2. Različica je povišana na **dveh** mestih v glavni datoteki: `Version:` in `SPLET99_…_VERSION`.
3. `tools/release.sh X.Y.Z` — preveri različico in PHP sintakso, zapiše `manifest.json`, naredi oznako
   in zgradi zip **iz oznake** (`git archive`) ter ga preveri proti manifestu. Nič ne pusha.
   Zip se nikoli ne gradi iz delovne mape.

## 2. dev.splet99.si
Namesti zip (Vtičniki → Dodaj → Naloži → »Zamenjaj trenutno«) in preveri:
- [ ] wp-admin se naloži, na Vtičnikih ni rdečega obvestila Splet99
- [ ] prva stran vrne 200 (tudi z izpraznjenim WP Rocket predpomnilnikom)
- [ ] `\Splet99\Woo\integrity_report()` vrne `ok => true` (ali `tools/audit-all.sh`)
- [ ] `debug.log` brez novih napak
- [ ] nova funkcija deluje

## 3. Kanarčki (2–3 strani, ena WooCommerce)
Isti zip, isti seznam. Počakaj vsaj nekaj ur (en dan, če je sprememba večja).

## 4. Vsi
`git push origin main vX.Y.Z` — strani se posodobijo same. Naslednji dan zaženi `tools/audit-all.sh`.

## Nikoli
- ne kopiraj posameznih datotek vtičnika na strani (ne ročno ne prek Novamire): vedno cel zip
- ne kopiraj nameščene mape z ene strani na drugo
- ne gradi zipa iz delovne mape
