<?php if (get_included_files()[0] === __FILE__) { http_response_code(404); exit; } // fichier à inclure, pas une page ?>
  </main>

  <footer class="footer muted">
    <span>Financity — gestion de budget étudiant</span>
    <a href="<?= $root ?>avis.php">⭐ Avis</a>
    <?php if (current_user()): ?><a href="<?= $root ?>weather-report.php">🌦️ Weather report</a><?php endif; ?>
    <a href="<?= $root ?>confidentialite.php">Confidentialité et mentions légales</a>
    <a href="<?= $root ?>nouveautes.php" title="Nouveautés de cette version">v<?= FIN_VERSION ?></a>
  </footer>

  <script defer src="<?= $root ?>assets/js/app.js?v=<?= FIN_VERSION ?>"></script>
  <script defer src="<?= $root ?>assets/js/outils.js?v=<?= FIN_VERSION ?>"></script>
  <!-- bulle de verre (même fichier que le tableau de bord) -->
  <script defer src="<?= $root ?>assets/js/loupe.js?v=<?= FIN_VERSION ?>"></script>
  <script defer src="<?= $root ?>assets/js/pwa.js?v=<?= FIN_VERSION ?>"></script>
</body>
</html>
