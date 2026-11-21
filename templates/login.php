<section class="narrow">
  <h1>Connexion</h1>
  <?php if (!empty($error)): ?><p class="error"><?= h($error) ?></p><?php endif ?>

  <?php if (empty($email)): ?>
  <p>Saisissez votre adresse email : vous recevrez un code de connexion valable 10 minutes. Pas de mot de passe, pas d'inscription séparée.</p>
  <form method="post" action="/connexion">
    <input type="hidden" name="r" value="<?= h($r) ?>">
    <label>Email<input type="email" name="email" required autocomplete="email" autofocus></label>
    <button type="submit">Recevoir un code</button>
  </form>
  <?php else: ?>
  <p>Si l'adresse <strong><?= h($email) ?></strong> est valide, un code vient de vous être envoyé.</p>
  <form method="post" action="/connexion">
    <input type="hidden" name="r" value="<?= h($r) ?>">
    <input type="hidden" name="email" value="<?= h($email) ?>">
    <label>Code à 6 chiffres<input type="text" name="code" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" required autocomplete="one-time-code" autofocus></label>
    <button type="submit">Se connecter</button>
  </form>
  <p class="small"><a href="/connexion">Changer d'adresse / nouveau code</a></p>
  <?php endif ?>
</section>
