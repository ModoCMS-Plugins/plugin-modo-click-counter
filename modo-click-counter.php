<?php
/**
 * Plugin Name: Modo Click Counter
 * Description: Śledzenie kliknięć w linki, przyciski i elementy z data-modo-click — statystyki, limity i eksport CSV bez zewnętrznych usług.
 * Version: 1.0.0
 * Author: multicolor-rgb
 * Author URI: https://ko-fi.com/multicolorplugins
 * Plugin URI: https://github.com/ModoCMS-Plugins/plugin-modo-click-counter
 * Text Domain: modo-click-counter
 * Credits: GS Click Counter by risingisland (functional inspiration).
 *
 * @package ModoClickCounter
 */

declare(strict_types=1);

if (!defined('MODO_CLICK_VERSION')) {
    define('MODO_CLICK_VERSION', '1.0.0');
    define('MODO_CLICK_ID', 'modo-click-counter');
    define('MODO_CLICK_DIR', __DIR__);
}

/**
 * Translation layer.
 */
if (!class_exists('ModoClick_I18n')) {
    final class ModoClick_I18n
    {
        /** @var array<string,array<string,string>> */
        private static array $dictionaries = [];

        /** @var array<string,bool> */
        private static array $loaded = [];

        public static function locale(): string
        {
            if (defined('IN_ADMIN') && IN_ADMIN === true && class_exists('\Core\I18n')) {
                return (string) \Core\I18n::getAdminLocale();
            }
            if (class_exists('\Core\I18n')) {
                return (string) \Core\I18n::getLocale();
            }
            return 'en';
        }

        /** @return array<string,string> */
        private static function dictionary(string $locale): array
        {
            $locale = strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', $locale));
            if ($locale === '') {
                $locale = 'en';
            }
            if (isset(self::$loaded[$locale])) {
                return self::$dictionaries[$locale] ?? [];
            }

            $data = [];
            $directories = [MODO_CLICK_DIR . '/assets/lang/', MODO_CLICK_DIR . '/lang/'];
            $candidates = [$locale];
            if (strlen($locale) > 2) {
                $candidates[] = substr($locale, 0, 2);
            }
            $candidates[] = 'en';

            foreach ($candidates as $candidate) {
                foreach ($directories as $directory) {
                    $file = $directory . $candidate . '.php';
                    if (!is_file($file)) {
                        continue;
                    }
                    $tmp = include $file;
                    if (is_array($tmp)) {
                        $data += $tmp;
                    }
                    break;
                }
            }

            self::$loaded[$locale] = true;
            self::$dictionaries[$locale] = $data;
            return $data;
        }

        /** @param array<int,string|int|float> $args */
        public static function t(string $key, array $args = []): string
        {
            $dictionary = self::dictionary(self::locale());
            $value = isset($dictionary[$key]) && is_string($dictionary[$key]) && $dictionary[$key] !== ''
                ? $dictionary[$key]
                : $key;
            if ($args !== []) {
                try {
                    $value = vsprintf($value, $args);
                } catch (\Throwable $e) {
                    $value = $key;
                }
            }
            return $value;
        }

        /** @param array<int,string|int|float> $args */
        public static function e(string $key, array $args = []): void
        {
            echo htmlspecialchars(self::t($key, $args), ENT_QUOTES, 'UTF-8');
        }
    }
}

/**
 * Main controller.
 */
if (!class_exists('ModoClick')) {
    final class ModoClick
    {
        public const ID             = MODO_CLICK_ID;
        public const VERSION        = MODO_CLICK_VERSION;
        public const PREFIX         = 'mcl_';
        public const SCHEMA_VERSION = '1';
        public const LINKS          = 'modo_click_links';
        public const EVENTS         = 'modo_click_events';
        public const REPO_URL       = 'https://github.com/ModoCMS-Plugins/plugin-modo-click-counter';
        public const DONATE_URL     = 'https://ko-fi.com/multicolorplugins';

        private static bool $booted = false;

        /** @var array<string,string>|null */
        private static ?array $settingsCache = null;

        /** @var array<string,string> */
        private static array $defaults = [
            'retention'      => '365',
            'rate_limit'     => '120',
            'secret'         => '',
            'schema_version' => '0',
            'asset_version'  => '',
        ];

        public static function init(): void
        {
            if (self::$booted) {
                return;
            }
            self::$booted = true;

            self::register();

            if (defined('IN_ADMIN') && IN_ADMIN === true) {
                ModoClick_Admin::init();
            } elseif (class_exists('\Core\Hooks')) {
                \Core\Hooks::addAction('plugins_loaded', [ModoClick_Frontend::class, 'init']);
            } else {
                ModoClick_Frontend::init();
            }

            self::maybeUpgrade();
        }

        private static function register(): void
        {
            if (function_exists('register_plugin')) {
                register_plugin(
                    self::ID,
                    'Modo Click Counter',
                    self::VERSION,
                    'multicolor-rgb',
                    self::DONATE_URL,
                    self::t('Track clicks on links, buttons and elements with data-modo-click. Local statistics, limits and CSV export.'),
                    'settings',
                    'ModoClick_Admin::render'
                );
            }

            if (defined('IN_ADMIN') && IN_ADMIN === true
                && function_exists('createSideMenu')
                && class_exists('\Core\Auth')
                && \Core\Auth::can('manage_settings')) {
                createSideMenu(
                    self::ID,
                    self::t('Modo Click Counter'),
                    self::ID,
                    '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 15l6 6m-11-4.5a4.5 4.5 0 116.364-6.364A4.5 4.5 0 0110 16.5zm-4.5 0H3m4.5 4.5V18m0-12V3m-3 4.5H3"/></svg>'
                );
            }
        }

        private static function maybeUpgrade(): void
        {
            if (self::opt('asset_version') === self::VERSION) {
                return;
            }
            self::setOption('asset_version', self::VERSION);
            self::purgeCache();
        }

        /** @return array<string,string> */
        public static function settings(): array
        {
            if (self::$settingsCache !== null) {
                return self::$settingsCache;
            }
            $settings = self::$defaults;
            try {
                if (class_exists('\Core\Database')) {
                    $db = \Core\Database::getConnection();
                    $rows = $db->query("SELECT key, value FROM settings WHERE key GLOB 'mcl_*'")->fetchAll() ?: [];
                    foreach ($rows as $row) {
                        $key = (string) ($row['key'] ?? '');
                        if (str_starts_with($key, self::PREFIX)) {
                            $name = substr($key, strlen(self::PREFIX));
                            if ($name !== '') {
                                $settings[$name] = (string) ($row['value'] ?? '');
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                self::log($e, 'Modo Click Counter: settings read failed');
            }
            self::$settingsCache = $settings;
            return $settings;
        }

        public static function opt(string $key, ?string $default = null): string
        {
            $settings = self::settings();
            if (array_key_exists($key, $settings)) {
                return (string) $settings[$key];
            }
            return (string) ($default ?? self::$defaults[$key] ?? '');
        }

        public static function int(string $key, ?int $default = null): int
        {
            $fallback = $default !== null ? (string) $default : (self::$defaults[$key] ?? '0');
            return (int) self::opt($key, $fallback);
        }

        public static function setOption(string $key, string $value): void
        {
            try {
                $db = \Core\Database::getConnection();
                $stmt = $db->prepare(
                    'INSERT INTO settings (key, value) VALUES (:key, :value)
                     ON CONFLICT(key) DO UPDATE SET value = :value2'
                );
                $stmt->execute([
                    ':key'    => self::PREFIX . $key,
                    ':value'  => $value,
                    ':value2' => $value,
                ]);
                if (self::$settingsCache !== null) {
                    self::$settingsCache[$key] = $value;
                }
            } catch (\Throwable $e) {
                self::log($e, 'Modo Click Counter: settings write failed');
            }
        }

        public static function secret(): string
        {
            $secret = self::opt('secret');
            if ($secret !== '') {
                return $secret;
            }
            try {
                $secret = bin2hex(random_bytes(32));
            } catch (\Throwable $e) {
                $secret = hash('sha256', microtime(true) . (string) mt_rand());
            }
            self::setOption('secret', $secret);
            return $secret;
        }

        public static function resetSecret(): void
        {
            try {
                self::setOption('secret', bin2hex(random_bytes(32)));
            } catch (\Throwable $e) {
                self::setOption('secret', hash('sha256', microtime(true) . (string) mt_rand()));
            }
        }

        public static function endpoint(): string
        {
            $base = class_exists('\Core\Router') ? rtrim((string) \Core\Router::getSiteUrl(), '/') : '';
            return ($base !== '' ? $base : '') . '/?modo_click_track=1';
        }

        public static function normalizeKey(string $key): string
        {
            $key = strtolower(trim($key));
            $key = (string) preg_replace('/[^a-z0-9_\-]/', '-', $key);
            $key = trim($key, '-');
            return substr($key, 0, 64);
        }

        public static function sanitizeUrl(string $url): string
        {
            $url = trim(strip_tags($url));
            if ($url === '') {
                return '';
            }
            if (preg_match('#^(https?://|mailto:|tel:)#i', $url)) {
                return $url;
            }
            if ($url[0] === '/' && !str_starts_with($url, '//')) {
                return $url;
            }
            return '';
        }

        public static function assetUrl(string $file): string
        {
            $base = class_exists('\Core\Router') ? rtrim(\Core\Router::getBaseSubdirectory(), '/') : '';
            return $base . '/plugins/' . self::ID . '/assets/' . ltrim($file, '/')
                . '?v=' . rawurlencode(self::VERSION);
        }

        public static function adminUrl(string $query = ''): string
        {
            $base = class_exists('\Core\Router') ? rtrim(\Core\Router::getBaseSubdirectory(), '/') : '';
            $url = $base . '/admin/plugins.php?id=' . urlencode(self::ID);
            if ($query !== '') {
                $url .= '&' . ltrim($query, '&');
            }
            return $url;
        }

        public static function purgeCache(): void
        {
            if (class_exists('\Core\PageCache')) {
                try {
                    \Core\PageCache::purge();
                } catch (\Throwable $e) {
                    // Best effort.
                }
            }
        }

        public static function t(string $key, array $args = []): string
        {
            return ModoClick_I18n::t($key, $args);
        }

        public static function e(string $key, array $args = []): void
        {
            ModoClick_I18n::e($key, $args);
        }

        public static function log(\Throwable $e, string $context = ''): void
        {
            if (class_exists('\Core\Logger')) {
                try {
                    \Core\Logger::exception($e, $context !== '' ? $context : 'Modo Click Counter error');
                    return;
                } catch (\Throwable $ignored) {
                    // Fall through.
                }
            }
            $message = trim($context . ' ' . $e->getMessage());
            if ($message !== '') {
                error_log('[Modo Click Counter] ' . $message);
            }
        }
    }
}

/**
 * Database access.
 */
if (!class_exists('ModoClick_Repo')) {
    final class ModoClick_Repo
    {
        private static bool $schemaChecked = false;

        public static function db(): ?\PDO
        {
            try {
                return \Core\Database::getConnection();
            } catch (\Throwable $e) {
                ModoClick::log($e, 'Modo Click Counter: database connection failed');
                return null;
            }
        }

        public static function ensureTables(): void
        {
            if (self::$schemaChecked) {
                return;
            }
            self::$schemaChecked = true;
            $db = self::db();
            if (!$db) {
                return;
            }
            try {
                $db->exec("CREATE TABLE IF NOT EXISTS " . ModoClick::LINKS . " (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    link_key TEXT NOT NULL UNIQUE,
                    label TEXT,
                    url TEXT,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                )");
                $db->exec("CREATE INDEX IF NOT EXISTS idx_mcl_links_key ON " . ModoClick::LINKS . "(link_key)");

                $db->exec("CREATE TABLE IF NOT EXISTS " . ModoClick::EVENTS . " (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    link_id INTEGER NOT NULL REFERENCES " . ModoClick::LINKS . "(id) ON DELETE CASCADE,
                    page_url TEXT,
                    ip_hash TEXT,
                    ua TEXT,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                )");
                $db->exec("CREATE INDEX IF NOT EXISTS idx_mcl_events_link ON " . ModoClick::EVENTS . "(link_id, created_at)");
                $db->exec("CREATE INDEX IF NOT EXISTS idx_mcl_events_created ON " . ModoClick::EVENTS . "(created_at)");

                if (ModoClick::opt('schema_version') !== ModoClick::SCHEMA_VERSION) {
                    ModoClick::setOption('schema_version', ModoClick::SCHEMA_VERSION);
                }
            } catch (\Throwable $e) {
                ModoClick::log($e, 'Modo Click Counter: schema creation failed');
            }
        }

        /** @return array<string,mixed>|null */
        public static function findLinkByKey(string $key): ?array
        {
            $db = self::db();
            if (!$db || $key === '') {
                return null;
            }
            try {
                $stmt = $db->prepare("SELECT * FROM " . ModoClick::LINKS . " WHERE link_key = :k LIMIT 1");
                $stmt->execute([':k' => $key]);
                $row = $stmt->fetch();
                return $row ?: null;
            } catch (\Throwable $e) {
                return null;
            }
        }

        /** @return array<string,mixed>|null */
        public static function findLinkById(int $id): ?array
        {
            $db = self::db();
            if (!$db || $id <= 0) {
                return null;
            }
            try {
                $stmt = $db->prepare("SELECT * FROM " . ModoClick::LINKS . " WHERE id = :id LIMIT 1");
                $stmt->execute([':id' => $id]);
                $row = $stmt->fetch();
                return $row ?: null;
            } catch (\Throwable $e) {
                return null;
            }
        }

        /** @return array<string,mixed>|null */
        public static function getOrCreateLink(string $key, string $label, string $url): ?array
        {
            $link = self::findLinkByKey($key);
            if ($link !== null) {
                if ($url !== '') {
                    try {
                        $stmt = self::db()->prepare("UPDATE " . ModoClick::LINKS . " SET url = :u WHERE id = :id AND (url IS NULL OR url = '')");
                        $stmt->execute([':u' => $url, ':id' => (int) $link['id']]);
                    } catch (\Throwable $e) {
                        // Keep the existing record.
                    }
                }
                return $link;
            }
            $db = self::db();
            if (!$db) {
                return null;
            }
            try {
                $stmt = $db->prepare("INSERT INTO " . ModoClick::LINKS . " (link_key, label, url) VALUES (:k, :l, :u)");
                $stmt->execute([':k' => $key, ':l' => $label, ':u' => $url]);
                return self::findLinkByKey($key);
            } catch (\Throwable $e) {
                return self::findLinkByKey($key);
            }
        }

        public static function record(string $key, string $label, string $url, string $pageUrl, string $ipHash, string $ua): bool
        {
            $link = self::getOrCreateLink($key, $label, $url);
            $db = self::db();
            if ($link === null || !$db) {
                return false;
            }
            try {
                $stmt = $db->prepare("INSERT INTO " . ModoClick::EVENTS . " (link_id, page_url, ip_hash, ua) VALUES (:l, :p, :i, :u)");
                $stmt->execute([
                    ':l' => (int) $link['id'],
                    ':p' => substr($pageUrl, 0, 500),
                    ':i' => $ipHash,
                    ':u' => substr($ua, 0, 255),
                ]);
                return true;
            } catch (\Throwable $e) {
                return false;
            }
        }

        /** @return array<int,array<string,mixed>> */
        public static function listLinks(): array
        {
            $db = self::db();
            if (!$db) {
                return [];
            }
            try {
                $sql = "SELECT l.*,
                            COUNT(e.id) AS total,
                            COALESCE(SUM(CASE WHEN e.created_at >= datetime('now', '-7 days') THEN 1 ELSE 0 END), 0) AS last7,
                            COALESCE(SUM(CASE WHEN e.created_at >= datetime('now', '-30 days') THEN 1 ELSE 0 END), 0) AS last30,
                            MAX(e.created_at) AS last_click
                        FROM " . ModoClick::LINKS . " l
                        LEFT JOIN " . ModoClick::EVENTS . " e ON e.link_id = l.id
                        GROUP BY l.id
                        ORDER BY total DESC, l.id DESC";
                return $db->query($sql)->fetchAll() ?: [];
            } catch (\Throwable $e) {
                return [];
            }
        }

        /** @return array{links:int,clicks:int,today:int} */
        public static function summary(): array
        {
            $db = self::db();
            $out = ['links' => 0, 'clicks' => 0, 'today' => 0];
            if (!$db) {
                return $out;
            }
            try {
                $out['links'] = (int) $db->query("SELECT COUNT(*) FROM " . ModoClick::LINKS)->fetchColumn();
                $out['clicks'] = (int) $db->query("SELECT COUNT(*) FROM " . ModoClick::EVENTS)->fetchColumn();
                $out['today'] = (int) $db->query("SELECT COUNT(*) FROM " . ModoClick::EVENTS . " WHERE created_at >= date('now')")->fetchColumn();
            } catch (\Throwable $e) {
                // Defaults.
            }
            return $out;
        }

        public static function saveLink(int $id, string $key, string $label, string $url): int
        {
            $db = self::db();
            if (!$db) {
                return 0;
            }
            try {
                if ($id > 0) {
                    $stmt = $db->prepare("UPDATE " . ModoClick::LINKS . " SET link_key = :k, label = :l, url = :u WHERE id = :id");
                    $stmt->execute([':k' => $key, ':l' => $label, ':u' => $url, ':id' => $id]);
                    return $id;
                }
                $stmt = $db->prepare("INSERT INTO " . ModoClick::LINKS . " (link_key, label, url) VALUES (:k, :l, :u)");
                $stmt->execute([':k' => $key, ':l' => $label, ':u' => $url]);
                return (int) $db->lastInsertId();
            } catch (\Throwable $e) {
                return 0;
            }
        }

        public static function deleteLink(int $id): bool
        {
            $db = self::db();
            if (!$db || $id <= 0) {
                return false;
            }
            try {
                $db->prepare("DELETE FROM " . ModoClick::LINKS . " WHERE id = :id")->execute([':id' => $id]);
                return true;
            } catch (\Throwable $e) {
                return false;
            }
        }

        public static function resetLink(int $id): int
        {
            $db = self::db();
            if (!$db || $id <= 0) {
                return 0;
            }
            try {
                $stmt = $db->prepare("DELETE FROM " . ModoClick::EVENTS . " WHERE link_id = :id");
                $stmt->execute([':id' => $id]);
                return $stmt->rowCount();
            } catch (\Throwable $e) {
                return 0;
            }
        }

        public static function resetAll(): int
        {
            $db = self::db();
            if (!$db) {
                return 0;
            }
            try {
                return (int) $db->exec("DELETE FROM " . ModoClick::EVENTS);
            } catch (\Throwable $e) {
                return 0;
            }
        }

        public static function cleanup(int $days): int
        {
            $db = self::db();
            if (!$db || $days <= 0) {
                return 0;
            }
            try {
                $stmt = $db->prepare("DELETE FROM " . ModoClick::EVENTS . " WHERE created_at < datetime('now', :age)");
                $stmt->execute([':age' => '-' . max(1, $days) . ' days']);
                return $stmt->rowCount();
            } catch (\Throwable $e) {
                return 0;
            }
        }
    }
}

/**
 * Frontend shortcodes, tracker and endpoint.
 */
if (!class_exists('ModoClick_Frontend')) {
    final class ModoClick_Frontend
    {
        private static bool $rendered = false;
        private static bool $jsDone = false;
        private static bool $cleanupChecked = false;

        public static function init(): void
        {
            ModoClick_Repo::ensureTables();
            self::handleTrack();
            self::cleanup();

            if (class_exists('\Core\Hooks')) {
                \Core\Hooks::addFilter('the_content', [self::class, 'filterContent'], 20);
                \Core\Hooks::addAction('theme-footer', [self::class, 'footerAssets']);
            }
        }

        private static function cleanup(): void
        {
            if (self::$cleanupChecked) {
                return;
            }
            self::$cleanupChecked = true;
            if (random_int(1, 50) !== 1) {
                return;
            }
            ModoClick_Repo::cleanup(max(1, ModoClick::int('retention', 365)));
        }

        private static function handleTrack(): void
        {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isset($_POST['modo_click_track'])) {
                return;
            }

            $key = ModoClick::normalizeKey((string) ($_POST['key'] ?? ''));
            if ($key === '') {
                self::respond(false);
            }

            $ip = class_exists('\Core\Security') ? \Core\Security::clientIp() : '';
            $max = max(1, ModoClick::int('rate_limit', 120));
            if (class_exists('\Core\Security') && !\Core\Security::rateLimit('mcl:' . hash('sha256', $ip), $max, 3600)) {
                self::respond(false);
            }

            $label = substr(trim(strip_tags((string) ($_POST['label'] ?? $key))), 0, 200);
            $url = ModoClick::sanitizeUrl((string) ($_POST['url'] ?? ''));
            $page = (string) ($_POST['page'] ?? '');
            $page = parse_url($page, PHP_URL_PATH) ?: '';
            $page = '/' . ltrim((string) $page, '/');
            $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
            $ipHash = hash_hmac('sha256', $ip, ModoClick::secret());

            $ok = ModoClick_Repo::record($key, $label !== '' ? $label : $key, $url, $page, $ipHash, $ua);
            self::respond($ok);
        }

        private static function respond(bool $ok): void
        {
            if (!headers_sent()) {
                http_response_code($ok ? 204 : 400);
                header('Cache-Control: no-store, private');
                header('X-Content-Type-Options: nosniff');
            }
            exit;
        }

        public static function filterContent(string $content): string
        {
            if (defined('IN_ADMIN') && IN_ADMIN === true) {
                return $content;
            }
            if ($content === '' || stripos($content, '[modo_click') === false) {
                return $content;
            }

            $content = (string) preg_replace_callback('/\[modo_click_count\b([^\]]*)\]/i', static function (array $m): string {
                $attrs = self::parseAttributes((string) $m[1]);
                $key = ModoClick::normalizeKey((string) ($attrs['id'] ?? $attrs['key'] ?? ''));
                if ($key === '') {
                    return '0';
                }
                $link = ModoClick_Repo::findLinkByKey($key);
                if ($link === null) {
                    return '0';
                }
                $db = ModoClick_Repo::db();
                if (!$db) {
                    return '0';
                }
                try {
                    $stmt = $db->prepare("SELECT COUNT(*) FROM " . ModoClick::EVENTS . " WHERE link_id = :id");
                    $stmt->execute([':id' => (int) $link['id']]);
                    return (string) (int) $stmt->fetchColumn();
                } catch (\Throwable $e) {
                    return '0';
                }
            }, $content);

            $content = (string) preg_replace_callback('/\[modo_click\b([^\]]*)\]/i', static function (array $m): string {
                $attrs = self::parseAttributes((string) $m[1]);
                $html = self::renderLink($attrs);
                if ($html !== '') {
                    self::$rendered = true;
                }
                return $html;
            }, $content);

            return $content;
        }

        /** @param array<string,string> $attrs */
        private static function renderLink(array $attrs): string
        {
            $key = ModoClick::normalizeKey((string) ($attrs['id'] ?? $attrs['key'] ?? ''));
            if ($key === '') {
                return '';
            }
            $url = ModoClick::sanitizeUrl((string) ($attrs['url'] ?? ''));
            $text = trim((string) ($attrs['text'] ?? ''));
            $label = trim((string) ($attrs['label'] ?? ''));
            if ($url === '') {
                $link = ModoClick_Repo::findLinkByKey($key);
                $url = $link ? (string) ($link['url'] ?? '') : '';
                if ($text === '' && $link) {
                    $text = (string) ($link['label'] ?? '');
                }
            }
            if ($url === '') {
                return $text !== '' ? self::esc($text) : '';
            }
            if ($text === '') {
                $text = $url;
            }
            $target = (string) ($attrs['target'] ?? '');
            $class = preg_replace('/[^a-z0-9_\- ]/i', '', (string) ($attrs['class'] ?? ''));
            $rel = (string) ($attrs['rel'] ?? '');
            if ($rel === '') {
                $rel = $target === '_blank' ? 'noopener noreferrer' : '';
            }

            $html = '<a href="' . self::esc($url) . '" class="' . self::esc(trim('modo-click ' . $class)) . '"'
                . ' data-modo-click="' . self::esc($key) . '"'
                . ' data-modo-click-label="' . self::esc($label !== '' ? $label : $text) . '"';
            if ($target !== '') {
                $html .= ' target="' . self::esc($target) . '"';
            }
            if ($rel !== '') {
                $html .= ' rel="' . self::esc($rel) . '"';
            }
            $html .= '>' . self::esc($text) . '</a>';

            return $html;
        }

        public static function footerAssets(): void
        {
            if (defined('IN_ADMIN') && IN_ADMIN === true) {
                return;
            }
            // The tracker is intentionally loaded globally: themes and other
            // plugins can add data-modo-click without using the shortcode.
            if (self::$jsDone) {
                return;
            }
            self::$jsDone = true;
            $config = json_encode(['endpoint' => ModoClick::endpoint()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            echo '<script>window.ModoClickTracker=' . ($config !== false ? $config : '{}') . ';</script>' . PHP_EOL;
            echo '<script src="' . self::esc(ModoClick::assetUrl('click-counter.js')) . '" defer></script>' . PHP_EOL;
        }

        /** @param array<string,string> $raw @return array<string,string> */
        private static function parseAttributes(string $raw): array
        {
            $attrs = [];
            if (preg_match_all('/([a-zA-Z0-9_\-]+)\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s]+))/', $raw, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $value = $match[3] !== '' ? $match[3] : ($match[4] !== '' ? $match[4] : $match[5]);
                    $attrs[strtolower($match[1])] = $value;
                }
            }
            return $attrs;
        }

        private static function esc(string $value): string
        {
            return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        }
    }
}

/**
 * Admin screens.
 */
if (!class_exists('ModoClick_Admin')) {
    final class ModoClick_Admin
    {
        public static function init(): void
        {
            ModoClick_Repo::ensureTables();
            self::handleActions();
            if (class_exists('\Core\Hooks')) {
                \Core\Hooks::addAction('admin_head', [self::class, 'headAssets']);
                \Core\Hooks::addAction('admin_footer', [self::class, 'footerAssets']);
            }
        }

        private static function handleActions(): void
        {
            if (!class_exists('\Core\Auth') || !\Core\Auth::check()) {
                return;
            }
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isset($_POST['mcl_action'])) {
                return;
            }
            if (($_GET['id'] ?? '') !== ModoClick::ID) {
                return;
            }
            if (!\Core\Auth::can('manage_settings')) {
                self::redirect('mcl_view=list&mcl_notice=capability');
            }
            if (!class_exists('\Core\Security') || !\Core\Security::verifyCsrfToken((string) ($_POST['csrf_token'] ?? ''))) {
                self::redirect('mcl_view=list&mcl_notice=csrf');
            }

            $action = (string) $_POST['mcl_action'];
            if ($action === 'save_link') {
                $id = (int) ($_POST['link_id'] ?? 0);
                $key = ModoClick::normalizeKey((string) ($_POST['link_key'] ?? ''));
                $label = substr(trim(strip_tags((string) ($_POST['label'] ?? ''))), 0, 200);
                $url = ModoClick::sanitizeUrl((string) ($_POST['url'] ?? ''));
                if ($key === '') {
                    self::redirect('mcl_view=edit&mcl_id=' . $id . '&mcl_notice=key');
                }
                if ($id === 0) {
                    $existing = ModoClick_Repo::findLinkByKey($key);
                    if ($existing !== null) {
                        self::redirect('mcl_view=edit&mcl_id=0&mcl_notice=exists');
                    }
                }
                $saved = ModoClick_Repo::saveLink($id, $key, $label !== '' ? $label : $key, $url);
                if ($saved <= 0) {
                    self::redirect('mcl_view=list&mcl_notice=error');
                }
                self::audit('modo_click.save_link', 'link:' . $saved);
                ModoClick::purgeCache();
                self::redirect('mcl_view=list&mcl_notice=saved');
            }
            if ($action === 'delete_link') {
                $id = (int) ($_POST['link_id'] ?? 0);
                ModoClick_Repo::deleteLink($id);
                self::audit('modo_click.delete_link', 'link:' . $id);
                ModoClick::purgeCache();
                self::redirect('mcl_view=list&mcl_notice=deleted');
            }
            if ($action === 'reset_link') {
                $count = ModoClick_Repo::resetLink((int) ($_POST['link_id'] ?? 0));
                self::audit('modo_click.reset_link', 'link:' . (int) ($_POST['link_id'] ?? 0));
                self::redirect('mcl_view=list&mcl_notice=reset&mcl_count=' . $count);
            }
            if ($action === 'reset_all') {
                $count = ModoClick_Repo::resetAll();
                self::audit('modo_click.reset_all', ModoClick::ID);
                self::redirect('mcl_view=list&mcl_notice=reset&mcl_count=' . $count);
            }
            if ($action === 'save_settings') {
                ModoClick::setOption('retention', (string) max(1, min(3650, (int) ($_POST['retention'] ?? 365))));
                ModoClick::setOption('rate_limit', (string) max(1, min(10000, (int) ($_POST['rate_limit'] ?? 120))));
                if (!empty($_POST['secret_reset'])) {
                    ModoClick::resetSecret();
                }
                self::audit('modo_click.settings', ModoClick::ID);
                self::redirect('mcl_view=settings&mcl_notice=saved');
            }
        }

        public static function headAssets(): void
        {
            if (($_GET['id'] ?? '') !== ModoClick::ID) {
                return;
            }
            echo '<link rel="stylesheet" href="' . self::esc(ModoClick::assetUrl('admin.css')) . '">' . PHP_EOL;
        }

        public static function footerAssets(): void
        {
            if (($_GET['id'] ?? '') !== ModoClick::ID) {
                return;
            }
            echo '<script src="' . self::esc(ModoClick::assetUrl('admin.js')) . '" defer></script>' . PHP_EOL;
        }

        public static function render(): void
        {
            if (!class_exists('\Core\Auth') || !\Core\Auth::can('manage_settings')) {
                echo '<div class="card"><p>' . self::esc(ModoClick::t('You do not have permission to manage click statistics.')) . '</p></div>';
                return;
            }

            $view = (string) ($_GET['mcl_view'] ?? 'list');
            if (!in_array($view, ['list', 'edit', 'settings', 'help'], true)) {
                $view = 'list';
            }

            echo '<div class="mcl-admin">';
            echo '<div class="page-header"><div><h1 class="page-title">' . self::esc(ModoClick::t('Modo Click Counter')) . '</h1>';
            echo '<p style="color:var(--text-muted);font-size:13px;margin:4px 0 0;">'
                . self::esc(ModoClick::t('Track clicks on links, buttons and elements with data-modo-click.')) . '</p></div></div>';

            echo '<nav class="mcl-tabs">';
            foreach (['list' => 'Links', 'settings' => 'Settings', 'help' => 'Help'] as $key => $label) {
                $active = $view === $key || ($key === 'list' && $view === 'edit') ? ' is-active' : '';
                echo '<a class="mcl-tab' . $active . '" href="' . self::esc(ModoClick::adminUrl('mcl_view=' . $key)) . '">'
                    . self::esc(ModoClick::t($label)) . '</a>';
            }
            echo '</nav>';

            self::notice();
            if ($view === 'edit') {
                self::renderEditor();
            } elseif ($view === 'settings') {
                self::renderSettings();
            } elseif ($view === 'help') {
                self::renderHelp();
            } else {
                self::renderList();
            }
            echo '</div>';
        }

        private static function notice(): void
        {
            $notice = (string) ($_GET['mcl_notice'] ?? '');
            if ($notice === '') {
                return;
            }
            $count = (int) ($_GET['mcl_count'] ?? 0);
            $map = [
                'saved' => ['success', ModoClick::t('Saved.')],
                'deleted' => ['success', ModoClick::t('Deleted.')],
                'reset' => ['success', sprintf(ModoClick::t('Removed %d clicks.'), $count)],
                'key' => ['error', ModoClick::t('A key is required.')],
                'exists' => ['error', ModoClick::t('This key is already in use.')],
                'csrf' => ['error', ModoClick::t('Invalid security token. Refresh the page and try again.')],
                'capability' => ['error', ModoClick::t('You do not have permission to manage click statistics.')],
                'error' => ['error', ModoClick::t('The change could not be saved.')],
            ];
            [$type, $text] = $map[$notice] ?? ['info', $notice];
            echo '<div class="mcl-notice mcl-notice--' . self::esc($type) . '">' . self::esc($text) . '</div>';
        }

        private static function renderList(): void
        {
            $links = ModoClick_Repo::listLinks();
            $summary = ModoClick_Repo::summary();

            echo '<div class="mcl-cards">';
            echo '<div class="card mcl-stat"><span class="mcl-stat__value">' . (int) $summary['links'] . '</span><span class="mcl-stat__label">' . self::esc(ModoClick::t('Links')) . '</span></div>';
            echo '<div class="card mcl-stat"><span class="mcl-stat__value">' . (int) $summary['clicks'] . '</span><span class="mcl-stat__label">' . self::esc(ModoClick::t('Clicks')) . '</span></div>';
            echo '<div class="card mcl-stat"><span class="mcl-stat__value">' . (int) $summary['today'] . '</span><span class="mcl-stat__label">' . self::esc(ModoClick::t('Today')) . '</span></div>';
            echo '</div>';

            echo '<div class="mcl-toolbar"><h2>' . self::esc(ModoClick::t('Tracked links')) . '</h2><div class="mcl-row-actions">';
            echo '<a class="btn btn-secondary" href="' . self::esc(ModoClick::adminUrl('mcl_export=all&csrf=' . urlencode(\Core\Security::generateCsrfToken()))) . '">' . self::esc(ModoClick::t('Export CSV')) . '</a>';
            echo '<a class="btn btn-primary" href="' . self::esc(ModoClick::adminUrl('mcl_view=edit&mcl_id=0')) . '">+ ' . self::esc(ModoClick::t('New link')) . '</a>';
            echo '</div></div>';

            if ($links === []) {
                echo '<div class="card mcl-empty">' . self::esc(ModoClick::t('No tracked links yet. Add one or use [modo_click].')) . '</div>';
                return;
            }

            echo '<div class="card mcl-table-card"><div class="mcl-table-wrap"><table class="mcl-table"><thead><tr>';
            echo '<th>' . self::esc(ModoClick::t('Key')) . '</th><th>' . self::esc(ModoClick::t('Label / URL')) . '</th>';
            echo '<th>' . self::esc(ModoClick::t('Total')) . '</th><th>7 ' . self::esc(ModoClick::t('days')) . '</th><th>30 ' . self::esc(ModoClick::t('days')) . '</th>';
            echo '<th>' . self::esc(ModoClick::t('Last click')) . '</th><th></th></tr></thead><tbody>';
            foreach ($links as $link) {
                $id = (int) $link['id'];
                echo '<tr>';
                echo '<td><code>' . self::esc((string) $link['link_key']) . '</code></td>';
                echo '<td><strong>' . self::esc((string) ($link['label'] ?? '')) . '</strong><br><span class="mcl-muted">' . self::esc((string) ($link['url'] ?? '')) . '</span></td>';
                echo '<td><strong>' . (int) $link['total'] . '</strong></td>';
                echo '<td>' . (int) $link['last7'] . '</td><td>' . (int) $link['last30'] . '</td>';
                echo '<td class="mcl-muted">' . self::esc((string) ($link['last_click'] ?? '—')) . '</td>';
                echo '<td class="mcl-actions">';
                echo '<a class="btn btn-secondary mcl-btn-xs" href="' . self::esc(ModoClick::adminUrl('mcl_view=edit&mcl_id=' . $id)) . '">' . self::esc(ModoClick::t('Edit')) . '</a> ';
                echo '<form method="post" action="' . self::esc(ModoClick::adminUrl('mcl_view=list')) . '" class="mcl-inline">';
                echo '<input type="hidden" name="csrf_token" value="' . self::esc(\Core\Security::generateCsrfToken()) . '">';
                echo '<input type="hidden" name="mcl_action" value="reset_link"><input type="hidden" name="link_id" value="' . $id . '">';
                echo '<button class="btn btn-secondary mcl-btn-xs" type="submit">' . self::esc(ModoClick::t('Reset')) . '</button></form> ';
                echo '<form method="post" action="' . self::esc(ModoClick::adminUrl('mcl_view=list')) . '" class="mcl-inline" data-mcl-confirm="' . self::esc(ModoClick::t('Delete this link and its clicks?')) . '">';
                echo '<input type="hidden" name="csrf_token" value="' . self::esc(\Core\Security::generateCsrfToken()) . '">';
                echo '<input type="hidden" name="mcl_action" value="delete_link"><input type="hidden" name="link_id" value="' . $id . '">';
                echo '<button class="btn btn-danger-ghost mcl-btn-xs" type="submit">' . self::esc(ModoClick::t('Delete')) . '</button></form>';
                echo '</td></tr>';
            }
            echo '</tbody></table></div></div>';
        }

        private static function renderEditor(): void
        {
            $id = (int) ($_GET['mcl_id'] ?? 0);
            $link = $id > 0 ? ModoClick_Repo::findLinkById($id) : null;
            if ($id > 0 && $link === null) {
                echo '<div class="card mcl-empty">' . self::esc(ModoClick::t('Link not found.')) . '</div>';
                return;
            }
            $value = static fn(string $key, string $default = ''): string => $link !== null ? (string) ($link[$key] ?? $default) : $default;
            ?>
            <form method="post" action="<?= self::esc(ModoClick::adminUrl('mcl_view=edit&mcl_id=' . $id)) ?>" class="card mcl-form">
                <input type="hidden" name="csrf_token" value="<?= self::esc(\Core\Security::generateCsrfToken()) ?>">
                <input type="hidden" name="mcl_action" value="save_link">
                <input type="hidden" name="link_id" value="<?= $id ?>">
                <h2><?= self::esc($link ? ModoClick::t('Edit link') : ModoClick::t('New link')) ?></h2>
                <div class="form-group">
                    <label class="form-label" for="mcl-key"><?php ModoClick::e('Key'); ?></label>
                    <input class="form-control" id="mcl-key" name="link_key" required maxlength="64" value="<?= self::esc($value('link_key')) ?>" placeholder="promo-2026">
                    <small class="mcl-muted"><?php ModoClick::e('Used in data-modo-click and [modo_click id="…"].'); ?></small>
                </div>
                <div class="form-group">
                    <label class="form-label" for="mcl-label"><?php ModoClick::e('Label'); ?></label>
                    <input class="form-control" id="mcl-label" name="label" maxlength="200" value="<?= self::esc($value('label')) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="mcl-url"><?php ModoClick::e('URL'); ?></label>
                    <input class="form-control" id="mcl-url" name="url" maxlength="500" value="<?= self::esc($value('url')) ?>" placeholder="https://example.com">
                </div>
                <div class="mcl-form-actions">
                    <button type="submit" class="btn btn-primary"><?php ModoClick::e('Save link'); ?></button>
                    <a class="btn btn-secondary" href="<?= self::esc(ModoClick::adminUrl('mcl_view=list')) ?>"><?php ModoClick::e('Cancel'); ?></a>
                </div>
            </form>
            <?php
        }

        private static function renderSettings(): void
        {
            $opt = static fn(string $key): string => ModoClick::opt($key);
            ?>
            <form method="post" action="<?= self::esc(ModoClick::adminUrl('mcl_view=settings')) ?>" class="card mcl-form">
                <input type="hidden" name="csrf_token" value="<?= self::esc(\Core\Security::generateCsrfToken()) ?>">
                <input type="hidden" name="mcl_action" value="save_settings">
                <h2><?php ModoClick::e('Settings'); ?></h2>
                <div class="form-group">
                    <label class="form-label" for="mcl-retention"><?php ModoClick::e('Keep click events (days)'); ?></label>
                    <input class="form-control" type="number" min="1" max="3650" id="mcl-retention" name="retention" value="<?= self::esc($opt('retention')) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="mcl-rate"><?php ModoClick::e('Clicks per IP per hour'); ?></label>
                    <input class="form-control" type="number" min="1" max="10000" id="mcl-rate" name="rate_limit" value="<?= self::esc($opt('rate_limit')) ?>">
                </div>
                <div class="form-group">
                    <label class="mcl-check"><input type="checkbox" name="secret_reset" value="1"> <span><?php ModoClick::e('Reset the IP hashing secret'); ?></span></label>
                </div>
                <button type="submit" class="btn btn-primary"><?php ModoClick::e('Save settings'); ?></button>
            </form>
            <?php
        }

        private static function renderHelp(): void
        {
            ?>
            <div class="card mcl-help">
                <h2><?php ModoClick::e('Shortcode'); ?></h2>
                <pre><code>[modo_click id="promo" url="https://example.com" text="Zobacz ofertę"]
[modo_click id="promo" text="Kliknij"]
[modo_click_count id="promo"]</code></pre>
                <h2><?php ModoClick::e('Any element'); ?></h2>
                <pre><code>&lt;a href="https://example.com" data-modo-click="promo"&gt;Kliknij&lt;/a&gt;
&lt;button data-modo-click="signup"&gt;Zapisz się&lt;/button&gt;</code></pre>
                <h2><?php ModoClick::e('Template functions'); ?></h2>
                <pre><code>&lt;?php echo modo_click_url('https://example.com', 'promo', 'Zobacz'); ?&gt;
&lt;?php echo modo_click_count('promo'); ?&gt;</code></pre>
                <h2><?php ModoClick::e('Data'); ?></h2>
                <p><?php ModoClick::e('Links live in modo_click_links and clicks in modo_click_events. Only a keyed IP hash is stored — no raw IP address.'); ?></p>
                <h2><?php ModoClick::e('Cache'); ?></h2>
                <p><?php ModoClick::e('Tracking uses POST, so it bypasses the page cache. The tracker script is loaded on every frontend page so data-modo-click works in themes too.'); ?></p>
            </div>
            <?php
        }

        public static function exportCsv(): void
        {
            if (!defined('IN_ADMIN') || IN_ADMIN !== true || !isset($_GET['mcl_export'])) {
                return;
            }
            if (!class_exists('\Core\Auth') || !\Core\Auth::can('manage_settings')) {
                return;
            }
            $csrf = isset($_GET['csrf']) ? (string) $_GET['csrf'] : '';
            if (!class_exists('\Core\Security') || !\Core\Security::verifyCsrfToken($csrf)) {
                http_response_code(403);
                exit;
            }

            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="modo-click-counter.csv"');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store, private');
            $out = fopen('php://output', 'w');
            if ($out === false) {
                exit;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Key', 'Label', 'URL', 'Total', '7 days', '30 days', 'Last click']);
            foreach (ModoClick_Repo::listLinks() as $link) {
                fputcsv($out, [
                    self::csvSafe((string) ($link['link_key'] ?? '')),
                    self::csvSafe((string) ($link['label'] ?? '')),
                    self::csvSafe((string) ($link['url'] ?? '')),
                    (int) ($link['total'] ?? 0),
                    (int) ($link['last7'] ?? 0),
                    (int) ($link['last30'] ?? 0),
                    (string) ($link['last_click'] ?? ''),
                ]);
            }
            fclose($out);
            exit;
        }

        private static function csvSafe(string $value): string
        {
            return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'" . $value : $value;
        }

        private static function redirect(string $query): void
        {
            if (!headers_sent()) {
                header('Location: ' . ModoClick::adminUrl($query), true, 303);
            }
            exit;
        }

        private static function audit(string $action, string $target): void
        {
            if (class_exists('\Core\Audit')) {
                \Core\Audit::log($action, $target);
            }
        }

        private static function esc(string $value): string
        {
            return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        }
    }
}

// CSV export runs before the admin header.
if (!function_exists('modo_click_export_hook')) {
    function modo_click_export_hook(): void
    {
        if (defined('IN_ADMIN') && IN_ADMIN === true && isset($_GET['mcl_export'])) {
            ModoClick_Admin::exportCsv();
        }
    }
}
if (class_exists('\Core\Hooks')) {
    \Core\Hooks::addAction('plugins_loaded', 'modo_click_export_hook', 1);
}

// Public helpers.
if (!function_exists('modo_click_url')) {
    /** @param array<string,mixed> $args */
    function modo_click_url(string $url, string $key, string $text = '', array $args = []): string
    {
        $key = ModoClick::normalizeKey($key);
        $url = ModoClick::sanitizeUrl($url);
        if ($key === '' || $url === '') {
            return htmlspecialchars($text !== '' ? $text : $url, ENT_QUOTES, 'UTF-8');
        }
        if ($text === '') {
            $text = $url;
        }
        $target = (string) ($args['target'] ?? '');
        $class = preg_replace('/[^a-z0-9_\- ]/i', '', (string) ($args['class'] ?? ''));
        $rel = (string) ($args['rel'] ?? ($target === '_blank' ? 'noopener noreferrer' : ''));
        $html = '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" class="' . htmlspecialchars(trim('modo-click ' . $class), ENT_QUOTES, 'UTF-8') . '" data-modo-click="' . htmlspecialchars($key, ENT_QUOTES, 'UTF-8') . '" data-modo-click-label="' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '"';
        if ($target !== '') {
            $html .= ' target="' . htmlspecialchars($target, ENT_QUOTES, 'UTF-8') . '"';
        }
        if ($rel !== '') {
            $html .= ' rel="' . htmlspecialchars($rel, ENT_QUOTES, 'UTF-8') . '"';
        }
        return $html . '>' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</a>';
    }
}

if (!function_exists('modo_click_count')) {
    function modo_click_count(string $key): int
    {
        $key = ModoClick::normalizeKey($key);
        $link = $key !== '' ? ModoClick_Repo::findLinkByKey($key) : null;
        if ($link === null) {
            return 0;
        }
        $db = ModoClick_Repo::db();
        if (!$db) {
            return 0;
        }
        try {
            $stmt = $db->prepare("SELECT COUNT(*) FROM " . ModoClick::EVENTS . " WHERE link_id = :id");
            $stmt->execute([':id' => (int) $link['id']]);
            return (int) $stmt->fetchColumn();
        } catch (\Throwable $e) {
            return 0;
        }
    }
}

ModoClick::init();
