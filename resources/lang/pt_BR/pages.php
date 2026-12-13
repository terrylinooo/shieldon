<?php

declare(strict_types=1);

return [
    'challenge' => [
        'title' => 'Confirme que você é humano',
        'heading' => 'Atividade incomum detectada',
        'message' => 'Notamos uma atividade incomum vinda da sua rede. Para continuar, conclua a verificação abaixo.',
        'submit' => 'Continuar',
        'failed' => 'Não deu certo, ou a verificação expirou. Tente novamente.',
        'reload' => 'Gerar nova verificação',
        // The CAPTCHA's own texts, by driver (see FormOptions). Add a
        // driver of your own under its name.
        'captcha' => [
            'noscript' => 'Esta verificação precisa de JavaScript. Ative-o e recarregue a página.',
            'image' => [
                'label' => 'Digite os caracteres mostrados na imagem',
                'alt' => 'Caracteres distorcidos para digitar no campo abaixo',
            ],
            'pow' => [
                'blocked' => 'Esta verificação executa um script no seu navegador. Se esta mensagem não sumir, o JavaScript está desativado ou bloqueado: ative-o e recarregue a página. Se ele já estiver ativado, as configurações de segurança do site estão bloqueando a verificação; entre em contato com o site.',
                'working' => 'Verificando seu navegador…',
                'done' => 'Pronto. Continuando…',
                'ready' => 'Pronto. Clique no botão para continuar.',
                'failed' => 'Seu navegador não conseguiu concluir a verificação. Envie o formulário para tentar uma nova.',
            ],
            'slider' => [
                'blocked' => 'Esta verificação executa um script no seu navegador. Se esta mensagem não sumir, o JavaScript está desativado ou bloqueado: ative-o e recarregue a página. Se ele já estiver ativado, as configurações de segurança do site estão bloqueando a verificação; entre em contato com o site.',
                'hint' => 'Arraste o controle deslizante, ou mova-o com as setas do teclado e pressione Enter, para encaixar a peça no espaço vazio.',
                'track' => 'Arraste para encaixar a peça',
                'done' => 'Enviando sua resposta…',
                'ready' => 'Clique no botão para enviar sua resposta.',
                'alt' => 'Uma imagem com uma peça recortada',
                'handle' => 'Posição da peça',
                'refresh' => 'Gerar novo quebra-cabeça',
                'locked' => 'Muitas tentativas erradas. Aguarde até :minutes min e recarregue a página.',
            ],
        ],
    ],
    'rejection' => [
        'title' => 'Acesso negado',
        'heading' => 'Acesso negado',
        'message' => 'Sua requisição foi bloqueada pelas regras de segurança deste site.',
    ],
    'queue' => [
        'title' => 'Aguarde',
        'heading' => 'Este site está sobrecarregado',
        'message' => 'Há muitas pessoas acessando agora. Aguarde um instante e tente novamente.',
        'position' => 'Visitantes à sua frente: :position',
        'retry' => 'Tentar novamente',
    ],
    'wait' => 'Isso termina em cerca de :time.',
    'seconds' => ':count segundo|:count segundos',
    'minutes' => ':count minuto|:count minutos',
    'hours' => ':count hora|:count horas',
    'contact' => 'Acha que isso é um engano?',
    'contact_link' => 'Fale com o responsável pelo site',
    'reason' => 'Referência:',
    'json' => [
        'challenge' => 'Confirme que você é humano.',
        'failed' => 'A verificação falhou. Tente novamente.',
        'deny' => 'Acesso negado.',
        'queue' => 'Este site está sobrecarregado. Tente novamente mais tarde.',
    ],
];
