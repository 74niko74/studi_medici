# Installazione client sui computer delle stanze

Il client del gestionale è un'app web: sul computer di ogni stanza (e della
segreteria) basta un browser, nessun programma da installare.

## Setup rapido

1. Copia la cartella `installazione/` sul computer della stanza (chiavetta o rete).
2. Avvia lo script per il sistema del computer:
   - **macOS**: `installa-client-stanza.command` (doppio clic → Terminal → esegui)
   - **Windows**: `installa-client-stanza.bat` (doppio clic)
3. Rispondi alle due domande:
   - **indirizzo del server** → il computer dove gira XAMPP (es. `192.168.1.10`;
     INVIO per `localhost` se il gestionale gira sullo stesso computer)
   - **numero della stanza** di questo computer (1, 2 o 3)
4. Lo script crea il collegamento **«Studio Medico - Stanza N»** sul Desktop
   e apre subito il client.

## Cosa fa la configurazione della stanza

- Il client memorizza la stanza del computer (`#stanza=N` → localStorage):
  nel topbar compare il badge «🖥 Stanza N»
- Quando si prenota un appuntamento dal computer di quella stanza, il campo
  **Stanza è già precompilato** con la stanza giusta
- Il login resta quello del personale: segreteria o credenziali del medico

## Requisiti del computer della stanza

- Browser moderno (Chrome/Safari/Edge aggiornato)
- Rete locale che raggiunga il server XAMPP (porta 80)
- Server avviato (Apache + MySQL dal pannello XAMPP sul computer server)

## Collegamento manuale (senza script)

Se preferisci, crea un segnalibro/scolandato a:
`http://<indirizzo-server>/studi_medici/index.php#stanza=N`
con N = numero della stanza.

## Reset configurazione stanza

Apri il client senza `#stanza=` e, nella console del browser (F12), esegui
`localStorage.removeItem('stanza_default')`, oppure ri-esegui l'installer
con un altro numero di stanza.
