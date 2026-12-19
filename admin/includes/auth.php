<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
start_session();

function admin_user(): ?array { return $_SESSION['admin'] ?? null; }
function require_admin(): array {
  $a = admin_user();
  if (!$a) { header('Location: login.php'); exit; }
  return $a;
}
