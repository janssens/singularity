<?php /* &#8239; = espace fine insécable, avant ; : ! ? (typographie française) */ ?>
<article class="charte">
  <h1>Charte</h1>

  <p class="manifeste">
    Singularité est un lieu pour partager son <em>émerveillement</em> devant le monde et la vie qui l’habite.
    La galerie permet de découvrir ce qui émerveille les autres.
    Ensemble, réenchantons notre regard et redécouvrons la poésie qui murmure autour de nous.
  </p>

  <section class="bloc" aria-labelledby="ch-eng">
    <h2 id="ch-eng">Mes engagements</h2>
    <ol class="engagements">
      <li><h3>Des photos vraies</h3><p>Je publie uniquement de vraies photos, prises par moi-même.</p></li>
      <li><h3>Une retouche légère</h3><p>Recadrage et réglages d’ensemble (couleurs, luminosité, contraste…) seulement&#8239;: ni image générée ou modifiée par IA, ni montage, ni texte ajouté sur l’image.</p></li>
      <li><h3>Rien à vendre</h3><p>Aucun contenu commercial ou publicitaire.</p></li>
      <li><h3>Ni violence, ni haine</h3><p>Aucune image de violence infligée, de cruauté, de haine ou de domination.</p></li>
      <li><h3>Rien de sexuel</h3><p>Aucune image à caractère sexuel.</p></li>
      <li><h3>Personne de reconnaissable</h3><p>Ni visage, ni plaque, ni adresse, ni document qui permette d’identifier quelqu’un.</p></li>
      <li><h3>Le respect du vivant</h3><p>Je ne dérange pas un animal et n’abîme pas une plante pour une photo&#8239;; je ne révèle pas où vit une espèce fragile.</p></li>
    </ol>
  </section>

  <section class="bloc" aria-labelledby="ch-info">
    <h2 id="ch-info">En pratique</h2>
    <dl class="pratique">
      <div><dt>Rythme</dt><dd>Une photo publiée par jour au maximum&#8239;; les suivantes attendent leur tour.</dd></div>
      <div><dt>Format</dt><dd>JPEG uniquement, 5&nbsp;Mo maximum. Titre de 140&nbsp;caractères maximum.</dd></div>
      <div><dt>Modération</dt><dd>La première photo de chaque compte est vue par une personne avant sa publication. Chacun peut signaler une photo&#8239;; une photo contraire à la charte est retirée, et son compte peut être banni.</dd></div>
      <div><dt>Droits</dt><dd>Vous restez l’auteur de vos photos&#8239;: Singularité les affiche, rien de plus. Leurs métadonnées, dont la position GPS, sont supprimées.</dd></div>
      <div><dt>Données</dt><dd>Votre adresse e-mail n’est jamais conservée en clair. Supprimer votre compte supprime définitivement vos photos.</dd></div>
    </dl>
  </section>

  <?php if (!empty($done)): ?>
    <div class="bloc signature">
      <h2>Signature</h2>
      <div>
        <p class="ok">Charte validée. Merci&#8239;!</p>
        <p><a class="btn" href="/publier">Publier une photo</a></p>
      </div>
    </div>
  <?php elseif (!empty($token) || $viewer): ?>
    <form class="bloc signature" method="post" action="/charte">
      <h2>Signature</h2>
      <div>
        <input type="hidden" name="t" value="<?= h($token ?? '') ?>">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <label class="check"><input type="checkbox" name="ok" value="1" required> J’ai lu la charte et je m’engage à la respecter.</label>
        <button type="submit">Valider la charte</button>
      </div>
    </form>
  <?php endif ?>
</article>
