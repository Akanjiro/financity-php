  </main>

  <footer class="footer muted">
    <span>Financity — gestion de budget étudiant</span>
    <a href="<?= $root ?>avis.php">⭐ Avis</a>
    <?php if (current_user()): ?><a href="<?= $root ?>weather-report.php">🌦️ Weather report</a><?php endif; ?>
    <a href="<?= $root ?>confidentialite.php">Confidentialité et mentions légales</a>
  </footer>

  <script src="<?= $root ?>assets/js/app.js?v=16"></script>
</body>
</html>
