<section class="narrow">
  <h1>Publier</h1>
  <?php if (!empty($flash)): ?><p class="ok"><?= h($flash) ?></p><?php endif ?>
  <?php if (!empty($error)): ?><p class="error"><?= h($error) ?></p><?php endif ?>

  <?php if (!$viewer): ?>
    <p>Deux façons de publier :</p>
    <ol>
      <li><strong>Par email</strong> : envoyez votre photo JPEG (pièce jointe ou dans le corps du message) à
        <a href="mailto:<?= h(cfg('inbox_address')) ?>"><?= h(cfg('inbox_address')) ?></a>. Le sujet du mail devient le titre.
        Sans compte, vous recevrez un lien pour valider la charte.</li>
      <li><strong>Depuis cette application</strong> : <a href="/connexion?r=/publier">connectez-vous</a> avec votre email.</li>
    </ol>
  <?php else: ?>
    <?php if (!$viewer['charte_validee']): ?>
      <p class="error">Validez d'abord <a href="/charte">la charte</a> : vos photos resteront en attente tant qu'elle n'est pas acceptée.</p>
    <?php endif ?>
    <p class="small">Une photo publiée par jour : les suivantes rejoignent votre file d'attente. JPEG, 5 Mo maximum.
      Vous pouvez aussi envoyer vos photos par email à <?= h(cfg('inbox_address')) ?>.</p>
    <form method="post" action="/api/upload" enctype="multipart/form-data" id="upload">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <label>Photo<input type="file" name="photo" accept="image/jpeg" required></label>
      <div class="preview" hidden><img alt=""></div>
      <label>Titre <span class="small">(140 caractères max)</span><input type="text" name="titre" maxlength="140"></label>
      <?php if (!empty($dates)): ?>
      <details class="autre-date">
        <summary>Publier à une autre date</summary>
        <p class="small">Complétez un jour passé sans photo de vous, depuis votre arrivée : elle apparaîtra à cette date. On ne peut pas publier dans le futur.</p>
        <label>Date
          <select name="jour">
            <option value=""><?= h($dateDefaut ?? 'Aujourd\'hui (par défaut)') ?></option>
            <?php foreach ($dates as $d): ?><option value="<?= h($d) ?>"><?= h(U::frDate($d)) ?></option><?php endforeach ?>
          </select>
        </label>
      </details>
      <?php endif ?>
      <button type="submit">Envoyer</button>
      <p class="status small" role="status" aria-live="polite"></p>
    </form>
    <div class="queue" hidden>
      <h2>En attente de connexion</h2>
      <ul></ul>
    </div>
    <script src="/assets/upload.js?v=4" defer></script>
  <?php endif ?>
</section>
