<?php

declare(strict_types=1);

return [
    'doctor_failed' => 'fehlgeschlagen',
    'doctor_passed' => 'bestanden',
    'expire_stale_complete' => 'Es wurden :count Benutzer mit veralteten Passwörtern gefunden.',
    'expire_stale_dated' => 'Es wurden :count Benutzer ohne Passwortdatum gefunden. Das Alter ihres Passworts zählt ab heute.',
    'expire_stale_unavailable' => 'Die Spalten für den Passwortablauf sind nicht installiert.',
    'positive_integer_required' => 'Optionen müssen positive ganze Zahlen sein.',
    'prune_history_complete' => 'Es wurden :count alte Einträge im Passwortverlauf gefunden.',
    'require_change_complete' => 'Es wurden :count Benutzer für eine Passwortänderung gefunden.',
    'require_change_sites_unsupported' => 'Die Option --site erfordert Spatie-Permission-Teams, da die Website-Mitgliedschaft eine Rolle auf dieser Website ist. Verwenden Sie stattdessen --role.',
    'require_change_scope_required' => 'Übergeben Sie genau einen Geltungsbereich: --user-id, --all oder --role und/oder --site.',
    'require_change_unavailable' => 'Die Spalte für die erzwungene Passwortänderung ist nicht installiert.',
    'send_expiry_warnings_complete' => 'Es wurden :count Benachrichtigungen zur Passwortablaufwarnung gesendet.',
];
