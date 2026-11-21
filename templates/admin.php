<section class="narrow">
  <h1>Modération</h1>
  <?php if (!$img): ?>
    <p>Image introuvable.</p>
  <?php else: ?>
    <p><?= $k === 'premiere' ? 'Première photo du compte' : 'Photo signalée' ?> — <strong>@<?= h($img['auteur']) ?></strong> — « <?= h($img['titre']) ?> »</p>
    <p><img class="admin-preview" src="/admin/apercu?<?= h(http_build_query(['i' => $img['id'], 'a' => $a, 'k' => $k, 's' => $s])) ?>" alt=""></p>
    <form method="post" action="/admin">
      <?php foreach (['a' => $a, 'i' => $img['id'], 'k' => $k, 's' => $s] as $n => $v): ?>
        <input type="hidden" name="<?= $n ?>" value="<?= h($v) ?>">
      <?php endforeach ?>
      <button type="submit" class="<?= $a === 'bannir' ? 'danger' : '' ?>"><?= $a === 'bannir' ? 'Confirmer le bannissement' : 'Confirmer : accepter' ?></button>
    </form>
  <?php endif ?>
</section>
