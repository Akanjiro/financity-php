  </main>

  <footer class="footer muted">
    <span>Financity — gestion de budget étudiant</span>
    <a href="<?= $root ?>avis.php">⭐ Avis</a>
    <?php if (current_user()): ?><a href="<?= $root ?>weather-report.php">🌦️ Weather report</a><?php endif; ?>
    <a href="<?= $root ?>confidentialite.php">Confidentialité et mentions légales</a>
  </footer>

  <script src="<?= $root ?>assets/js/app.js?v=19"></script>
  <script src="<?= $root ?>assets/js/outils.js?v=19"></script>
  <!-- bulle de verre (même fichier que le tableau de bord) -->
  <script src="<?= $root ?>assets/js/loupe.js?v=19"></script>
</body>
</html>
