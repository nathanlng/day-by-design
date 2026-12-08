<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

$setupMode = empty($CONFIG['password_hash']);
$error = null;
$generatedHash = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'logout') {
        if (hash_equals(csrf_token(), $_POST['csrf'] ?? '')) {
            $_SESSION = [];
            session_destroy();
        }
        header('Location: ./');
        exit;
    }

    if ($action === 'setup' && $setupMode) {
        $pw = (string) ($_POST['password'] ?? '');
        if (mb_strlen($pw) < 8) {
            $error = '8 caractères minimum.';
        } else {
            $generatedHash = password_hash($pw, PASSWORD_DEFAULT);
        }
    }

    if ($action === 'login' && !$setupMode) {
        if (password_verify((string) ($_POST['password'] ?? ''), $CONFIG['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['auth'] = true;
            header('Location: ./');
            exit;
        }
        sleep(1); // freine les tentatives en série
        $error = 'Mot de passe incorrect.';
    }
}

if (!is_logged_in()) {
    require __DIR__ . '/lib/login_view.php';
    exit;
}

$csrf = csrf_token();

// Habitudes transmises à la page (le fichier lui-même n'est pas accessible depuis le navigateur).
$habitsScript = '';
try {
    $habits = load_habits();
    $flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR;
    $habitsScript = 'window.CATEGORIES = ' . json_encode($habits['categories'], $flags) . ";\n"
        . 'window.RECAP = ' . json_encode($habits['recap'], $flags) . ';';
} catch (Throwable $ex) {
    $habitsScript = 'window.HABITS_ERROR = ' . json_encode($ex->getMessage(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ';';
}
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf" content="<?= e($csrf) ?>">
<meta name="theme-color" content="#f6f2ea">
<title>Day by Design</title>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>☀️</text></svg>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,600&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css?v=7">
</head>
<body>
<div class="page">

  <header class="top">
    <div class="brand">
      <p class="eyebrow">Your habits · Your routine · Your progress</p>
      <h1>Day by Design</h1>
      <p class="date" id="date-label"></p>
      <button type="button" class="link" id="back-today" hidden>← Revenir à aujourd'hui</button>
    </div>
    <div class="ring" aria-live="polite">
      <svg viewBox="0 0 120 120" aria-hidden="true">
        <circle class="ring-track" cx="60" cy="60" r="52"></circle>
        <circle class="ring-fill" id="ring-fill" cx="60" cy="60" r="52"></circle>
      </svg>
      <div class="ring-label">
        <strong id="ring-pct">0 %</strong>
        <span id="ring-sub">0 / 0</span>
      </div>
    </div>
  </header>

  <section class="card priorities" aria-labelledby="prio-title">
    <div class="card-head">
      <h2 id="prio-title">Mes 3 priorités</h2>
      <span class="muted small" id="prio-count"></span>
    </div>
    <ol class="prio-list" id="prio-list">
      <?php for ($i = 1; $i <= 3; $i++): ?>
      <li class="prio" data-slot="<?= $i ?>">
        <label class="check prio-check">
          <input type="checkbox" data-prio-done aria-label="Priorité <?= $i ?> faite">
          <span class="box" aria-hidden="true"></span>
        </label>
        <span class="prio-num" aria-hidden="true"><?= $i ?></span>
        <input type="text" class="prio-input" data-prio-text maxlength="200" placeholder="Priorité <?= $i ?>…" aria-label="Priorité <?= $i ?>">
      </li>
      <?php endfor; ?>
    </ol>
  </section>

  <section class="card checkin" id="checkin" aria-labelledby="checkin-title">
    <div class="card-head">
      <h2 id="checkin-title">Mon bilan du jour</h2>
      <span class="badge" id="checkin-status"></span>
    </div>
    <p class="checkin-ask" id="checkin-ask">Comment tu te sens aujourd'hui ? 30 secondes pour faire le point.</p>

    <div class="checkin-grid">
      <div class="ci-block mood">
        <p class="label">Humeur</p>
        <div class="mood-face">
          <span class="mood-emoji" id="mood-emoji" aria-hidden="true">·</span>
          <div>
            <strong id="mood-value">–</strong>
            <span class="muted small" id="mood-word">Glisse la jauge</span>
          </div>
        </div>
        <input type="range" id="mood-range" class="gauge unset" min="0" max="10" step="1" value="5" aria-label="Humeur de 0 à 10">
        <div class="gauge-ends muted small" aria-hidden="true"><span>Au plus bas</span><span>Au top</span></div>

        <label class="check sport">
          <input type="checkbox" id="sport-done">
          <span class="box" aria-hidden="true"></span>
          <span class="txt">Sport aujourd'hui</span>
        </label>
        <input type="text" id="sport-note" class="ci-input" maxlength="120" placeholder="Quoi ? (course 30 min, muscu…)" aria-label="Détail de la séance de sport" hidden>
      </div>

      <div class="ci-block body">
        <p class="label">Condition physique</p>
        <div class="scale-row" data-field="fatigue">
          <span class="scale-name">Fatigue</span>
          <div class="scale" role="group" aria-label="Fatigue, de 1 (en forme) à 5 (épuisé)"></div>
          <span class="scale-hint muted small"></span>
        </div>
        <div class="scale-row" data-field="soreness">
          <span class="scale-name">Courbatures</span>
          <div class="scale" role="group" aria-label="Courbatures, de 1 (aucune) à 5 (fortes)"></div>
          <span class="scale-hint muted small"></span>
        </div>
        <div class="scale-row" data-field="sleep_quality">
          <span class="scale-name">Sommeil</span>
          <div class="scale" role="group" aria-label="Qualité du sommeil, de 1 (mauvais) à 5 (excellent)"></div>
          <span class="scale-hint muted small"></span>
        </div>
        <div class="scale-row">
          <label class="scale-name" for="sleep-hours">Heures dormies</label>
          <input type="number" id="sleep-hours" class="ci-input hours" min="0" max="24" step="0.5" inputmode="decimal" placeholder="7.5">
        </div>
        <input type="text" id="body-note" class="ci-input" maxlength="300" placeholder="Une douleur, un détail ? (facultatif)" aria-label="Note sur ta condition physique">
      </div>
    </div>
  </section>

  <section class="inspire">
    <article class="card quote">
      <div class="card-head">
        <p class="label">Inspiration du jour</p>
        <button type="button" class="ghost" id="quote-next" aria-label="Afficher une autre citation">Une autre ↻</button>
      </div>
      <blockquote id="quote-text"></blockquote>
      <p class="author" id="quote-author"></p>
    </article>
    <article class="card fact">
      <div class="card-head">
        <p class="label">À apprendre aujourd'hui</p>
        <span class="tag" id="fact-tag"></span>
      </div>
      <p class="fact-text" id="fact-text"></p>
    </article>
  </section>

  <main class="grid">
    <section class="habits" id="habits" aria-label="Habitudes"></section>

    <aside class="side">
      <section class="card calendar" aria-label="Suivi du mois">
        <div class="card-head">
          <button type="button" class="icon-btn" id="cal-prev" aria-label="Mois précédent">‹</button>
          <h2 id="cal-title"></h2>
          <button type="button" class="icon-btn" id="cal-next" aria-label="Mois suivant">›</button>
        </div>
        <div class="cal-week" aria-hidden="true"><span>L</span><span>M</span><span>M</span><span>J</span><span>V</span><span>S</span><span>D</span></div>
        <div class="cal-grid" id="cal-grid"></div>
        <div class="cal-legend" aria-hidden="true">
          <span>0 %</span><i class="l0"></i><i class="l1"></i><i class="l2"></i><i class="l3"></i><i class="l4"></i><i class="l5"></i><span>100 %</span>
        </div>
        <dl class="month-stats" id="month-stats"></dl>
      </section>

      <section class="card wins" aria-label="Mes réussites">
        <div class="card-head">
          <h2>Mes réussites</h2>
          <span class="muted small" id="wins-count"></span>
        </div>
        <form id="win-form" class="win-form" autocomplete="off">
          <input type="text" id="win-input" maxlength="500" placeholder="Une victoire, même petite…" aria-label="Nouvelle réussite" required>
          <button class="btn" type="submit">Noter</button>
        </form>
        <ul class="win-list" id="win-list"></ul>
        <p class="win-empty muted" id="win-empty">Rien de noté pour l'instant. Qu'est-ce qui s'est bien passé ?</p>
        <div class="memory" id="memory" hidden>
          <p class="label">Un souvenir</p>
          <p id="memory-text"></p>
        </div>
      </section>
    </aside>
  </main>

  <footer class="recap">
    <div class="recap-stats" id="recap-stats"></div>
    <p class="pillars" id="pillars"></p>
    <form method="post" class="logout">
      <input type="hidden" name="action" value="logout">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
      <button type="submit" class="link">Se déconnecter</button>
    </form>
  </footer>
</div>

<div class="toast" id="toast" role="status" aria-live="polite"></div>

<script><?= $habitsScript ?></script>
<script src="assets/content.js?v=7"></script>
<script src="assets/app.js?v=7"></script>
</body>
</html>
