#!/bin/bash
# ============================================================
#  Installazione client gestionale — computer della STANZA
#  Studio Medico Polispecialistico  •  macOS (XAMPP)
# ============================================================
# Uso: doppio clic su questo file (Terminal → esegui).
# Cosa fa:
#   1. chiede l'indirizzo del server (default: il computer della segreteria)
#   2. chiede il numero della stanza di QUESTO computer (1-3)
#   3. crea un collegamento "Studio Medico – Stanza N" sul Desktop
#   4. apre il client già configurato per quella stanza
# ============================================================

APP_URL_PATH="/studi_medici/index.php"

echo "==============================================="
echo " Installazione client — Studio Medico"
echo "==============================================="

read -rp "Indirizzo server [premi INVIO = localhost]: " SERVER
SERVER=${SERVER:-localhost}

read -rp "Numero stanza di questo computer (1/2/3) [INVIO = 1]: " STANZA
case "$STANZA" in
  1|2|3) ;;
  *) STANZA=1 ;;
esac

URL="http://${SERVER}${APP_URL_PATH}#stanza=${STANZA}"
DESKTOP="$HOME/Desktop/Studio Medico - Stanza ${STANZA}.command"

cat > "$DESKTOP" <<EOF
#!/bin/bash
open "$URL"
EOF
chmod +x "$DESKTOP"

echo ""
echo "Creato collegamento sul Desktop: «Studio Medico - Stanza ${STANZA}»"
echo "URL configurato: $URL"
echo ""
echo "Nota: il computer deve essere in rete con il server XAMPP"
echo "(test rapido: aprirlo nel browser e fare login)."
read -rp "Premere INVIO per aprire il gestionale ora…" _
open "$URL"
