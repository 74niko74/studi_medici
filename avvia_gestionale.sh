#!/bin/bash
# avvia_gestionale.sh — controlla MySQL e avvia il server del gestionale.
# Uso: ./avvia_gestionale.sh [porta]   (default 8081)
cd "$(dirname "$0")"
PORTA="${1:-8081}"

# PHP: preferisci quello di XAMPP (se esiste, così il gestionale funziona anche
# con Herd disattivato), altrimenti il php nel PATH (Herd) — compatibili entrambi
PHP_BIN="$(command -v php)"
if [ -x "/Applications/XAMPP/xamppfiles/bin/php" ]; then
  PHP_BIN="/Applications/XAMPP/xamppfiles/bin/php"
fi
echo "PHP in uso: $PHP_BIN ($($PHP_BIN -r 'echo PHP_VERSION;'))"

# 1) MySQL attivo su 127.0.0.1:3306?
if $PHP_BIN -r 'try { new PDO("mysql:host=127.0.0.1;port=3306", "root", ""); } catch (Exception $e) { exit(1); }' 2>/dev/null; then
  echo "✓ MySQL attivo."
else
  echo "⚠ MySQL non risulta attivo su 127.0.0.1:3306."
  echo "  → Apri il pannello XAMPP e premi «Start» su MySQL, poi rilancia questo script."
  open -a "manager-osx" 2>/dev/null && echo "  (ho aperto il pannello XAMPP per te)"
  exit 1
fi

# 2) Migrazioni database: l'installer è idempotente, applica solo ciò che manca
echo "→ Verifica migrazioni database…"
OUT=$($PHP_BIN install.php 2>&1)
EXITCODE=$?
echo "$OUT"
if [ $EXITCODE -ne 0 ]; then
  echo "⚠ Migrazione fallita: risolvi l'errore sopra prima di avviare il server."
  exit 1
fi

# 3) porta già occupata?
if lsof -nP -iTCP:"$PORTA" -sTCP:LISTEN 2>/dev/null | grep -q LISTEN; then
  echo "⚠ La porta $PORTA è già occupata: forse il server è già attivo."
  echo "  Prova: open http://127.0.0.1:$PORTA/index.php   (oppure cambia porta: ./avvia_gestionale.sh 8082)"
  exit 1
fi

echo "✓ Avvio server gestionale su http://127.0.0.1:$PORTA  (Ctrl+C per fermare)"
exec $PHP_BIN -S "127.0.0.1:$PORTA" -t .
