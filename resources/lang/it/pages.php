<?php

declare(strict_types=1);

return [
    'challenge' => [
        'title' => 'Confermi di non essere un robot',
        'heading' => 'Rilevata un’attività insolita',
        'message' => 'Abbiamo rilevato un’attività insolita dalla Sua rete. Completi la verifica qui sotto per continuare.',
        'submit' => 'Continua',
        'failed' => 'La verifica non è riuscita o è scaduta. La preghiamo di riprovare.',
        'reload' => 'Nuova verifica',
        // The CAPTCHA's own texts, by driver (see FormOptions). Add a
        // driver of your own under its name.
        'captcha' => [
            'noscript' => 'Questa verifica richiede JavaScript. La preghiamo di attivarlo e ricaricare la pagina.',
            'image' => [
                'label' => 'Digiti i caratteri mostrati nell’immagine',
                'alt' => 'Caratteri distorti da digitare nel campo qui sotto',
            ],
            'pow' => [
                'blocked' => 'Questa verifica esegue uno script nel Suo browser. Se questo messaggio non scompare, JavaScript è disattivato o bloccato: lo attivi e ricarichi la pagina; se invece è attivo, sono le impostazioni di sicurezza del sito a bloccare la verifica, e in tal caso La preghiamo di contattare il sito.',
                'working' => 'Verifica del browser in corso…',
                'done' => 'Fatto. Proseguimento in corso…',
                'ready' => 'Fatto. Prema il pulsante per continuare.',
                'failed' => 'Il Suo browser non è riuscito a completare la verifica. Invii il modulo per riprovare con una nuova verifica.',
            ],
            'slider' => [
                'blocked' => 'Questa verifica esegue uno script nel Suo browser. Se questo messaggio non scompare, JavaScript è disattivato o bloccato: lo attivi e ricarichi la pagina; se invece è attivo, sono le impostazioni di sicurezza del sito a bloccare la verifica, e in tal caso La preghiamo di contattare il sito.',
                'hint' => 'Trascini il cursore, oppure lo sposti con i tasti freccia e prema Invio, per inserire il tassello nello spazio vuoto.',
                'track' => 'Trascini per inserire il tassello',
                'done' => 'Invio della risposta in corso…',
                'ready' => 'Prema il pulsante per inviare la risposta.',
                'alt' => 'Un’immagine a cui manca un tassello',
                'handle' => 'Posizione del tassello',
                'refresh' => 'Nuovo puzzle',
                'locked' => 'Troppi tentativi errati. Attenda al massimo :minutes min, poi ricarichi la pagina.',
            ],
        ],
    ],
    'rejection' => [
        'title' => 'Accesso negato',
        'heading' => 'Accesso negato',
        'message' => 'La Sua richiesta è stata bloccata dalle regole di sicurezza di questo sito.',
    ],
    'queue' => [
        'title' => 'Attenda, per favore',
        'heading' => 'Il sito è molto trafficato',
        'message' => 'In questo momento ci sono troppi visitatori. Attenda qualche istante e riprovi.',
        'position' => 'Visitatori prima di Lei: :position',
        'retry' => 'Riprova',
    ],
    'wait' => 'L’attesa terminerà tra circa :time.',
    'seconds' => ':count secondo|:count secondi',
    'minutes' => ':count minuto|:count minuti',
    'hours' => ':count ora|:count ore',
    'contact' => 'Pensa che si tratti di un errore?',
    'contact_link' => 'Contatti il proprietario del sito',
    'reason' => 'Riferimento:',
    'json' => [
        'challenge' => 'Confermi di non essere un robot.',
        'failed' => 'La verifica non è riuscita. La preghiamo di riprovare.',
        'deny' => 'Accesso negato.',
        'queue' => 'Il sito è molto trafficato. La preghiamo di riprovare più tardi.',
    ],
];
