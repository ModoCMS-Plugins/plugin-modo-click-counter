# Modo Click Counter

[Polska wersja](README.md)

**Click tracking for Modo CMS 3.x**: tracks links, buttons and any element with
`data-modo-click`. Statistics stay local — no GA, no external scripts and no CDN.

Repository: [ModoCMS-Plugins/plugin-modo-click-counter](https://github.com/ModoCMS-Plugins/plugin-modo-click-counter)

☕ Support: [ko-fi.com/multicolorplugins](https://ko-fi.com/multicolorplugins)

---

## 1. Installation

1. Download the repository (**Code → Download ZIP**) or clone it.
2. Copy the **contents** of the archive into `plugins/modo-click-counter/`:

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

3. In the admin open **Plugins → Plugins** and enable **Modo Click Counter**.
4. Open **Plugins → Modo Click Counter** and add your first link.
5. Clear the page cache (Admin → Cache) if caching is enabled.

Requirements: PHP 8.0+, Modo CMS 3.0+, SQLite 3.

---

## 2. Features

- `[modo_click]` shortcode for links,
- `[modo_click_count]` to display a click count,
- track any element with `data-modo-click="key"`,
- statistics: total, 7 days, 30 days, last click,
- link admin with edit, reset and delete,
- CSV export,
- per-IP click limit,
- event retention,
- no raw IPs — only an HMAC,
- works with the page cache (POST),
- PL/EN, no CDN and no Composer.

---

## 3. Shortcode

```text
[modo_click id="promo" url="https://example.com" text="See the offer"]
[modo_click id="promo" text="Click"]
[modo_click_count id="promo"]
```

Attributes: `id`/`key`, `url`, `text`, `label`, `target`, `rel`, `class`.

---

## 4. Any element

```html
<a href="https://example.com" data-modo-click="promo">Click</a>
<button data-modo-click="signup">Sign up</button>
```

The tracker is loaded on every frontend page, so it also works for links added
in a theme or another plugin. The click is reported, never blocked.

---

## 5. Template functions

```php
<?php echo modo_click_url('https://example.com', 'promo', 'See it'); ?>
<?php echo modo_click_count('promo'); ?>
```

---

## 6. Data and privacy

```text
modo_click_links
modo_click_events
```

We store the link key, label, URL, source page, IP hash and a truncated
User-Agent. No raw IP is stored. Event retention is configurable in the admin.

---

## 7. Cache and limits

- tracking uses POST, so it bypasses the full-page cache,
- the per-IP click limit is configured in the admin,
- the tracker uses `navigator.sendBeacon` or `fetch(..., {keepalive})`,
- navigation is never blocked.

---

## 8. Security

- CSRF in the admin,
- prepared statements,
- escaped output,
- key and URL validation,
- HMAC for IPs,
- no open redirect — links point to configured addresses.

---

## 9. Known limitations

- some privacy extensions may block `sendBeacon`,
- clicks are counted without deduplication (analytics, not voting),
- no charts — the admin shows numbers and CSV,
- on very busy sites consider retention and archiving.

---

## Credits

- **GS Click Counter** — **risingisland**, [repo](https://github.com/GetSimpleCMS-CE-plugins/plugin-Click_Counter). Functional inspiration only; the Modo CMS implementation was written independently and does not copy the original code.

## 10. License

MIT — see [LICENSE](LICENSE).
