<?php
/* =========================================================
   Financity — confidentialite.php
   Mentions légales + politique de confidentialité (RGPD).
   Les informations sur l'éditeur et l'hébergeur viennent
   de config.php (EDITEUR_NOM, CONTACT_EMAIL, HEBERGEUR).
   ========================================================= */

require_once __DIR__ . '/includes/auth.php';

$editeur = defined('EDITEUR_NOM') ? EDITEUR_NOM : 'son auteur';
$contact = defined('CONTACT_EMAIL') ? CONTACT_EMAIL : '';
$hebergeur = defined('HEBERGEUR') ? HEBERGEUR : '';

$page_title = 'Confidentialité et mentions légales';
$here = 'confidentialite.php';
require __DIR__ . '/includes/header.php';
?>
<section class="card glass legal">
  <h1>Confidentialité et mentions légales</h1>
  <p class="muted">Dernière mise à jour : <?= e(date_fr(date('Y-m-d', filemtime(__FILE__)))) ?></p>

  <h2>Qui publie Financity ?</h2>
  <p>Financity est un projet étudiant, gratuit et sans publicité, publié par <?= e($editeur) ?>
    à titre personnel.<?php if ($contact): ?> Contact : <a href="mailto:<?= e($contact) ?>"><?= e($contact) ?></a>.<?php endif; ?></p>
  <?php if ($hebergeur): ?>
    <p>Hébergeur : <?= e($hebergeur) ?>.</p>
  <?php endif; ?>

  <h2>Quelles données sont gardées ?</h2>
  <ul>
    <li><b>Ton compte</b> : nom d'utilisateur, email, date d'inscription. Ton mot de passe n'est jamais stocké en clair, seulement une empreinte (hash) impossible à inverser.</li>
    <li><b>Ce que tu saisis</b> : opérations (montant, libellé, catégorie, date, étiquettes), objectifs d'épargne et réglages. Si tu importes un relevé bancaire, seules les opérations (date, libellé, montant) sont gardées, pas le fichier ; les réglages de lecture du fichier (colonnes, format des dates) sont mémorisés pour la prochaine fois.</li>
    <li><b>Avis</b> : ta note et ton commentaire sont <b>visibles par tous</b> avec ton nom d'utilisateur. Tu peux les modifier ou les supprimer quand tu veux.</li>
    <li><b>Weather report</b> : tes signalements, avec le nom de ton navigateur et de ton appareil (pour reproduire le problème). Seuls toi et l'administrateur les voient.</li>
    <li><b>Sécurité</b> : en cas d'erreur de connexion, l'email tapé et l'adresse IP sont gardés 24 heures au plus, pour bloquer les attaques. Les liens « mot de passe oublié » expirent après 1 heure.</li>
  </ul>
  <p>Financity n'est pas relié à ta banque : il ne connaît que ce que tu y tapes ou importes toi-même.</p>

  <h2>Pourquoi ?</h2>
  <p>Uniquement pour faire marcher le service que tu demandes : afficher ton budget et t'envoyer les mails liés à ton compte
    (bienvenue, mot de passe oublié, changement de mot de passe, suppression). Tes données ne sont ni vendues,
    ni partagées, ni utilisées pour de la publicité. Il n'y a aucun outil de statistiques ni de pistage.</p>

  <h2>Qui y a accès ?</h2>
  <p>Toi, l'éditeur du site (en tant qu'administrateur technique), et l'hébergeur qui fait tourner le serveur.
    Les mails passent par un service d'envoi (SMTP), qui voit seulement ton adresse et le contenu du mail.</p>

  <h2>Combien de temps ?</h2>
  <p>Tant que ton compte existe. Quand tu le supprimes, toutes tes données sont effacées tout de suite
    (les sauvegardes de l'hébergeur disparaissent ensuite d'elles-mêmes au bout de quelques jours).</p>

  <h2>Cookies</h2>
  <p>Financity n'utilise que des cookies nécessaires au site, aucun cookie publicitaire :</p>
  <ul>
    <li><b>Session</b> (PHPSESSID) : te garder connecté, supprimé à la fermeture du navigateur.</li>
    <?php foreach (pref_list() as $name => $p): ?>
      <li><b><?= e($p['label']) ?></b> (<?= e($name) ?>) : gardé 1 an au plus.</li>
    <?php endforeach; ?>
  </ul>
  <p>Tu peux les voir, les modifier ou les supprimer dans <a href="compte.php">Mon compte</a>.</p>
  <p>Le navigateur garde aussi, sur ton appareil : les fichiers du site (CSS, JavaScript, icônes) pour l'ouvrir plus vite et
    pouvoir l'installer comme une appli, et le numéro de la dernière version que tu as vue (pour t'annoncer les nouveautés).
    Aucune de tes données n'y est gardée.</p>

  <h2>Tes droits</h2>
  <ul>
    <li><b>Voir et récupérer tes données</b> : « Télécharger mes données » dans <a href="compte.php">Mon compte</a>.</li>
    <li><b>Les corriger</b> : modifie ton profil ou tes opérations à tout moment.</li>
    <li><b>Les effacer</b> : « Supprimer mon compte » dans <a href="compte.php">Mon compte</a>.</li>
  </ul>
  <p>Pour toute question, écris à l'adresse de contact ci-dessus. Tu peux aussi saisir la CNIL (cnil.fr).</p>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
