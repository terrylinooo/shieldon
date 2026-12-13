<?php

declare(strict_types=1);

return [
    'challenge' => [
        'title' => 'Bitte bestätigen Sie, dass Sie ein Mensch sind',
        'heading' => 'Ungewöhnliche Aktivität erkannt',
        'message' => 'Wir haben ungewöhnliche Aktivität aus Ihrem Netzwerk festgestellt. Bitte führen Sie die folgende Prüfung durch, um fortzufahren.',
        'submit' => 'Weiter',
        'failed' => 'Das hat nicht geklappt, oder die Prüfung ist abgelaufen. Bitte versuchen Sie es erneut.',
        'reload' => 'Neue Prüfung laden',
        // The CAPTCHA's own texts, by driver (see FormOptions). Add a
        // driver of your own under its name.
        'captcha' => [
            'noscript' => 'Für diese Prüfung wird JavaScript benötigt. Bitte aktivieren Sie es und laden Sie die Seite neu.',
            'image' => [
                'label' => 'Geben Sie die Zeichen aus dem Bild ein',
                'alt' => 'Verzerrte Zeichen, die in das Feld unten einzugeben sind',
            ],
            'pow' => [
                'blocked' => 'Diese Prüfung führt ein Skript in Ihrem Browser aus. Bleibt diese Meldung stehen, ist JavaScript deaktiviert oder blockiert: Aktivieren Sie es und laden Sie die Seite neu. Ist es bereits aktiviert, blockieren die Sicherheitseinstellungen der Website die Prüfung; wenden Sie sich bitte an die Website.',
                'working' => 'Ihr Browser wird geprüft…',
                'done' => 'Fertig. Es geht weiter…',
                'ready' => 'Fertig. Klicken Sie auf die Schaltfläche, um fortzufahren.',
                'failed' => 'Ihr Browser konnte die Prüfung nicht abschließen. Senden Sie das Formular ab, um es mit einer neuen Prüfung zu versuchen.',
            ],
            'slider' => [
                'blocked' => 'Diese Prüfung führt ein Skript in Ihrem Browser aus. Bleibt diese Meldung stehen, ist JavaScript deaktiviert oder blockiert: Aktivieren Sie es und laden Sie die Seite neu. Ist es bereits aktiviert, blockieren die Sicherheitseinstellungen der Website die Prüfung; wenden Sie sich bitte an die Website.',
                'hint' => 'Ziehen Sie den Schieberegler oder bewegen Sie ihn mit den Pfeiltasten und drücken Sie die Eingabetaste, um das Puzzleteil in die Lücke einzupassen.',
                'track' => 'Ziehen, um das Teil einzupassen',
                'done' => 'Ihre Antwort wird gesendet…',
                'ready' => 'Klicken Sie auf die Schaltfläche, um Ihre Antwort zu senden.',
                'alt' => 'Ein Bild, aus dem ein Teil ausgeschnitten ist',
                'handle' => 'Position des Puzzleteils',
                'refresh' => 'Neues Puzzle laden',
                'locked' => 'Zu viele falsche Versuche. Bitte warten Sie bis zu :minutes Min. und laden Sie die Seite dann neu.',
            ],
        ],
    ],
    'rejection' => [
        'title' => 'Zugriff verweigert',
        'heading' => 'Zugriff verweigert',
        'message' => 'Ihre Anfrage wurde von den Sicherheitsregeln dieser Website blockiert.',
    ],
    'queue' => [
        'title' => 'Bitte warten',
        'heading' => 'Diese Website ist gerade ausgelastet',
        'message' => 'Im Moment sind sehr viele Besucher auf der Website. Bitte warten Sie einen Augenblick und versuchen Sie es dann erneut.',
        'position' => 'Besucher vor Ihnen: :position',
        'retry' => 'Erneut versuchen',
    ],
    'wait' => 'Dies dauert noch etwa :time.',
    'seconds' => ':count Sekunde|:count Sekunden',
    'minutes' => ':count Minute|:count Minuten',
    'hours' => ':count Stunde|:count Stunden',
    'contact' => 'Halten Sie das für einen Fehler?',
    'contact_link' => 'Wenden Sie sich an den Betreiber der Website',
    'reason' => 'Referenz:',
    'json' => [
        'challenge' => 'Bitte bestätigen Sie, dass Sie ein Mensch sind.',
        'failed' => 'Die Prüfung ist fehlgeschlagen. Bitte versuchen Sie es erneut.',
        'deny' => 'Zugriff verweigert.',
        'queue' => 'Diese Website ist gerade ausgelastet. Bitte versuchen Sie es später erneut.',
    ],
];
