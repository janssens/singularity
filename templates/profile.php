<?php /** @var array $author */ $own = $viewer && (int)$viewer['id'] === (int)$author['id']; ?>
<section class="profile">
  <header>
    <h1>@<?= h($author['nom']) ?></h1>
    <ul class="badges">
      <li><span class="n"><?= (int)$stats['photos'] ?></span> photo<?= $stats['photos'] > 1 ? 's' : '' ?></li>
      <li><span class="n"><?= (int)$stats['likes'] ?></span> j'aime</li>
      <li><span class="n"><?= (int)$stats['vues'] ?></span> vue<?= $stats['vues'] > 1 ? 's' : '' ?></li>
    </ul>
    <?php if (!$own): ?>
    <form method="post" action="/api/follow" data-ajax="follow">
      <input type="hidden" name="author" value="<?= (int)$author['id'] ?>">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <button type="submit" class="follow<?= $following ? ' on' : '' ?>"><?= $following ? 'Abonné·e' : 'Suivre' ?></button>
    </form>
    <?php endif ?>
  </header>

  <?php if (!$images): ?><p class="empty">Aucune photo publiée.</p><?php endif ?>
  <div class="masonry">
    <?php foreach ($images as $img): ?>
    <a href="/photo/<?= h($img['id']) ?>" title="<?= h($img['titre']) ?>">
      <img src="<?= h(Images::url($img['id'], 'th')) ?>" data-auteur="<?= h($img['auteur']) ?>" draggable="false" width="<?= (int)$img['tw'] ?>" height="<?= (int)$img['th'] ?>"
           alt="<?= h($img['titre'] ?: 'Photo') ?>" loading="lazy" decoding="async">
    </a>
    <?php endforeach ?>
  </div>
</section>
