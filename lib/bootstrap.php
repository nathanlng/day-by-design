<?php
declare(strict_types=1);
// Compatible PHP 7.4+.

$configFile = __DIR__ . '/../config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('config.php manquant : copie config.sample.php en config.php et remplis-le.');
}
$CONFIG = require $configFile;
date_default_timezone_set($CONFIG['timezone'] ?? 'Europe/Paris');

// Sessions longues (30 jours) stockées dans un dossier privé,
// pour ne pas être purgées par le nettoyage partagé de l'hébergement.
const SESSION_LIFETIME = 60 * 60 * 24 * 30;
$sessionDir = __DIR__ . '/../sessions';
if (is_dir($sessionDir) && is_writable($sessionDir)) {
    ini_set('session.save_path', $sessionDir);
}
ini_set('session.gc_maxlifetime', (string) SESSION_LIFETIME);
ini_set('session.use_strict_mode', '1');
session_name('daybydesign');
session_set_cookie_params([
    'lifetime' => SESSION_LIFETIME,
    'path'     => '/',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

function db(): PDO
{
    global $CONFIG;
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO($CONFIG['db_dsn'], $CONFIG['db_user'] ?? null, $CONFIG['db_pass'] ?? null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

/** Crée les tables si elles n'existent pas (MySQL en prod, SQLite pour les tests locaux). */
function ensure_schema(): void
{
    if (!empty($_SESSION['schema_v3'])) {
        return;
    }
    $pdo = db();
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $pdo->exec('CREATE TABLE IF NOT EXISTS checks (day TEXT NOT NULL, habit_id TEXT NOT NULL, PRIMARY KEY (day, habit_id))');
        $pdo->exec('CREATE TABLE IF NOT EXISTS wins (id INTEGER PRIMARY KEY AUTOINCREMENT, day TEXT NOT NULL, text TEXT NOT NULL, created_at TEXT NOT NULL)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_wins_day ON wins(day)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS priorities (day TEXT NOT NULL, slot INTEGER NOT NULL, text TEXT NOT NULL, done INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (day, slot))');
        $pdo->exec('CREATE TABLE IF NOT EXISTS daily_log (day TEXT NOT NULL PRIMARY KEY, mood INTEGER NULL, sport INTEGER NOT NULL DEFAULT 0, sport_note TEXT NOT NULL DEFAULT \'\', fatigue INTEGER NULL, soreness INTEGER NULL, sleep_hours REAL NULL, sleep_quality INTEGER NULL, note TEXT NOT NULL DEFAULT \'\', updated_at TEXT NOT NULL)');
    } else {
        foreach (array_filter(array_map('trim', explode(';', file_get_contents(__DIR__ . '/../schema.sql')))) as $sql) {
            $pdo->exec($sql);
        }
    }
    $_SESSION['schema_v3'] = true;
}

function is_logged_in(): bool
{
    return !empty($_SESSION['auth']);
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

/**
 * Habitudes : habits.json (privé, ignoré par git), sinon habits.sample.json.
 * Renvoie ['categories' => [...], 'recap' => [...]] ou lève une exception si le fichier est invalide.
 */
function load_habits(): array
{
    static $habits = null;
    if ($habits !== null) {
        return $habits;
    }
    $root = __DIR__ . '/..';
    $file = is_file("$root/habits.json") ? "$root/habits.json" : "$root/habits.sample.json";
    $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    $name = basename($file);
    if (!is_array($data) || !isset($data['categories']) || !is_array($data['categories'])) {
        throw new RuntimeException("$name introuvable ou JSON invalide");
    }
    $seen = [];
    foreach ($data['categories'] as $c) {
        foreach (array_merge($c['habits'] ?? [], $c['weekly'] ?? []) as $h) {
            $id = $h['id'] ?? null;
            if (!is_string($id) || !preg_match('/^[a-z0-9_]{1,40}$/', $id) || !is_string($h['label'] ?? null)) {
                throw new RuntimeException("$name : habitude invalide dans « " . ($c['title'] ?? '?') . ' »');
            }
            if (isset($seen[$id])) {
                throw new RuntimeException("$name : id en double « $id »");
            }
            $seen[$id] = true;
        }
    }
    $data['recap'] = $data['recap'] ?? ['stats' => [], 'pillars' => []];
    return $habits = $data;
}
