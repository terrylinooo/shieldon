<?php

declare(strict_types=1);

return [
    'challenge' => [
        'title' => 'Veuillez confirmer que vous êtes humain',
        'heading' => 'Activité inhabituelle détectée',
        'message' => 'Nous avons remarqué une activité inhabituelle provenant de votre réseau. Veuillez effectuer la vérification ci-dessous pour continuer.',
        'submit' => 'Continuer',
        'failed' => 'La vérification a échoué ou a expiré. Veuillez réessayer.',
        'reload' => 'Obtenir une nouvelle vérification',
        // The CAPTCHA's own texts, by driver (see FormOptions). Add a
        // driver of your own under its name.
        'captcha' => [
            'noscript' => 'Cette vérification nécessite JavaScript. Veuillez l\'activer et recharger la page.',
            'image' => [
                'label' => 'Saisissez les caractères affichés dans l\'image',
                'alt' => 'Caractères déformés à saisir dans le champ ci-dessous',
            ],
            'pow' => [
                'blocked' => 'Cette vérification exécute un script dans votre navigateur. Si ce message reste affiché, JavaScript est désactivé ou bloqué : activez-le et rechargez la page ou, s\'il est activé, les paramètres de sécurité du site bloquent la vérification ; veuillez contacter le site.',
                'working' => 'Vérification de votre navigateur…',
                'done' => 'Terminé. Redirection…',
                'ready' => 'Terminé. Appuyez sur le bouton pour continuer.',
                'failed' => 'Votre navigateur n\'a pas pu terminer la vérification. Envoyez le formulaire pour en essayer une nouvelle.',
            ],
            'slider' => [
                'blocked' => 'Cette vérification exécute un script dans votre navigateur. Si ce message reste affiché, JavaScript est désactivé ou bloqué : activez-le et rechargez la page ou, s\'il est activé, les paramètres de sécurité du site bloquent la vérification ; veuillez contacter le site.',
                'hint' => 'Faites glisser le curseur, ou déplacez-le avec les touches fléchées puis appuyez sur Entrée, pour placer la pièce dans l\'emplacement.',
                'track' => 'Faites glisser pour ajuster la pièce',
                'done' => 'Envoi de votre réponse…',
                'ready' => 'Appuyez sur le bouton pour envoyer votre réponse.',
                'alt' => 'Une image avec une pièce découpée',
                'handle' => 'Position de la pièce',
                'refresh' => 'Obtenir un nouveau puzzle',
                'locked' => 'Trop de tentatives incorrectes. Veuillez patienter jusqu\'à :minutes min, puis rechargez la page.',
            ],
        ],
    ],
    'rejection' => [
        'title' => 'Accès refusé',
        'heading' => 'Accès refusé',
        'message' => 'Votre requête a été bloquée par les règles de sécurité de ce site.',
    ],
    'queue' => [
        'title' => 'Veuillez patienter',
        'heading' => 'Ce site est très sollicité',
        'message' => 'Trop de personnes visitent le site en ce moment. Veuillez patienter un instant et réessayer.',
        'position' => 'Visiteurs devant vous : :position',
        'retry' => 'Réessayer',
    ],
    'wait' => 'Cela prendra fin dans environ :time.',
    'seconds' => ':count seconde|:count secondes',
    'minutes' => ':count minute|:count minutes',
    'hours' => ':count heure|:count heures',
    'contact' => 'Vous pensez qu\'il s\'agit d\'une erreur ?',
    'contact_link' => 'Contacter le propriétaire du site',
    'reason' => 'Référence :',
    'json' => [
        'challenge' => 'Veuillez confirmer que vous êtes humain.',
        'failed' => 'La vérification a échoué. Veuillez réessayer.',
        'deny' => 'Accès refusé.',
        'queue' => 'Ce site est très sollicité. Veuillez réessayer plus tard.',
    ],
];
