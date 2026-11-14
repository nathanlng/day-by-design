<?php
/** @var bool $setupMode @var ?string $error @var ?string $generatedHash */
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Day by Design</title>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>☀️</text></svg>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,600&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css?v=4">
</head>
<body class="login-body">
<main class="login card">
  <p class="eyebrow">Your habits · Your routine · Your progress</p>
  <h1>Day by Design</h1>

  <?php if ($setupMode): ?>
    <?php if ($generatedHash): ?>
      <p class="muted">Copie cette ligne dans <code>config.php</code> à la place de <code>'password_hash' =&gt; ''</code>, puis recharge la page :</p>
      <textarea class="hash" readonly rows="3" onclick="this.select()">'password_hash' => '<?= e($generatedHash) ?>',</textarea>
    <?php else: ?>
      <p class="muted">Première visite : choisis le mot de passe qui protégera ton tracker.</p>
      <form method="post">
        <input type="hidden" name="action" value="setup">
        <label class="field">
          <span>Nouveau mot de passe</span>
          <input type="password" name="password" minlength="8" required autocomplete="new-password" autofocus>
        </label>
        <?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif; ?>
        <button class="btn" type="submit">Générer</button>
      </form>
    <?php endif; ?>
  <?php else: ?>
    <form method="post">
      <input type="hidden" name="action" value="login">
      <label class="field">
        <span>Mot de passe</span>
        <input type="password" name="password" required autocomplete="current-password" autofocus>
      </label>
      <?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif; ?>
      <button class="btn" type="submit">Entrer</button>
    </form>
  <?php endif; ?>
</main>
</body>
</html>
