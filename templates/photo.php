<?php /** @var array $img */ $own = $viewer && (int)$viewer['id'] === (int)$img['auteur_id']; ?>
<article class="photo">
  <figure>
    <img src="<?= h(Images::url($img['id'], 'hd')) ?>" data-auteur="<?= h($img['auteur']) ?>" draggable="false" width="<?= (int)$img['width'] ?>" height="<?= (int)$img['height'] ?>"
         alt="<?= h($img['titre'] ?: 'Photo de @' . $img['auteur']) ?>" fetchpriority="high">
    <a class="nav prev" href="/photo/<?= h($img['id']) ?>/precedente" rel="prev" aria-label="Photo précédente" data-key="ArrowLeft">←</a>
    <a class="nav next" href="/photo/<?= h($img['id']) ?>/suivante" rel="next" aria-label="Photo suivante" data-key="ArrowRight">→</a>
  </figure>

  <div class="meta">
    <div class="info">
      <h1><?= h($img['titre'] !== '' ? $img['titre'] : 'Sans titre') ?></h1>
      <p>
        <a href="/@<?= h($img['auteur']) ?>">@<?= h($img['auteur']) ?></a>
        <?php if ($img['jour_publication']): ?> · <time datetime="<?= h($img['jour_publication']) ?>"><?= h(U::frDate($img['jour_publication'])) ?></time><?php endif ?>
        <?php if ($img['statut'] !== 'publiee'): ?> · <em><?= h(str_replace('_', ' ', $img['statut'])) ?></em><?php endif ?>
      </p>
    </div>

    <div class="actions">
      <form method="post" action="/api/like" data-ajax="like">
        <input type="hidden" name="id" value="<?= h($img['id']) ?>">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <button type="submit" class="like<?= $liked ? ' on' : '' ?>" aria-pressed="<?= $liked ? 'true' : 'false' ?>">
          <span class="heart" aria-hidden="true"><?= $liked ? '♥' : '♡' ?></span>
          <span class="lbl"><?= $liked ? 'Je n\'aime plus' : 'J\'aime' ?></span>
          <span class="n" data-likes><?= (int)$img['likes'] ?></span>
        </button>
      </form>
      <span class="stat"><span class="n"><?= (int)$img['vues'] ?></span> vue<?= $img['vues'] > 1 ? 's' : '' ?></span>
      <?php if (!$own): ?>
      <form method="post" action="/api/follow" data-ajax="follow">
        <input type="hidden" name="author" value="<?= (int)$img['auteur_id'] ?>">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <button type="submit" class="follow<?= $following ? ' on' : '' ?>"><?= $following ? 'Abonné·e' : 'Suivre' ?></button>
      </form>
      <?php endif ?>
    </div>
  </div>

  <?php if (!$own): ?>
  <details class="report">
    <summary>Signaler</summary>
    <form method="post" action="/api/report">
      <input type="hidden" name="id" value="<?= h($img['id']) ?>">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <label>Motif (facultatif)<input type="text" name="motif" maxlength="500"></label>
      <button type="submit">Envoyer le signalement</button>
    </form>
  </details>
  <?php endif ?>
</article>
<img class="px" src="/v/<?= h($img['id']) ?>.gif" alt="" width="1" height="1">
