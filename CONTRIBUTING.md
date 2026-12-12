# Mitwirken

Fehler und Wünsche gern als Issue, mit Nextcloud-Version und den Schritten, die zum Fehler
führen.

Für Pull Requests:

- Jeder Commit trägt ein `Signed-off-by` nach dem
  [Developer Certificate of Origin](https://developercertificate.org/) (`git commit -s`).
  Damit bestätigen Sie, dass Sie den Beitrag unter der Lizenz des Projekts
  (AGPL-3.0-or-later) einreichen dürfen.
- Neue Funktionen und Korrekturen kommen mit Tests; alle Tests aus der [README](README.md)
  laufen fehlerfrei.
- Texte der Oberfläche sind deutsch: `l10n/de_DE.json` mit „Sie“, `l10n/de.json` mit „du“.
  Im Code stehen die englischen Ausgangstexte.
- Die App nutzt nur die öffentliche Schnittstelle der Nextcloud (`OCP\…`), lädt nichts von
  fremden Servern und speichert nur, was für die Funktion nötig ist.
- Änderungen stehen im Abschnitt „Unreleased“ von `nextcloud/mitmachen/CHANGELOG.md`.
