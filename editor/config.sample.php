<?php
// Benutzer und Passwörter für den GTG-Texteditor.
// Diese Datei nach config.php kopieren und echte Passwörter (mind. 10 Zeichen) eintragen.
// config.php wird nie ins Repo eingecheckt (.gitignore).
// Statt Klartext geht auch ein Hash: php -r 'echo password_hash("geheim", PASSWORD_DEFAULT);'
return [
    'users' => [
        'vogele' => 'PASSWORT-HIER-EINTRAGEN',
        'gtg'    => 'PASSWORT-HIER-EINTRAGEN',
    ],
    // Admins sehen den kompletten Änderungsverlauf und können die Markierung von Änderungen ausschalten.
    'admins' => ['vogele'],
    // Der Editor lehnt unverschlüsselte Aufrufe ab. Nur abschalten, falls der Server HTTPS nicht korrekt meldet.
    // 'require_https' => false,
];
