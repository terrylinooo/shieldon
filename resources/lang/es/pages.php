<?php

declare(strict_types=1);

return [
    'challenge' => [
        'title' => 'Confirme que es una persona',
        'heading' => 'Se ha detectado actividad inusual',
        'message' => 'Hemos detectado actividad inusual desde su red. Complete la verificación de abajo para continuar.',
        'submit' => 'Continuar',
        'failed' => 'No ha funcionado o la verificación ha caducado. Inténtelo de nuevo.',
        'reload' => 'Obtener otra verificación',
        // The CAPTCHA's own texts, by driver (see FormOptions). Add a
        // driver of your own under its name.
        'captcha' => [
            'noscript' => 'Esta verificación necesita JavaScript. Actívelo y recargue la página.',
            'image' => [
                'label' => 'Escriba los caracteres que aparecen en la imagen',
                'alt' => 'Caracteres distorsionados que debe escribir en el campo de abajo',
            ],
            'pow' => [
                'blocked' => 'Esta verificación ejecuta un script en su navegador. Si este mensaje no desaparece, JavaScript está desactivado o bloqueado: actívelo y recargue la página. Si ya está activado, la configuración de seguridad del sitio está bloqueando la verificación; póngase en contacto con el sitio.',
                'working' => 'Comprobando su navegador…',
                'done' => 'Listo. Continuando…',
                'ready' => 'Listo. Pulse el botón para continuar.',
                'failed' => 'Su navegador no pudo completar la verificación. Envíe el formulario para intentarlo con una nueva.',
            ],
            'slider' => [
                'blocked' => 'Esta verificación ejecuta un script en su navegador. Si este mensaje no desaparece, JavaScript está desactivado o bloqueado: actívelo y recargue la página. Si ya está activado, la configuración de seguridad del sitio está bloqueando la verificación; póngase en contacto con el sitio.',
                'hint' => 'Arrastre el control deslizante, o muévalo con las teclas de flecha y pulse Intro, para encajar la pieza en el hueco.',
                'track' => 'Arrastre para encajar la pieza',
                'done' => 'Enviando su respuesta…',
                'ready' => 'Pulse el botón para enviar su respuesta.',
                'alt' => 'Una imagen a la que le falta una pieza',
                'handle' => 'Posición de la pieza',
                'refresh' => 'Obtener otro rompecabezas',
                'locked' => 'Demasiados intentos fallidos. Espere hasta :minutes min y, después, recargue la página.',
            ],
        ],
    ],
    'rejection' => [
        'title' => 'Acceso denegado',
        'heading' => 'Acceso denegado',
        'message' => 'Las reglas de seguridad de este sitio han bloqueado su solicitud.',
    ],
    'queue' => [
        'title' => 'Espere, por favor',
        'heading' => 'Este sitio está muy ocupado',
        'message' => 'En este momento hay demasiadas personas visitando el sitio. Espere un momento y vuelva a intentarlo.',
        'position' => 'Visitantes por delante de usted: :position',
        'retry' => 'Reintentar',
    ],
    'wait' => 'Esto terminará en aproximadamente :time.',
    'seconds' => ':count segundo|:count segundos',
    'minutes' => ':count minuto|:count minutos',
    'hours' => ':count hora|:count horas',
    'contact' => '¿Cree que se trata de un error?',
    'contact_link' => 'Póngase en contacto con el propietario del sitio',
    'reason' => 'Referencia:',
    'json' => [
        'challenge' => 'Confirme que es una persona.',
        'failed' => 'La verificación ha fallado. Inténtelo de nuevo.',
        'deny' => 'Acceso denegado.',
        'queue' => 'Este sitio está muy ocupado. Inténtelo de nuevo más tarde.',
    ],
];
