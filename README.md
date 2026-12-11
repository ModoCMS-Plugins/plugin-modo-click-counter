# Modo Click Counter

[English version](README.en.md)

**Licznik kliknięć dla Modo CMS 3.x**: śledzi linki, przyciski i dowolne
elementy z `data-modo-click`. Statystyki są lokalne — bez GA, bez zewnętrznych
skryptów i bez CDN.

Repozytorium: [ModoCMS-Plugins/plugin-modo-click-counter](https://github.com/ModoCMS-Plugins/plugin-modo-click-counter)

☕ Wsparcie: [ko-fi.com/multicolorplugins](https://ko-fi.com/multicolorplugins)

---

## 1. Instalacja

1. Pobierz repozytorium (**Code → Download ZIP**) albo sklonuj je.
2. Skopiuj **zawartość** archiwum do `plugins/modo-click-counter/`:

   ```text
   plugins/
   └── modo-click-counter/
       ├── modo-click-counter.php
       ├── plugin.json
       ├── assets/
       │   ├── admin.css
       │   ├── admin.js
       │   ├── click-counter.js
       │   └── lang/
       │       ├── pl.php
       │       └── en.php
       ├── README.md
       ├── README.en.md
       ├── CHANGELOG.md
       └── LICENSE
   ```

3. W panelu otwórz **Wtyczki → Wtyczki** i włącz **Modo Click Counter**.
4. Otwórz **Wtyczki → Modo Click Counter** i dodaj pierwszy link.
5. Wyczyść cache stron (Panel → Cache), jeśli jest włączony.

Wymagania: PHP 8.0+, Modo CMS 3.0+, SQLite 3.

---

## 2. Funkcje

- shortcode `[modo_click]` dla linków,
- `[modo_click_count]` do pokazania liczby kliknięć,
- śledzenie dowolnego elementu przez `data-modo-click="klucz"`,
- statystyki: razem, 7 dni, 30 dni, ostatnie kliknięcie,
- panel linków z edycją, resetem i usuwaniem,
- eksport CSV,
- limit kliknięć na IP,
- retencja zdarzeń,
- brak surowych IP — tylko HMAC,
- tracker działa z cache stron (POST),
- PL/EN, zero CDN i Composera.

---

## 3. Shortcode

```text
[modo_click id="promo" url="https://example.com" text="Zobacz ofertę"]
[modo_click id="promo" text="Kliknij"]
[modo_click_count id="promo"]
```

Atrybuty: `id`/`key`, `url`, `text`, `label`, `target`, `rel`, `class`.

---

## 4. Dowolny element

```html
<a href="https://example.com" data-modo-click="promo">Kliknij</a>
<button data-modo-click="signup">Zapisz się</button>
```

Tracker jest ładowany na każdej stronie frontendu, więc działa też dla linków
dodanych w motywie lub innym pluginie. Kliknięcie nie jest blokowane — tylko
raportowane.

---

## 5. Funkcje motywu

```php
<?php echo modo_click_url('https://example.com', 'promo', 'Zobacz'); ?>
<?php echo modo_click_count('promo'); ?>
```

---

## 6. Dane i prywatność

```text
modo_click_links
modo_click_events
```

Zapisujemy klucz linku, etykietę, URL, stronę źródłową, hash IP i User-Agent
(przycięty). Nie zapisujemy surowego IP. Retencję zdarzeń ustawiasz w panelu.

---

## 7. Cache i limit

- śledzenie używa POST, więc omija pełnostronicowy cache,
- limit kliknięć na IP jest konfigurowany w panelu,
- tracker korzysta z `navigator.sendBeacon` lub `fetch(..., {keepalive})`,
- nie blokuje nawigacji.

---

## 8. Bezpieczeństwo

- CSRF w panelu,
- prepared statements,
- escaping,
- walidacja klucza i URL,
- HMAC dla IP,
- brak otwartego redirectu — linki prowadzą do zdefiniowanych adresów.

---

## 9. Znane ograniczenia

- `sendBeacon` może zostać pominięty przez część blokujących rozszerzeń,
- kliknięcia są liczone bez deduplikacji (to statystyka, nie głosowanie),
- brak wykresów — panel pokazuje liczby i CSV,
- przy bardzo dużym ruchu warto zwiększyć retencję/archiwizację.

---

## Inspiracja

- **GS Click Counter** — **risingisland**, [repo](https://github.com/GetSimpleCMS-CE-plugins/plugin-Click_Counter). Inspiracja funkcjonalna; implementacja dla Modo CMS została napisana od zera i nie kopiuje kodu oryginału.

## 10. Licencja

MIT — szczegóły w pliku [LICENSE](LICENSE).
