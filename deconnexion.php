<?php
/* Financity — deconnexion.php (en POST avec jeton CSRF) */

require_once __DIR__ . '/includes/auth.php';

csrf_check();
logout_user();
session_start();
flash('Tu es déconnecté. À bientôt !');
redirect('connexion.php');
