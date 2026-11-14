<?php
// Compatible PHP 7.4+ (pas de types "mixed" / "never", absents avant PHP 8).
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** @param mixed $d */
function valid_date($d): string
{
    if (!is_string($d) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        out(['error' => 'date invalide'], 400);
    }
    return $d;
}

function day_of($v): string
{
    return substr((string) $v, 0, 10);
}

if (!is_logged_in()) {
    out(['error' => 'session expirée'], 401);
}

$method = $_SERVER['REQUEST_METHOD'];
$body = [];
if ($method === 'POST') {
    $body = json_decode(file_get_contents('php://input') ?: '[]', true);
    if (!is_array($body)) {
        out(['error' => 'json invalide'], 400);
    }
    // Jeton CSRF : en en-tête, ou dans le corps si l'hébergeur filtre les en-têtes personnalisés.
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($body['_csrf'] ?? '');
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        out(['error' => 'jeton de sécurité invalide, recharge la page'], 403);
    }
}

try {
    ensure_schema();
    $pdo = db();
    $action = $_GET['action'] ?? '';

    switch ("$method $action") {

        // Données d'un mois : coches, priorités, réussites, stats globales.
        case 'GET month':
            $month = $_GET['month'] ?? '';
            if (!is_string($month) || !preg_match('/^\d{4}-\d{2}$/', $month)) {
                out(['error' => 'mois invalide'], 400);
            }
            $start = new DateTimeImmutable("$month-01");
            $end = $start->modify('last day of this month');
            // On remonte au lundi de la 1re semaine pour l'objectif hebdomadaire.
            $from = $start->modify('-' . ((int) $start->format('N') - 1) . ' days');

            $stmt = $pdo->prepare('SELECT day, habit_id FROM checks WHERE day BETWEEN ? AND ?');
            $stmt->execute([$from->format('Y-m-d'), $end->format('Y-m-d')]);
            $checks = [];
            foreach ($stmt as $row) {
                $checks[day_of($row['day'])][] = $row['habit_id'];
            }

            $stmt = $pdo->prepare('SELECT day, slot, text, done FROM priorities WHERE day BETWEEN ? AND ?');
            $stmt->execute([$start->format('Y-m-d'), $end->format('Y-m-d')]);
            $priorities = [];
            foreach ($stmt as $row) {
                $priorities[day_of($row['day'])][(int) $row['slot']] = ['text' => $row['text'], 'done' => (bool) $row['done']];
            }

            $stmt = $pdo->prepare('SELECT id, day, text, created_at FROM wins WHERE day BETWEEN ? AND ? ORDER BY created_at, id');
            $stmt->execute([$start->format('Y-m-d'), $end->format('Y-m-d')]);
            $wins = array_map(function ($w) {
                return [
                    'id'         => (int) $w['id'],
                    'day'        => day_of($w['day']),
                    'text'       => $w['text'],
                    'created_at' => (string) $w['created_at'],
                ];
            }, $stmt->fetchAll());

            // Un souvenir au hasard parmi les réussites passées.
            $today = date('Y-m-d');
            $total = (int) $pdo->query('SELECT COUNT(*) FROM wins')->fetchColumn();
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM wins WHERE day < ?');
            $stmt->execute([$today]);
            $past = (int) $stmt->fetchColumn();
            $memory = null;
            if ($past > 0) {
                $offset = random_int(0, $past - 1);
                $stmt = $pdo->prepare("SELECT day, text FROM wins WHERE day < ? ORDER BY id LIMIT 1 OFFSET $offset");
                $stmt->execute([$today]);
                $row = $stmt->fetch();
                if ($row) {
                    $memory = ['day' => day_of($row['day']), 'text' => $row['text']];
                }
            }

            out([
                'checks'     => (object) $checks,
                'priorities' => (object) array_map(function ($p) { return (object) $p; }, $priorities),
                'wins'       => $wins,
                'stats'      => ['total' => $total, 'memory' => $memory],
            ]);

        // Cocher / décocher une habitude.
        case 'POST toggle':
            $day = valid_date($body['day'] ?? null);
            $habit = $body['habit'] ?? '';
            if (!is_string($habit) || !preg_match('/^[a-z0-9_]{1,40}$/', $habit)) {
                out(['error' => 'habitude invalide'], 400);
            }
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM checks WHERE day = ? AND habit_id = ?')->execute([$day, $habit]);
            if (!empty($body['checked'])) {
                $pdo->prepare('INSERT INTO checks (day, habit_id) VALUES (?, ?)')->execute([$day, $habit]);
            }
            $pdo->commit();
            out(['ok' => true]);

        // Enregistrer une des 3 priorités du jour.
        case 'POST priority':
            $day = valid_date($body['day'] ?? null);
            $slot = filter_var($body['slot'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 3]]);
            $text = trim((string) ($body['text'] ?? ''));
            $done = !empty($body['done']) ? 1 : 0;
            if ($slot === false || mb_strlen($text) > 200) {
                out(['error' => 'priorité invalide'], 400);
            }
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM priorities WHERE day = ? AND slot = ?')->execute([$day, $slot]);
            if ($text !== '') {
                $pdo->prepare('INSERT INTO priorities (day, slot, text, done) VALUES (?, ?, ?, ?)')->execute([$day, $slot, $text, $done]);
            }
            $pdo->commit();
            out(['ok' => true]);

        // Ajouter une réussite.
        case 'POST win_add':
            $day = valid_date($body['day'] ?? null);
            $text = trim((string) ($body['text'] ?? ''));
            if ($text === '' || mb_strlen($text) > 500) {
                out(['error' => 'texte invalide'], 400);
            }
            $createdAt = date('Y-m-d H:i:s');
            $pdo->prepare('INSERT INTO wins (day, text, created_at) VALUES (?, ?, ?)')->execute([$day, $text, $createdAt]);
            out(['win' => ['id' => (int) $pdo->lastInsertId(), 'day' => $day, 'text' => $text, 'created_at' => $createdAt]]);

        // Supprimer une réussite.
        case 'POST win_delete':
            $id = filter_var($body['id'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false) {
                out(['error' => 'id invalide'], 400);
            }
            $pdo->prepare('DELETE FROM wins WHERE id = ?')->execute([$id]);
            out(['ok' => true]);

        default:
            out(['error' => 'action inconnue'], 404);
    }
} catch (Throwable $ex) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[day-by-design] ' . $ex->getMessage());
    // Détail renvoyé car seul l'utilisateur connecté peut appeler l'API.
    out(['error' => 'erreur serveur : ' . $ex->getMessage()], 500);
}
