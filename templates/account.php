<?php /** @var array $viewer @var array $images */
$labels = ['en_attente' => 'En attente', 'publiee' => 'Publiée', 'moderee' => 'Retirée'];
?>
<section class="account">
  <h1>Mon compte</h1>
  <?php if (!empty($flash)): ?><p class="ok"><?= h($flash) ?></p><?php endif ?>
  <?php if (!empty($error)): ?><p class="error"><?= h($error) ?></p><?php endif ?>

  <?php if (!$viewer['charte_validee']): ?>
    <p class="error">Vous devez <a href="/charte">valider la charte</a> avant que vos photos puissent être publiées.</p>
  <?php elseif (!$viewer['approuve'] && $images): ?>
    <p class="small">Votre première photo est en cours de vérification par l'équipe.</p>
  <?php endif ?>

  <div class="grid2">
    <form method="post" action="/compte/pseudo">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <label>Pseudo
        <input type="text" name="pseudo" value="<?= h($viewer['nom']) ?>" maxlength="25" pattern="[A-Za-z0-9_\-]{1,25}" required>
      </label>
      <p class="small">25 caractères max : lettres, chiffres, - et _. Votre ancien pseudo reste réservé 48 h.</p>
      <button type="submit">Changer</button>
    </form>

    <form method="post" action="/compte/visibilite">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <fieldset>
        <legend>Visibilité de mes images</legend>
        <label class="check"><input type="radio" name="visibilite" value="public"<?= $viewer['visibilite'] === 'public' ? ' checked' : '' ?>> Public — tout le monde</label>
        <label class="check"><input type="radio" name="visibilite" value="restreint"<?= $viewer['visibilite'] === 'restreint' ? ' checked' : '' ?>> Restreint — les comptes ayant publié au moins une image</label>
        <label class="check"><input type="radio" name="visibilite" value="prive"<?= $viewer['visibilite'] === 'prive' ? ' checked' : '' ?>> Privé — seulement mes abonnés réciproques</label>
      </fieldset>
      <button type="submit">Enregistrer</button>
    </form>
  </div>

  <h2>Mes photos <a class="small" href="/@<?= h($viewer['nom']) ?>">voir mon profil</a></h2>
  <?php if (!$images): ?><p class="empty">Aucune photo. <a href="/publier">Publier</a></p><?php endif ?>
  <ul class="mine">
    <?php foreach ($images as $img): ?>
    <li>
      <a href="/photo/<?= h($img['id']) ?>"><img src="<?= h(Images::url($img['id'], 'th')) ?>" alt="" loading="lazy" width="<?= (int)$img['tw'] ?>" height="<?= (int)$img['th'] ?>"></a>
      <div>
        <strong><?= h($img['titre'] ?: 'Sans titre') ?></strong>
        <span class="small">
          <?= h($labels[$img['statut']] ?? $img['statut']) ?>
          — <?= h(U::frDate($img['jour_publication'] ?: $img['date_prevue'])) ?>
          <?php if ($img['statut'] === 'publiee'): ?> — ♥ <?= (int)$img['likes'] ?> · <?= (int)$img['vues'] ?> vues<?php endif ?>
          <?php if ($img['a_moderer']): ?> — en modération<?php endif ?>
        </span>
        <?php if ($img['statut'] !== 'moderee'): ?>
        <form method="post" action="/compte/photo" class="inline">
          <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
          <input type="hidden" name="id" value="<?= h($img['id']) ?>">
          <select name="visibilite" aria-label="Visibilité">
            <option value="herite"<?= $img['visibilite'] === null ? ' selected' : '' ?>>Visibilité du compte</option>
            <option value="public"<?= $img['visibilite'] === 'public' ? ' selected' : '' ?>>Public</option>
            <option value="restreint"<?= $img['visibilite'] === 'restreint' ? ' selected' : '' ?>>Restreint</option>
            <option value="prive"<?= $img['visibilite'] === 'prive' ? ' selected' : '' ?>>Privé</option>
          </select>
          <button type="submit" name="do" value="visibilite">OK</button>
          <?php if ($img['supprimer_le']): ?>
            <span class="small">Suppression demain</span>
            <button type="submit" name="do" value="annuler">Annuler la suppression</button>
          <?php else: ?>
            <button type="submit" name="do" value="supprimer" class="danger" data-confirm="Supprimer cette photo ?">Supprimer</button>
          <?php endif ?>
        </form>
        <?php endif ?>
      </div>
    </li>
    <?php endforeach ?>
  </ul>

  <h2>Session</h2>
  <form method="post" action="/deconnexion" class="inline">
    <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
    <button type="submit">Se déconnecter</button>
  </form>

  <details class="danger-zone">
    <summary>Supprimer mon compte</summary>
    <p>Suppression définitive et immédiate de votre compte, de toutes vos images et de vos données personnelles.</p>
    <form method="post" action="/compte/supprimer">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <label>Tapez votre pseudo pour confirmer<input type="text" name="confirm" required></label>
      <button type="submit" class="danger">Supprimer définitivement</button>
    </form>
  </details>
</section>
